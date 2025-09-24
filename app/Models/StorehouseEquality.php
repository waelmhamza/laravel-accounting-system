<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

use Illuminate\Database\Eloquent\SoftDeletes;

class StorehouseEquality extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'storehouse_equalities';

    protected $primaryKey = 'id';

    protected $fillable = [
        'date',
        'note',
        'percent_discount',
        'const_discount',
        'total_net_price',
        'total_net_price_name',
        'currency_id',
        'price_type_id',
        'storehouse_id',
        'branch_id',
        'created_by',
        'update_history',

        'converted_form_stocktaking',
        'converted_by',
    ];

    protected $hidden = [
        'updated_at',
        'deleted_at',
    ];
    
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($storehouseEquality) {
            $storehouseEquality->code =
            static::withTrashed()->max('id') + 1;
        });
    }

    public function exchanges(): MorphMany
    {
        return $this->morphMany(InvoicesExchange::class, 'invoicesable');
    }

    public function priceType()
    {
        return $this->belongsTo(PriceType::class);
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function storehouse()
    {
        return $this->belongsTo(Storehouse::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'storehouse_equality_products', 'storehouse_equality_id', 'product_id')
            ->withPivot('price', 'quantity', 'percent_discount', 'net_price', 'note');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function convertedBy()
    {
        return $this->belongsTo(User::class, 'converted_by');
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
