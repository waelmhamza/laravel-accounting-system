<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class OpeningBalanceBond extends Model

{
    use HasFactory;

    protected $table = 'opening_balance_bonds';

    protected $primaryKey = 'id';

    protected $fillable = [
        'customer_id',
        'supplier_id',
        'currency_id',
        'branch_id',
        'debtor',
        'lender',
        'created_by',
        'update_history',
    ];

    protected $hidden = [
        'updated_at',
        'deleted_at',
    ];


    protected static function boot()
    {
        parent::boot();

        static::creating(function ($boxBalanceBond) {
            $boxBalanceBond->code = static::max('id') + 1;
        });
    }

    public function Customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function Supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function Box()
    {
        return $this->belongsTo(Box::class);
    }

    public function Currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function exchanges(): MorphMany
    {
        return $this->morphMany(BondsExchange::class, 'bondsable');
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
