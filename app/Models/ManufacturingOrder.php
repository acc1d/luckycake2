<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManufacturingOrder extends Model
{
    public const STATES = ['Draft', 'Confirmed', 'In Progress', 'Done'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity_to_produce' => 'decimal:4',
            'planned_date' => 'date:Y-m-d',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class);
    }
}
