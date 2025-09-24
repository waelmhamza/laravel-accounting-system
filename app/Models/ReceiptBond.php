<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ReceiptBond extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'receipt_bonds';

    protected $fillable = [
        'date',
        'delivery_place',
        'deliverer',
        'recipient',
        'amount',
        'amount_name',
        'note',
        'customer_id',
        'supplier_id',
        'tathbeet_id',
        'currency_id',
        'box_id',
        'branch_id',
        'created_by',
        'update_history',
        'pdf_path'
    ];

    protected $hidden = [
        'updated_at',
        'deleted_at',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($bondReceipt) {
            $bondReceipt->code =
            static::withTrashed()->max('id') + 1;
        });
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }
    public function customer()
    {
        return $this->belongsTo(Customer::class);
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
        return json_decode($value, true) ?? [];
    }

    public function setUpdateHistoryAttribute($value)
    {
        $this->attributes['update_history'] = json_encode($value);
    }
}
