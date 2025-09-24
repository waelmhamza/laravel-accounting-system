<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FirstTermInvoice extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'first_term_invoices';

    protected $primaryKey = 'id';

    protected $fillable = [
        'date',
        'note',
        'percent_discount',
        'const_discount',
        'total_net_price',
        'total_net_price_name',
        'pdf_path',
        'currency_id',
        'storehouse_id',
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

        static::creating(function ($firstTermInvoice) {
            $firstTermInvoice->code = static::withTrashed()->max('id') + 1;
        });
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function storehouse()
    {
        return $this->belongsTo(Storehouse::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'first_term_invoice_products', 'first_term_invoice_id', 'product_id')
        ->withPivot('price', 'quantity', 'percent_discount', 'net_price', 'note');
    }


    public function exchanges(): MorphMany
    {
        return $this->morphMany(InvoicesExchange::class, 'invoicesable');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // public function getUpdateHistoryAttribute($value)
    // {
    //     $updateHistory = json_decode($value, true) ?? [];
    //     foreach ($updateHistory as &$history) {
    //         $user = User::find($history['user_id']);
    //         $history['user_full_name'] = $user->first_name . ' ' . $user->last_name;
    //     }
    //     return $updateHistory;
    // }

    public function setUpdateHistoryAttribute($value)
    {
        $this->attributes['update_history'] = json_encode($value);
    }
}
