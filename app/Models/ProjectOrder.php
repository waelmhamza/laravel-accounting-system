<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectOrder extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'project_orders';

    protected $primaryKey = 'id';

    protected $fillable = [
        'date',
        'note',
        'project_id',
        'pdf_path',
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

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'project_order_products', 'project_order_id', 'product_id')
        ->withPivot('quantity', 'note');
    }

    public function exchanges(): MorphMany
    {
        return $this->morphMany(InvoicesExchange::class, 'invoicesable');
    }

    public function convertedToOffer()
    {
        return $this->morphOne(ConvertedToOffer::class, 'convertible');
    }

    public function pricingLog()
    {
        return $this->hasOne(PricingLog::class)->with('user');
    }

    public function notificationLogs(): MorphMany
    {
        return $this->morphMany(NotificationsLog::class, 'notifiable');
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
