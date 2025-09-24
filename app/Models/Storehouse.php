<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Storehouse extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'is_default',
        'created_by',
        'update_history',
        'branch_id'
    ];

    protected $hidden = [
        'updated_at',
        'deleted_at',
    ];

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

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }


    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getUpdateHistoryAttribute($value)
    {
        return json_decode($value, true) ?? [];
    }

    public function setUpdateHistoryAttribute($value)
    {
        $this->attributes['update_history'] = json_encode($value);
    }
}
