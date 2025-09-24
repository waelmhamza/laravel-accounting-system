<?php

namespace App\Http\Controllers\Api;

use App\Constants\FileTypeConstants;
use App\Constants\MessageConstants;
use App\Exports\ReturnSaleInvoiceExport;
use App\Exports\ReturnSaleInvoicesExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\BoxReportController;
use App\Mail\ReturnSaleInvoiceMail;
use App\Models\Box;
use App\Models\Category;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\Guide;
use App\Models\pdfForm;
use App\Models\PdfFormA6;
use App\Models\PriceType;
use App\Models\Product;
use App\Models\ReturnSaleInvoice;
use App\Models\ReturnSaleInvoiceFile;
use App\Models\ReturnSaleInvoiceProduct;
use App\Models\SaleInvoice;
use App\Models\StockExchange;
use App\Models\Storehouse;
use App\Models\Tathbeet;
use App\Models\Unit;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\NotificationsTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use PDF;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ReturnSaleInvoiceController extends Controller
{
    use ApiResponseTrait,
        resourceDataTrait,
        InvoicesTrait, // استدعاء هذا الكلاس من أجل التعامل مع عمليات الفواتير الأربعة
        ServicesTrait, // أما هذا الكلاس من أجل عمليات البي دي إف و التيليغرام
        NotificationsTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Return Sale Invoices View Return Sale Invoices', ['only' => ['index']]);
        $this->middleware('permission:Return Sale Invoices View Return Sale Invoice By ID', ['only' => ['show']]);
        $this->middleware('permission:Return Sale Invoices Add Return Sale Invoice', ['only' => ['store']]);
        $this->middleware('permission:Return Sale Invoices Edit Return Sale Invoice', ['only' => ['update']]);
        $this->middleware('permission:Return Sale Invoices Edit Return Sale Invoice|Return Sale Invoices Add Return Sale Invoice', ['only' => ['resourceData', 'viewCustomers', 'viewTathbeets', 'viewProducts', 'validateTathbeetById']]);
        $this->middleware('permission:Return Sale Invoices Archive Return Sale Invoice', ['only' => ['delete']]);
        $this->middleware('permission:Return Sale Invoices View Archived Return Sale Invoices', ['only' => ['trashedReturnSaleInvoices']]);
        $this->middleware('permission:Return Sale Invoices Restore Return Sale Invoice', ['only' => ['restore']]);
        $this->middleware('permission:Return Sale Invoices Delete Return Sale Invoice', ['only' => ['forceDelete']]);
        $this->middleware('permission:Return Sale Invoices Export Return Sale Invoice', ['only' => ['export']]);
        $this->middleware('permission:Return Sale Invoices Export Return Sale Invoices', ['only' => ['exportAll']]);
        $this->middleware('permission:Return Sale Invoices Email Return Sale Invoice', ['only' => ['email']]);
        $this->middleware('permission:Return Sale Invoices PDF Return Sale Invoice', ['only' => ['downloadPdf']]);
        $this->middleware('permission:Return Sale Invoices WhatsApp Return Sale Invoice', ['only' => ['whatsapp']]);
    }

    /**
     * استرجاع جميع فواتير مرتجع البيع مع إمكانية تصفية البيانات حسب البحث.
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
        $searchStatus = $request->input('status');
        $searchCustomer = $request->input('customer');
        $searchStorehouse = $request->input('storehouse');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');


        // بناء الاستعلام للحصول على فواتير مرتجع البيع مع بيانات الزبائن المستودعات
        $query = ReturnSaleInvoice::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',
        ]);

        // إضافة شروط البحث إلى الاستعلام
        $query->where(function ($q) use ($searchCode, $searchDate, $searchStatus, $searchCustomer, $searchStorehouse, $searchCurrency, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز الفاتورة
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الفاتورة
            }
            if (!empty($searchStatus)) {
                $q->where('status', 'like', '%' . $searchStatus . '%'); // البحث بحالة الفاتورة
            }
            if (!empty($searchCustomer)) {
                $q->whereHas('customer', function ($query) use ($searchCustomer) {
                    $query->where('name', 'like', '%' . $searchCustomer . '%'); // البحث بإسم الزبون
                });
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
        $returnSaleInvoices = $query->paginate(50);

        // إرجاع الرد بالبيانات الناتجة مع رسالة نجاح
        return $this->apiResponse($returnSaleInvoices, MessageConstants::INDEX_SUCCESS, 200);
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

        $pricesTypes = PriceType::get();

        $currencies = Currency::get();
        $categories = Category::get();

        $boxes = $this->getBoxesWithBalances($branchId);

        $storehouses = Storehouse::when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get();

        // جلب آخر سعر صرف في البورصة وتحديده
        $lastStockExchange = StockExchange::select('value')->latest()->first();

        $guides = Guide::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
        ])->get();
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
            'boxes' => $boxes,
            'storehouses' => $storehouses,
            'lastStockExchange' => $lastStockExchange,
            'exchanges' => $exchanges,
            'guides' => $guides,
        ];

        // إرجاع البيانات كاستجابة API مع رسالة نجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }


    public function store(Request $request)
    {
        // تحقق من صحة البيانات الواردةf
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'status' => 'required|in:1,2',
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
            'stock_exchange' => 'nullable|numeric|between:1,999999999999.999',
            'delivery_place' => 'nullable|string|max:255',
            'shipping_office' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:4096',
            'percent_discount' => 'nullable|numeric',
            'const_discount' => 'nullable|numeric|between:-999999999.999,999999999.999',
            'total_net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'total_net_price_name' => 'required|string|max:255',
            'customer_id' => 'required|exists:customers,id',
            'box_id' => [
                'required_if:status,1',
                'exists:boxes,id',
                function ($attribute, $value, $fail) use ($request) {
                    $box = Box::find($request->box_id);
                    $boxCurrencyId = $box->currency_id;
                    $returnPurchaseInvoiceCurrencyId = $request->currency_id;
                    if ($returnPurchaseInvoiceCurrencyId != $boxCurrencyId) {
                        $fail('عملة الفاتورة لا تتوافق مع عملة الصندوق!');
                        return;
                    }
                }
            ],

            'price_type_id' => 'required|exists:price_types,id',
            'currency_id' => 'required|exists:currencies,id',
            'storehouse_id' => 'required|exists:storehouses,id',
            'tathbeet_id' => 'nullable|exists:tathbeets,id',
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
        DB::beginTransaction();

        try {
            // استخراج بيانات المنتجات من الطلب
            $products = $request->input('products');

            // التحقق من صحة إجمالي سعر الفاتورة الصافي
            // if (!$this->validateTotalNetPrice($products, $request['percent_discount'], $request['const_discount'], $request['total_net_price'])) {
            //     return $this->apiResponse(null, 'حدث خطأ في حساب مجموع صافي قلم الفاتورة!', 403);
            // }

            // التحقق من صحة تثبيت الفاتورة
            $tathbeetValidation = $this->validateTathbeetForReturnSale($request, 'store');

            if (strpos($tathbeetValidation, 'products_dont_belong') !== false) {
                $productsNames = substr($tathbeetValidation, strlen('products_dont_belong: '));
                return $this->apiResponse(null, "المواد التالية لا تنتمي لصنف التثبيت: $productsNames", 403);
            } elseif ($tathbeetValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ الفاتورة يجب ان يكون بعد او مساوي لتاريخ التثبيت!', 403);
            } elseif ($tathbeetValidation === 'quantity_exceeded') {
                return $this->apiResponse(null, 'كمية المرتجعات تجاوزت كميات المبيع لهذا التثبيت', 403);
            }

            $requestData = $request->all();

            //إسناد معرف المستخدم الذي يقوم بإنشاء الفاتورة إلى البيانات الواردة
            $requestData['created_by'] = auth()->user()->id;


            // إنشاء سجل فاتورة مرتجع مبيع جديد باستخدام البيانات المحققة
            $returnSaleInvoice = ReturnSaleInvoice::create($requestData);

   

            // إذا فشل إنشاء فاتورة مرتجع مبيع, قم بإرجاع رد خطأ
            if (!$returnSaleInvoice) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $returnSaleInvoice->id, 'ReturnSaleInvoice');

            // لكل منتج في الطلب، قم بإنشاء سجل منتج فاتورة مرتجع مبيع جديد
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'return_sale_invoice_id' => $returnSaleInvoice->id,
                    'product_id' => $product['product_id'],
                    'price' => $product['price'],
                    'quantity' => $product['quantity'],
                    'percent_discount' => $product['percent_discount'],
                    'net_price' => $product['net_price'],
                    'note' => $product['note'],
                ];
            }
            ReturnSaleInvoiceProduct::insert($productsData);

            $this->handleAvgPrice($returnSaleInvoice->products);


            // إنشاء ملف بي دي إف لفاتورة مرتجع المبيع
            $this->returnSaleInvoicePDF($returnSaleInvoice->id, 'store');

            $whatsAppServiceEnabled = config('globals.whatsapp_service');
            if ($returnSaleInvoice->customer_id && $whatsAppServiceEnabled) {
                if (Customer::find($returnSaleInvoice->customer_id)->value('whatsapp')) {
                    $request['report_currency_id'] = $returnSaleInvoice->customer->currency_id;
                    $request['customer_id'] = $returnSaleInvoice->customer_id;

                    // إرسال فاتورة البيع للزبون عبر التليجرام
                    $whatsApp = $this->whatsAppInvoiceToCustomer($request['customer_id'], $returnSaleInvoice->id, 'ReturnSaleInvoice', $request);
                    if ($whatsApp) {
                        if (is_array($whatsApp)) {
                            if (isset($whatsApp['error']) && $whatsApp['error'] === 'instance is not connected') {
                                return $this->apiResponse(null, 'هناك خطأ في إعدادات الواتساب!', 400);
                            }
                        } else {
                            return $this->apiResponse(null, 'Unexpected response from WhatsApp service!', 400);
                        }
                    }
                }
            }

            // إذا تم رفع ملفات في البيانات الواردة, قم بتخزينها وإنشاء سجلات لملفات فاتورة المرتجع
            if ($request->hasFile('files')) {
                $files = $request->file('files');

                foreach ($files as $file) {
                    $path = null;
                    $type = null;
                    $extension = $file->getClientOriginalExtension();
                    $code = $returnSaleInvoice->code;
                    $date = date('Y.m.d_His');

                    // توليد اسم جديد للملف
                    $newName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                    if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                        $path = $file->storeAs('Return-Sale-Invoice-File', $newName, 'images');
                        $type = FileTypeConstants::FILE_TYPE_IMAGE;
                    } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {
                        $path = $file->storeAs('Return-Sale-Invoice-File', $newName, 'videos');
                        $type = FileTypeConstants::FILE_TYPE_VIDEO;
                    } elseif (in_array($extension, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'xml', 'ppt', 'pptx'])) {
                        $path = $file->storeAs('Return-Sale-Invoice-File', $newName, 'files');
                        $type = FileTypeConstants::FILE_TYPE_FILE;
                    }

                    ReturnSaleInvoiceFile::create([
                        'file' => $path,
                        'type' => $type,
                        'return_sale_invoice_id' => $returnSaleInvoice->id,
                    ]);
                }
            }
            // إرسال الإشعارات و تخزينها
            $this->handleReturnSaleNotifications($returnSaleInvoice, 'store');

            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات فاتورة المرتجع المنشأة
            return $this->apiResponse($returnSaleInvoice, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * استعراض بيانات فاتورة إرجاع المبيعات.
     *
     * هذا الوظيفة تقوم بجلب بيانات فاتورة إرجاع المبيعات بناءً على معرف الفاتورة المحدد.
     *
     * @param int $id معرف فاتورة إرجاع المبيعات
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات فاتورة إرجاع المبيعات، أو رسالة خطأ إذا لم يتم العثور على الفاتورة
     */
    public function show($id)
    {
        // جلب بيانات فاتورة إرجاع المبيعات مع العلاقات
        $returnSaleInvoice = ReturnSaleInvoice::with([
            // استعلام لجلب بيانات الزبون واختيار الحقول المطلوبة فقط
            'customer' => function ($query) {
                $query->with('branch:id,name');
            },
            // استعلام لجلب بيانات الصندوق واختيار الحقول المطلوبة فقط
            'box' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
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
            // استعلام لجلب بيانات التثبيت واختيار الحقول المطلوبة فقط
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'type', 'date', 'value', 'quantity', 'discount', 'category_id')->with('category:id,code,name');
            },
            // جلب بيانات الملفات المرتبطة بفاتورة إرجاع المبيعات
            'files',
            'exchanges',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ])->find($id);

        // إذا لم يتم العثور على فاتورة إرجاع المبيعات، قم بإرجاع رد برسالة خطأ
        if (!$returnSaleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchanges = $returnSaleInvoice->exchanges;

        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['invoicesable_type']);
            unset($exchange['invoicesable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        $products = $returnSaleInvoice->products()
            ->select('products.id', 'products.name', 'products.unit_id', 'products.currency_id')
            ->with(['unit:id,name', 'category:id,name', 'price', 'currency:id,name,is_default'])
            ->paginate(50);

        // عرض كل منتج مع كميته المتبقية في كل مستودع
        $storehouses = Storehouse::all();
        foreach ($products as $pro) {
            $qtyData = [];

            foreach ($storehouses as $storehouse) {
                $remainQty = $this->validateProductQty(
                    $pro->id,
                    $storehouse->id
                );
                $remainQty = $remainQty['remainQty'];
                $qtyData[] = [
                    'storehouse_id' => $storehouse->id,
                    'remainQty' => $remainQty,
                ];
            }

            $pro['storehouses_quantities'] = $qtyData;
        }

        $returnSaleInvoice['products'] = $products;

        if ($returnSaleInvoice->tathbeet) {
            $tathbeet = $returnSaleInvoice->tathbeet;
            $data = $this->getTathbeetRemains($tathbeet->id, $returnSaleInvoice->date);
            $tathbeet['remain_quantities'] = $data['remain_quantities'];
            $tathbeetCategory = Category::find($tathbeet['category']['id']);
            $childCategoriesIDs = $tathbeetCategory->allChildren()->pluck('id')->toArray();
            $childCategoriesIDs[] = $tathbeet['category']['id'];
            $tathbeet['category']['children_IDs'] = $childCategoriesIDs;
        }

        if ($returnSaleInvoice->box) {


            $boxController = new BoxReportController();
            $request = new Request();

            // إعداد طلب جديد يحتوي على معرف الصندوق
            $request['box_id'] = $returnSaleInvoice->box->id;

            // حساب الرصيد للصندوق الحالي
            $boxController = $boxController->total($request);

            // جلب البيانات الأصلية لنتيجة حساب الرصيد
            $boxControllerData = $boxController->getOriginalContent();

            // تعيين الرصيد للصندوق الحالي
            $returnSaleInvoice->box['balance'] = $boxControllerData['data']['balance'];
        }

        // إرجاع استجابة ناجحة مع بيانات فاتورة إرجاع المبيعات المطلوبة
        return $this->apiResponse($returnSaleInvoice, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * تحديث بيانات فاتورة إرجاع المبيعات.
     *
     * هذا الوظيفة تقوم بتحديث بيانات فاتورة إرجاع المبيعات بناءً على معرف الفاتورة المحدد.
     *
     * @param \Illuminate\Http\Request $request الطلب الوارد
     * @param int $id معرف فاتورة إرجاع المبيعات
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات فاتورة إرجاع المبيعات المحدثة، أو رسالة خطأ إذا لم يتم العثور على الفاتورة أو إذا فشلت عملية التحديث
     */
    public function update(Request $request, $id)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            // تاريخ الفاتورة مطلوب ويجب أن يكون من نوع تاريخ
            'date' => 'required|date',
            // حالة الفاتورة مطلوبة ويجب أن تكون قيمة مقبولة من القيم 1 أو 2
            'status' => 'required|in:1,2',
            // قيمة صرف الأسهم مطلوبة ويجب أن تكون من نوع رقمي بين القيم 1 و 999999999999.999
            'stock_exchange' => 'nullable|numeric|between:1,999999999999.999',
            // مصفوفة أسعار الصرف مطلوبة و يجب أن يحتوي كل عنصر منها معرف عملة و قيمة الصرف 
            'exchanges' => 'required|array',
            'exchanges.*.currency_id' => [
                'required',
                'exists:currencies,id',
                function ($attribute, $value, $fail) {
                    $defaultCurrency = Currency::where('id', $value)->where('is_default', true)->first();
                    if ($defaultCurrency) {
                        $fail('لا يمكن إضافة إيصال لعملة افتراضية!');
                    }
                }
            ],
            'exchanges.*.exchange' => 'required|numeric',
            // مكان التسليم (إن وجد) يجب أن يكون نصياً ولا يزيد عن 255 حرف
            'delivery_place' => 'nullable|string|max:255',
            // المكتب البريدي (إن وجد) يجب أن يكون نصياً ولا يزيد عن 255 حرف
            'shipping_office' => 'nullable|string|max:255',
            // ملاحظة الفاتورة يجب أن تكون نصياً ولا تتجاوز 4096 حرف
            'note' => 'nullable|string|max:4096',
            // خصم النسبة يجب أن يكون رقمياً
            'percent_discount' => 'nullable|numeric',
            // خصم الثابت يجب أن يكون رقمياً بين القيم المحددة
            'const_discount' => 'nullable|numeric|between:-999999999.999,999999999.999',
            // السعر الصافي الإجمالي يجب أن يكون رقمياً بين القيم المحددة
            'total_net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'total_net_price_name' => 'required|string|max:255',
            // التحقق من صحة القيمة المعطاة للخيار
            'checked' => 'nullable|boolean',
            // معرف الزبون مطلوب ويجب أن يكون موجوداً في جدول الزبائن
            'customer_id' => 'required|exists:customers,id',
            // معرف الصندوق مطلوب ويجب أن يكون موجوداً في جدول الصناديق
            'box_id' => [
                'required_if:status,1',
                'exists:boxes,id',
                function ($attribute, $value, $fail) use ($request) {
                    $box = Box::find($request->box_id);
                    $boxCurrencyId = $box->currency_id;
                    $returnPurchaseInvoiceCurrencyId = $request->currency_id;
                    if ($returnPurchaseInvoiceCurrencyId != $boxCurrencyId) {
                        $fail('عملة الفاتورة لا تتوافق مع عملة الصندوق!');
                    }
                }
            ],

            // معرف نوع السعر مطلوب ويجب أن يكون موجوداً في جدول أنواع الأسعار
            'price_type_id' => 'required|exists:price_types,id',
            // معرف العملة مطلوب ويجب أن يكون موجوداً في جدول العملات
            'currency_id' => 'required|exists:currencies,id',
            // معرف المستودع مطلوب ويجب أن يكون موجوداً في جدول المستودعات
            'storehouse_id' => 'required|exists:storehouses,id',
            // معرف التثبيت (إن وجد) يجب أن يكون موجوداً في جدول التثبيتات
            'tathbeet_id' => 'nullable|exists:tathbeets,id',
            // قائمة المنتجات مطلوبة ويجب أن تكون في صيغة مصفوفة
            'products' => 'required|array',
            // معرف المنتج مطلوب ويجب أن يكون موجوداً في جدول المنتجات
            'products.*.product_id' => 'required|exists:products,id',
            // السعر مطلوب ويجب أن يكون رقمياً بين القيم المحددة
            'products.*.price' => 'required|numeric|between:0.001,99999999999999.999',
            // الكمية مطلوبة ويجب أن تكون رقمية ومعتدلة
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            // خصم النسبة للمنتج يجب أن يكون رقمياً
            'products.*.percent_discount' => 'nullable|numeric',
            // السعر الصافي للمنتج مطلوب ويجب أن يكون رقمياً بين القيم المحددة
            'products.*.net_price' => 'required|numeric|between:0.001,99999999999999.999',
            // ملاحظة المنتج يجب أن تكون نصية ولا تتجاوز 255 حرف
            'products.*.note' => 'nullable|string|max:255',

            'files' => 'nullable|array', // الملفات اختيارية
            'files.*.mod' => 'required|in:add,edit,delete', // العملية المطلوبة: إضافة، تعديل، حذف
            'files.*.file' => 'required_if:files.*.mod,add|mimes:jpeg,png,gif,svg,jpg,mp4,avi,mov,pdf,doc,docx,xls,xlsx,csv,xml,ppt,pptx,dwg,dxf', // الملف مطلوب عند الإضافة
            'files.*.id' => 'required_if:files.*.mod,edit,delete|exists:return_sale_invoice_files,id', // معرف الملف مطلوب عند التعديل أو الحذف
            'branch_id' => 'required|exists:branches,id',

        ]);

        // إذا فشل التحقق من صحة البيانات المدخلة، قم بإرجاع رسالة خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // البحث عن فاتورة إرجاع المبيعات بالمعرف المعطى
        $returnSaleInvoice = ReturnSaleInvoice::find($id);

        // إذا لم يتم العثور على فاتورة إرجاع المبيعات، قم بإرجاع رسالة خطأ
        if (!$returnSaleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();

        try {
            // جلب قائمة المنتجات من الطلب الوارد
            $products = $request->input('products');

            // التحقق من مطابقة قيمة السعر الصافي الإجمالي المحسوبة مع القيمة المعطاة في الطلب
            // if (!$this->validateTotalNetPrice($products, $request['percent_discount'], $request['const_discount'], $request['total_net_price'])) {
            //     return $this->apiResponse(null, 'حدث خطأ في حساب مجموع صافي قلم الفاتورة!', 403);
            // }

            // إعداد المعرف لفاتورة الإرجاع المحدثة
            $request['return_sale_invoice_id'] = $id;

            // التحقق من صحة التثبيت المعطى لفاتورة الإرجاع
            $tathbeetValidation = $this->validateTathbeetForReturnSale($request, 'update');

            // التعامل مع نتائج التحقق من صحة التثبيت
            if (strpos($tathbeetValidation, 'products_dont_belong') !== false) {
                $productsNames = substr($tathbeetValidation, strlen('products_dont_belong: '));
                return $this->apiResponse(null, "المواد التالية لا تنتمي لصنف التثبيت: $productsNames", 403);
            } elseif ($tathbeetValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ الفاتورة يجب ان يكون بعد او مساوي لتاريخ التثبيت!', 403);
            } elseif ($tathbeetValidation === 'quantity_exceeded') {
                return $this->apiResponse(null, 'كمية المرتجعات تجاوزت كميات المبيع لهذا التثبيت', 403);
            }

            // تحديث سجل التاريخ لفاتورة الإرجاع
            $updateHistory = $returnSaleInvoice->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $returnSaleInvoice->update_history = $updateHistory;

            if (isset($request['percent_discount'])) {
                $returnSaleInvoice->percent_discount = null;
            } elseif (isset($request['const_discount'])) {
                $returnSaleInvoice->const_discount = null;
            }


            if ($request->has('files')) {
                $filesToAdd = [];
                foreach ($request['files'] as $fileEntry) {
                    $mod = $fileEntry['mod'];
                    if ($mod === 'add') {
                        $file = $fileEntry['file'];
                        $extension = $file->getClientOriginalExtension();
                        $originalName = $file->getClientOriginalName();
                        $code = $returnSaleInvoice->code;
                        $date = date('Y.m.d_His');

                        $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                        if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $path = $file->storeAs(
                                'Return-Sale-Invoice-File',
                                $newName,
                                'images'
                            );
                            $type = FileTypeConstants::FILE_TYPE_IMAGE;
                        } elseif (in_array($extension, ['mp4',
                            'avi',
                            'mov'
                        ])) {
                            $path = $file->storeAs(
                                'Return-Sale-Invoice-File',
                                $newName,
                                'videos'
                            );
                            $type = FileTypeConstants::FILE_TYPE_VIDEO;
                        } else {
                            $path = $file->storeAs(
                                'Return-Sale-Invoice-File',
                                $newName,
                                'files'
                            );
                            $type = FileTypeConstants::FILE_TYPE_FILE;
                        }

                        $filesToAdd[] = [
                            'file' => $path,
                            'type' => $type,
                            'return_sale_invoice_id' => $returnSaleInvoice->id,
                        ];
                    } elseif ($mod === 'edit') {
                        $ReturnSaleInvoiceFile = ReturnSaleInvoiceFile::find($fileEntry['id']);

                        if (!$ReturnSaleInvoiceFile) {
                            continue;
                        }
                        if (isset($fileEntry['file'])) {
                            $file_path = $ReturnSaleInvoiceFile->file;
                            $file_extension = pathinfo(
                                $file_path,
                                PATHINFO_EXTENSION
                            );

                            if (in_array($file_extension, [
                                'jpeg',
                                'png',
                                'gif',
                                'svg',
                                'jpg'
                            ])) {
                                $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_IMAGE);
                            } elseif (in_array($file_extension, ['mp4', 'avi', 'mov'])) {
                                $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_VIDEO);
                            } else {
                                $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_FILE);
                            }
                            $file = $fileEntry['file'];
                            $extension = $file->getClientOriginalExtension();
                            $originalName = $file->getClientOriginalName();
                            $code = $returnSaleInvoice->code;
                            $date = date('Y.m.d_His');

                            $newName = pathinfo($originalName,
                                PATHINFO_FILENAME
                            ) . '_' . $code . '_' . $date . '.' . $extension;

                            if (in_array($extension, ['jpeg',
                                'png',
                                'gif',
                                'svg',
                                'jpg'
                            ])) {
                                $path = $file->storeAs('Return-Sale-Invoice-File', $newName, 'images');
                                $type = FileTypeConstants::FILE_TYPE_IMAGE;
                            } elseif (in_array($extension, [
                                'mp4',
                                'avi',
                                'mov'
                            ])) {
                                $path = $file->storeAs('Return-Sale-Invoice-File', $newName, 'videos');
                                $type = FileTypeConstants::FILE_TYPE_VIDEO;
                            } else {
                                $path = $file->storeAs('Return-Sale-Invoice-File', $newName, 'files');
                                $type = FileTypeConstants::FILE_TYPE_FILE;
                            }

                            $ReturnSaleInvoiceFile->update([
                                'file' => $path,
                                'type' => $type,

                            ]);
                        }
                    } elseif (
                        $mod === 'delete'
                    ) {
                        $ReturnSaleInvoiceFile = ReturnSaleInvoiceFile::find($fileEntry['id']);
                        if (!$ReturnSaleInvoiceFile) {
                            continue;
                        }
                        $file_path = $ReturnSaleInvoiceFile->file;
                        $file_extension = pathinfo($file_path,
                            PATHINFO_EXTENSION
                        );

                        if (in_array($file_extension, ['jpeg',
                            'png',
                            'gif',
                            'svg',
                            'jpg'
                        ])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_IMAGE);
                        } elseif (in_array($file_extension, ['mp4', 'avi', 'mov'])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_VIDEO);
                        } else {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_FILE);
                        }

                        $ReturnSaleInvoiceFile->delete();
                    }
                }

                if (!empty($filesToAdd)) {
                    ReturnSaleInvoiceFile::insert($filesToAdd);
                }
            }
            // تحديث بيانات فاتورة الإرجاع
            $returnSaleInvoice->update($request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $returnSaleInvoice->id, 'ReturnSaleInvoice');

            // إلحاق المنتجات بفاتورة الإرجاع
            $returnSaleInvoice->products()->detach();

            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'return_sale_invoice_id' => $returnSaleInvoice->id,
                    'product_id' => $product['product_id'],
                    'price' => $product['price'],
                    'quantity' => $product['quantity'],
                    'percent_discount' => $product['percent_discount'],
                    'net_price' => $product['net_price'],
                    'note' => $product['note'],
                ];
            }
            ReturnSaleInvoiceProduct::insert($productsData);

            $this->handleAvgPrice($returnSaleInvoice->products);

            // إذا تم التحديث بنجاح، أنشئ ملف PDF جديد لفاتورة الإرجاع وأرسل إشعار تيليجرام للعميل
            if ($returnSaleInvoice) {

                $this->returnSaleInvoicePDF($returnSaleInvoice->id, 'update');

                $whatsAppServiceEnabled = config('globals.whatsapp_service');
                if ($returnSaleInvoice->customer_id && $whatsAppServiceEnabled) {
                    if (Customer::find($returnSaleInvoice->customer_id)->value('whatsapp')) {
                        $request['report_currency_id'] = $returnSaleInvoice->customer->currency_id;
                        $request['customer_id'] = $returnSaleInvoice->customer_id;

                        // إرسال فاتورة البيع للزبون عبر التليجرام
                        $whatsApp = $this->whatsAppInvoiceToCustomer($request['customer_id'], $returnSaleInvoice->id, 'ReturnSaleInvoice', $request);
                        if ($whatsApp) {
                            if (is_array($whatsApp)) {
                                if (isset($whatsApp['error']) && $whatsApp['error'] === 'instance is not connected') {
                                    return $this->apiResponse(null, 'هناك خطأ في إعدادات الواتساب!', 400);
                                }
                            } else {
                                return $this->apiResponse(null, 'Unexpected response from WhatsApp service!', 400);
                            }
                        }
                    }
                }

  
                
                // إرسال الإشعارات و تخزينها
                $this->handleReturnSaleNotifications($returnSaleInvoice, 'update');
                DB::commit();
                return $this->apiResponse($returnSaleInvoice, MessageConstants::UPDATE_SUCCESS, 200);
            }

            // إذا فشلت عملية التحديث، قم بإرجاع رسالة خطأ
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * حذف فاتورة إرجاع المبيعات.
     *
     * يقوم هذا الوظيفة بالبحث عن فاتورة إرجاع المبيعات بالمعرف المعطى وحذفها إذا تم العثور عليها.
     *
     * @param int $id معرف فاتورة إرجاع المبيعات
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح في حال تم حذف الفاتورة، أو رسالة خطأ إذا لم يتم العثور على الفاتورة
     */
    public function delete($id)
    {
        // البحث عن فاتورة إرجاع المبيعات باستخدام المعرف المحدد
        $returnSaleInvoice = ReturnSaleInvoice::find($id);

        // إذا لم يتم العثور على فاتورة إرجاع المبيعات، قم بإرجاع رسالة خطأ
        if (!$returnSaleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();
        try {
            $products = ReturnSaleInvoiceProduct::where('return_sale_invoice_id', $returnSaleInvoice->id)->get();
            // التحقق من كميات المنتجات
            $productsValidator = $this->validateProductsQuantities($products, $returnSaleInvoice->storehouse_id);
            if (!empty($productsValidator)) {
                // إرجاع الرسالة كجزء من الاستجابة
                return $this->apiResponse(null, 'لا يمكن حذف هذه الفاتورة!', 403);
            }
            // حذف فاتورة إرجاع المبيعات
            $returnSaleInvoice->delete();

            // إرسال الإشعارات و تخزينها
            $this->handleReturnSaleNotifications($returnSaleInvoice, 'archive');

            // معالجة متوسط سعر الشراء لمواد الفاتورة عند الحذف
            $this->handleAvgPrice($returnSaleInvoice->products);

            DB::commit();
            // إرجاع رسالة نجاح
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * جلب الفواتير المحذوفة لفواتير إرجاع المبيعات.
     *
     * يقوم هذا الوظيفة بجلب الفواتير المحذوفة لفواتير إرجاع المبيعات وتطبيق معايير البحث المحددة.
     *
     * @param \Illuminate\Http\Request $request طلب
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على الفواتير المحذوفة لفواتير إرجاع المبيعات، أو رسالة خطأ إذا لم يتم العثور على الفواتير
     */
    public function trashedReturnSaleInvoices(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // جلب معايير البحث من الطلب
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchStatus = $request->input('status');
        $searchCustomer = $request->input('customer');
        $searchStorehouse = $request->input('storehouse');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');


        // بناء الاستعلام لجلب الفواتير المحذوفة لفواتير إرجاع المبيعات مع العلاقات
        $query = ReturnSaleInvoice::with([
            // جلب بيانات الزبون واختيار الحقول المطلوبة فقط
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            // جلب بيانات المستودع واختيار الحقول المطلوبة فقط
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        // تطبيق معايير البحث
        $query->where(function ($q) use ($searchCode, $searchDate, $searchStatus, $searchCustomer, $searchStorehouse, $searchCurrency, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%');
            }
            if (!empty($searchStatus)) {
                $q->where('status', 'like', '%' . $searchStatus . '%');
            }
            if (!empty($searchCustomer)) {
                $q->whereHas('customer', function ($query) use ($searchCustomer) {
                    $query->where('name', 'like', '%' . $searchCustomer . '%');
                });
            }
            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%'); // البحث بإسم الزبون
                });
            }
            if (!empty($searchStorehouse)) {
                $q->whereHas('storehouse', function ($query) use ($searchStorehouse) {
                    $query->where('name', 'like', '%' . $searchStorehouse . '%');
                });
            }
        });

        // جلب النتائج مع تقسيمها لصفحات بحجم 50 نتيجة لكل صفحة
        $returnSaleInvoices = $query->onlyTrashed()->paginate(50);

        // إرجاع استجابة بنجاح تحتوي على الفواتير المحذوفة لفواتير إرجاع المبيعات
        return $this->apiResponse($returnSaleInvoices, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * استعادة فاتورة إرجاع المبيعات.
     *
     * يقوم هذا الوظيفة بإستعادة فاتورة إرجاع المبيعات التي تم حذفها بناءً على المعرف المحدد.
     *
     * @param int $id معرف فاتورة إرجاع المبيعات التي تم حذفها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على الفاتورة المستعادة إذا نجحت العملية، أو رسالة خطأ إذا لم يتم العثور على الفاتورة
     */
    public function restore($id)
    {
        // البحث عن فاتورة إرجاع المبيعات التي تم حذفها بناءً على المعرف المحدد
        $returnSaleInvoice = ReturnSaleInvoice::onlyTrashed()->find($id);

        // إذا لم يتم العثور على الفاتورة المحذوفة، قم بإرجاع رسالة خطأ
        if (!$returnSaleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        // التحقق من صحة تثبيت الفاتورة
        $tathbeetValidation = $this->validateReturnSalesForRestore($id);

        if (!$tathbeetValidation) {
            return $this->apiResponse(null, 'لا يمكن استعادة الفاتورة بسبب عدم وجود كمية او قيمة بالتثبيت الخاص بالفاتورة', 404);
        }

        // استعادة الفاتورة المحذوفة
        $returnSaleInvoice->restore();

        // إرسال الإشعارات و تخزينها
        $this->handleReturnSaleNotifications($returnSaleInvoice, 'restore');

        // معالجة متوسط سعر الشراء لمواد الفاتورة عند استعادة
        $this->handleAvgPrice($returnSaleInvoice->products);

        // إرجاع استجابة بنجاح تحتوي على الفاتورة المستعادة
        return $this->apiResponse($returnSaleInvoice, MessageConstants::RESTORE_SUCCESS, 200);
    }


    /**
     * حذف فاتورة إرجاع المبيعات بشكل دائم.
     *
     * يقوم هذا الوظيفة بحذف فاتورة إرجاع المبيعات بشكل دائم من قاعدة البيانات بناءً على المعرف المحدد.
     *
     * @param int $id معرف فاتورة إرجاع المبيعات التي تم حذفها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا نجحت العملية، أو رسالة خطأ إذا لم يتم العثور على الفاتورة
     */
    public function forceDelete($id)
    {
        // البحث عن فاتورة إرجاع المبيعات بما في ذلك الفواتير المحذوفة بشكل دائم بناءً على المعرف المحدد
        $returnSaleInvoice = ReturnSaleInvoice::withTrashed()->find($id);

        // البحث عن الملفات المرتبطة بالفاتورة
        $files = ReturnSaleInvoiceFile::where('return_sale_invoice_id', $id)->get();

        // إذا لم يتم العثور على الفاتورة المطلوبة، قم بإرجاع رسالة خطأ
        if (!$returnSaleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف الملفات المرتبطة بالفاتورة من النظام
        foreach ($files as $file) {
            if ($file->type == FileTypeConstants::FILE_TYPE_IMAGE) {
                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_IMAGE);
            } elseif ($file->type == FileTypeConstants::FILE_TYPE_VIDEO) {
                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_VIDEO);
            } elseif ($file->type == FileTypeConstants::FILE_TYPE_FILE) {
                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_FILE);
            }
        }

        // حذف ملف ال بي دي إف لفاتورة المبيع قبل حذفها بشكل دائم
        $this->returnSaleInvoicePDF($returnSaleInvoice->id, 'forceDelete');

        // حذف  أسعار العملات الفاتورة
        $returnSaleInvoice->exchanges()->delete();



        // حذف الفاتورة بشكل دائم من قاعدة البيانات
        $returnSaleInvoice->forceDelete();

        // إرسال الإشعارات و تخزينها
        $this->handleReturnSaleNotifications($returnSaleInvoice, 'delete');

        // إرجاع استجابة بنجاح بدون بيانات، مع رسالة تأكيد حذف الفاتورة
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }


    /**
     * تصدير بيانات فاتورة إرجاع المبيعات إلى ملف Excel.
     *
     * يقوم هذا الوظيفة بتصدير بيانات فاتورة إرجاع المبيعات إلى ملف Excel بناءً على المعرف المحدد.
     *
     * @param int $id معرف فاتورة إرجاع المبيعات التي سيتم تصديرها
     * @return \Illuminate\Http\Response استجابة تحميل ملف إكسل تحتوي على بيانات فاتورة إرجاع المبيعات المطلوبة، أو رسالة خطأ إذا لم يتم العثور على الفاتورة
     */
    public function export($id)
    {
        // البحث عن فاتورة إرجاع المبيعات بناءً على المعرف المحدد
        $returnSaleInvoice = ReturnSaleInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة المطلوبة، قم بإرجاع رسالة خطأ
        if (!$returnSaleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حساب عدد الوحدات لكل منتج في الفاتورة
        $unitCounts = $returnSaleInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // تصدير بيانات فاتورة إرجاع المبيعات إلى ملف Excel
        return Excel::download(new ReturnSaleInvoiceExport($returnSaleInvoice, $unitCounts), 'return_sale_invoice_number_' . $returnSaleInvoice->code . '_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }



    /**
     * تصدير جميع فواتير إرجاع المبيعات المطابقة لمعايير البحث إلى ملف Excel.
     *
     * يقوم هذا الوظيفة بتصدير جميع فواتير إرجاع المبيعات المطابقة لمعايير البحث إلى ملف Excel.
     * تم استخدام المعايير المحددة في البحث لاستعادة البيانات المطلوبة.
     *
     * @param \Illuminate\Http\Request $request طلب يحتوي على بيانات البحث لتحديد الفواتير التي سيتم تصديرها
     * @return \Illuminate\Http\Response استجابة تحميل ملف إكسل تحتوي على بيانات الفواتير المطابقة لمعايير البحث، أو رسالة خطأ إذا لم يتم العثور على بيانات
     */
    public function exportAll(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استخراج بيانات البحث من الطلب
        $searchCode = $request->input('code');
        $searchStatus = $request->input('status');
        $searchDate = $request->input('date');
        $searchCustomer = $request->input('customer');
        $searchStorhouse = $request->input('storhouse');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بدء استعلام لجلب الفواتير مع العلاقات
        $query = ReturnSaleInvoice::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        // إضافة شروط البحث إلى الاستعلام إذا تم تحديد أي منها
        if ($searchCode || $searchStatus || $searchDate || $searchCustomer || $searchStorhouse || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchCustomer, $searchCurrency, $searchStorhouse, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->orWhere('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchStatus)) {
                    $q->orWhere('status', 'like', '%' . $searchStatus . '%');
                }
                if (!empty($searchDate)) {
                    $q->orWhere('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty($searchCustomer)) {
                    $q->orWhereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%');
                    });
                }
                if (!empty($searchStorhouse)) {
                    $q->orWhereHas('storehouse', function ($query) use ($searchStorhouse) {
                        $query->where('name', 'like', '%' . $searchStorhouse . '%');
                    });
                }
                if (!empty($searchCurrency)) {
                    $q->orWhereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        // جلب الفواتير المطابقة للبحث
        $returnSaleInvoices = $query->get();

        // تصدير بيانات الفواتير المطابقة لمعايير البحث إلى ملف Excel
        return Excel::download(new ReturnSaleInvoicesExport($returnSaleInvoices), 'return_sale_invoices_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }


    /**
     * إرسال فاتورة إرجاع المبيعات عبر البريد الإلكتروني.
     *
     * هذا الوظيفة تقوم بإرسال بيانات فاتورة إرجاع المبيعات عبر البريد الإلكتروني إلى مستلمين محددين.
     *
     * @param \Illuminate\Http\Request $request طلب الويب الذي يحتوي على بيانات الطلب، مثل قائمة المستلمين
     * @param int $id معرف فاتورة إرجاع المبيعات
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تم إرسال البريد الإلكتروني بنجاح، أو رسالة خطأ إذا حدث خطأ أثناء الإرسال
     */
    public function email(Request $request, $id)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'recipients' => 'required|array',
            'recipients.*' => 'email',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استخراج قائمة عناوين البريد الإلكتروني للمستلمين
        $recipientEmails = $request->input('recipients');

        // البحث عن فاتورة إرجاع المبيعات بناءً على المعرف المحدد
        $returnSaleInvoice = ReturnSaleInvoice::find($id);

        // التحقق مما إذا كانت الفاتورة موجودة أم لا
        if (!$returnSaleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حساب عدد الوحدات لكل منتج في الفاتورة
        $unitCounts = $returnSaleInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز كيو آر لرابط فاتورة المرتجع
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/returnSales/details/' . $returnSaleInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfForm::where('type', 'ReturnSale')->where('status', 1)->get()->sortBy('index')->toArray();

        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'ReturnSale')
        ->where('status', 1)
        ->where(function ($query) {
            $query->where('name', 'title')
                ->orWhere('name', 'code');
        })
        ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where('name', 'title')->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where('name', 'title')->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $returnSaleInvoice->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] == 'title' || $pdfFor['name'] == 'code') {
                        $pdfFor['index'] = null;
                    }

                    $filteredPdfForms[] = $pdfFor;
                }

                // إضافة العنصر الجديد إلى المصفوفة
                $filteredPdfForms[] = [
                    'value' => $sumCodeTitle,
                    'index' => $titleIndex[0],  // استخدام أول قيمة من الـ index
                    'name' => 'sumCodeTitle'
                ];

                // تحديث المصفوفة الأصلية بعد تعديلها
                $PdfForms = $filteredPdfForms;
            }
        }

        $company = CompanySetting::first();

        // تجهيز البيانات المطلوبة لإرسالها في البريد الإلكتروني
        $data = [
            'returnSaleInvoice' => $returnSaleInvoice,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];

        // التحقق مما إذا كانت البيانات موجودة أم لا
        if (!$data) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إرسال البريد الإلكتروني إلى كل مستلم
        foreach ($recipientEmails as $recipientEmail) {
            try {
                $user = auth()->user(); // Get the authenticated user
                $smtpUsername = $user->email;
                $smtpPassword = Crypt::decryptString($user->mailing_password);
                $mailable = new ReturnSaleInvoiceMail($data, $smtpUsername, $smtpPassword, $user->email, $user->name);
                Mail::to($recipientEmail)->queue($mailable);
            } catch (Exception $ex) {
                $message = $ex->getMessage();
                return $this->apiResponse(null, $message, 500);
            }
        }

        // رسالة نجاح في حالة نجاح عملية إرسال البريد الإلكتروني
        return $this->apiResponse(null, 'تم إرسال فاتورة مرتجع المبيع بنجاح', 200);
    }

    /**
     * تنزيل ملف PDF لفاتورة إرجاع المبيعات.
     *
     * هذا الوظيفة تقوم بتوليد ملف PDF يحتوي على بيانات فاتورة إرجاع المبيعات وتنزيله.
     *
     * @param int $id معرف فاتورة إرجاع المبيعات
     * @return \Illuminate\Http\Response استجابة تحتوي على ملف PDF للتنزيل إذا نجح العملية، أو رسالة خطأ إذا فشلت العملية
     */
    public function downloadPdf($id)
    {
        // البحث عن فاتورة إرجاع المبيعات بناءً على المعرف المحدد
        $returnSaleInvoice = ReturnSaleInvoice::find($id);

        // التحقق مما إذا كانت الفاتورة موجودة أم لا
        if (!$returnSaleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حساب عدد الوحدات لكل منتج في الفاتورة
        $unitCounts = $returnSaleInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز كيو آر لرابط فاتورة المرتجع
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/returnSales/details/' . $returnSaleInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfForm::where('type', 'ReturnSale')->where('status', 1)->get()->sortBy('index')->toArray();

        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'ReturnSale')
        ->where('status', 1)
        ->where(function ($query) {
            $query->where('name', 'title')
            ->orWhere('name', 'code');
        })
        ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where('name', 'title')->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where('name', 'title')->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $returnSaleInvoice->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] == 'title' || $pdfFor['name'] == 'code') {
                        $pdfFor['index'] = null;
                    }

                    $filteredPdfForms[] = $pdfFor;
                }

                // إضافة العنصر الجديد إلى المصفوفة
                $filteredPdfForms[] = [
                    'value' => $sumCodeTitle,
                    'index' => $titleIndex[0],  // استخدام أول قيمة من الـ index
                    'name' => 'sumCodeTitle'
                ];

                // تحديث المصفوفة الأصلية بعد تعديلها
                $PdfForms = $filteredPdfForms;
            }
        }

        $company = CompanySetting::first();
        // تجهيز البيانات المطلوبة لإنشاء ملف PDF
        $data = [
            'returnSaleInvoice' => $returnSaleInvoice,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];

        // تحميل قالب PDF وملء البيانات

        $html = view('pdf.returnSaleInvoice', $data)->render();
        $pdf = $this->pdf($html, 'return_Sale_Invoice');
        return $pdf;
    }

    // __________ هذه التوابع من أجل جلب الزبائن و التثبيتات و المواد أثناء إنشاء فاتورة مرتجع مبيع مع إمكانية الفلترة. __________
    public function viewCustomers(Request $request)
    {
        $customers = $this->getCustomers($request);
        return $this->apiResponse($customers, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function viewTathbeets(Request $request)
    {
        $tathbeets = $this->getTathbeets($request);
        return $this->apiResponse($tathbeets, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function viewProducts(Request $request)
    {
        $products = $this->getProducts($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * التحقق من صحة التثبيت استنادًا إلى معرف التثبيت وتاريخ معين.
     *
     * هذه الطريقة تتحقق من صحة البيانات المدخلة (التاريخ ومعرف التثبيت)، ثم تسترجع بيانات التثبيت بناءً على معرف التثبيت وتاريخ الفاتورة. 
     * تقوم بإرجاع تفاصيل التثبيت عبر واجهة برمجة التطبيقات.
     *
     * @param \Illuminate\Http\Request $request بيانات الطلب التي تحتوي على التاريخ ومعرف التثبيت.
     * @return \Illuminate\Http\Response استجابة تحتوي على تفاصيل التثبيت أو رسالة خطأ إذا فشلت عملية التحقق.
     */
    public function validateTathbeetById(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'tathbeet_id' => 'required|exists:tathbeets,id'
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $tathbeet = $this->getTathbeetById($request);
        return $this->apiResponse($tathbeet, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function downloadPdfA6($id)
    {
        $returnSaleInvoice = ReturnSaleInvoice::find($id);

        // التحقق مما إذا كانت الفاتورة موجودة أم لا
        if (!$returnSaleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حساب عدد الوحدات لكل منتج في الفاتورة
        $unitCounts = $returnSaleInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز كيو آر لرابط فاتورة المرتجع
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/returnSales/details/' . $returnSaleInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);


        $PdfForms = PdfFormA6::where('type', 'ReturnSale')->where('status', 1)->get()->sortBy('index')->toArray();

        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfFormA6::where('type', 'ReturnSale')
        ->where('status', 1)
        ->where(function ($query) {
            $query->where('name', 'title')
                ->orWhere('name', 'code');
        })
        ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where('name', 'title')->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where('name', 'title')->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $returnSaleInvoice->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] == 'title' || $pdfFor['name'] == 'code') {
                        $pdfFor['index'] = null;
                    }

                    $filteredPdfForms[] = $pdfFor;

                }

                // إضافة العنصر الجديد إلى المصفوفة
                $filteredPdfForms[] = [
                    'value' => $sumCodeTitle,
                    'index' => $titleIndex[0],  // استخدام أول قيمة من الـ index
                    'name' => 'sumCodeTitle'
                ];

                // تحديث المصفوفة الأصلية بعد تعديلها
                $PdfForms = $filteredPdfForms;
            }
        }

        $company = CompanySetting::first();

        // تجهيز البيانات المطلوبة لإنشاء ملف PDF
        $data = [
            'returnSaleInvoice' => $returnSaleInvoice,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];

        $html = view('pdf.A6_size.returnSaleInvoice', $data)->render();
        $pdf = $this->pdfA6($html, 'returnSaleInvoice');
        return $pdf;
    }

    /**
     * إرسال فاتورة إرجاع المبيعات عبر WhatsApp.
     *
     * تقوم هذه الطريقة بإرسال فاتورة إرجاع المبيعات إلى المستلمين المحددين عبر WhatsApp بناءً على معرف الفاتورة.
     *
     * @param \Illuminate\Http\Request $request بيانات الطلب التي تحتوي على قائمة المستلمين.
     * @param int $id معرف فاتورة إرجاع المبيعات.
     * @return \Illuminate\Http\Response استجابة تحتوي على رسالة نجاح أو خطأ إذا لم يتم العثور على الفاتورة.
     */
    public function whatsapp(Request $request, $id)
    {
        // استخراج بيانات المستلمين من الطلب
        $recipientsWhatsApp = $request->input('recipients');

        // البحث عن فاتورة إرجاع المبيعات بناءً على المعرف المحدد
        $returnSaleInvoice = ReturnSaleInvoice::find($id);
        if (!$returnSaleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        // حساب عدد الوحدات لكل منتج في الفاتورة
        $unitCounts = $returnSaleInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز كيو آر لرابط فاتورة المرتجع
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/returnSales/details/' . $returnSaleInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfForm::where('type', 'ReturnSale')->where('status', 1)->get()->sortBy('index')->toArray();

        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'ReturnSale')
        ->where('status', 1)
        ->where(function ($query) {
            $query->where('name', 'title')
                ->orWhere('name', 'code');
        })
        ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where('name', 'title')->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where('name',
            'title'
        )->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $returnSaleInvoice->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] == 'title' || $pdfFor['name'] == 'code'
                    ) {
                        $pdfFor['index'] = null;
                    }

                    $filteredPdfForms[] = $pdfFor;
                }

                // إضافة العنصر الجديد إلى المصفوفة
                $filteredPdfForms[] = [
                    'value' => $sumCodeTitle,
                    'index' => $titleIndex[0],  // استخدام أول قيمة من الـ index
                    'name' => 'sumCodeTitle'
                ];

                // تحديث المصفوفة الأصلية بعد تعديلها
                $PdfForms = $filteredPdfForms;
            }
        }

        $company = CompanySetting::first();
        // تجهيز البيانات المطلوبة لإنشاء ملف PDF
        $data = [
            'returnSaleInvoice' => $returnSaleInvoice,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];

        // تحميل قالب PDF وملء البيانات

        $html = view('pdf.returnSaleInvoice', $data)->render();
        $pdf = $this->pdfForWhatsapp($html, 'return_Sale_Invoice');

        // إرسال فاتورة إرجاع المبيعات عبر WhatsApp
        return $this->sendWhatsApp($returnSaleInvoice, $recipientsWhatsApp, 'فاتورة مرتجع مبيع رقم' . "  " . $returnSaleInvoice->code, $pdf);
    }
}
