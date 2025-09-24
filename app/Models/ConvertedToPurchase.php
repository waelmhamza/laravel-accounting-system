<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConvertedToPurchase extends Model
{
    protected $table = 'converted_to_purchases';

    protected $primaryKey = 'id';

    protected $fillable = [
        'convertible_type',
        'convertible_id',
        'purchase_invoice_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function convertible()
    {
        return $this->morphTo();
    }

    public function purchaseInvoice()
    {
        return $this->belongsTo(PurchaseInvoice::class);
    }
}
