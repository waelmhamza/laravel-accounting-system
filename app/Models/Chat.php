<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Chat extends Model
{
    use HasFactory;

    protected $table = 'chats';

    protected $fillable = ['user_one_id', 'user_two_id'];

    // A chat belongs to two users
    public function userOne()
    {
        return $this->belongsTo(User::class, 'user_one_id');
    }

    public function userTwo()
    {
        return $this->belongsTo(User::class, 'user_two_id');
    }

    // A chat has many messages
    public function messages()
    {
        return $this->hasMany(Message::class);
    }
    
    public function lastMessage()
    {
            return $this->hasOne(Message::class)->latest();
    }

}
