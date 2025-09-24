<?php

namespace App\Models;

use App\Http\Controllers\Reports\AveragePurchasePriceReportController;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class FirstTermInvoiceProduct extends Model
{
    use HasFactory;

    protected $table = 'first_term_invoice_products';

    protected $primaryKey = 'id';

    protected $fillable = [
        'price',
        'quantity',
        'percent_discount',
        'net_price',
        'note',
        'product_id',
        'first_term_invoice_id',
    ];

    protected $hidden = [
        'updated_at',
  
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function firstTermInvoice()
    {
        return $this->belongsTo(FirstTermInvoice::class);
    }
}
