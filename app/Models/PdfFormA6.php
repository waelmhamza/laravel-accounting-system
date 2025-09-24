<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PdfFormA6 extends Model
{
    use HasFactory;
    protected $table= 'pdf_form_a6';
    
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
