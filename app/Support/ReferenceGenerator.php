<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class ReferenceGenerator
{
    /**
     * Nomor urut berikutnya, mis. next('manufacturing_orders', 'MO/') => MO/00001.
     * Panggil di dalam DB::transaction supaya aman dari nomor kembar.
     */
    public static function next(string $table, string $prefix, int $pad = 5): string
    {
        $last = DB::table($table)
            ->where('reference', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('reference');

        $number = $last ? (int) preg_replace('/\D/', '', substr($last, strlen($prefix))) : 0;

        return $prefix.str_pad((string) ($number + 1), $pad, '0', STR_PAD_LEFT);
    }
}
