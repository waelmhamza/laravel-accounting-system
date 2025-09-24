<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\InOutStorehouse;
use App\Models\InternalOrder;
use App\Models\InternalOrderProduct;
use App\Models\NotificationsLog;
use App\Models\Order;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\NotificationsTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PreparingController extends Controller
{
    use ApiResponseTrait, NotificationsTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Preparing Get Unprepared Internal Orders', ['only' => ['getUnpreparedInternalOrders']]);
        $this->middleware('permission:Preparing Get Prepared Internal Orders', ['only' => ['getPreparedInternalOrders']]);
        $this->middleware('permission:Preparing Prepare Internal Order', ['only' => ['prepareInternalOrder']]);
    }


    /**
     * استرجاع الطلبات الداخلية غير المجهزة
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUnpreparedInternalOrders()
    {
        // الحصول على الطلبات الداخلية التي لم يتم تجهيزها بعد
        $internalsOrders = InternalOrder::with([
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
        ])->where('prepared', false)->orderBy('date', 'asc')->paginate(50);

        return $this->apiResponse($internalsOrders, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * استرجاع الطلبات الداخلية المجهزة
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getPreparedInternalOrders()
    {
        // الحصول على الطلبات الداخلية التي تم تجهيزها
        $internalsOrders = InternalOrder::with([
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
        ])->where('prepared', true)->orderBy('date', 'asc')->paginate(50);

        return $this->apiResponse($internalsOrders, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تحضير طلب داخلي
     *
     * @param int $id
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function prepareInternalOrder($id, Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'products' => 'required|array',
            'products.*.InternalOrderProduct_id' => 'required|exists:internal_order_products,id',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // العثور على الطلب الداخلي الغير معد
        $internalOrder = InternalOrder::where('prepared', false)->find($id);

        if (!$internalOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();
        try {
            // تحضير الطلب الداخلي بتحديث الكميات وتغيير الحالة
            $products = $request->input('products');
            foreach ($products as $product) {
                $InternalOrderProduct = InternalOrderProduct::find($product['InternalOrderProduct_id']);
                $InternalOrderProduct->quantity = $product['quantity'];
                $InternalOrderProduct->save();
            }

            $internalOrder->prepared = true;
            $internalOrder->save();
            $internalOrder->preparingLog()->create([
                'prepared_by' => auth()->user()->id
            ]);
            $this->handleInternalOrderNotifications($internalOrder, 'prepare');
            $this->handleInternalOrderTracking($internalOrder, 'prepare');

            $log = NotificationsLog::where('notifiable_type', 'InternalOrder')
                ->where('notifiable_id', $id)
                ->where('message', 'like', 'يجب تجهيز طلب تجهيز داخلي%')
                ->first();
            if ($log) {
                User::where('id', $log->user_id)->update(['available' => true]);
            }
            DB::commit();
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }
}
