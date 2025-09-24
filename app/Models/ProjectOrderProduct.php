<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProjectOrderProduct extends Model
{
    use HasFactory;
    protected $table = 'project_order_products';

    protected $primaryKey = 'id';

    protected $fillable = [
        'quantity',
        'note',
        'product_id',
        'project_order_id',
    ];

    protected $hidden = [
        'updated_at',

    ];
}
