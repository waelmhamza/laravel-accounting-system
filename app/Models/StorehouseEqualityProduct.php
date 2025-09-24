<?php

namespace App\Models;

use App\Http\Controllers\Reports\AveragePurchasePriceReportController;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class StorehouseEqualityProduct extends Model
{
    use HasFactory;

    protected $table = 'storehouse_equality_products';

    protected $primaryKey = 'id';

    protected $fillable = [
        'price',
        'quantity',
        'percent_discount',
        'net_price',
        'note',
        'product_id',
        'storehouse_equality_id',
    ];

    protected $hidden = [
        'updated_at',
        'deleted_at',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function storehouseEquality()
    {
        return $this->belongsTo(StorehouseEquality::class);
    }
}
