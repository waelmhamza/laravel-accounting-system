<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    use HasFactory;

    protected $fillable = ['chat_id', 'sender_id', 'receiver_id', 'text', 'file_path', 'is_read', 'is_delivered', 'record_duration'];

    // A message belongs to a chat
    public function chat()
    {
        return $this->belongsTo(Chat::class);
    }

    // A message is sent by a user
    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }
}
