<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StocktakingReminder extends Model
{
    use HasFactory;
    protected $table = "stocktaking_reminders";

    protected $fillable = [
        'period',
        'next_reminder_at',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];
}
