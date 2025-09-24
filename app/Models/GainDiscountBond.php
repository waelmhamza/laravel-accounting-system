<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class GainDiscountBond extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'gain_discount_bonds';

    protected $fillable = [
        'date',
        'amount',
        'amount_name',
        'note',
        'currency_id',
        'supplier_id',
        'branch_id',
        'created_by',
        'update_history',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($gainDiscountBond) {
            $gainDiscountBond->code =
            static::withTrashed()->max('id') + 1;
        });
    }
    public function supplier()
    {
        return $this->belongsTo(Supplier::class); 
    }

    public function currency()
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
        return json_decode($value, true) ?? [];
    }

    public function setUpdateHistoryAttribute($value)
    {
        $this->attributes['update_history'] = json_encode($value);
    }
}
