<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class pdfForm extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'type',
        'name',
        'value',
        'status',
        'index',
        'suffix'
    ];

    protected $hidden = [
        'updated_at',
        'deleted_at',
    ];
}
