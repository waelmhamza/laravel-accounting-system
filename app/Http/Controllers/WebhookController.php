<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function handleWebhook(Request $request)
    {
        // الحصول على محتوى الطلب
        $data = $request->getContent();

        // تمرير البيانات إلى `webhook.php` بشكل مباشر
        $_POST['data'] = $data;

        // تضمين الملف الخارجي
        include_once(public_path('forWhatsApp/webhook.php'));

        // إعادة استجابة JSON
        return response()->json(['message' => 'Webhook handled successfully']);
    }
}
