<?php

namespace App\Models;

use App\Models\Concerns\HasImageUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Material extends Model
{
    use HasImageUrl;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'track_inventory' => 'boolean',
            'qty_on_hand' => 'decimal:4',
            'cost' => 'decimal:2',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
