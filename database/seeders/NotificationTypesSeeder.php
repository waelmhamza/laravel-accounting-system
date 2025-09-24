<?php

namespace Database\Seeders;

use App\Models\NotificationType;
use App\Models\PriceType;
use App\Models\UserNotificationType;
use Illuminate\Database\Seeder;

class NotificationTypesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $types = [
            'طلبات توريد مواد',
            'إدخال و إخراج المستودع',
            'طلبات التجهيز الداخلي',
            'فواتير الشراء',
            'فواتير مرتجع الشراء',
            'فواتير المبيع',
            'فواتير مرتجع المبيع',
            'سندات القبض',
            'سندات الدفع',
            'عروض الأسعار',
            'تتبع الطلبات',
        ];

        foreach ($types as $type) {
            $notificationType = NotificationType::create([
                'type' => $type
            ]);

            UserNotificationType::create([
                'user_id' => 1, // admin
                'notification_type_id' => $notificationType->id
            ]);
        }
    }
}
