<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ProcessLoyaltyPoints implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $userId;
    public $points;
    public $orderId;

    public function __construct(int $userId, int $points, int $orderId)
    {
        $this->userId = $userId;
        $this->points = $points;
        $this->orderId = $orderId;
    }

    public function handle(): void
    {
        $user = User::find($this->userId);
        
        if (!$user) {
            return;
        }

        try {
            $response = Http::post('https://crm.internal/api/v1/loyalty/sync', [
                'user_id' => $user->crm_id,
                'email' => $user->email,
                'points_delta' => $this->points,
                'source_ref' => $this->orderId
            ]);

            if ($response->failed()) {
                Log::error("CRM Sync failed for user {$this->userId}: " . $response->body());
                $this->release(300);
            }
        } catch (\Exception $e) {
            Log::error($e->getMessage());
            $this->release(60);
        }
    }
}