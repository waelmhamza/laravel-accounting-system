<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StorehouseModificationPorducts extends Model
{
    use HasFactory;
    protected $table = 'storehouse_modification_porducts';

    protected $primaryKey = 'id';

    protected $fillable = [
        'storehouse_modif_id',
        'product_id',
        'quantity',
        'note',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];
}
