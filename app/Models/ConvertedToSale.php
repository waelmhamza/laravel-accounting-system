<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConvertedToSale extends Model
{
    protected $table = 'converted_to_sales';

    protected $primaryKey = 'id';

    protected $fillable = [
        'convertible_type',
        'convertible_id',
        'sale_invoice_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function convertible()
    {
        return $this->morphTo();
    }

    public function saleInvoice()
    {
        return $this->belongsTo(SaleInvoice::class);
    }
}
