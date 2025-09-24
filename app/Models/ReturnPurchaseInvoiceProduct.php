<?php

namespace App\Models;

use App\Http\Controllers\Reports\AveragePurchasePriceReportController;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ReturnPurchaseInvoiceProduct extends Model
{
    use HasFactory;

    protected $table = 'return_purchase_invoice_products';

    protected $primaryKey = 'id';

    protected $fillable = [
        'price',
        'quantity',
        'percent_discount',
        'net_price',
        'note',
        'product_id',
        'return_purchase_invoice_id',
    ];

    protected $hidden = [
        'updated_at',

    ];

    public function ReturnPurchaseInvoice()
    {
        return $this->belongsTo(ReturnPurchaseInvoice::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
