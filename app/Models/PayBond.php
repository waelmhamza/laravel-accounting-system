<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PayBond extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'pay_bonds';

    protected $primaryKey = 'id';

    protected $fillable = [
        'date',
        'delivery_place',
        'deliverer',
        'recipient',
        'note',
        'pdf_path',
        'amount',
        'amount_name',
        'customer_id',
        'supplier_id',
        'currency_id',
        'box_id',
        'tathbeet_id',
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

        static::creating(function ($payBond) {
            $payBond->code =
            static::withTrashed()->max('id') + 1;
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

    public function box()
    {
        return $this->belongsTo(Box::class);
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function tathbeet()
    {
        return $this->belongsTo(Tathbeet::class);
    }

    public function exchanges(): MorphMany
    {
        return $this->morphMany(BondsExchange::class, 'bondsable');
    }

    public function notificationLogs(): MorphMany
    {
        return $this->morphMany(NotificationsLog::class, 'notifiable');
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
