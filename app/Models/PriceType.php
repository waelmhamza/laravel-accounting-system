<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PriceType extends Model
{
    use HasFactory;

    protected $table = 'price_types';

    protected $primaryKey = 'id';

    protected $fillable = [
        'name',
        'created_by',
        'update_history',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];
    protected static function boot()
    {
        parent::boot();

        static::created(function ($PriceType) {
            $products = Product::get();
            if ($products) {
                foreach ($products as $product) {
                    Price::create([
                        'product_id' => $product->id,
                        'price_type_id' => $PriceType->id,
                        'value' => 0,
                        'created_by' => auth()->user()->id,
                    ]);
                }
            }
        });
    }
    public function customers()
    {
        return $this->hasMany(Customer::class);
    }

    public function purchaseInvoices()
    {
        return $this->hasMany(PurchaseInvoice::class);
    }

    public function returnPurchaseInvoices()
    {
        return $this->hasMany(ReturnPurchaseInvoice::class);
    }

    public function saleInvoices()
    {
        return $this->hasMany(SaleInvoice::class);
    }

    public function returnSaleInvoices()
    {
        return $this->hasMany(ReturnSaleInvoice::class);
    }

    public function storehouseEqualities()
    {
        return $this->hasMany(StorehouseEquality::class);
    }

    public function price()
    {
        return $this->hasOne(Price::class);
    }
}
