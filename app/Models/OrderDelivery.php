<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderDelivery extends Model
{
    use HasFactory;

    protected $table = 'order_deliveries';

    protected $fillable = [
        'type',
        'order_id',
        'delivered_by'
    ];

    protected $hidden = [
        'updated_at'
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function deliveredBy()
    {
        return $this->belongsTo(User::class, 'delivered_by')->select('id', 'first_name', 'last_name');
    }

}
