<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;


class ProjectStep extends Model
{
    use HasFactory;
    protected $table = 'project_steps';

    protected $primaryKey = 'id';

    protected $fillable = [
        'name',
        'description',
        'duration',
        'cost',
        'responsible_name',
        'is_completed',
        'completed_at',
        'project_id',
        'job_id',
    ];

    protected $hidden = [
        'updated_at',
        'job_id',
    ];

    protected $casts = [
        'completed_at' => 'datetime:Y-m-d\TH:i:s.uP',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function problems()
    {
        return $this->hasMany(ProjectProblem::class);
    }

    public function notificationLogs(): MorphMany
    {
        return $this->morphMany(NotificationsLog::class, 'notifiable');
    }
}
