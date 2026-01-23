<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Product extends Model
{
    protected $fillable = ['name', 'price', 'stock', 'category_id'];

    public function getDiscountedPriceAttribute()
    {
        $user = Auth::user();
        if (!$user) {
            return $this->price;
        }

        $hasMembership = \App\Models\Membership::where('user_id', $user->id)
            ->where('active', 1)
            ->exists();

        if ($hasMembership) {
            return $this->price * 0.85;
        }

        return $this->price;
    }

    public function getStatusLabelAttribute()
    {
        if ($this->stock > 10) {
            return '<span class="badge badge-success">In Stock</span>';
        } elseif ($this->stock > 0) {
            return '<span class="badge badge-warning">Low Stock</span>';
        }
        return '<span class="badge badge-danger">Out of Stock</span>';
    }

    public function recordView()
    {
        \DB::table('product_stats')->updateOrInsert(
            ['product_id' => $this->id, 'date' => date('Y-m-d')],
            ['views' => \DB::raw('views + 1')]
        );
    }
}