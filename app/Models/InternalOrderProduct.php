<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InternalOrderProduct extends Model
{
    use HasFactory;
    protected $table = 'internal_order_products';

    protected $primaryKey = 'id';

    protected $fillable = [
        'internal_order_id',
        'product_id',
        'quantity',
        'note',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];
}
