<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConvertedToInStorehouse extends Model
{
    use HasFactory;
    protected $table = 'converted_to_in_storehouses';

    protected $primaryKey = 'id';

    protected $fillable = [
        'convertible_type',
        'convertible_id',
        'in_out_storehouse_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function convertible()
    {
        return $this->morphTo();
    }

    public function inStorehouse()
    {
        return $this->belongsTo(InOutStorehouse::class, 'in_out_storehouse_id');
    }
}
