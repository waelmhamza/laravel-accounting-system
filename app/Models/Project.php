<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Project extends Model
{
    use HasFactory;

    protected $appends = ['can_approve'];

    protected $table = 'projects';

    protected $primaryKey = 'id';

    protected $fillable = [
        'name',
        'start_date',
        'end_date',
        'description',
        'note',
        'cost',
        'cost_name',
        'execution_duration',
        'workshop_type',
        'workshop_responsible_name',
        'workshop_phone',
        'is_approved',
        'supervisor_type',
        'supervisor_id',
        'currency_id',
        'created_by',
        'update_history',
    ];

    protected $hidden = [
        'updated_at',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($project) {
            $project->code = static::max('id') + 1;
        });
    }

    public function supervisor()
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }


    public function orders()
    {
        return $this->hasMany(ProjectOrder::class);
    }


    public function steps()
    {
        return $this->hasMany(ProjectStep::class);
    }

    public function problems()
    {
        return $this->hasMany(ProjectProblem::class);
    }

    public function evaluations()
    {
        return $this->hasMany(ProjectEvaluation::class);
    }

    public function averageRating()
    {
        return $this->evaluations()->avg('rating');
    }

    public function customer()
    {
        return $this->hasOne(Customer::class, 'project_id');
    }

    public function purchaseInvoices()
    {
        return $this->hasMany(PurchaseInvoice::class);
    }



    public function files()
    {
        return $this->hasMany(ProjectFile::class);
    }

    public function exchanges(): MorphMany
    {
        return $this->morphMany(InvoicesExchange::class, 'invoicesable');
    }

    public function getCanApproveAttribute()
    {
        if ($this->orders->isEmpty()) {
            return false;
        }

        $unconvertedOrders = $this->orders->filter(function ($order) {
            return $order->convertedToOffer === null;
        });

        return $unconvertedOrders->isEmpty();
    }


    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getUpdateHistoryAttribute($value)
    {
        $updateHistory = json_decode($value, true) ?? [];
        foreach ($updateHistory as &$history) {
            $user = User::find($history['user_id']);
            $history['user_full_name'] = $user->first_name . ' ' . $user->last_name;
        }
        return $updateHistory;
    }

    public function setUpdateHistoryAttribute($value)
    {
        $this->attributes['update_history'] = json_encode($value);
    }

}
