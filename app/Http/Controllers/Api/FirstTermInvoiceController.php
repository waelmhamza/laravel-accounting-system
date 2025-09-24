<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Exports\FirstTermInvoiceExport;
use App\Http\Controllers\Controller;
use App\Imports\FirstTermProductsInvoiceImport;
use App\Imports\FirstTermProductsProcessing;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\FirstTermInvoice;
use App\Models\FirstTermInvoiceProduct;
use App\Models\Product;
use App\Models\Storehouse;
use App\Models\Unit;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use PDF;
use Exception;
use Illuminate\Support\Facades\DB;
class FirstTermInvoiceController extends Controller
{
    use ApiResponseTrait,
        InvoicesTrait, // استدعاء هذا الكلاس من أجل التعامل مع عمليات الفواتير الأربعة
        ServicesTrait, // أما هذا الكلاس من أجل عمليات البي دي إف و التيليغرام
        resourceDataTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role'); // التحقق مما إذا كان حساب المستخدم غير نشط أو مجمد

        $this->middleware('permission:First Term Invoices View First Term Invoices', ['only' => ['index']]);
        $this->middleware('permission:First Term Invoices View First Term Invoice By ID', ['only' => ['show']]);
        $this->middleware('permission:First Term Invoices Add First Term Invoice', ['only' => ['store']]);
        $this->middleware('permission:First Term Invoices Edit First Term Invoice', ['only' => ['update']]);
        $this->middleware('permission:First Term Invoices Add First Term Invoice|First Term Invoices Edit First Term Invoice', ['only' => ['resourceData', 'viewProducts']]);
        $this->middleware('permission:First Term Invoices Archive First Term Invoice', ['only' => ['delete']]);
        $this->middleware('permission:First Term Invoices View Archived First Term Invoices', ['only' => ['trashedInvoices']]);
        $this->middleware('permission:First Term Invoices Restore First Term Invoice', ['only' => ['restore']]);
        $this->middleware('permission:First Term Invoices Delete First Term Invoice', ['only' => ['forceDelete']]);
        $this->middleware('permission:First Term Invoices Export First Term Invoice', ['only' => ['export']]);
        $this->middleware('permission:First Term Invoices PDF First Term Invoice', ['only' => ['downloadPDF']]);
    }

    /**
     * استرجاع جميع فواتير بضاعة أول مدة مع إمكانية تصفية البيانات حسب البحث.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استقبال البيانات المرسلة في الطلب، مثل رمز البحث، التاريخ، الحالة، اسم الزبون واسم المستودع
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchStorehouse = $request->input('storehouse');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بناء الاستعلام للحصول على فواتير بضاعة أول مدة مع بيانات المستودعات
        $query = FirstTermInvoice::with([
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        // إضافة شروط البحث إلى الاستعلام
        $query->where(function ($q) use ($searchCode, $searchDate, $searchStorehouse, $searchCurrency, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز الفاتورة
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الفاتورة
            }
            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%'); // البحث بإسم الزبون
                });
            }
            if (!empty($searchStorehouse)) {
                $q->whereHas('storehouse', function ($query) use ($searchStorehouse) {
                    $query->where('name', 'like', '%' . $searchStorehouse . '%'); // البحث بإسم المستودع
                });
            }
        });

        // جلب الفواتير الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $firstTermInvoices = $query->paginate(50);

        // إرجاع الرد بالبيانات الناتجة مع رسالة نجاح
        return $this->apiResponse($firstTermInvoices, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * استعلام عن بيانات الموراد
     * 
     * هذه الوظيفة تقوم بجلب بيانات الموراد المختلفة من قواعد البيانات وتقسيمها للعرض.
     * تشمل هذه البيانات: الزبائن، أنواع الأسعار، العملات، الصناديق، المستودعات، آخر سعر صرف، آخر سعر للصرف في البورصة، التثبيتات، المنتجات، والمستخدمين المسؤولين عن تحويل الأموال.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $branchId = $request->query('branch_id');

        $currencies = Currency::get();
        $categories = Category::get();

        $storehouses = Storehouse::when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get();
        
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
            'currencies' => $currencies,
            'categories' => $categories,
            'storehouses' => $storehouses,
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
            'note' => 'nullable|string|max:4096',
            'percent_discount' => 'nullable|numeric',
            'const_discount' => 'nullable|numeric|between:-999999999.999,999999999.999',
            'total_net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'total_net_price_name' => 'required|string|max:255',
            'currency_id' => 'required|exists:currencies,id',
            'storehouse_id' => 'required|exists:storehouses,id',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'products.*.percent_discount' => 'nullable|numeric',
            'products.*.net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.note' => 'nullable|string|max:255',
            'branch_id' => 'required|exists:branches,id',
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استخراج بيانات المنتجات من الطلب
        $products = $request->input('products');
        DB::beginTransaction();
        try {
        // التحقق من صحة إجمالي سعر الفاتورة الصافي
        // if (!$this->validateTotalNetPrice($products, $request['percent_discount'], $request['const_discount'], $request['total_net_price'])) {
        //     return $this->apiResponse(null, 'حدث خطأ في حساب مجموع صافي قلم الفاتورة!!', 403);
        // }

        $requestData = $request->all();

        //إسناد معرف المستخدم الذي يقوم بإنشاء الفاتورة إلى البيانات الواردة
        $requestData['created_by'] = auth()->user()->id;

        // إنشاء سجل فاتورة بضاعة أول مدة جديد باستخدام البيانات المحققة
        $firstTermInvoice = FirstTermInvoice::create($requestData);

        // إذا فشل إنشاء فاتورة بضاعة أول مدة, قم بإرجاع رد خطأ
        if (!$firstTermInvoice) {
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        }

        // معالجة أسعار الصرف
        $this->handleExchanges($request, $firstTermInvoice->id, 'FirstTermInvoice');

        // لكل منتج في الطلب، قم بإنشاء سجل منتج فاتورة بضاعة أول مدة جديد
        $productsData = [];
        foreach ($products as $product) {
            $productsData[] = [
                'first_term_invoice_id' => $firstTermInvoice->id,
                'product_id' => $product['product_id'],
                'price' => $product['price'],
                'quantity' => $product['quantity'],
                'percent_discount' => $product['percent_discount'],
                'net_price' => $product['net_price'],
                'note' => $product['note'],
            ];
        }

        FirstTermInvoiceProduct::insert($productsData);

        $this->handleAvgPrice($firstTermInvoice->products);

        // إنشاء ملف بي دي إف لفاتورة بضاعة أول مدة
        $this->firstTermInvoicePDF($firstTermInvoice->id, 'store');
            DB::commit();

        // إرجاع استجابة ناجحة مع بيانات فاتورة بضاعة أول مدة المنشأة
        return $this->apiResponse($firstTermInvoice, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * استعراض بيانات فاتورة بضاعة أول مدة.
     *
     * يقوم هذا التابع بجلب بيانات فاتورة بضاعة أول مدة بناءً على معرف الفاتورة المحدد.
     *
     * @param int $id معرف فاتورة بضاعة أول مدة
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات فاتورة بضاعة أول مدة. أو رسالة خطأ إذا لم يتم العثور على الفاتورة
     */
    public function show($id)
    {
        // جلب بيانات فاتورة بضاعة أول مدة مع العلاقات
        $firstTermInvoice = FirstTermInvoice::with([
            // استعلام لجلب بيانات العملة واختيار الحقول المطلوبة فقط
            'currency' => function ($query) {
                $query->select('id', 'name', 'type');
            },
            // استعلام لجلب بيانات المستودع واختيار الحقول المطلوبة فقط
            'storehouse' => function ($query) {
                $query->with('branch:id,name')->select('id', 'name', 'branch_id');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'exchanges',
        ])->find($id);

        // إذا لم يتم العثور على فاتورة بضاعة أول مدة قم بإرجاع رد برسالة خطأ
        if (!$firstTermInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $products = $firstTermInvoice->products()
        ->select('products.id', 'products.name', 'products.unit_id')
        ->with(['unit:id,name', 'category:id,name'])
        ->paginate(50);

        $firstTermInvoice['products'] = $products;

        $exchanges = $firstTermInvoice->exchanges;

        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['invoicesable_type']);
            unset($exchange['invoicesable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        // إرجاع استجابة ناجحة مع بيانات فاتورة بضاعة أول مدة المطلوبة
        return $this->apiResponse($firstTermInvoice, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * تحديث بيانات فاتورة بضاعة أول مدة.
     *
     * يستخدم هذا التابع لتحديث بيانات فاتورة بضاعة أول مدة بناءً على معرف الفاتورة المحدد.
     *
     * @param \Illuminate\Http\Request $request الطلب الوارد
     * @param int $id معرف فاتورة بضاعة أول مدة التي سيتم تحديثها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات الفاتورة المحدثة أو رسالة خطأ إذا فشل التحديث
     */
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
            'note' => 'nullable|string|max:4096',
            'percent_discount' => 'nullable|numeric',
            'const_discount' => 'nullable|numeric|between:-999999999.999,999999999.999',
            'total_net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'total_net_price_name' => 'required|string|max:255',
            'currency_id' => 'required|exists:currencies,id',
            'storehouse_id' => 'required|exists:storehouses,id',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'products.*.percent_discount' => 'nullable|numeric',
            'products.*.net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.note' => 'nullable|string|max:255',
            'branch_id' => 'required|exists:branches,id',
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // العثور على فاتورة بضاعة أول مدة بناءً على المعرف المحدد
        $firstTermInvoice = FirstTermInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$firstTermInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // استخراج بيانات المنتجات من الطلب
        $products = $request->input('products');
        DB::beginTransaction();
        try {
        // التحقق من صحة إجمالي سعر الفاتورة الصافي
        // if (!$this->validateTotalNetPrice($products, $request['percent_discount'], $request['const_discount'], $request['total_net_price'])) {
        //     return $this->apiResponse(null, 'حدث خطأ في حساب مجموع صافي قلم الفاتورة!!', 403);
        // }

        // تحديث سجل تاريخ التحديث في فاتورة بضاعة أول مدة
        $updateHistory = $firstTermInvoice->update_history ?? [];

        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];

        $firstTermInvoice->update_history = $updateHistory;

        // تحديث بيانات فاتورة بضاعة أول مدة باستخدام البيانات الواردة في الطلب
        $firstTermInvoice->update($request->all());

        // معالجة أسعار الصرف
        $this->handleExchanges($request, $firstTermInvoice->id, 'FirstTermInvoice');

        // إزالة جميع المنتجات المرتبطة بفاتورة بضاعة أول مدة القديمة
        $firstTermInvoice->products()->detach();

        // إضافة المنتجات الجديدة إلى فاتورة بضاعة أول مدة
        $productsData = [];
        foreach ($products as $product) {
            $productsData[] = [
                'first_term_invoice_id' => $firstTermInvoice->id,
                'product_id' => $product['product_id'],
                'price' => $product['price'],
                'quantity' => $product['quantity'],
                'percent_discount' => $product['percent_discount'],
                'net_price' => $product['net_price'],
                'note' => $product['note'],
            ];
        }

        FirstTermInvoiceProduct::insert($productsData);

        $this->handleAvgPrice($firstTermInvoice->products);

        DB::commit();
        // إذا تم تحديث فاتورة بضاعة أول مدة بنجاح
        if ($firstTermInvoice) {

            // إنشاء ملف بي دي إف لفاتورة بضاعة أول مدة المحدثة
            $this->firstTermInvoicePDF($firstTermInvoice->id, 'update');

            // إرجاع استجابة ناجحة مع بيانات فاتورة بضاعة أول مدة المحدثة
            return $this->apiResponse($firstTermInvoice, MessageConstants::UPDATE_SUCCESS, 200); // 
        }
     
        // إذا فشل تحديث فاتورة بضاعة أول مدة ، قم بإرجاع رسالة خطأ
        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400); // 
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * أرشفة فاتورة بضاعة أول مدة.
     *
     * يقوم هذا التابع بأرشفة فاتورة بضاعة أول مدة بناءً على معرف الفاتورة المحدد.
     *
     * @param int $id معرف فاتورة بضاعة أول مدة التي سيتم حذفها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تمت أرشفة الفاتورة بنجاح، ورسالة خطأ إذا فشلت الأرشفة
     */
    public function delete($id)
    {
        // العثور على فاتورة بضاعة أول مدة بناءً على المعرف المحدد
        $firstTermInvoice = FirstTermInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$firstTermInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();
        try {
            $products = FirstTermInvoiceProduct::where('first_term_invoice_id', $firstTermInvoice->id)->get();
            // التحقق من كميات المنتجات
            $productsValidator = $this->validateProductsQuantities($products, $firstTermInvoice->storehouse_id);
            if (!empty($productsValidator)) {
                // إرجاع الرسالة كجزء من الاستجابة
                return $this->apiResponse(null, 'لا يمكن حذف هذه الفاتورة!', 403);
            }
            // حذف الفاتورة
            $firstTermInvoice->delete();

            // معالجة متوسط سعر الشراء لمواد الفاتورة عند الحذف
            $this->handleAvgPrice($firstTermInvoice->products);

            DB::commit();
            // إرجاع رسالة نجاح
            return $this->apiResponse(null,MessageConstants::DELETE_SUCCESS,200);
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->apiResponse(null, $e->getMessage(), 500);
        }

    }

    public function trashedInvoices(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استقبال البيانات المرسلة في الطلب، مثل رمز البحث، التاريخ، الحالة، اسم الزبون واسم المستودع
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchStorehouse = $request->input('storehouse');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بناء الاستعلام للحصول على فواتير بضاعة أول مدة مع بيانات المستودعات
        $query = FirstTermInvoice::with([
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        // إضافة شروط البحث إلى الاستعلام
        $query->where(function ($q) use ($searchCode, $searchDate, $searchStorehouse, $searchCurrency, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز الفاتورة
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الفاتورة
            }
            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%'); // البحث بإسم الزبون
                });
            }
            if (!empty($searchStorehouse)) {
                $q->whereHas('storehouse', function ($query) use ($searchStorehouse) {
                    $query->where('name', 'like', '%' . $searchStorehouse . '%'); // البحث بإسم المستودع
                });
            }
        });

        // جلب الفواتير الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $firstTermInvoices = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($firstTermInvoices, MessageConstants::INDEX_SUCCESS, 200);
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
        $firstTermInvoice = FirstTermInvoice::onlyTrashed()->find($id);

        // التحقق مما إذا كانت الفاتورة المؤرشفة موجودة
        if (!$firstTermInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // استعادة الفاتورة المؤرشفة
        $firstTermInvoice->restore();

        // معالجة متوسط سعر الشراء لمواد الفاتورة عند الاسترجاع
        $this->handleAvgPrice($firstTermInvoice->products);

        // إرجاع رد الاستجابة بنجاح الاستعادة
        return $this->apiResponse($firstTermInvoice, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * حذف دائم لفاتورة بضاعة أول مدة.
     *
     * يقوم هذا التابع بحذف فاتورة بضاعة أول مدة بشكل دائم (بدون إمكانية استرجاعها) بناءً على معرف الفاتورة المحدد.
     *
     * @param int $id معرف فاتورة بضاعة أول مدة التي سيتم حذفها بشكل دائم
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تم حذف الفاتورة بشكل دائم 
     */
    public function forceDelete($id)
    {
        // العثور على فاتورة بضاعة أول مدة (حتى المحذوفة) بناءً على المعرف المحدد
        $firstTermInvoice = FirstTermInvoice::withTrashed()->find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$firstTermInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف ملف ال بي دي إف لفاتورة بضاعة أول مدة قبل حذفها بشكل دائم
        $this->firstTermInvoicePDF($firstTermInvoice->id, 'forceDelete');

        // حذف  أسعار العملات الفاتورة
        $firstTermInvoice->exchanges()->delete();

        // حذف فاتورة بضاعة أول مدة بشكل دائم
        $firstTermInvoice->forceDelete();

        // إرجاع استجابة ناجحة بعد حذف الفاتورة بشكل دائم
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

    /**
     * تصدير فاتورة بضاعة أول مدة إلى ملف إكسل.
     *
     * @param int $id معرف الفاتورة
     * @return \Illuminate\Http\Response|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function export($id)
    {
        // البحث عن فاتورة بضاعة أول مدة باستخدام المعرف
        $firstTermInvoice = FirstTermInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$firstTermInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء تجميع للمنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $firstTermInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::select('name')->find($unitId);

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // التحقق مما إذا كانت فاتورة بضاعة أول مدة موجودة
        if (!$firstTermInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تنزيل ملف إكسل لتصدير فاتورة بضاعة أول مدة
        return Excel::download(new FirstTermInvoiceExport($firstTermInvoice, $unitCounts), 'first_term_invoice_number_' . $firstTermInvoice->code . '_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * تنزيل ملف بي دي إف لفاتورة بضاعة أول مدة.
     *
     * @param int $id معرف فاتورة بضاعة أول مدة التي يجب تنزيلها.
     * @return \Illuminate\Http\Response
     */
    public function downloadPDF($id)
    {
        // العثور على فاتورة بضاعة أول مدة باستخدام معرفها
        $firstTermInvoice = FirstTermInvoice::find($id);

        // التحقق من وجود فاتورة بضاعة أول مدة
        if (!$firstTermInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب العدد الإجمالي لكل وحدة
        $unitCounts = $firstTermInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::select('name')->find($unitId);

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز كيو آر لرابط فاتورة بضاعة أول مدة
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/trade-reports/first-and-last-term/firstTermInvoices/details/' . $firstTermInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // تجهيز البيانات التي ستمرر إلى قالب ال بي دي إف
        $data = [
            'firstTermInvoice' => $firstTermInvoice,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
        ];




        $html = view('pdf.firstTermInvoice', $data)->render();
        $pdf = $this->pdf($html, 'first_Term_Invoice');
        return $pdf;

    }


    public function processExcel(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'excel_file' => 'required|file|mimes:xlsx,xls',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $file = $request->file('excel_file');

        try {
            $import = new FirstTermProductsProcessing();
            Excel::import($import, $file);

            $notExisted = $import->getNotExistedProducts();

            if (!empty($notExisted)) {
                return $this->apiResponse($notExisted, 'بعض المنتجات غير موجودة', 400);
            }

            $products = $import->getProducts();

            if (!empty($products)) {
                return $this->apiResponse($products, MessageConstants::QUERY_EXECUTED, 200);
            }
        } catch (\Exception $e) {
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    // __________ هذا التابع من أجل جلب المواد أثناء إنشاء فاتورة بضاعة أول مدة مع إمكانية الفلترة. __________

    public function viewProducts(Request $request)
    {
        $products = $this->getProducts($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

}
