<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\StockExchange;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class StockExchangeController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Stock Exchanges View Stock Exchanges', ['only' => ['index']]);
        $this->middleware('permission:Stock Exchanges View Stock Exchange By ID', ['only' => ['show']]);
        $this->middleware('permission:Stock Exchanges Add Stock Exchange', ['only' => ['store']]);
        $this->middleware('permission:Stock Exchanges Edit Stock Exchange', ['only' => ['update']]);
        $this->middleware('permission:Stock Exchanges Archive Stock Exchange', ['only' => ['delete']]);
        $this->middleware('permission:Stock Exchanges View Archived Stock Exchanges', ['only' => ['trashedStockExchanges']]);
        $this->middleware('permission:Stock Exchanges Restore Stock Exchange', ['only' => ['restore']]);
        $this->middleware('permission:Stock Exchanges Delete Stock Exchange', ['only' => ['forceDelete']]);
    }

    /**
     * تقوم هذه الدالة بجلب قائمة بالبورصات معلومات عن كل بورصة.
     * الدالة تقوم بجلب بيانات البورصات وبيانات المستخدم الذي أنشأ كل بورصة.
     * في النهاية، ستُرجع استجابة ببيانات البورصات المحددة مع رسالة النجاح المناسبة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        $stockExchanges = StockExchange::with([
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ])->paginate(10);

        return $this->apiResponse($stockExchanges, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بحفظ بيانات بورصة جديدة في قاعدة البيانات.
     * أولاً، تقوم بفحص صحة البيانات المُرسلة باستخدام الـ Validator للتأكد من أن القيم مطابقة للمتطلبات.
     * إذا فشل التحقق، ستُرجع استجابة بالأخطاء المُكتشفة.
     * بعد ذلك، يتم إضافة معرِّف المستخدم الذي أنشأ البورصة إلى البيانات المُرسلة.
     * يتم إنشاء سجل البورصة باستخدام البيانات المُرسلة وتخزينه في قاعدة البيانات.
     * إذا نجحت عملية الإنشاء، ستُرجع استجابة بالبيانات المُنشأة ورسالة نجاح.
     * إذا فشلت العملية، ستُرجع استجابة برسالة خطأ مناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'value' => 'required',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $request['created_by'] = auth()->user()->id;
        $stockExchange = StockExchange::create($request->all());

        if ($stockExchange) {
            return $this->apiResponse($stockExchange, MessageConstants::STORE_SUCCESS, 201);
        }
        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 404);

    }

    /**
     * تقوم هذه الدالة بجلب بيانات بورصة محددة من قاعدة البيانات.
     * الدالة تقوم بجلب بيانات البورصة بناءً على المعرِّف المُمرر إليها.
     * يتم جلب بيانات المستخدم الذي أنشأ البورصة.
     * إذا تم العثور على البورصة، ستُرجع استجابة ببيانات البورصة ورسالة النجاح المناسبة.
     * إذا لم يتم العثور على البورصة، ستُرجع استجابة برسالة بأن البورصة غير موجودة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $stockExchange = StockExchange::with([
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ])->find($id);

        if ($stockExchange) {
            return $this->apiResponse($stockExchange, MessageConstants::SHOW_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * تقوم هذه الدالة بتحديث بيانات بورصة محددة في قاعدة البيانات.
     * أولاً، تقوم بفحص صحة البيانات المُرسلة باستخدام الـ Validator للتأكد من أن القيم مطابقة للمتطلبات.
     * إذا فشل التحقق، ستُرجع استجابة بالأخطاء المُكتشفة.
     * بعد ذلك، يتم البحث عن البورصة المراد تحديثها بناءً على المعرِّف المُمرر إليها.
     * إذا لم يتم العثور على البورصة، ستُرجع استجابة برسالة بأن البورصة غير موجودة.
     * يتم إضافة سجل تاريخ التحديث للبورصة، ثم يتم تحديث بيانات البورصة بالبيانات المُرسلة.
     * إذا نجحت عملية التحديث، ستُرجع استجابة بالبيانات المُحدثة ورسالة النجاح.
     * إذا فشلت العملية، ستُرجع استجابة برسالة خطأ مناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'value' => 'required',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $stockExchange = StockExchange::find($id);

        $updateHistory = $stockExchange->update_history ?? [];

        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];

        $stockExchange->update_history = $updateHistory;

        $stockExchange->update($request->all());

        if ($stockExchange) {
            return $this->apiResponse($stockExchange, MessageConstants::UPDATE_SUCCESS, 200);
        }

        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
    }

    /**
     * تقوم هذه الدالة بحذف بورصة محددة من قاعدة البيانات.
     * الدالة تبحث عن البورصة المطلوب حذفها بناءً على المعرِّف المُمرر إليها.
     * إذا لم يتم العثور على البورصة، ستُرجع استجابة برسالة بأن البورصة غير موجودة.
     * إذا تم العثور على البورصة، سيتم حذفها من قاعدة البيانات.
     * في النهاية، ستُرجع استجابة برسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $stockExchange = StockExchange::find($id);

        if (!$stockExchange) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $stockExchange->delete();

        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بجلب البورصات المحذوفة من قاعدة البيانات.
     * الدالة تقوم بجلب البورصات المحذوفة.
     * إذا لم يتم العثور على بورصات محذوفة، ستُرجع استجابة برسالة خطأ مناسبة.
     * في النهاية، ستُرجع استجابة ببيانات البورصات المحذوفة مع رسالة النجاح المناسبة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedStockExchanges()
    {
        $stockExchanges = StockExchange::onlyTrashed()->paginate(10);

        if (!$stockExchanges) {
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        }

        return $this->apiResponse($stockExchanges, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بإعادة تفعيل بورصة محذوفة.
     * الدالة تقوم بالبحث عن البورصة المطلوب إعادة تفعيلها بناءً على المعرِّف المُمرر إليها.
     * إذا لم يتم العثور على البورصة، ستُرجع استجابة برسالة بأن البورصة غير موجودة.
     * إذا تم العثور على البورصة، سيتم إعادة تفعيلها.
     * في النهاية، ستُرجع استجابة ببيانات البورصة المُعاد تفعيلها مع رسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $stockExchange = StockExchange::withTrashed()->find($id);

        if (!$stockExchange) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $stockExchange->restore();

        return $this->apiResponse($stockExchange, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بحذف بورصة محددة نهائيًا من قاعدة البيانات.
     * الدالة تقوم بالبحث عن البورصة المطلوب حذفها نهائيًا بناءً على المعرِّف المُمرر إليها.
     * إذا لم يتم العثور على البورصة، ستُرجع استجابة برسالة بأن البورصة غير موجودة.
     * إذا تم العثور على البورصة، سيتم حذفها نهائيًا من قاعدة البيانات.
     * في النهاية، ستُرجع استجابة برسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $stockExchange = StockExchange::withTrashed()->find($id);

        if (!$stockExchange) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $stockExchange->forceDelete();

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }
}
