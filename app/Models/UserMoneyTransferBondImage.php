<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserMoneyTransferBondImage extends Model
{
    use HasFactory;

    protected $table = 'user_money_transfer_bond_images';

    protected $primaryKey = 'id';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     * @var array<int, string>
     * @var array<int, string>
     * @var array<int, string>
     */
    protected $fillable = [
        'image',
        'user_money_transfer_bond_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function userMoneyTransferBond()
    {
        return $this->belongsTo(UserMoneyTransferBond::class);
    }
}
