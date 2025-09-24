<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReturnSaleInvoiceFile extends Model
{
    use HasFactory;

    protected $table = 'return_sale_invoice_files';

    protected $primaryKey = 'id';

    protected $fillable = [
        'file',
        'type',
        'return_sale_invoice_id',

    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];
}
