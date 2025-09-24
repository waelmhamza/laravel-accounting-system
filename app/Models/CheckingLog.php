<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CheckingLog extends Model
{
    use HasFactory;
    protected $table = 'checking_logs';

    protected $fillable = [
        'checkable_type',
        'checkable_id',
        'checked_by',
    ];

    protected $hidden = [
        'updated_at',
    ];

    public function checkable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'checked_by')->select('id', 'first_name', 'last_name');
    }
}
