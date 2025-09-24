<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

// الحدث الخاص برسائل المحادثات
class MessageEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $data;
    public $channel;
    public $event;

    /**
     * إنشاء حدث جديد.
     *
     * @param  string  $event  اسم الحدث
     * @param  string  $channel  اسم القناة
     * @param  mixed  $data  البيانات المراد بثها
     */
    public function __construct($event, $channel, $data)
    {
        $this->data = $data;
        $this->channel = $channel;
        $this->event = $event;
    }

    /**
     * تحديد القنوات التي سيتم بث الحدث عليها.
     *
     * @return array
     */
    public function broadcastOn(): array
    {
        return [
            new Channel($this->channel),
        ];
    }

    /**
     * تحديد البيانات التي سيتم بثها مع الحدث.
     *
     * @return array
     */
    public function broadcastWith()
    {
        return [
            'data' => $this->data,
        ];
    }

    /**
     * تحديد اسم الحدث عند بثه.
     *
     * @return string
     */
    public function broadcastAs()
    {
        return $this->event;
    }
}
