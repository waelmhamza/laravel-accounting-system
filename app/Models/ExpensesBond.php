<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpensesBond extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'expenses_bonds';
    protected $fillable = [
        'date',
        'amount',
        'amount_name',
        'note',
        'currency_id',
        'box_id',
        'statement_id',
        'category_id',
        'purchase_invoice_id',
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

        static::creating(function ($expensesBonds) {
            $expensesBonds->code = static::withTrashed()->max('id') + 1;
        });
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function purchaseInvoice()
    {
        return $this->belongsTo(PurchaseInvoice::class);
    }

    public function box()
    {
        return $this->belongsTo(Box::class);
    }

    public function statement()
    {
        return $this->belongsTo(Statement::class);
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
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
        return json_decode($value, true) ?? [];
    }

    public function setUpdateHistoryAttribute($value)
    {
        $this->attributes['update_history'] = json_encode($value);
    }
}
