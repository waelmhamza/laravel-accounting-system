<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\MorphMany;


class UserMoneyTransferBond extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'user_money_transfer_bonds';

    protected $primaryKey = 'id';

    protected $fillable = [
        'date',
        'note',
        'amount',
        'amount_name',
        'pdf_path',
        'user_id',
        'sale_invoice_id',
        'box_id',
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

        static::creating(function ($userMoneyTransferBond) {
            $userMoneyTransferBond->code =
                static::withTrashed()->max('id') + 1;
        });
    }

    public function images()
    {
        return $this->hasMany(UserMoneyTransferBondImage::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function saleInvoice()
    {
        return $this->belongsTo(SaleInvoice::class);
    }

    public function box()
    {
        return $this->belongsTo(Box::class);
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
