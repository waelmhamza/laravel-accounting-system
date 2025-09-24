<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerMatching;
use App\Models\DifferenceBond;
use App\Models\Exchange;
use App\Models\GivenDiscountBond;
use App\Models\OpeningBalanceBond;
use App\Models\PayBond;
use App\Models\PurchaseInvoice;
use App\Models\ReceiptBond;
use App\Models\ReturnPurchaseInvoice;
use App\Models\ReturnSaleInvoice;
use App\Models\SaleInvoice;
use App\Traits\ApiResponseTrait;
use App\Traits\ReportTrait;
use App\Traits\resourceDataTrait;
use Illuminate\Http\Request;
use Illuminate\Http\ResponseTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;


class CustomerMatchingController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, ReportTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Customers Matching View Customers Matching', ['only' => ['index']]);
        $this->middleware('permission:Customers Matching View Customer Matching By ID', ['only' => ['show']]);
        $this->middleware('permission:Customers Matching Add Customer Matching', ['only' => ['store']]);
        $this->middleware('permission:Customers Matching Edit Customer Matching', ['only' => ['update']]);
        $this->middleware('permission:Customers Matching Add Customer Matching|Customers Matching Edit Customer Matching', ['only' => ['resourceData', 'viewCustomers']]);
        $this->middleware('permission:Customers Matching Archive Customer Matching', ['only' => ['delete']]);
        $this->middleware('permission:Customers Matching View Archived Customers Matching', ['only' => ['trashedCustomerMatchings']]);
        $this->middleware('permission:Customers Matching Restore Customer Matching', ['only' => ['restore']]);
        $this->middleware('permission:Customers Matching Delete Customer Matching', ['only' => ['forceDelete']]);

    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $searchCustomer = $request->input('customer');

        $query = CustomerMatching::with([
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
        ]);

        if (!empty($searchCustomer)) {
            $query->orWhereHas('customer', function ($query) use ($searchCustomer) {
                $query->where('name', 'like', '%' . $searchCustomer . '%'); // البحث بإسم الزبون
            });
        }
        // جلب الفواتير الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $customerMatchings = $query->paginate(50);

        // إرجاع الرد بالبيانات الناتجة مع رسالة نجاح
        return $this->apiResponse($customerMatchings, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function resourceData()
    {
        $currencies=Currency::get();
        $exchanges = [];
        foreach ($currencies as $currency) {
            $exchange = Exchange::where('currency_id', $currency->id)->select('value')->latest()->first();
            if ($exchange) {
                $exchanges[] =
                    [
                        "exchange" => $exchange->value,
                        "currency_name" => $currency->name,
                        "currency_id" => $currency->id,
                    ];
            }
        }
        // تنظيم البيانات في مصفوفة
        $data = [
            'exchanges' => $exchanges,
        ];

        // إرجاع البيانات كاستجابة API مع رسالة نجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * عرض قائمة العملاء وحساب أرصدتهم بناءً على التاريخ المحدد
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function viewCustomers(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'name' => 'nullable|string', // اسم العميل
            'date' => 'required|date', // التاريخ المطلوب
        ]);

        // إرجاع أخطاء التحقق إذا وجدت
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على قائمة العملاء
        $customers = $this->getCustomers($request);

        // حساب رصيد كل عميل
        foreach ($customers as $customer) {
            // إعداد الاستعلامات للحصول على البيانات المتعلقة بالعميل
            $query1 = SaleInvoice::with(['currency'])->where('customer_id', $customer->id);
            $query2 = ReturnSaleInvoice::with(['currency'])->where('customer_id', $customer->id);
            $query3 = ReceiptBond::with(['currency'])->where('customer_id', $customer->id);
            $query4 = PayBond::with(['currency'])->where('customer_id', $customer->id);
            $query5 = OpeningBalanceBond::with(['currency'])->where('customer_id', $customer->id);
            $query6 = GivenDiscountBond::with(['currency'])->where('customer_id', $customer->id);
            $query7 = DifferenceBond::with(['currency'])->where('customer_id', $customer->id);
            $query8 = PurchaseInvoice::with(['currency'])->where('customer_id', $customer->id);
            $query9 = ReturnPurchaseInvoice::with(['currency'])->where('customer_id', $customer->id);

            // الحصول على أقدم تاريخ بيان متعلق بالعميل
            $dates = array_filter([
                $query1->pluck('date')->min(),
                $query2->pluck('date')->min(),
                $query3->pluck('date')->min(),
                $query4->pluck('date')->min(),
                $query5->pluck('created_at')->min(),
                $query6->pluck('date')->min(),
                $query7->pluck('date')->min(),
                $query8->pluck('date')->min(),
                $query9->pluck('date')->min(),
            ]);
            $oldestDate = !empty($dates) ? min($dates) : null;
            $oldestDate = date('Y-m-d', strtotime($oldestDate));

            // إعداد البيانات المطلوبة لحساب الرصيد
            $request['report_currency_id'] = $customer->currency_id;
            $request['customer_id'] = $customer->id;
            $request['from_date'] = $oldestDate;
            $request['to_date'] = $request->input('date');

            // حساب رصيد العميل
            $balanceData = $this->customerBalance($request);
            $customer['balance'] = $balanceData['customer_balance'];
        }

        // إرجاع النتيجة في رد JSON
        return $this->apiResponse($customers, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'customer_id' => 'required|exists:customers,id',
            'customer_balance' => 'required|numeric',
            'note' => 'nullable|string|max:4096',
            'exchanges' => 'required|array',
            'exchanges.*.currency_id' => [
                'required',
                'exists:currencies,id',
                function ($attribute, $value, $fail) {
                    $defaultCurrency = Currency::where('id', $value)->where('is_default', true)->first();
                    if ($defaultCurrency) {
                        $fail('لا يمكن إضافة إيصال لعملة افتراضية!');
                        return;
                    }
                }
            ],
            'exchanges.*.exchange' => 'required|numeric',
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();

        try {
            $requestData = $request->all();
            //إسناد معرف المستخدم الذي يقوم بإنشاء الفاتورة إلى البيانات الواردة
            $requestData['created_by'] = auth()->user()->id;
            // إنشاء سجل فاتورة مبيع جديد باستخدام البيانات المحققة
            $customerMatching = customerMatching::create($requestData);

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $customerMatching->id, 'CustomerMatching');
            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات مطابقة حساب المنشأة
            return $this->apiResponse($customerMatching, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $customerMatching = customerMatching::with([
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'exchanges'
        ])->find($id);
        // إذا لم يتم العثور على مطابقة حساب، قم بإرجاع رد برسالة خطأ
        if (!$customerMatching) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $exchanges = $customerMatching->exchanges;
        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['invoicesable_type']);
            unset($exchange['invoicesable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        // إرجاع استجابة ناجحة مع بيانات مطابقة حساب المطلوبة
        return $this->apiResponse($customerMatching, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'customer_id' => 'required|exists:customers,id',
            'customer_balance' => 'required|numeric',
            'exchanges' => 'required|numeric',
            'note' => 'nullable|string|max:4096',
            'exchanges.*.currency_id' => [
                'required',
                'exists:currencies,id',
                function ($attribute, $value, $fail) {
                    $defaultCurrency = Currency::where('id', $value)->where('is_default', true)->first();
                    if ($defaultCurrency) {
                        $fail('لا يمكن إضافة إيصال لعملة افتراضية!');
                        return;
                    }
                }
            ],
            'exchanges.*.exchange' => 'required|numeric',
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $customerMatching = customerMatching::find($id);
        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$customerMatching) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();

        try {
            $updateHistory = $customerMatching->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];
            $customerMatching->update_history = $updateHistory;

            // تحديث بيانات مطابقة حساب باستخدام البيانات الواردة في الطلب
            $customerMatching->update($request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $customerMatching->id, 'CustomerMatching');

            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات مطابقة حساب المنشأة
            return $this->apiResponse($customerMatching, MessageConstants::UPDATE_SUCCESS, 200); // 
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * أرشفة مطابقة حساب.
     *
     * يقوم هذا التابع بأرشفة مطابقة حساب بناءً على معرف الفاتورة المحدد.
     *
     * @param int $id معرف مطابقة حساب التي سيتم حذفها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تمت أرشفة الفاتورة بنجاح، ورسالة خطأ إذا فشلت الأرشفة
     */
    public function delete($id)
    {
        // العثور على مطابقة حساب بناءً على المعرف المحدد
        $customerMatching = CustomerMatching::find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$customerMatching) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // أرشفة مطابقة حساب
        $customerMatching->delete();

        // إذا تمت أرشفة مطابقة حساب بنجاح
        if ($customerMatching) {
            // ارجاع رسالة نجاح لعملية الأرشفة
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }


    /**
     * عرض الفواتير المؤرشفة مع إمكانية البحث.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedCustomerMatchings(Request $request)
    {
        $searchCustomer = $request->input('customer');

        $query = CustomerMatching::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        if (!empty($searchCustomer)) {
            $query->orWhereHas('customer', function ($query) use ($searchCustomer) {
                $query->where('name', 'like', '%' . $searchCustomer . '%'); // البحث بإسم الزبون
            });
        }
        // جلب الفواتير الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $customerMatchings = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($customerMatchings, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * استعادة الفاتورة المؤرشفة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        // البحث عن الفاتورة المؤرشفة باستخدام المعرف
        $customerMatching = CustomerMatching::onlyTrashed()->find($id);

        // التحقق مما إذا كانت الفاتورة المؤرشفة موجودة
        if (!$customerMatching) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // استعادة الفاتورة المؤرشفة
        $customerMatching->restore();

        // إرجاع رد الاستجابة بنجاح الاستعادة
        return $this->apiResponse($customerMatching, MessageConstants::RESTORE_SUCCESS, 200);
    }


    /**
     * حذف دائم لمطابقة حساب.
     *
     * يقوم هذا التابع بحذف مطابقة حساب بشكل دائم (بدون إمكانية استرجاعها) بناءً على معرف الفاتورة المحدد.
     *
     * @param int $id معرف مطابقة حساب التي سيتم حذفها بشكل دائم
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تم حذف الفاتورة بشكل دائم 
     */
    public function forceDelete($id)
    {
        // العثور على مطابقة حساب (حتى المحذوفة) بناءً على المعرف المحدد
        $customerMatching = CustomerMatching::withTrashed()->find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$customerMatching) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        // حذف مطابقة حساب بشكل دائم
        $customerMatching->forceDelete();

        // إرجاع استجابة ناجحة بعد حذف الفاتورة بشكل دائم
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

    public function getCustomerBalance(Request $request)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'customer_id' => 'required|exists:customers,id',
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $customerCurrencyId = Customer::find($request->input('customer_id'))->value('currency_id');
        $request['report_currency_id'] = $customerCurrencyId;
        $balance = $this->customerBalance($request);
        return $balance['customerBalance'];
    }
    
}
