<?php

namespace App\Models;

use App\Models\Concerns\HasImageUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vendor extends Model
{
    use HasImageUrl;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_pkp' => 'boolean'];
    }

    /** Perusahaan induk (untuk kontak orang). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'parent_id');
    }

    /** Kontak orang dari vendor perusahaan. */
    public function contacts(): HasMany
    {
        return $this->hasMany(Vendor::class, 'parent_id');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(Material::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }
}
