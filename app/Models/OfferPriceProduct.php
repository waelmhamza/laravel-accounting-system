<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OfferPriceProduct extends Model
{
    use HasFactory, SoftDeletes;
    protected $table = 'offer_price_products';
    protected $fillable = [
        'price',
        'quantity',
        'percent_discount',
        'net_price',
        'note',
        'product_id',
        'offer_price_id',
        'products_group_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];
}
