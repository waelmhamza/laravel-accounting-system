<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReturnPurchaseInvoiceFile extends Model
{
    use HasFactory;

    protected $table = 'return_purchase_invoice_files';

    protected $primaryKey = 'id';

    protected $fillable = [
        'file',
        'type',
        'return_purchase_invoice_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function returnPurchaseInvoice()
    {
        return $this->belongsTo(ReturnPurchaseInvoice::class);
    }
}
