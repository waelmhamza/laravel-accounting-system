<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Box extends Model
{
    use HasFactory;

    protected $table = 'boxes';

    protected $primaryKey = 'id';

    protected $fillable = [
        'name',
        'currency_id',
        'bank_id',
        'default_for_currency',
        'created_by',
        'money_transfers_company_id',
        'branch_id',
        
        'update_history',
    ];

    protected $hidden = [
        'updated_at',
        'deleted_at',
    ];

    public function moneyTransfersCompany()
    {
        return $this->belongsTo(MoneyTransfersCompany::class, 'money_transfers_company_id');
    }

    public function bank()
    {
        return $this->belongsTo(Bank::class);
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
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

    public function payBonds()
    {
        return $this->hasMany(PayBond::class);
    }

    public function personalExpensesBonds()
    {
        return $this->hasMany(PersonalExpensesBond::class);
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
        $updateHistory = json_decode($value, true) ?? [];
        foreach ($updateHistory as &$history) {
            $user = User::find($history['user_id']);
            $history['user_full_name'] = $user->first_name . ' ' . $user->last_name;
        }
        return $updateHistory;
    }

    public function setUpdateHistoryAttribute($value)
    {
        $this->attributes['update_history'] = json_encode($value);
    }
}
