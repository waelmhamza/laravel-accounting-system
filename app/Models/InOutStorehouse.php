<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InOutStorehouse extends Model
{
    use HasFactory, SoftDeletes;
    protected $table = 'in_out_storehouses';

    protected $fillable = [
        'date',
        'supplier_id',
        'customer_id',
        'branch_id',
        'type',
        'note',
        'checked',
        'created_by',
        'update_history',
    ];

    protected $hidden = [
        'updated_at',
        'deleted_at',
    ];

    /**
     * Override the boot method to automatically set the code attribute when creating a new inOutStorehouses.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($inOutStorehouse) {
            $inOutStorehouse->code =
            static::withTrashed()->max('id') + 1;
        });
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'in_out_storehouse_products', 'in_out_storehouse_id', 'product_id')
            ->withPivot('quantity', 'note');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function notificationLogs(): MorphMany
    {
        return $this->morphMany(NotificationsLog::class, 'notifiable');
    }

    public function convertedToSale()
    {
        return $this->morphOne(ConvertedToSale::class, 'convertible');
    }

    public function convertedToPurchase()
    {
        return $this->morphOne(ConvertedToPurchase::class, 'convertible');
    }

    public function convertedFrom()
    {
        return $this->hasOne(ConvertedToInStorehouse::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checkingLog(): MorphMany
    {
        return $this->morphMany(CheckingLog::class, 'checkable')->with('user');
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
