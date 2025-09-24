<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PreparingLog extends Model
{
    use HasFactory;
    protected $table = 'preparing_logs';

    protected $fillable = [
        'internal_order_id',
        'prepared_by',
    ];

    protected $hidden = [
        'updated_at',
    ];

    public function internalOrder()
    {
        return $this->belongsTo(InternalOrder::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'prepared_by')->select('id', 'first_name', 'last_name');
    }
}
