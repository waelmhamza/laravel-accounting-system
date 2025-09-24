<?php

namespace App\Jobs;

use App\Events\Event;
use App\Models\NotificationsLog;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class UsersNotifications implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // الباراميترات التي يجب تمريرها عند الاستدعاء مثل:
    // نوع الاشعار, رسالة الإشعار, النموذج(طلب, فاتورة...), نوع النموذج كتابة, نوع الحدث, قناة الحدث و الرسالة التي سيتلقاها المستخدم
    public $notificationType, $model, $modelType, $eventType, $eventChannel, $userMessage;

    /**
     * تمريرها للتابع الباني كي يتم التعرف عليها في هذا الكلاس
     *
     * @param string $notificationType
     * @param mixed $model
     * @param string $modelType
     * @param string $eventType
     * @param string $eventChannel
     * @param string $userMessage
     * @return void
     */
    public function __construct($notificationType, $model, $modelType, $eventType, $eventChannel, $userMessage)
    {
        //
        $this->notificationType = $notificationType;
        $this->model = $model;
        $this->modelType = $modelType;
        $this->eventType = $eventType;
        $this->eventChannel = $eventChannel;
        $this->userMessage = $userMessage;
    }

    /**
     * تنفيذ المهمة
     *
     * @return void
     */
    public function handle(): void
    {
        // إذا تم إيجاد معرف مستخدم عشوائي 
        if ($randomUserId = $this->getRandomUserId()) {

            switch ($this->modelType) {
                case "order":
                    $notifiableType = 'Order';
                    $message = 'تم تدقيق طلب توريد مواد%';
                    break;
                case "in-storehouse":
                    $notifiableType = 'InOutStorehouse';
                    $message = 'تم تدقيق إدخال مستودع%';
                    break;
                case "out-storehouse":
                    $notifiableType = 'InOutStorehouse';
                    $message = 'تم تدقيق إخراج مستودع%';
                    break;
                case "internal-order":
                    $notifiableType = 'InternalOrder';
                    $message = 'تم تجهيز طلب تجهيز داخلي%';
                    break;
                case "project-order":
                    $notifiableType = 'ProjectOrder';
                    $message = 'تم تحويل طلب توريد مواد مشروع%';
                    break;
            }
            $log = NotificationsLog::where('notifiable_type', $notifiableType)
                ->where('notifiable_id', $this->model->id)
                ->where('message', 'like', $message)
                ->first();
            if (!$log) {
                // بث الحدث 
                event(new Event($this->eventType, $this->eventChannel, ['id' => $this->model->id, 'type' => $this->modelType, 'message' => $this->userMessage, 'user_id' => $randomUserId]));
                // تحديث حالة المستخدم الذي تلقى الإشعار إلى غير متاح أو مشغول
                User::where('id', $randomUserId)->update(['available' => false]);
                // إنشاء سجل لهذا المستخدم بإشعاره
                $this->model->notificationLogs()->create([
                    'message' => $this->userMessage,
                    'user_id' => $randomUserId,
                ]);
            }
            // و إلا
        } else {
            // إبقاء المهمة في جدول المهام التي تنتظر التنفيذ و إعادة المحاولة كل 60 ثانية 
            $this->release(60);
            return;
        }
    }

    /**
     * الحصول على معرف مستخدم عشوائي
     * يجب أن يحقق شروط:
     * لديه نوع إشعار نفس نوع الإشعار الذي تم تمريره للكلاس, لا يملك صلاحية مسؤول أو مجمد, متاح
     * @return mixed
     */
    private function getRandomUserId()
    {
        return User::whereHas('notificationTypes', function ($query) {
            $query->where('type', $this->notificationType);
        })
            ->whereDoesntHave('roles', function ($query) {
                $query->whereIn('name', ['Inactive', 'Admin']);
            })
            ->where('available', true)
            ->inRandomOrder()
            ->value('id');
    }
}
