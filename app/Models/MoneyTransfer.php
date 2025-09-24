<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MoneyTransfer extends Model
{
    use HasFactory;

    protected $table = 'money_transfers';

    protected $primaryKey = 'id';

    protected $fillable = [
        'amount',
        'sale_invoice_id',
        'user_id'
    ];

    protected $hidden = [
        'created_at',
        'updated_at'
    ];

    public function saleInvoice()
    {
        return $this->belongsTo(SaleInvoice::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
