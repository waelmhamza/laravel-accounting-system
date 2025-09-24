<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomsDataFile extends Model
{
    use HasFactory;

    protected $table = 'customs_data_files';

    protected $primaryKey = 'id';

    protected $fillable = [
        'file',
        'type',
        'customs_data_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];
}
