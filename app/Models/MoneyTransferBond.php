<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MoneyTransferBond extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'money_transfer_bonds';

    protected $primaryKey = 'id';

    protected $fillable = [
        'date',
        'recipient',

        'box_id_external',
        'external_amount',
        'amount_name_external',
        'currency_id_external',

        'box_id_incoming',
        'incoming_amount',
        'amount_name_incoming',
        'currency_id_incoming',

        'branch_id',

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

        static::creating(function ($moneyTransferBond) {
            $moneyTransferBond->code =
            static::withTrashed()->max('id') + 1;
        });
    }

    public function externalBox()
    {
        return $this->belongsTo(Box::class, 'box_id_external');
    }

    public function incomingBox()
    {
        return $this->belongsTo(Box::class, 'box_id_incoming');
    }

    public function externalCurrency()
    {
        return $this->belongsTo(Currency::class, 'currency_id_external');
    }

    public function incomingCurrency()
    {
        return $this->belongsTo(Currency::class, 'currency_id_incoming');
    }

    public function exchanges(): MorphMany
    {
        return $this->morphMany(BondsExchange::class, 'bondsable');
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
