<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductsGroupProduct extends Model
{
    use HasFactory;
    protected $table = 'products_group_products';

    protected $primaryKey = 'id';

    protected $fillable = [
        'quantity',
        'note',
        'product_id',
        'products_group_id',
    ];

    protected $hidden = [
        'updated_at',

    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function productsGroup()
    {
        return $this->belongsTo(ProductsGroup::class);
    }
}
