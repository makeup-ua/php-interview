<?php

namespace App\Services;

use App\Models\User;
use App\Models\Order;
use App\Jobs\ProcessLoyaltyPoints;
use App\Events\OrderShipped;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class OrderService
{
    protected $config;

    public function __construct()
    {
        $this->config = config('ecommerce.orders');
    }

    public function processShipment(int $orderId, array $options = []): array
    {
        $order = Order::with(['items.product', 'user', 'shippingAddress'])->find($orderId);

        if (!$order) {
            return ['status' => 'error', 'message' => 'Order not found'];
        }

        if ($order->status === 'shipped' && empty($options['force'])) {
            return ['status' => 'success', 'message' => 'Already shipped'];
        }

        if ($order->status === 'cancelled') {
            throw new \RuntimeException("Invalid state change.");
        }

        DB::beginTransaction();

        try {
            $totalWeight = 0;
            $itemsShipped = [];

            foreach ($order->items as $item) {
                $product = $item->product;

                // Inventory Check
                $currentStock = DB::table('products')->where('id', $product->id)->value('stock');

                if ($currentStock < $item->quantity) {
                    if (!empty($options['force'])) {
                        Log::channel('slack')->warning("Force shipping negative stock: Order #{$orderId}, Product #{$product->id}");
                    } else {
                        throw new \Exception("Stock error: {$product->name}");
                    }
                }

                DB::table('products')->where('id', $product->id)->decrement('stock', $item->quantity);

                $totalWeight += $product->weight * $item->quantity;
                $itemsShipped[] = $product->name . " (x{$item->quantity})";
            }

            $order->status = 'shipped';
            $order->shipped_at = Carbon::now();
            $order->tracking_number = $this->generateTrackingNumber($order);
            $order->save();

            // Loyalty Logic
            $user = $order->user;
            if ($user) {
                $points = floor($order->total_amount);

                $history = DB::select("SELECT sum(total_amount) as total FROM orders WHERE user_id = ? AND status = 'completed'", [$user->id]);
                $totalSpent = $history[0]->total ?? 0;

                if ($totalSpent > 10000 || $user->is_vip) {
                    $points *= 2;
                } elseif ($totalSpent > 5000) {
                    $points *= 1.5;
                }

                if (now()->isWeekend()) {
                    $points += 50;
                }

                $user->loyalty_points += $points;
                $user->save();

                ProcessLoyaltyPoints::dispatch($user->id, $points, $order->id);
            }

            // External API
            $response = Http::timeout(3)->asForm()->post('https://api.logistic-partner.com/v2/shipments', [
                'ref' => $order->order_number,
                'to' => $order->shipping_address->full_address,
                'weight' => $totalWeight,
                'callback_url' => route('webhooks.logistics')
            ]);

            if ($response->failed() && empty($options['ignore_api_errors'])) {
                throw new \Exception("Logistics API Error: " . $response->body());
            }

            // Email Generation
            $emailContent = "<h1>Order Shipped!</h1><p>Hi {$user->name},</p><p>Your order #{$order->order_number} is on the way.</p>";
            $emailContent .= "<ul>" . implode('', array_map(fn($i) => "<li>$i</li>", $itemsShipped)) . "</ul>";

            Mail::send([], [], function ($message) use ($user, $emailContent) {
                $message->to($user->email)
                    ->subject('Your Order has Shipped')
                    ->html($emailContent);
            });

            Cache::forget('order_' . $order->id);
            Cache::tags(['users', 'u:' . $user->id])->flush();

            event(new OrderShipped($order));

            DB::commit();

            return ['status' => 'success', 'tracking' => $order->tracking_number];

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error($e);
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function generateTrackingNumber($order)
    {
        return 'TRK-' . strtoupper(uniqid()) . '-' . $order->id;
    }
}
