<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Exchange;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ExchangeController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Exchanges View Exchanges', ['only' => ['index']]);
        $this->middleware('permission:Exchanges View Exchange By ID', ['only' => ['show']]);
        $this->middleware('permission:Exchanges Add Exchange', ['only' => ['store']]);
        $this->middleware('permission:Exchanges Edit Exchange', ['only' => ['update']]);
        $this->middleware('permission:Exchanges Add Exchange|Exchanges Edit Exchange', ['only' => ['resourceData']]);
        $this->middleware('permission:Exchanges Archive Exchange', ['only' => ['delete']]);
        $this->middleware('permission:Exchanges View Archived Exchanges', ['only' => ['trashedExchanges']]);
        $this->middleware('permission:Exchanges Restore Exchange', ['only' => ['restore']]);
        $this->middleware('permission:Exchanges Delete Exchange', ['only' => ['forceDelete']]);
    }

    /**
     * تقوم هذه الدالة بعرض قائمة بالصرفيات مع إمكانية البحث بواسطة العملة.
     * تقوم الدالة أولاً بتحديد العملة المراد البحث عنها.
     * بعد ذلك، تقوم الدالة ببناء استعلام لجلب الصرفيات مع معلومات المستخدم الذي أنشأ الصرفية ومعلومات العملة.
     * يتم تطبيق البحث في حال وجود اسم عملة محدد.
     * في النهاية، يتم إرجاع بيانات الصرفيات مع رسالة النجاح المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $searchCurrency = $request->input('currency');

        $query = Exchange::with([
            'currency',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        if (!empty ($searchCurrency)) {
            $query->whereHas('currency', function ($query) use ($searchCurrency) {
                $query->where('name', 'like', '%' . $searchCurrency . '%');
            });
        }

        $exchanges = $query->paginate(10);

        return $this->apiResponse($exchanges, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بجلب بيانات الموارد المطلوبة.
     * الدالة تقوم أولاً بجلب جميع العملات المتاحة.
     * بعد ذلك، يتم تنظيم البيانات في شكل مصفوفة تحتوي على مفتاح 'currencies' وقيمتها هي قائمة بجميع العملات.
     * في النهاية، يتم إرجاع بيانات الموارد مع رسالة الاستعلام المناسبة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $currencies = Currency::get();

        $data = [
            'currencies' => $currencies,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * تقوم هذه الدالة بإنشاء إيصال صرف جديد.
     * قبل إنشاء الإيصال، يتم التحقق من صحة البيانات المرسلة باستخدام الـ Validator.
     * إذا فشل التحقق، يتم إرجاع استجابة JSON تحتوي على أخطاء الصحة.
     * يتم أيضًا التحقق مما إذا كانت العملة المراد إنشاء الإيصال بها عملة افتراضية أم لا.
     * إذا كانت العملة افتراضية، يتم إرجاع استجابة تُشير إلى عدم إمكانية إنشاء إيصال صرف بها.
     * يتم إضافة مُعرّف المستخدم الذي أنشأ الإيصال إلى الطلب.
     * بعد ذلك، يتم إنشاء الإيصال وإرجاع استجابة ناجحة.
     *
     * @param Request $request الطلب الوارد من العميل
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على الإيصال المُنشأ في حالة النجاح، أو أخطاء الصحة في حالة الفشل
     */
    public function store(Request $request)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'value' => 'required|numeric|between:0.000000001,99999999999999.999',
            'currency_id' => [
                'required',
                'exists:currencies,id',
                function ($attribute, $value, $fail) {
                    $defaultCurrency = Currency::where('id', $value)->where('is_default', true)->first();
                    if ($defaultCurrency) {
                        $fail('لا يمكن إضافة إيصال لعملة افتراضية!');
                        return;
                    }
                }
            ]
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // إضافة مُعرّف المستخدم الذي أنشأ الإيصال إلى الطلب
        $request['created_by'] = auth()->user()->id;

        // إنشاء الإيصال وإرجاع استجابة ناجحة
        $exchange = Exchange::create($request->all());

        if ($exchange) {
            return $this->apiResponse($exchange, MessageConstants::STORE_SUCCESS, 201);
        }

        // إرجاع استجابة خطأ في حالة عدم نجاح الإنشاء
        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 404);
    }


    /**
     * تقوم هذه الدالة بجلب بيانات صرفية محددة من قاعدة البيانات.
     * الدالة تقوم بجلب بيانات الصرفية بناءً على المعرِّف المُمرر إليها.
     * يتم جلب بيانات العملة المرتبطة بالصرفية، بالإضافة إلى بيانات المستخدم الذي أنشأ الصرفية.
     * إذا تم العثور على الصرفية، ستُرجع استجابة ببيانات الصرفية ورسالة نجاح.
     * إذا لم يتم العثور على الصرفية، ستُرجع استجابة برسالة بأن الصرفية غير موجودة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $exchange = Exchange::with([

            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ])->find($id);

        if ($exchange) {
            return $this->apiResponse($exchange, MessageConstants::SHOW_SUCCESS, 200);
        }

        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * تقوم هذه الدالة بتحديث إيصال صرف معين.
     * قبل التحديث، يتم التحقق من صحة البيانات المرسلة باستخدام الـ Validator.
     * إذا فشل التحقق، يتم إرجاع استجابة JSON تحتوي على أخطاء الصحة.
     * يتم أيضًا التحقق مما إذا كانت العملة الجديدة التي سيتم تحديث الإيصال لاستخدامها عملة افتراضية أم لا.
     * إذا كانت العملة الجديدة افتراضية، يتم إرجاع استجابة تُشير إلى عدم إمكانية تحديث الإيصال لاستخدام عملة افتراضية.
     * يتم إضافة سجل التحديث إلى سجل التحديثات في الإيصال.
     * بعد ذلك، يتم تحديث الإيصال وإرجاع استجابة ناجحة.
     *
     * @param Request $request الطلب الوارد من العميل
     * @param int $id مُعرّف الإيصال الذي يتم تحديثه
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على الإيصال المُحدث في حالة النجاح، أو أخطاء الصحة في حالة الفشل
     */
    public function update(Request $request, $id)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'value' => 'required|numeric|between:0.000000001,99999999999999.999',
            'currency_id' => [
                'required',
                'exists:currencies,id',
                function ($attribute, $value, $fail) {
                    $defaultCurrency = Currency::where('id', $value)->where('is_default', true)->first();
                    if ($defaultCurrency) {
                        $fail('لا يمكن إضافة إيصال لعملة افتراضية!');
                        return;
                    }
                }
            ]
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على بيانات الإيصال المطلوب تحديثه
        $exchange = Exchange::find($id);

        // التحقق مما إذا كان الإيصال موجودًا أم لا
        if (!$exchange) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إضافة سجل التحديث إلى سجل التحديثات في الإيصال
        $updateHistory = $exchange->update_history ?? [];
        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];
        $exchange->update_history = $updateHistory;

        // تحديث بيانات الإيصال وإرجاع استجابة ناجحة
        $exchange->update($request->all());

        if ($exchange) {
            return $this->apiResponse($exchange, MessageConstants::UPDATE_SUCCESS, 200);
        }

        // إرجاع استجابة خطأ في حالة عدم نجاح التحديث
        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
    }


    /**
     * تقوم هذه الدالة بحذف بيانات صرفية محددة من قاعدة البيانات.
     * الدالة تبحث عن الصرفية المطلوب حذفها بناءً على المعرِّف المُمرر إليها.
     * إذا لم يتم العثور على الصرفية، ستُرجع استجابة برسالة بأن الصرفية غير موجودة.
     * إذا تم العثور على الصرفية، سيتم حذفها من قاعدة البيانات.
     * في النهاية، ستُرجع استجابة برسالة نجاح.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $exchange = Exchange::find($id);

        if (!$exchange) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchange->delete();

        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بجلب الصرفيات المحذوفة من قاعدة البيانات.
     * الدالة تقوم بجلب الصرفيات المحذوفة بما في ذلك بيانات العملة المرتبطة بها وبيانات المستخدم الذي أنشأ الصرفية.
     * إذا لم يتم العثور على صرفيات محذوفة، ستُرجع استجابة برسالة خطأ مناسبة.
     * في النهاية، ستُرجع استجابة ببيانات الصرفيات المحذوفة مع رسالة النجاح المناسبة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedExchanges()
    {
        $exchanges = Exchange::with([
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ])->onlyTrashed()->paginate(10);

        if (!$exchanges) {
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        }

        return $this->apiResponse($exchanges, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بإعادة تفعيل صرفية محذوفة.
     * الدالة تقوم بالبحث عن الصرفية المطلوب إعادة تفعيلها بناءً على المعرِّف المُمرر إليها.
     * إذا لم يتم العثور على الصرفية، ستُرجع استجابة برسالة بأن الصرفية غير موجودة.
     * إذا تم العثور على الصرفية، سيتم إعادة تفعيلها.
     * في النهاية، ستُرجع استجابة ببيانات الصرفية المُعاد تفعيلها مع رسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $exchange = Exchange::withTrashed()->find($id);

        if (!$exchange) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchange->restore();

        return $this->apiResponse($exchange, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بحذف نهائي لصرفية محذوفة.
     * الدالة تقوم بالبحث عن الصرفية المطلوب حذفها نهائياً بناءً على المعرِّف المُمرر إليها.
     * إذا لم يتم العثور على الصرفية، ستُرجع استجابة برسالة بأن الصرفية غير موجودة.
     * إذا تم العثور على الصرفية، سيتم حذفها نهائياً من قاعدة البيانات.
     * في النهاية، ستُرجع استجابة برسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $exchange = Exchange::withTrashed()->find($id);

        if (!$exchange) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchange->forceDelete();

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }
}
