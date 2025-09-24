<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class StorehouseModification extends Model
{
    use HasFactory,SoftDeletes;
    protected $fillable = [
        'date',
        'storehouse_id',
        'category_id',
        'branch_id',
        'created_by',
        'update_history',
    ];

    protected $hidden = [
        'updated_at',
        'deleted_at',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($storehouseEquality) {
            $storehouseEquality->code =
                static::withTrashed()->max('id') + 1;
        });
    }

    public function storehouse()
    {
        return $this->belongsTo(Storehouse::class);
    }
    
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'storehouse_modification_porducts', 'storehouse_modif_id', 'product_id')
        ->withPivot('quantity','note');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function convertedToOrder()
    {
        return $this->morphOne(ConvertedToOrder::class, 'convertible');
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
