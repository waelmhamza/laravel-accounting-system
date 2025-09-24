<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductsGroupFile extends Model
{
    use HasFactory;
    protected $table = 'products_group_files';

    protected $primaryKey = 'id';

    protected $fillable = [
        'file',
        'type',
        'products_group_id',

    ];
    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function productsGroup()
    {
        return $this->belongsTo(ProductsGroup::class);
    }
}
