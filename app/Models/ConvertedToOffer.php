<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConvertedToOffer extends Model
{
    use HasFactory;
    protected $table = 'converted_to_offers';

    protected $primaryKey = 'id';

    protected $fillable = [
        'convertible_type',
        'convertible_id',
        'offer_price_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function convertible()
    {
        return $this->morphTo();
    }

    public function offerPrice()
    {
        return $this->belongsTo(OfferPrice::class, 'offer_price_id');
    }
}
