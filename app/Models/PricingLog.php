<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PricingLog extends Model
{
    use HasFactory;
    protected $table = 'pricing_logs';

    protected $fillable = [
        'project_order_id',
        'priced_by',
    ];

    protected $hidden = [
        'updated_at',
    ];

    public function projectOrder()
    {
        return $this->belongsTo(ProjectOrder::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'priced_by')->select('id', 'first_name', 'last_name');
    }
}
