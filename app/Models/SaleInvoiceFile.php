<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaleInvoiceFile extends Model
{
    use HasFactory;

    protected $table = 'sale_invoice_files';

    protected $primaryKey = 'id';

    protected $fillable = [
        'file',
        'type',
        'sale_invoice_id',

    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];
}
