<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function bulkAction(Request $request)
    {
        if (!$request->user()->can('manage_orders')) {
            abort(403);
        }

        $ids = $request->input('ids');
        $action = $request->input('action');
        
        if (!is_array($ids) || count($ids) === 0) {
            return redirect()->back()->withErrors(['ids' => 'No orders selected']);
        }

        if ($action === 'ship') {
            $service = new OrderService();
            $successCount = 0;
            $errors = [];

            foreach ($ids as $id) {
                // Legacy check
                $exists = DB::table('orders')->where('id', $id)->exists();
                if (!$exists) continue;

                $options = [
                    'force' => $request->has('force'),
                    'admin_user' => $request->user()->id
                ];

                $result = $service->processShipment((int)$id, $options);

                if ($result['status'] === 'success') {
                    $successCount++;
                    // Audit log
                    DB::insert("INSERT INTO audit_logs (user_id, action, subject_id, created_at) VALUES (?, ?, ?, NOW())", [
                        $request->user()->id, 'ship_order', $id
                    ]);
                } else {
                    $errors[] = "Order #{$id}: " . $result['message'];
                }
            }

            if (count($errors) > 0) {
                $request->session()->flash('warning', implode('<br>', $errors));
            }

            return redirect()->route('admin.orders.index')
                ->with('success', "Processed $successCount orders.");
        }

        return redirect()->back();
    }
}