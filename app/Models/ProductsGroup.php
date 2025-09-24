<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductsGroup extends Model
{
    use HasFactory;

    protected $table = 'products_groups';

    protected $primaryKey = 'id';

    protected $fillable = [
        'name',
        'created_by',
    ];

    protected $hidden = [
        'updated_at',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($purchaseInvoice) {
            $purchaseInvoice->code = static::max('id') + 1;
        });
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'products_group_products', 'products_group_id', 'product_id')
        ->withPivot( 'quantity', 'note');
    }

    public function files()
    {
        return $this->hasMany(ProductsGroupFile::class);
    }

    public function offerPrices()
    {
        return $this->belongsToMany(OfferPrice::class, 'offer_price_products_groups')
        ->withTimestamps();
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
