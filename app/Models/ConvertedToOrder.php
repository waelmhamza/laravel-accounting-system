<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConvertedToOrder extends Model
{
    protected $table = 'converted_to_orders';

    protected $primaryKey = 'id';

    protected $fillable = [
        'convertible_type',
        'convertible_id',
        'order_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function convertible()
    {
        return $this->morphTo();
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
