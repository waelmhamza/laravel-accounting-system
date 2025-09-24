<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Exports\StorehouseEqualityExport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\PriceType;
use App\Models\Product;
use App\Models\Storehouse;
use App\Models\StorehouseEquality;
use App\Models\StorehouseEqualityProduct;
use App\Models\Unit;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use PDF;
use Illuminate\Support\Facades\DB;

class StorehouseEqualityController extends Controller
{
    use ApiResponseTrait,
        InvoicesTrait, // استدعاء هذا الكلاس من أجل التعامل مع عمليات الفواتير
        ServicesTrait; // أما هذا الكلاس من أجل عمليات البي دي إف و التيليغرام

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Storehouse Equalities View Storehouse Equalities', ['only' => ['index']]);
        $this->middleware('permission:Storehouse Equalities View Storehouse Equality By ID', ['only' => ['show']]);
        $this->middleware('permission:Storehouse Equalities Add Storehouse Equality', ['only' => ['store']]);
        $this->middleware('permission:Storehouse Equalities Edit Storehouse Equality', ['only' => ['update']]);
        $this->middleware('permission:Storehouse Equalities Edit Storehouse Equality|Storehouse Equalities Add Storehouse Equality', ['only' => ['resourceData', 'viewProducts']]);
        $this->middleware('permission:Storehouse Equalities Archive Storehouse Equality', ['only' => ['delete']]);
        $this->middleware('permission:Storehouse Equalities View Archived Storehouse Equalities', ['only' => ['trashedStorehouseEqualities']]);
        $this->middleware('permission:Storehouse Equalities Restore Storehouse Equality', ['only' => ['restore']]);
        $this->middleware('permission:Storehouse Equalities Delete Storehouse Equality', ['only' => ['forceDelete']]);
        $this->middleware('permission:Storehouse Equalities Export Storehouse Equality', ['only' => ['export']]);
        $this->middleware('permission:Storehouse Equalities PDF Storehouse Equality', ['only' => ['downloadPdf']]);
    }

    /**
     * استرجاع جميع فواتير التسوبة الجردية مع إمكانية تصفية البيانات حسب البحث.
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

        // استقبال البيانات المرسلة في الطلب، مثل رمز البحث، التاريخ واسم المستودع
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchStorehouse = $request->input('storehouse');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بناء الاستعلام للحصول على فواتير جرد المستودع مع بيانات المستودعات الموافقة لكل واحدة
        $query = StorehouseEquality::with([
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'priceType' => function ($query) {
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
                $q->orWhere('code', 'like', '%' . $searchCode . '%'); // البحث برمز الفاتورة
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الفاتورة
            }
            if (!empty($searchCurrency)) {
                $q->orWhereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%'); // البحث بإسم العملة
                });
            }
            if (!empty($searchStorehouse)) {
                $q->orWhereHas('storehouse', function ($query) use ($searchStorehouse) {
                    $query->where('name', 'like', '%' . $searchStorehouse . '%'); // البحث بإسم المستودع
                });
            }
        });

        // جلب الفواتير الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $storehouseEqualities = $query->paginate(50);

        // إرجاع الرد بالبيانات الناتجة مع رسالة نجاح
        return $this->apiResponse($storehouseEqualities, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * استعلام عن بيانات الموراد
     * 
     * هذه الوظيفة تقوم بجلب بيانات الموراد المختلفة من قواعد البيانات وتقسيمها للعرض.
     * تشمل هذه البيانات: أنواع الأسعار، العملات، المستودعات، المنتجات.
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

        $pricesTypes = PriceType::get();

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
            'pricesTypes' => $pricesTypes,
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
            'note' => 'nullable|string|max:4096',
            'percent_discount' => 'nullable|numeric',
            'const_discount' => 'nullable|numeric|between:-999999999.999,999999999.999',
            'total_net_price' => 'required|numeric|between:-99999999999999.999,99999999999999.999',
            'total_net_price_name' => 'required|string|max:255',
            'price_type_id' => 'required|exists:price_types,id',
            'currency_id' => 'required|exists:currencies,id',
            'storehouse_id' => 'required|exists:storehouses,id',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.quantity' => ['required', 'numeric', 'regex:/^-?\d+(\.\d{1,3})?$/'],
            'products.*.percent_discount' => 'nullable|numeric',
            'products.*.net_price' => 'required|numeric|between:-99999999999999.999,99999999999999.999',
            'products.*.note' => 'nullable|string|max:255',

            'converted_form_stocktaking' => 'nullable|boolean',
            // مصفوفة أسعار الصرف مطلوبة و يجب أن يحتوي كل عنصر منها معرف عملة و قيمة الصرف 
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

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        DB::beginTransaction();

        try {
        // استخراج بيانات المنتجات من الطلب
        $products = $request->input('products');

        // التحقق من صحة إجمالي سعر الفاتورة الصافي
        // if (!$this->validateTotalNetPrice($products, $request['percent_discount'], $request['const_discount'], $request['total_net_price'])) {
        //     return $this->apiResponse(null, 'حدث خطأ في حساب مجموع صافي قلم الفاتورة!!', 403);
        // }

        $requestData = $request->all();

        //إسناد معرف المستخدم الذي يقوم بإنشاء الفاتورة إلى البيانات الواردة
        $requestData['created_by'] = auth()->user()->id;

        if ( in_array('converted_form_stocktaking',$requestData)&& $requestData['converted_form_stocktaking'] == true) {
            $requestData['converted_by'] = auth()->user()->id;
        }

        // إنشاء سجل فاتورة تسوية جردية جديد باستخدام البيانات المحققة
        $storehouseEquality = StorehouseEquality::create($requestData);

        // معالجة أسعار الصرف
        $this->handleExchanges($request, $storehouseEquality->id, 'StorehouseEquality');


        // لكل منتج في الطلب، قم بإنشاء سجل منتج فاتورة تسوية جردية جديد
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'storehouse_equality_id' => $storehouseEquality->id,
                    'product_id' => $product['product_id'],
                    'price' => $product['price'],
                    'quantity' => $product['quantity'],
                    'percent_discount' => $product['percent_discount'],
                    'net_price' => $product['net_price'],
                    'note' => $product['note'],
                ];
            }
            StorehouseEqualityProduct::insert($productsData);

            $this->handleAvgPrice($storehouseEquality->products);

        // إنشاء ملف بي دي إف لفاتورة التسوية الجردية
        $this->storehouseEqualityPDF($storehouseEquality->id, 'store');
        DB::commit();
        // إرجاع استجابة ناجحة مع بيانات فاتورة التسوية جردية المنشأة
        return $this->apiResponse($storehouseEquality, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * استعراض بيانات فاتورة التسوية الجردية.
     *
     * يقوم هذا التابع بجلب بيانات فاتورة التسوية الجردية بناءً على معرف الفاتورة المحدد.
     *
     * @param int $id معرف فاتورة التسوية الجردية
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات فاتورة التسوية الجردية، أو رسالة خطأ إذا لم يتم العثور على الفاتورة
     */
    public function show($id)
    {
        // جلب بيانات فاتورة التسوية الجردية مع العلاقات
        $storehouseEquality = StorehouseEquality::with([
            // استعلام لجلب بيانات نوع السعر واختيار الحقول المطلوبة فقط
            'priceType' => function ($query) {
                $query->select('id', 'name');
            },
            // استعلام لجلب بيانات العملة واختيار الحقول المطلوبة فقط
            'currency' => function ($query) {
                $query->select('id', 'name', 'type');
            },
            // استعلام لجلب بيانات المستودع واختيار الحقول المطلوبة فقط
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'convertedBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'exchanges',
        ])->find($id);

        $exchanges = $storehouseEquality->exchanges;
        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['invoicesable_type']);
            unset($exchange['invoicesable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        // إذا لم يتم العثور على فاتورة التسوية الجردية، قم بإرجاع رد برسالة خطأ
        if (!$storehouseEquality) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $products = $storehouseEquality->products()
            ->select('products.id', 'products.name', 'products.unit_id')
            ->with(['unit:id,name', 'category:id,name'])
            ->paginate(50);

        $storehouseEquality['products'] = $products;

        // إرجاع استجابة ناجحة مع بيانات فاتورة التسوية الجردية المطلوبة
        return $this->apiResponse($storehouseEquality, MessageConstants::SHOW_SUCCESS, 200);
    }



    /**
     * تحديث بيانات فاتورة التسوية الجردية.
     *
     * يستخدم هذا التابع لتحديث بيانات فاتورة التسوية الجردية بناءً على معرف الفاتورة المحدد.
     *
     * @param \Illuminate\Http\Request $request الطلب الوارد
     * @param int $id معرف فاتورة التسوية الجردية التي سيتم تحديثها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات الفاتورة المحدثة أو رسالة خطأ إذا فشل التحديث
     */
    public function update(Request $request, $id)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'note' => 'nullable|string|max:4096',
            'percent_discount' => 'nullable|numeric',
            'const_discount' => 'nullable|numeric|between:-999999999.999,999999999.999',
            'total_net_price' => 'nullable|numeric|between:-99999999999999.999,99999999999999.999',
            'total_net_price_name' => 'required|string|max:255',
            'price_type_id' => 'required|exists:price_types,id',
            'currency_id' => 'required|exists:currencies,id',
            'storehouse_id' => 'required|exists:storehouses,id',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.quantity' => ['required', 'numeric', 'regex:/^-?\d+(\.\d{1,3})?$/'],
            'products.*.percent_discount' => 'nullable|numeric',
            'products.*.net_price' => 'required|numeric|between:-99999999999999.999,99999999999999.999',
            'products.*.note' => 'nullable|string|max:255',

            // مصفوفة أسعار الصرف مطلوبة و يجب أن يحتوي كل عنصر منها معرف عملة و قيمة الصرف 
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

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // العثور على فاتورة التسوية الجردية بناءً على المعرف المحدد
        $storehouseEquality = StorehouseEquality::find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$storehouseEquality) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();

        try {
            // استخراج بيانات المنتجات من الطلب
            $products = $request->input('products');

            // التحقق من صحة إجمالي سعر الفاتورة الصافي
            // if (!$this->validateTotalNetPrice($products, $request['percent_discount'], $request['const_discount'], $request['total_net_price'])) {
            //     return $this->apiResponse(null, 'حدث خطأ في حساب مجموع صافي قلم الفاتورة!!', 403);
            // }

            // تحديث سجل تاريخ التحديث في فاتورة التسوية الجردية
            $updateHistory = $storehouseEquality->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $storehouseEquality->update_history = $updateHistory;

            if (isset($request['percent_discount'])) {
                $storehouseEquality->percent_discount = null;
            } elseif (isset($request['const_discount'])) {
                $storehouseEquality->const_discount = null;
            }

            // تحديث بيانات فاتورة التسوية الجردية باستخدام البيانات الواردة في الطلب
            $storehouseEquality->update($request->all());


            // معالجة أسعار الصرف
            $this->handleExchanges($request, $storehouseEquality->id, 'StorehouseEquality');

            // إزالة جميع المنتجات المرتبطة بفاتورة التسوية الجردية القديمة
            $storehouseEquality->products()->detach();

            // إضافة المنتجات الجديدة إلى فاتورة التسوية الجردية
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'storehouse_equality_id' => $storehouseEquality->id,
                    'product_id' => $product['product_id'],
                    'price' => $product['price'],
                    'quantity' => $product['quantity'],
                    'percent_discount' => $product['percent_discount'],
                    'net_price' => $product['net_price'],
                    'note' => $product['note'],
                ];
            }
            StorehouseEqualityProduct::insert($productsData);

            $this->handleAvgPrice($storehouseEquality->products);

            // إذا تم تحديث فاتورة التسوية الجردية بنجاح
            if ($storehouseEquality) {

                // إنشاء ملف بي دي إف لفاتورة التسوية الجردية المحدثة
                $this->storehouseEqualityPDF($storehouseEquality->id, 'update');
                DB::commit();
                // إرجاع استجابة ناجحة مع بيانات فاتورة التسوية الجردية المحدثة
                return $this->apiResponse($storehouseEquality, MessageConstants::UPDATE_SUCCESS, 200); // 
            }

            // إذا فشل تحديث فاتورة التسوية الجردية، قم بإرجاع رسالة خطأ
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400); // 
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * أرشفة فاتورة التسوية الجردية.
     *
     * يقوم هذا التابع بأرشفة فاتورة التسوية الجردية بناءً على معرف الفاتورة المحدد.
     *
     * @param int $id معرف فاتورة التسوية الجردية التي سيتم حذفها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تمت أرشفة الفاتورة بنجاح، ورسالة خطأ إذا فشلت الأرشفة
     */
    public function delete($id)
    {
        // العثور على فاتورة التسوية الجردية بناءً على المعرف المحدد
        $storehouseEquality = StorehouseEquality::find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$storehouseEquality) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // أرشفة فاتورة التسوية الجردية
        $storehouseEquality->delete();

        // معالجة متوسط سعر الشراء لمواد الفاتورة عند الحذف
        $this->handleAvgPrice($storehouseEquality->products);

        // إذا تمت أرشفة فاتورة التسوية الجردية بنجاح
        if ($storehouseEquality) {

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
    public function trashedStorehouseEqualities(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استقبال البيانات المرسلة في الطلب، مثل رمز البحث، التاريخ واسم المستودع
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchStorehouse = $request->input('storehouse');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');


        // بناء الاستعلام للحصول على فواتير جرد المستودع مع بيانات المستودعات الموافقة لكل واحدة
        $query = StorehouseEquality::with([
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'priceType' => function ($query) {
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
                $q->orWhere('code', 'like', '%' . $searchCode . '%'); // البحث برمز الفاتورة
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الفاتورة
            }
            if (!empty($searchCurrency)) {
                $q->orWhereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%'); // البحث بإسم العملة
                });
            }
            if (!empty($searchStorehouse)) {
                $q->orWhereHas('storehouse', function ($query) use ($searchStorehouse) {
                    $query->where('name', 'like', '%' . $searchStorehouse . '%'); // البحث بإسم المستودع
                });
            }
        });

        // جلب الفواتير الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $storehouseEqualities = $query->onlyTrashed()->paginate(50);

        // إرجاع الرد بالبيانات الناتجة مع رسالة نجاح
        return $this->apiResponse($storehouseEqualities, MessageConstants::INDEX_SUCCESS, 200);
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
        $storehouseEquality = StorehouseEquality::onlyTrashed()->find($id);

        // التحقق مما إذا كانت الفاتورة المؤرشفة موجودة
        if (!$storehouseEquality) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // استعادة الفاتورة المؤرشفة
        $storehouseEquality->restore();

        // معالجة متوسط سعر الشراء لمواد الفاتورة عند الاستعادة
        $this->handleAvgPrice($storehouseEquality->products);

        // إرجاع رد الاستجابة بنجاح الاستعادة
        return $this->apiResponse($storehouseEquality, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * حذف دائم لفاتورة التسوية الجردية.
     *
     * يقوم هذا التابع بحذف فاتورة التسوية الجردية بشكل دائم (بدون إمكانية استرجاعها) بناءً على معرف الفاتورة المحدد.
     *
     * @param int $id معرف فاتورة التسوية الجردية التي سيتم حذفها بشكل دائم
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تم حذف الفاتورة بشكل دائم 
     */
    public function forceDelete($id)
    {
        // العثور على فاتورة التسوية الجردية (حتى المحذوفة) بناءً على المعرف المحدد
        $storehouseEquality = StorehouseEquality::onlyTrashed()->find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$storehouseEquality) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف ملف ال بي دي إف لفاتورة التسوية الجردية قبل حذفها بشكل دائم
        $this->storehouseEqualityPDF($storehouseEquality->id, 'forceDelete');

        // حذف فاتورة التسوية الجردية بشكل دائم
        $storehouseEquality->forceDelete();

        $storehouseEquality->exchanges()->delete();

        // إرجاع استجابة ناجحة بعد حذف الفاتورة بشكل دائم
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

    /**
     * تصدير فاتورة التسوية الجردية إلى ملف إكسل.
     *
     * @param int $id معرف الفاتورة
     * @return \Illuminate\Http\Response|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function export($id)
    {
        // البحث عن فاتورة التسوية الجردية باستخدام المعرف
        $storehouseEquality = StorehouseEquality::find($id);

        // إنشاء تجميع للمنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $storehouseEquality->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // التحقق مما إذا كانت فاتورة التسوية الجردية موجودة
        if (!$storehouseEquality) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تنزيل ملف إكسل لتصدير فاتورة التسوية الجردية
        return Excel::download(new StorehouseEqualityExport($storehouseEquality, $unitCounts), 'storehouse_equality_number_' . $storehouseEquality->code . '_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * تنزيل ملف بي دي إف لفاتورة التسوية الجردية.
     *
     * @param int $id معرف فاتورة التسوية الجردية التي يجب تنزيلها.
     * @return \Illuminate\Http\Response
     */
    public function downloadPdf($id)
    {
        // العثور على فاتورة التسوية الجردية باستخدام معرفها
        $storehouseEquality = StorehouseEquality::find($id);

        // التحقق من وجود فاتورة التسوية الجردية
        if (!$storehouseEquality) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب العدد الإجمالي لكل وحدة
        $unitCounts = $storehouseEquality->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز كيو آر لرابط فاتورة التسوية الجردية
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/storehouseEqualities/details/' . $storehouseEquality->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // تجهيز البيانات التي ستمرر إلى قالب ال بي دي إف
        $data = [
            'storehouseEquality' => $storehouseEquality,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
        ];

        $html = view('pdf.storehouseEquality', $data)->render();
        $pdf = $this->pdf($html, 'storehouse_Equality');
        return $pdf;
    }

    // __________ هذا التابع من أجل جلب المواد أثناء إنشاء فاتورة تسوية جردية مع إمكانية الفلترة. __________

    public function viewProducts(Request $request)
    {
        $searchName = $request->input('name');
        $searchCode = $request->input('code');
        $searchCategory = $request->input('category');
        $searchCurrency = $request->input('currency');
        $searchBarcode = $request->input('barcode');
        $searchDescription = $request->input('description');
        $searchModel = $request->input('model');

        $query = Product::with([
            'category' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',
            'unit',
            'price',
            'images',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        if (!empty($searchName) || !empty($searchCode) || !empty($searchCategory) || !empty($searchCurrency) || !empty($searchBarcode) || !empty($searchDescription) || !empty($searchModel)) {
            $query->where(function ($q) use ($searchName, $searchCode, $searchCategory, $searchCurrency, $searchBarcode, $searchDescription, $searchModel) {
                if (!empty($searchName)) {
                    $q->orWhere('name', 'like', '%' . $searchName . '%');
                }
                if (!empty($searchCode)) {
                    $q->orWhere('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchCategory)) {
                    $q->orWhereHas('category', function ($query) use ($searchCategory) {
                        $query->where('name', 'like', '%' . $searchCategory . '%');
                    });
                }
                if (!empty($searchCurrency)) {
                    $q->orWhereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
                if (!empty($searchBarcode)) {
                    $q->orWhere('barcode', 'like', '%' . $searchBarcode . '%');
                }
                if (!empty($searchDescription)) {
                    $q->orWhere('description', 'like', '%' . $searchDescription . '%');
                }
                if (!empty($searchModel)) {
                    $q->orWhere('model', 'like', '%' . $searchModel . '%');
                }
            });
        }

        $products = $query->paginate(50);

        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }
}
