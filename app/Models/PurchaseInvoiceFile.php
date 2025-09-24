<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseInvoiceFile extends Model
{
    use HasFactory;
    protected $table = 'purchase_invoice_files';

    protected $primaryKey = 'id';

    protected $fillable = [
        'file',
        'type',
        'purchase_invoice_id',

    ];
    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function purchaseInvoice()
    {
        return $this->belongsTo(PurchaseInvoice::class);
    }
}
