<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'orders';

    protected $primaryKey = 'id';

    protected $fillable = [
        'code',
        'date',
        'customer_id',
        'supplier_id',
        'delivery_place',
        'shipping_office',
        'note',
        'pdf_path',
        'checked',
        'check_whatsapp',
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

        static::creating(function ($order) {
            $order->code = static::withTrashed()->max('id') + 1;
        });
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'order_products', 'order_id', 'product_id')
            ->withPivot('quantity', 'note');
    }

    public function notificationLogs(): MorphMany
    {
        return $this->morphMany(NotificationsLog::class, 'notifiable');
    }


    public function convertedToPurchase()
    {
        return $this->morphOne(ConvertedToPurchase::class, 'convertible');
    }

    public function convertedToInStorehouse()
    {
        return $this->morphOne(ConvertedToInStorehouse::class, 'convertible');
    }

    public function convertedFrom()
    {
        return $this->hasOne(ConvertedToOrder::class);
    }

    public function delivery()
    {
        return $this->hasMany(OrderDelivery::class);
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
