<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ArtPresentationFile extends Model
{
    use HasFactory;

    protected $table = 'art_presentation_files';

    protected $primaryKey = 'id';

    protected $fillable = [
        'file',
        'type',
        'art_presentation_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];

}
