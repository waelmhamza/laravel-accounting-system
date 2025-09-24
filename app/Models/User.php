<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles, SoftDeletes;

    protected $table = 'users';

    protected $primaryKey = 'id';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'father_name',
        'mother_name',
        'birth_date',
        'birth_place',
        'address',
        'registered',
        'national_num',
        'card_num',
        'email',
        'password',
        'front_identity_image',
        'back_identity_image',
        'money_transfer',
        'mobile_number',
        'available',
        'can_chat',
        'can_email',
        'roles_name',
        'notification_types',
        'created_by',
        'branch_id',
        'update_history',
        'mailing_password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'updated_at',
        'deleted_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }
    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        return [];
    }

    public function personalExpensesBond()
    {
        return $this->hasMany(PersonalExpensesBond::class, 'person_id');
    }

    public function moneyTransfers()
    {
        return $this->hasMany(MoneyTransfer::class);
    }

    public function moneyTransferBonds()
    {
        return $this->hasMany(UserMoneyTransferBond::class);
    }

    public function notificationTypes()
    {
        return $this->belongsToMany(NotificationType::class, 'user_notification_types', 'user_id', 'notification_type_id');
    }

    public function notificationLogs()
    {
        return $this->hasMany(NotificationsLog::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeNotificationLogsAdmins($query, $notificationType)
    {
        return $query->whereHas('roles', function ($query) {
            $query->where('name', 'Admin');
        })
            ->whereDoesntHave('roles', function ($query) {
                $query->where('name', 'Inactive');
            })
            ->whereHas('notificationTypes', function ($query) use ($notificationType) {
                $query->where('type', $notificationType);
            });
    }


    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getUpdateHistoryAttribute($value)
    {
        return json_decode($value, true) ?? [];
    }

    public function setUpdateHistoryAttribute($value)
    {
        $this->attributes['update_history'] = json_encode($value);
    }

    // // Chats where this user is user_one
    // public function chatsAsUserOne()
    // {
    //     return $this->hasMany(Chat::class, 'user_one_id');
    // }

    // // Chats where this user is user_two
    // public function chatsAsUserTwo()
    // {
    //     return $this->hasMany(Chat::class, 'user_two_id');
    // }

    // Get all chats this user is part of
    public function chats()
    {
        return Chat::where('user_one_id', $this->id)
            ->orWhere('user_two_id', $this->id);
    }

    public function logs()
    {
        return $this->hasMany(UserLog::class);
    }
    // // جلب المستخدم مع سجلاته
    // $user = User::with('logs')->find($userId);

    // // الآن يمكنك الوصول إلى سجلات المستخدم
    // $logs = $user->logs;

    // // يمكنك أيضًا الاعتماد على تحميل المسجلات بشكل مفصل حسب الحاجة
    // foreach ($logs as $log) {
    //     // العمليات التي تريدها هنا
    // }
}
