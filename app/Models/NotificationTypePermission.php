<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Permission;

class NotificationTypePermission extends Model
{
    protected $table = 'notification_type_permissions';

    protected $primaryKey = 'id';

    protected $fillable = [
        'notification_type_id',
        'permission_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function notificationType()
    {
        return $this->belongsTo(NotificationType::class);
    }

    public function permission()
    {
        return $this->belongsTo(Permission::class);
    }
}
