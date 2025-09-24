<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserNotificationType extends Model
{
    protected $table = 'user_notification_types';

    protected $primaryKey = 'id';

    protected $fillable = [
        'user_id',
        'notification_type_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function notificationType()
    {
        return $this->belongsTo(NotificationType::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

}
