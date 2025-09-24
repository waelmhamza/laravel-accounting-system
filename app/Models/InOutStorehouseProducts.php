<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InOutStorehouseProducts extends Model
{
    use HasFactory; 
    protected $table= 'in_out_storehouse_products'; 
    protected $fillable=[
        'in_out_storehouse_id',
        'product_id',
        'quantity',
        'note',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

}
