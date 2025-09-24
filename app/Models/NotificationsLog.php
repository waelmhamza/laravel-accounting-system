<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class NotificationsLog extends Model
{
    use HasFactory;
    protected $table = 'notifications_logs';

    protected $fillable = [
        'notifiable_type',
        'notifiable_id',
        'user_id',
        'read',
        'message',
    ];

    protected $hidden = [

        'updated_at',
    ];

    public function notifiable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
