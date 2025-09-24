<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Http\Request;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request as RequestWhatsapp;

class DeleteMessageWhatsApp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;


    protected $MessageId;

    public function __construct($MessageId)
    {
        $this->MessageId = $MessageId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $params = array(
            'token' => env('ULTRAMSG_TOKEN'), // استخدام التوكن (يمكن تغييره إلى env('ULTRAMSG_TOKEN') إذا كان مخزنًا في ملف البيئة)
            'msgId' =>  $this->MessageId, // إعداد معرف الرسالة للحذف
        );

        // إنشاء عميل HTTP جديد لإرسال الطلب
        $client = new Client();
        $headers = [
            'Content-Type' => 'application/x-www-form-urlencoded'
        ];
        $options = ['form_params' => $params];

        // إعداد طلب POST باستخدام Guzzle HTTP client
        $request = new RequestWhatsapp('POST', 'https://api.ultramsg.com/instance88819/messages/delete', $headers);

        // إرسال الطلب بشكل غير متزامن وانتظار الاستجابة
        $res = $client->sendAsync($request, $options)->wait();
    }
}
