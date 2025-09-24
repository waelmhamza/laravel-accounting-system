<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Permission;

class NotificationType extends Model
{
    use HasFactory;

    protected $table = 'notification_types';

    protected $primaryKey = 'id';

    protected $fillable = [
        'type',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];


    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'notification_type_permissions', 'notification_type_id', 'permission_id');
    }

}
