<?php

namespace App\Models;

use App\Models\Concerns\HasImageUrl;
use Illuminate\Database\Eloquent\Model;

/** Customer (pelanggan) modul Sales. */
class Customer extends Model
{
    use HasImageUrl;

    protected $guarded = ['id'];
}
