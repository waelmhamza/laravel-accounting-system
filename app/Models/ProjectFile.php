<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProjectFile extends Model
{
    use HasFactory;
    protected $table = 'project_files';

    protected $primaryKey = 'id';

    protected $fillable = [
        'file',
        'type',
        'kind',
        'note',
        'project_id',

    ];
    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }
}
