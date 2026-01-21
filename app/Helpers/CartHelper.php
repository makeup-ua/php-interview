<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\DB;

class CartHelper
{
    public static function getCartTotal($withFormatting = false)
    {
        $cart = Session::get('cart', []);
        $total = 0;

        if (empty($cart)) {
            return $withFormatting ? '$0.00' : 0;
        }

        foreach ($cart as $id => $qty) {
            $price = DB::table('products')->where('id', $id)->value('price');
            
            if (request()->has('promo_code')) {
                $price = $price * 0.9;
            }

            $total += $price * $qty;
        }

        if ($total > 1000) {
            DB::table('high_value_cart_logs')->insert([
                'session_id' => Session::getId(),
                'amount' => $total,
                'created_at' => now()
            ]);
        }

        return $withFormatting ? '$' . number_format($total, 2) : $total;
    }
}