<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class OfferPrice extends Model
{
    use HasFactory, SoftDeletes;
    protected $table = 'offer_prices';

    protected $fillable = [
        'code',
        'date',
        'customer_name',
        'delivery_term',
        'delivery_place',
        'percent_discount',
        'const_discount',
        'total_net_price',
        'total_net_price_name',
        'status',
        'validity',
        'bakrat',
        'note',
        'price_type_id',
        'currency_id',
        'branch_id',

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

        static::creating(function ($offerPrice) {
            $offerPrice->code =
            static::withTrashed()->max('id') + 1;
        });
    }



    public function priceType()
    {
        return $this->belongsTo(PriceType::class);
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'offer_price_products', 'offer_price_id', 'product_id')
            ->withPivot('price', 'quantity', 'percent_discount', 'net_price', 'note', 'products_group_id');
    }

    public function notificationLogs(): MorphMany
    {
        return $this->morphMany(NotificationsLog::class, 'notifiable');
    }

    public function convertedToSale()
    {
        return $this->morphOne(ConvertedToSale::class, 'convertible');
    }

    public function convertedFrom()
    {
        return $this->hasOne(ConvertedToOffer::class);
    }

    public function productsGroups()
    {
        return $this->belongsToMany(ProductsGroup::class, 'offer_price_products_groups')
        ->withTimestamps();
    }

    public function exchanges(): MorphMany
    {
        return $this->morphMany(InvoicesExchange::class, 'invoicesable');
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
