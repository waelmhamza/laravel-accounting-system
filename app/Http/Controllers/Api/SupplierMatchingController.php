<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\GainDiscountBond;
use App\Models\OpeningBalanceBond;
use App\Models\PayBond;
use App\Models\PurchaseInvoice;
use App\Models\ReceiptBond;
use App\Models\ReturnPurchaseInvoice;
use App\Models\SupplierMatching;
use App\Traits\ApiResponseTrait;
use App\Traits\resourceDataTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;


class SupplierMatchingController extends Controller
{
    use ApiResponseTrait,
        resourceDataTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Supplier Matchings View Supplier Matchings', ['only' => ['index']]);
        $this->middleware('permission:Supplier Matchings View Supplier Matching By ID', ['only' => ['show']]);
        $this->middleware('permission:Supplier Matchings Add Supplier Matching', ['only' => ['store']]);
        $this->middleware('permission:Supplier Matchings Edit Supplier Matching', ['only' => ['update']]);
        $this->middleware('permission:Supplier Matchings Edit Supplier Matching|Supplier Matchings Add Supplier Matching', ['only' => ['resourceData', 'viewSuppliers']]);
        $this->middleware('permission:Supplier Matchings Archive Supplier Matching', ['only' => ['delete']]);
        $this->middleware('permission:Supplier Matchings View Archived Supplier Matchings', ['only' => ['trashedSupplierMatchings']]);
        $this->middleware('permission:Supplier Matchings Restore Supplier Matching', ['only' => ['restore']]);
        $this->middleware('permission:Supplier Matchings Delete Supplier Matching', ['only' => ['forceDelete']]);
    }


    public function index(Request $request)
    {
        $searchSupplier = $request->input('supplier');

        $query = SupplierMatching::with([
            'supplier' => function ($query) {
                $query->select('id', 'name', 'code');
            },
        ]);

        if (!empty($searchSupplier)) {
            $query->whereHas('supplier', function ($query) use ($searchSupplier) {
                $query->where('name', 'like', '%' . $searchSupplier . '%'); // البحث بإسم المورد
            });
        }

        $supplierMatchings = $query->paginate(50);

        // إرجاع الرد بالبيانات الناتجة مع رسالة نجاح
        return $this->apiResponse($supplierMatchings, MessageConstants::INDEX_SUCCESS, 200);
    }


    public function resourceData()
    {

        $currencies = Currency::get();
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


    public function store(Request $request)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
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
            'supplier_id' => 'required|exists:suppliers,id',
            'supplier_balance' => 'required|numeric',
            'note' => 'nullable|string|max:1000',

        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        DB::beginTransaction();
        try {

            $requestData = $request->all();
            $requestData['created_by'] = auth()->user()->id;
            $supplierMatching = SupplierMatching::create($requestData);

            $this->handleExchanges($request, $supplierMatching->id, 'SupplierMatching');

            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات فاتورة المبيع المنشأة
            return $this->apiResponse($supplierMatching, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    public function show($id)
    {
        $supplierMatching = SupplierMatching::with([
            'supplier' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'exchanges'
        ])->find($id);
        // إذا لم يتم العثور على مطابقة حساب، قم بإرجاع رد برسالة خطأ
        if (!$supplierMatching) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $exchanges = $supplierMatching->exchanges;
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
        return $this->apiResponse($supplierMatching, MessageConstants::SHOW_SUCCESS, 200);
    }


    public function update(Request $request, $id)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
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
            'supplier_id' => 'required|exists:suppliers,id',
            'supplier_balance' => 'required|numeric',
            'note' => 'nullable|string|max:1000',

        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $supplierMatching = SupplierMatching::find($id);

        if (!$supplierMatching) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();
        try {

            $updateHistory = $supplierMatching->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $supplierMatching->update_history = $updateHistory;

            // تحديث بيانات فاتورة المبيع باستخدام البيانات الواردة في الطلب
            $supplierMatching->update($request->all());


            $this->handleExchanges($request, $supplierMatching->id, 'SupplierMatching');

            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات فاتورة المبيع المنشأة
            return $this->apiResponse($supplierMatching, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    public function delete($id)
    {
        $supplierMatching = SupplierMatching::find($id);

        if (!$supplierMatching) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $supplierMatching->delete();

        if ($supplierMatching) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }

    public function trashedSupplierMatchings(Request $request)
    {
        $searchSupplier = $request->input('supplier');

        $query = SupplierMatching::with([
            'supplier' => function ($query) {
                $query->select('id', 'name', 'code');
            },
        ]);

        if (!empty($searchSupplier)) {
            $query->whereHas('supplier', function ($query) use ($searchSupplier) {
                $query->where('name', 'like', '%' . $searchSupplier . '%'); // البحث بإسم المورد
            });
        }

        $supplierMatchings = $query->onlyTrashed()->paginate(50);

        // إرجاع الرد بالبيانات الناتجة مع رسالة نجاح
        return $this->apiResponse($supplierMatchings, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function restore($id)
    {
        $supplierMatching = SupplierMatching::onlyTrashed()->find($id);

        if (!$supplierMatching) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $supplierMatching->restore();

        return $this->apiResponse($supplierMatching, MessageConstants::RESTORE_SUCCESS, 200);
    }


    public function forceDelete($id)
    {
        $supplierMatching = SupplierMatching::withTrashed()->find($id);

        if (!$supplierMatching) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $supplierMatching->exchanges()->delete();

        $supplierMatching->forceDelete();

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }


    /**
     * عرض الموردين وحساب أرصدتهم.
     *
     * تقوم هذه الطريقة بعرض قائمة الموردين بناءً على المعايير المحددة في الطلب، 
     * وحساب الأرصدة الخاصة بكل مورد ضمن نطاق التاريخ المحدد.
     *
     * @param \Illuminate\Http\Request $request بيانات الطلب التي تحتوي على معايير البحث.
     * @return \Illuminate\Http\Response استجابة تحتوي على قائمة الموردين والأرصدة المحسوبة أو رسالة خطأ إذا فشل التحقق.
     */
    public function viewSuppliers(Request $request)
    {
        // التحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'name' => 'nullable|string', // اسم المورد
            'date' => 'required|date',   // تاريخ البحث
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استرجاع الموردين بناءً على المعايير المحددة في الطلب
        $suppliers = $this->getSuppliers($request);

        // حساب أرصدة الموردين
        foreach ($suppliers as $supplier) {
            $query1 = ReceiptBond::where('supplier_id', $supplier->id);
            $query2 = PayBond::where('supplier_id', $supplier->id);
            $query3 = OpeningBalanceBond::where('supplier_id', $supplier->id);
            $query4 = GainDiscountBond::where('supplier_id', $supplier->id);
            $query5 = PurchaseInvoice::where('supplier_id', $supplier->id)->where('status', '2');
            $query6 = ReturnPurchaseInvoice::where('supplier_id', $supplier->id)->where('status', '2');

            // تجميع تواريخ البيانات المختلفة المتعلقة بالمورد
            $dates = array_filter([
                $query1->pluck('date')->min(),
                $query2->pluck('date')->min(),
                $query3->pluck('created_at')->min(),
                $query4->pluck('date')->min(),
                $query5->pluck('date')->min(),
                $query6->pluck('date')->min(),
            ]);

            // استخراج أقدم تاريخ بيان متعلق بالمورد
            $oldestDate = !empty($dates) ? min($dates) : null;
            $oldestDate = date('Y-m-d', strtotime($oldestDate));

            // إعداد بيانات الطلب لحساب الأرصدة
            $request['report_currency_id'] = $supplier->currency_id;
            $request['supplier_id'] = $supplier->id;
            $request['from_date'] = $oldestDate;
            $request['to_date'] = $request->input('date');

            // حساب الرصيد الخاص بالمورد
            $balanceData = $this->supplierBalance($request);
            $supplier['balance'] = $balanceData['supplier_balance'];
        }

        // إرجاع استجابة تحتوي على قائمة الموردين والأرصدة المحسوبة
        return $this->apiResponse($suppliers, MessageConstants::INDEX_SUCCESS, 200);
    }

}
