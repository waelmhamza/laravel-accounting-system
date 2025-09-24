<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Exports\firstTermBondExport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\FirstTermBond;
use App\Models\FirstTermInvoice;
use App\Models\OpeningBalanceBond;
use App\Models\PartnersExpensesBond;
use App\Models\StockExchange;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ServicesTrait;
use GuzzleHttp\Promise\Create;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PDF;
use Maatwebsite\Excel\Facades\Excel;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;

class FirstTermBondController extends Controller
{
    use ApiResponseTrait, InvoicesTrait,ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:First Term Bonds View First Term Bonds', ['only' => ['index']]);
        $this->middleware('permission:First Term Bonds View First Term Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:First Term Bonds Add First Term Bond', ['only' => ['store']]);
        $this->middleware('permission:First Term Bonds Edit First Term Bond', ['only' => ['update']]);
        $this->middleware('permission:First Term Bonds Add First Term Bond|First Term Bonds Edit First Term Bond', ['only' => ['resourceData', 'filter']]);
        $this->middleware('permission:First Term Bonds Archive First Term Bond', ['only' => ['delete']]);
        $this->middleware('permission:First Term Bonds View Archived First Term Bonds', ['only' => ['trashedReceiptBonds']]);
        $this->middleware('permission:First Term Bonds Restore First Term Bond', ['only' => ['restore']]);
        $this->middleware('permission:First Term Bonds Delete First Term Bond', ['only' => ['forceDelete']]);
        $this->middleware('permission:First Term Bonds PDF First Term Bond', ['only' => ['downloadPdf']]);
        $this->middleware('permission:First Term Bonds Export First Term Bond', ['only' => ['export']]);
    }

    /**
     * استرجاع قائمة سندات بداية المدة بناءً على البيانات المقدمة للبحث.
     *
     * @param  \Illuminate\Http\Request  $request الطلب الوارد.
     * @return \Illuminate\Http\JsonResponse الاستجابة بقائمة سندات بداية المدة المطابقة.
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->input('branch_id');

        $searchCode = $request->input('code');
        $searchCurrency = $request->input('currency');
        $searchCategory = $request->input('category');

        $query = FirstTermBond::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        if ($searchCode || $searchCurrency || $searchCategory || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchCategory, $searchCurrency, $branchId) {

                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }

                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
                if (!empty($searchCategory)) {
                    $q->whereHas('category', function ($query) use ($searchCategory) {
                        $query->where('name', 'like', '%' . $searchCategory . '%');
                    });
                }
            });
        }

        $firstTermBonds = $query->paginate(50);
        return $this->apiresponse($firstTermBonds, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * استرجاع بيانات  
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $currencies = Currency::get();
        $categories = Category::where('category_id', null)->get();
        $lastStockExchange = StockExchange::select('value')->latest()->first();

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

        $data = [
            'lastStockExchange' => $lastStockExchange,
            'currencies' => $currencies,
            'categories' => $categories,
            'exchanges' => $exchanges,
        ]; // تجميع البيانات في مصفوفة

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200); // إرجاع البيانات بنجاح
    }

    /**
     * يقوم بتخزين السند الجديدة لعملية اول مدة.
     *
     * @param  \Illuminate\Http\Request  $request البيانات المرسلة في الطلب.
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'box_balances' => 'required|numeric|between:1,99999999999999.999',
            'customer_balances' => 'required|numeric|between:1,99999999999999.999',
            'first_term_invoices_balances' => 'required|numeric|between:1,99999999999999.999',
            'capital' => 'required|numeric|between:1,99999999999999.999',
            'supplier_balances' => 'required|numeric|between:1,99999999999999.999',
            'partners_expenses' => 'nullable|numeric|between:1,99999999999999.999',
            'stock_exchange' => 'nullable',
            'category_id' => 'required|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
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
            'branch_id' => 'required|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();
        try {
            $request['created_by'] = auth()->user()->id;
            $firstTermBond = FirstTermBond::Create($request->all());

            $this->handleExchanges($request, $firstTermBond->id, 'FirstTermBond');
            DB::commit();
            return $this->apiResponse($firstTermBond, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم بعرض تفاصيل سند اول مدة المحدد.
     *
     * @param  int  $id معرف السند.
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $firstTermBond = FirstTermBond::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'exchanges'
        ])->find($id);

        if (!$firstTermBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchanges = $firstTermBond->exchanges;
        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['bondsable_type']);
            unset($exchange['bondsable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        return $this->apiResponse($firstTermBond, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * يقوم بتحديث السند المرتبطة بمعرف محدد.
     *
     * @param  \Illuminate\Http\Request  $request البيانات المرسلة في الطلب.
     * @param  int  $id معرف السند التي تحتاج إلى التحديث.
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'box_balances' => 'required|numeric|between:1,99999999999999.999',
            'customer_balances' => 'required|numeric|between:1,99999999999999.999',
            'first_term_invoices_balances' => 'required|numeric|between:1,99999999999999.999',
            'capital' => 'required|numeric|between:1,99999999999999.999',
            'supplier_balances' => 'required|numeric|between:1,99999999999999.999',
            'partners_expenses' => 'nullable|numeric|between:1,99999999999999.999',
            'category_id' => 'required|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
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
            'branch_id' => 'required|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $firstTermBond = FirstTermBond::find($id);
        // إذا لم يتم العثور على السند، يتم إرجاع رسالة خطأ
        if (!$firstTermBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();
        try {

            // تحديث سجل التحديثات للسند
            $updateHistory = $firstTermBond->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];
            $firstTermBond->update_history = $updateHistory;
            // تحديث بيانات السند
            $firstTermBond->update($request->all());

            $this->handleExchanges($request, $firstTermBond->id, 'FirstTermBond');
            DB::commit();

            return $this->apiResponse($firstTermBond, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * حذف الطلب المحدد
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $firstTermBond = FirstTermBond::find($id);

        if (!$firstTermBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $firstTermBond->delete(); // حذف الطلب

        if ($firstTermBond) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب بنجاح
        }
    }

    /**
     * عرض الطلبات المحذوفة
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedfirstTermBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code');
        $searchCurrency = $request->input('currency');
        $searchCategory = $request->input('category');
        $branchId = $request->input('branch_id');

        $query = FirstTermBond::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        if ($searchCode || $searchCurrency || $searchCategory || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchCategory, $searchCurrency, $branchId) {

                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }

                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
                if (!empty($searchCategory)) {
                    $q->whereHas('category', function ($query) use ($searchCategory) {
                        $query->where('name', 'like', '%' . $searchCategory . '%');
                    });
                }
            });
        }

        $firstTermBonds = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($firstTermBonds, MessageConstants::INDEX_SUCCESS, 200); // إرجاع استجابة نجاح بعد عرض الطلبات المحذوفة
    }

    /**
     * استعادة الطلب المحذوف
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $firstTermBond = FirstTermBond::onlyTrashed()->find($id);

        if (!$firstTermBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $firstTermBond->restore(); // استعادة الطلب المحذوف

        return $this->apiResponse($firstTermBond, MessageConstants::RESTORE_SUCCESS, 200); // إرجاع استجابة نجاح بعد استعادة الطلب بنجاح
    }

    /**
     * حذف الطلب نهائيًا
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $firstTermBond = FirstTermBond::withTrashed()->find($id);

        if (!$firstTermBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $firstTermBond->forceDelete(); // حذف الطلب نهائيًا

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب نهائيًا
    }

    /**
     * يقوم هذا الدالة بتوليد وتنزيل ملف PDF لتفاصيل الطلب.
     * 
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function downloadPdf($id)
    {
        // استرجاع الطلب 
        $firstTermBond = FirstTermBond::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'exchanges'
        ])->find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$firstTermBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $qrCode = QrCode::size(75)->generate(route('view-first-term-bond-by-id', $firstTermBond->id));
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $data = [
            'firstTermBond' => $firstTermBond,
            'category' => $firstTermBond->category->name,
            'currency' => $firstTermBond->currency->name,
            'qrCode' => $qrCode,
        ];

        $html = view('pdf.firstTermBond', $data)->render();
        $pdf = $this->pdf($html, 'first_Term_Bond');
        return $pdf;
    }

    /**
     * يقوم بتصدير فاتورة محددة كملف Excel.
     *
     * @param  int  $id معرف الفاتورة التي سيتم تصديرها.
     * @return \Illuminate\Http\Response
     */
    public function export($id)
    {
        // البحث عن الفاتورة المرتبطة بالمعرف المحدد مع استرجاع العلاقات المرتبطة
        $firstTermBond = firstTermBond::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'exchanges'
        ])->find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$firstTermBond) {
            return $this->apiResponse(null, 'No data available for export.', 404);
        }

        // إعداد البيانات المطلوبة لتصدير الفاتورة
        $data = [
            'firstTermBond' => $firstTermBond,
            'category' => $firstTermBond->category->name,
            'currency' => $firstTermBond->currency->name,

        ];

        // تنزيل ملف Excel يحتوي على بيانات الفاتورة
        return Excel::download(new firstTermBondExport($data), 'firstTermBond_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * تصفية البيانات بناءً على معرّف الفئة والعملة
     *
     * هذه الدالة تقوم بما يلي:
     * 1. التحقق من صحة الإدخال لضمان أن معرّف الفئة ومعرّف العملة موجودان وصحيان في قاعدة البيانات.
     * 2. حساب رصيد العملاء من خلال سندات الرصيد الافتتاحي المتعلقة بالفئة المحددة والعملة المحددة.
     * 3. حساب رصيد الموردين باستخدام نفس الطريقة المتبعة في حساب رصيد العملاء.
     * 4. العثور على الفئة المحددة وكل الفئات الفرعية التابعة لها.
     * 5. حساب رصيد الفواتير الخاصة بالفترة الأولى المتعلقة بالفئة المحددة والفئات الفرعية التابعة لها.
     * 6. حساب نفقات الشركاء المتعلقة بالفئة المحددة والعملة المحددة.
     * 7. حساب رأس المال عن طريق جمع رصيد العملاء ورصيد الفواتير للفترة الأولى وطرح رصيد الموردين ونفقات الشركاء.
     * 8. إعداد البيانات وإرجاعها كاستجابة للطلب مع رسالة نجاح.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function filter(Request $request)
    {
        // التحقق من صحة الإدخال والتحقق من وجود القيم المطلوبة
        $validator = Validator::make($request->all(), [
            'category_id' => 'required|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
        ]);

        // إذا فشل التحقق من صحة الإدخال، إرجاع رسالة خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استرجاع معرّفات الفئة والعملات من الطلب
        $categoryId = $request->input('category_id');
        $currencyId = $request->input('currency_id');

        // حساب رصيد العملاء/الموردين من خلال الحصول على سندات الرصيد الافتتاحي
        // والتي تحتوي على عملاء/موردين يكونون في الفئة المحددة وعملتهم هي العملة المحددة
        // كما يجب أخذ تحويل مبالغ السندات في الحسبان إذا كانت العملة مختلفة عن العملة المحددة
        $customersbalance = 0;
        $customersOpeningBonds = OpeningBalanceBond::whereHas('Customer', function ($query) use ($categoryId, $currencyId) {
            $query->where('category_id', $categoryId);
            $query->where('currency_id', $currencyId);
        })->get();

        // حساب رصيد العملاء
        foreach ($customersOpeningBonds as $bond) {
            if (!empty($bond->debtor)) {
                $customersbalance += $this->convertBondCurrency($bond, 'OpeningBalanceBond', $currencyId);
            } else {
                $customersbalance -= $this->convertBondCurrency($bond, 'OpeningBalanceBond', $currencyId);
            }
        }

        $suppliersbalance = 0;
        $suppliersOpeningBonds = OpeningBalanceBond::whereHas('Supplier', function ($query) use ($categoryId, $currencyId) {
            $query->where('category_id', $categoryId);
            $query->where('currency_id', $currencyId);
        })->get();

        // حساب رصيد الموردين
        foreach ($suppliersOpeningBonds as $bond) {
            if (!empty($bond->debtor)) {
                $suppliersbalance += $this->convertBondCurrency($bond, 'OpeningBalanceBond', $currencyId);
            } else {
                $suppliersbalance -= $this->convertBondCurrency($bond, 'OpeningBalanceBond', $currencyId);
            }
        }

        // العثور على الفئة المحددة وكل الفئات الفرعية التابعة لها
        $category = Category::find($categoryId);
        $childCategories = $category->allChildren()->pluck('id')->toArray();
        $childCategories[] = $categoryId;

        // حساب رصيد الفواتير الخاصة بالفترة الأولى
        $firstTermBalance = FirstTermInvoice::where('currency_id', $currencyId)
            ->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            })
            ->sum('total_net_price');

        // حساب نفقات الشركاء
        $partnersExpenses = PartnersExpensesBond::where('currency_id', $currencyId)
            ->where('category_id', $categoryId)
            ->sum('amount');

        // حساب رأس المال
        $capital = ($customersbalance + $firstTermBalance) - ($suppliersbalance + $partnersExpenses);

        // إعداد البيانات لإرجاعها كاستجابة للطلب
        $data = [
            'customer_balances' => $customersbalance,
            'first_term_invoices_balances' => $firstTermBalance,
            'capital' => $capital,
            'supplier_balances' => $suppliersbalance,
            'partners_expenses' => $partnersExpenses,
        ];

        // إرجاع الاستجابة بالبيانات المحسوبة مع رسالة نجاح
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

}
