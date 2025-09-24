<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    use HasFactory;

    protected $table = 'currencies';

    protected $primaryKey = 'id';

    protected $fillable = [
        'name',
        'type',
        'is_default',
    ];

    protected $hidden = [
        'updated_at',
    ];

    public function defaultBox()
    {
        return $this->hasOne(Box::class)->where('default_for_currency', true);
    }

    public function categories()
    {
        return $this->hasMany(Category::class);
    }

    public function boxes()
    {
        return $this->hasMany(Box::class);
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

    public function payBonds()
    {
        return $this->hasMany(PayBond::class);
    }

    public function personalExpensesBonds()
    {
        return $this->hasMany(PersonalExpensesBond::class);
    }

}
