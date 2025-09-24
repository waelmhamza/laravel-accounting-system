<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\CheckingLog;
use App\Models\InOutStorehouse;
use App\Models\NotificationsLog;
use App\Models\Order;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\NotificationsTrait;
use Illuminate\Support\Facades\DB;

class CheckingController extends Controller
{
    use ApiResponseTrait, NotificationsTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Checking Get Unchecked Data', ['only' => ['getUncheckedData']]);
        $this->middleware('permission:Checking Get Checked Data', ['only' => ['getCheckedData']]);
        $this->middleware('permission:Checking Check Order', ['only' => ['checkOrder']]);
        $this->middleware('permission:Checking Check InOutStorehouse', ['only' => ['checkInOutStorehouse']]);
    }


    /**
     * الحصول على البيانات غير المؤكدة من الطلبات وإدخال وإخراج المستودع
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUncheckedData()
    {
        // جمع الطلبات غير المؤكدة
        $orders = Order::where('checked', false)
            ->select('id', 'code', 'date')
            ->selectRaw("'طلب توريد مواد' as type");

        // جمع إدخال المستودع غير المؤكد
        $inStorehouses = InOutStorehouse::where('checked', false)
            ->where('type', 1)
            ->select('id', 'code', 'date')
            ->selectRaw("'إدخال مستودع' as type");

        // جمع إخراج المستودع غير المؤكد
        $outStorehouses = InOutStorehouse::where('checked', false)
            ->where('type', 2)
            ->select('id', 'code', 'date')
            ->selectRaw("'إخراج مستودع' as type");

        // دمج البيانات الثلاثة باستخدام الاتحاد (union)
        $mixedData = $orders->union($inStorehouses)->union($outStorehouses);

        // ترتيب البيانات حسب التاريخ وتصفيحها
        $mixedData = $mixedData->orderBy('date', 'asc')->paginate(50);

        // إرجاع الرد باستخدام دالة apiResponse
        return $this->apiResponse($mixedData, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * الحصول على البيانات المدققة من الطلبات وإدخال وإخراج المستودع
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getCheckedData()
    {
        // جمع الطلبات المدققة
        $orders = Order::where('checked', true)
            ->select('id', 'code', 'date')
            ->selectRaw("'طلب توريد مواد' as type");

        // جمع إدخال المستودع المدقق
        $inStorehouses = InOutStorehouse::where('checked', true)
            ->where('type', 1)
            ->select('id', 'code', 'date')
            ->selectRaw("'إدخال مستودع' as type");

        // جمع إخراج المستودع المدقق
        $outStorehouses = InOutStorehouse::where('checked', true)
            ->where('type', 2)
            ->select('id', 'code', 'date')
            ->selectRaw("'إخراج مستودع' as type");

        // دمج البيانات الثلاثة باستخدام الاتحاد (union)
        $mixedData = $orders->union($inStorehouses)->union($outStorehouses);

        // ترتيب البيانات حسب التاريخ وتصفيحها
        $mixedData = $mixedData->orderBy('date', 'asc')->paginate(50);

        // إرجاع الرد باستخدام دالة apiResponse
        return $this->apiResponse($mixedData, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * تدقيق طلب بناءً على معرفه
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkOrder($id)
    {
        // البحث عن الطلب غير المؤكد بناءً على المعرف
        $order = Order::where('checked', false)->find($id);
        if (!$order) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // بدء معاملة قاعدة البيانات
        DB::beginTransaction();
        try {
            // تحديث حالة الطلب ليصبح مؤكدًا
            $order->checked = true;
            $order->save();

            $order->checkingLog()->create([
                'checked_by' => auth()->user()->id,
            ]);

            // معالجة إشعارات الطلب
            $this->handleOrderNotifications($order, 'check');

            // معالجة تتبع الطلب
            $this->handleOrderTracking($order, 'check');

            // البحث عن سجل الإشعارات المتعلق بالطلب
            $log = NotificationsLog::where('notifiable_type', 'Order')
            ->where('notifiable_id', $id)
                ->where('message', 'like', 'يجب تدقيق طلب توريد المواد%')
                ->first();

            // إذا وجد السجل، تحديث حالة المستخدم ليصبح متاحًا
            if ($log) {
                User::where('id', $log->user_id)->update(['available' => true]);
            }

            // إنهاء معاملة قاعدة البيانات بنجاح
            DB::commit();

            // إرجاع رد نجاح
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (\Exception $e) {
            // إلغاء معاملة قاعدة البيانات في حالة وجود خطأ
            DB::rollBack();

            // إرجاع رد خطأ
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * تدقيق عملية إدخال أو إخراج مستودع بناءً على معرفها
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkInOutStorehouse($id)
    {
        // البحث عن عملية إدخال أو إخراج المستودع غير المؤكدة بناءً على المعرف
        $inOutStorehouse = InOutStorehouse::where('checked', false)->find($id);
        if (!$inOutStorehouse) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // بدء معاملة قاعدة البيانات
        DB::beginTransaction();
        try {
            // تحديث حالة العملية لتصبح مؤكدًا
            $inOutStorehouse->checked = true;
            $inOutStorehouse->save();

            $inOutStorehouse->checkingLog()->create([
                'checked_by' => auth()->user()->id,
            ]);

            // معالجة إشعارات العملية
            $this->handleInOutStorehouseNotifications($inOutStorehouse, 'check');

            // البحث عن سجل الإشعارات المتعلق بالعملية
            $logQuery = NotificationsLog::where('notifiable_type', 'InOutStorehouse')
                ->where('notifiable_id', $id);

            // تحديد نوع الرسالة بناءً على نوع العملية (إدخال أو إخراج)
            if ($inOutStorehouse->type == 1) {
                $logQuery->where('message', 'like', 'يجب تدقيق إدخال مستودع%');
            } else {
                $logQuery->where('message', 'like', 'يجب تدقيق إخراج مستودع%');
            }
            $log = $logQuery->first();

            // إذا وجد السجل، تحديث حالة المستخدم ليصبح متاحًا
            if ($log) {
                User::where('id', $log->user_id)->update(['available' => true]);
            }

            // إنهاء معاملة قاعدة البيانات بنجاح
            DB::commit();

            // إرجاع رد نجاح
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (\Exception $e) {
            // إلغاء معاملة قاعدة البيانات في حالة وجود خطأ
            DB::rollBack();

            // إرجاع رد خطأ
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

}
