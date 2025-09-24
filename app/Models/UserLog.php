<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserLog extends Model
{
    use HasFactory;

    protected $table = 'user_logs';

    protected $primaryKey = 'id';

    protected $fillable = [
        'user_id',
        'model_id',
        'model_type',
        'operation',
        'date',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];
}
