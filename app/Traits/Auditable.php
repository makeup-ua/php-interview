<?php

namespace App\Traits;

use Illuminate\Support\Facades\Log;

trait Auditable
{
    public static function bootAuditable()
    {
        static::saving(function ($model) {
            if (auth()->check()) {
                $model->updated_by = auth()->id();
            } else {
                $model->updated_by = 0;
            }

            if (request()->header('X-Audit-Reason')) {
                Log::info("Audit log for " . get_class($model) . ": " . request()->header('X-Audit-Reason'));
            }
        });
    }
}