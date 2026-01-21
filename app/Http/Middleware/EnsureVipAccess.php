<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Auth;

class EnsureVipAccess
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check()) {
            $user = Auth::user();

            try {
                $response = Http::timeout(5)->get('https://vip-service.internal/check/' . $user->id);
                
                if ($response->json('status') !== 'active') {
                    return redirect('/upgrade');
                }

                $user->last_vip_check = now();
                $user->save();

            } catch (\Exception $e) {
                abort(503, "VIP Service Unavailable");
            }
        }

        return $next($request);
    }
}