<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'logo_one','logo_two', 'logo_three', 'logo_four', 'email', 'phone', 'mobile', 'whatsapp', 'address', 'qr_fake_path'];
}