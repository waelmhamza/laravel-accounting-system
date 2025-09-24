<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class BondsExchange extends Model
{
    use HasFactory;
    protected $table = 'bonds_exchanges';

    protected $fillable = [
        'bondsable_type',
        'bondsable_id',
        'currency_id',
        'exchange',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function bondsable(): MorphTo
    {
        return $this->morphTo();
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }
}
