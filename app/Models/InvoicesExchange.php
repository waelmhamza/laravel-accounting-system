<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class InvoicesExchange extends Model
{
    use HasFactory;
    protected $table = 'invoices_exchanges';

    protected $fillable = [
        'invoicesable_type',
        'invoiceable_id',
        'currency_id',
        'exchange',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function invoicesable(): MorphTo
    {
        return $this->morphTo();
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }


}
