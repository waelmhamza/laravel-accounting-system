<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PartnersExpensesBond extends Model
{
    use HasFactory,SoftDeletes;

    protected $table= 'partners_expenses_bonds';

    protected $fillable=[
        'date',
        'amount',
        'amount_name',
        'currency_id',
        'branch_id',
        'box_id',
        'partner_id',
        'category_id',
        'created_by',
        'update_history',
    ];
    
    protected $hidden = [
        // 'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($firstTermBond) {
            $firstTermBond->code =
            static::withTrashed()->max('id') + 1;
        });
    }

    public function box()
    {
        return $this->belongsTo(Box::class);
    }
    
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function partner()
    {
        return $this->belongsTo(Partner::class);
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
