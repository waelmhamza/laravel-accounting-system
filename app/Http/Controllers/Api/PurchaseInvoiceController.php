<?php

namespace App\Http\Controllers\Api;

use App\Constants\FileTypeConstants;
use App\Constants\InvoiceStatusConstants;
use App\Constants\MessageConstants;
use App\Exports\PurchaseInvoiceExport;
use App\Exports\purchaseInvoicesExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\AveragePurchasePriceReportController;
use App\Http\Controllers\Reports\BoxReportController;
use App\Mail\PurchesIncvoiceMail;
use App\Mail\PurchesIncvoicetMail;
use App\Models\Box;
use App\Models\Category;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomsData;
use App\Models\CustomsDataFile;
use App\Models\Exchange;
use App\Models\Guide;
use App\Models\invoicesExchange;
use App\Models\pdfForm;
use App\Models\PdfFormA6;
use App\Models\PriceType;
use App\Models\Product;
use App\Models\Project;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceFile;
use App\Models\PurchaseInvoiceProduct;
use App\Models\ReturnPurchaseInvoice;
use App\Models\StockExchange;
use App\Models\Storehouse;
use App\Models\Supplier;
use App\Models\Tathbeet;
use App\Models\Unit;
use App\Traits\ApiResponseTrait;
use App\Traits\FileUploadTrait;
use App\Traits\InvoicesTrait;
use App\Traits\NotificationsTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Exception;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use PDF;
use Maatwebsite\Excel\Facades\Excel;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

use Mpdf\Mpdf;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;




use function Laravel\Prompts\select;

class PurchaseInvoiceController extends Controller
{
    use ApiResponseTrait, ServicesTrait, resourceDataTrait, InvoicesTrait, NotificationsTrait, FileUploadTrait;

    /*
    هذا الكود يتعامل مع فواتير الشراء، حيث يتم التحقق من التثبيت المرتبط بكل فاتورة.
    عند إضافة تثبيت للفاتورة، يتم التأكد مما إذا كان التثبيت يعتمد على الكمية أم القيمة.

    إذا كان التثبيت يعتمد على الكمية:
    - يُجمع مجموع الكميات لكل منتج من الفواتير ومرتجعات الشراء.
    - يُقارن المجموع مع كمية التثبيت المتاحة.
    - يتم التحقق من تطابق تصنيف المنتجات.
    - يُراعى تاريخ الفاتورة أثناء العملية.

    إذا كان التثبيت يعتمد على القيمة:
    - يُجمع مجموع صافي القلم لكل فاتورة من فواتير الشراء ومرتجعات الشراء.
    - يُقارن المجموع مع قيمة التثبيت.
    - إذا تخطت القيمة المجموعة للتثبيت، يتم رفض الفاتورة الجديدة.

    يُستخدم هذا الكود لتعديل وإضافة المعلومات المتعلقة بالفواتير والتثبيتات، وفي حالة عدم وجود تثبيت مرتبط بالفاتورة، يتم تجاهل التحقق من التثبيت وإضافة الفاتورة بشكل عادي.
    */

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Purchase Invoices View Purchase Invoices', ['only' => ['index']]);
        $this->middleware('permission:Purchase Invoices View Purchase Invoice By ID', ['only' => ['show']]);
        $this->middleware('permission:Purchase Invoices Add Purchase Invoice', ['only' => ['store']]);
        $this->middleware('permission:Purchase Invoices Edit Purchase Invoice', ['only' => ['update']]);
        $this->middleware('permission:Purchase Invoices Edit Purchase Invoice|Purchase Invoices Add Purchase Invoice', ['only' => ['resourceData', 'viewCustomersAndSuppliers', 'viewTathbeets', 'viewProducts', 'validateTathbeetById']]);
        $this->middleware('permission:Purchase Invoices Archive Purchase Invoice', ['only' => ['delete']]);
        $this->middleware('permission:Purchase Invoices View Archived Purchase Invoices', ['only' => ['trashedPurchaseInvoices']]);
        $this->middleware('permission:Purchase Invoices Restore Purchase Invoice', ['only' => ['restore']]);
        $this->middleware('permission:Purchase Invoices Delete Purchase Invoice', ['only' => ['forceDelete']]);
        $this->middleware('permission:Purchase Invoices Export Purchase Invoices', ['only' => ['exportALL']]);
        $this->middleware('permission:Purchase Invoices Export Purchase Invoice', ['only' => ['export']]);
        $this->middleware('permission:Purchase Invoices Email Purchase Invoice', ['only' => ['email']]);
        $this->middleware('permission:Purchase Invoices PDF Purchase Invoice', ['only' => ['downloadPdf']]);
        $this->middleware('permission:Purchase Invoices WhatsApp Purchase Invoice', ['only' => ['whatsapp']]);
    }

    /**
     * استرجاع قائمة بفواتير الشراء بناءً على البيانات المقدمة للبحث.
     *
     * @param  \Illuminate\Http\Request  $request الطلب الوارد.
     * @return \Illuminate\Http\JsonResponse الاستجابة بقائمة فواتير الشراء المطابقة.
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استرجاع بيانات البحث من الطلب
        $searchCode = $request->input('code');
        $searchStatus = $request->input('status');
        $searchDate = $request->input('date');
        $searchSupplier = $request->input('supplier');
        $searchStorhouse = $request->input('storhouse');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بناء استعلام لاسترجاع فواتير الشراء مع العلاقات ذات الصلة
        $query = PurchaseInvoice::with([
            'convertedFrom',
            'convertedToSale',
            'supplier' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'quantity');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'files',
            'box',
            'priceType',
            'storehouse',
            'currency',
            'products',
        ]);

        // إضافة شروط البحث إذا كانت البيانات المقدمة موجودة
        if ($searchCode || $searchStatus || $searchDate || $searchSupplier || $searchStorhouse || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchSupplier, $searchCurrency, $searchStorhouse, $searchDate, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchStatus)) {
                    $q->where('status', 'like', '%' . $searchStatus . '%');
                }
                if (!empty($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الفاتورة
                }

                if (!empty($searchSupplier)) {
                    $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }
                if (!empty($searchStorhouse)) {
                    $q->whereHas('storehouse', function ($query) use ($searchStorhouse) {
                        $query->where('name', 'like', '%' . $searchStorhouse . '%');
                    });
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        // استرجاع النتائج مع تقسيمها لعدة صفحات
        $purchaseInvoices = $query->paginate(50);

        // إرجاع الاستجابة بقائمة فواتير الشراء المطابقة
        return $this->apiResponse($purchaseInvoices, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * جمع بيانات الموردين، الصناديق، أنواع الأسعار، المستودعات، العملات، والتثبيتات،
     * بالإضافة إلى بيانات المنتجات مع تفاصيلها مثل الفئة والوحدة.
     *
     * @return \Illuminate\Http\JsonResponse الاستجابة بالبيانات المجمعة.
     */
    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $branchId = $request->query('branch_id');

        // استرجاع بيانات الصناديق، أنواع الأسعار، المستودعات، العملات، بتقسيمها على عدة صفحات
        $boxs = $this->getBoxesWithBalances($branchId);
        $priceTypes = PriceType::get();
        $storehouses = Storehouse::when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get();
        $currencies = Currency::get();
        $categories = Category::get();
        $projects = Project::get();
        $guides = Guide::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
        ])->get();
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

        // تجميع البيانات في مصفوفة
        $data = [
            'boxs' => $boxs,
            'priceTypes' => $priceTypes,
            'storehouses' => $storehouses,
            'currencies' => $currencies,
            'categories' => $categories,
            'projects' => $projects,
            'exchanges' => $exchanges,
            'lastStockExchange' => $lastStockExchange,
            'guides' => $guides,
        ];

        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * يقوم بتخزين الفاتورة الجديدة لعملية الشراء.
     *
     * @param  \Illuminate\Http\Request  $request البيانات المرسلة في الطلب.
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            // تحقق من تاريخ الفاتورة
            'date' => 'required|date',
            // تحقق من حالة الفاتورة
            'status' => 'required|in:1,2,4',
            // تحقق من نوع الفاتورة داخلية أم خارجية
            'type' => 'required|in:1,2',
            // تحقق من معدل تبادل الأسهم
            'stock_exchange' => 'nullable',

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

            // تحقق من مكان التسليم
            'delivery_place' => 'nullable',
            // تحقق من مكتب الشحن
            'shipping_office' => 'nullable',
            // تحقق من الملاحظات
            'note' => 'nullable',
            // تحقق من نسبة الخصم
            'percent_discount' => 'nullable',
            // تحقق من الخصم الثابت
            'const_discount' => 'nullable',
            // تحقق من إجمالي السعر الصافي
            'total_net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'total_net_price_name' => 'required|string|max:255',
            // تحقق من معرف المورد
            'customer_id' => [
                'required_without:supplier_id',
                function ($attribute, $value, $fail) use ($request) {
                    if (!empty($request['customer_id']) && !empty($request['supplier_id'])) {
                        $fail('يرجى إما إرسال الزبون أول المورد, ليس كلاهما!.');
                        return;
                    }
                },
                'exists:customers,id',
            ],
            'supplier_id' => [
                'required_without:customer_id',
                'exists:suppliers,id',
            ],            // تحقق من معرف الصندوق
            // 'box_id' => 'nullable|exists:boxes,id',

            'box_id' => [
                'required_if:status,1,4',
                'exists:boxes,id',
                function ($attribute, $value, $fail) use ($request) {
                    $box = Box::find($request->box_id);
                    $boxCurrencyId = $box->currency_id;
                    $invoiceCurrencyId = $request->currency_id;
                    if ($invoiceCurrencyId != $boxCurrencyId) {
                        $fail('عملة الفاتورة لا تتوافق مع عملة الصندوق!');
                        return;
                    }
                    if ($value && $request->status == 2) {
                        $fail('لا يمكن ارسال صندوق لفاتورة آجلة !');
                        return;
                    }
                }
            ],

            // تحقق من معرف نوع السعر
            'price_type_id' => 'required|exists:price_types,id',
            // تحقق من معرف المستودع
            'storehouse_id' => 'required|exists:storehouses,id',
            // تحقق من معرف التثبيت
            'tathbeet_id' => 'nullable|exists:tathbeets,id',
            // تحقق من معرف العملة
            'currency_id' => 'required|exists:currencies,id',
            // تحقق من معرف المشروع
            'project_id' => 'nullable|exists:projects,id',
            // تحقق من المنتجات المرسلة
            'products' => 'required|array',
            // تحقق من معرفات المنتجات
            'products.*.product_id' => 'required|exists:products,id',
            // تحقق من أسعار المنتجات
            'products.*.price' => 'required|numeric|between:0.001,99999999999999.999',
            // تحقق من كميات المنتجات
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            // تحقق من نسب الخصم على المنتجات
            'products.*.percent_discount' => 'nullable',
            // تحقق من الأسعار الصافية للمنتجات
            'products.*.net_price' => 'required|numeric|between:0.001,99999999999999.999',
            // تحقق من الملاحظات على المنتجات
            'products.*.note' => 'nullable|string|max:255',
            // تحقق من صيغ الملفات المرفقة
            'files.*' => 'mimes:jpeg,jpg,png,gif,svg,mp4,avi,mov,pdf',
            'convertible_type' => 'nullable|string|in:Order,InOutStorehouse',
            'convertible_id' => 'required_if:convertible_type,Order,InOutStorehouse|int',

            'customs_data' => 'nullable|array',
            'customs_data.*.category_id' => 'required_without:customs_data.*.product_id|exists:categories,id',
            'customs_data.*.product_id' => 'required_without:customs_data.*.category_id|exists:products,id',
            'customs_data.*.files' => 'required|array',
            'customs_data.*.files.*' => 'required|mimes:jpeg,jpg,png,gif,svg,mp4,avi,mov,pdf',
            'branch_id' => 'required|exists:branches,id',

        ]);

        // إذا كان هناك أخطاء في التحقق من الصحة، يتم إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        DB::beginTransaction();

        try {
            // التحقق من أن إجمالي السعر الصافي للمنتجات مطابق للقيمة المطلوبة
            $products = $request->input('products');
            // if (!$this->validateTotalNetPrice($products, $request->percent_discount, $request->const_discount, $request->total_net_price)) {
            //     return $this->apiResponse(null, 'حدث خطأ في حساب مجموع صافي قلم الفاتورة!', 400);
            // }


            // التحقق من صحة تثبيت الفاتورة
            $tathbeetValidation = $this->validateTethbeetForPurchase($request, 'store');
            // return $tathbeetValidation;

            if (strpos($tathbeetValidation, 'products_dont_belong') !== false) {
                $productsNames = substr($tathbeetValidation, strlen('products_dont_belong: '));
                return $this->apiResponse(null, "المواد التالية لا تنتمي لصنف التثبيت: $productsNames", 403);
            } elseif ($tathbeetValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ الفاتورة يجب ان يكون بعد او مساوي لتاريخ التثبيت!', 403);
            } elseif ($tathbeetValidation === 'quantity_exceeded') {
                return $this->apiResponse(null, 'تم تجاوز كمية التثبيت', 403);
            } elseif ($tathbeetValidation === 'value_exceeded') {
                return $this->apiResponse(null, 'تم تجاوز قيمة التثبيت', 403);
            }

            // إضافة معرف المستخدم الذي أنشأ الفاتورة
            $request['created_by'] = auth()->user()->id;

            // إنشاء الفاتورة الجديدة
            $purchaseInvoice = PurchaseInvoice::create($request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $purchaseInvoice->id, 'PurchaseInvoice');

            // إنشاء منتجات الفاتورة
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'purchase_invoice_id' => $purchaseInvoice->id,
                    'product_id' => $product['product_id'],
                    'price' => $product['price'],
                    'quantity' => $product['quantity'],
                    'percent_discount' => $product['percent_discount'],
                    'net_price' => $product['net_price'],
                    'note' => $product['note'],
                ];

                $this->updateLastPurchasePrice($product, $purchaseInvoice);
            }
            PurchaseInvoiceProduct::insert($productsData);
            
            $this->handleAvgPrice($purchaseInvoice->products);

            // إضافة الملفات المرفقة إذا وجدت
            if ($request->hasFile('files')) {
                $files = $request->file('files');
                foreach ($files as $file) {
                    $path = null;
                    $type = null;
                    $originalName = $file->getClientOriginalName();
                    $extension = $file->getClientOriginalExtension();
                    $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $purchaseInvoice->code . '_' . date('Y.m.d_His') . '.' . $extension;

                    if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                        $path = $file->storeAs('purchase-Invoice-File', $newName, 'images');
                        $type = FileTypeConstants::FILE_TYPE_IMAGE;
                    } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {
                        $path = $file->storeAs('purchase-Invoice-File', $newName, 'videos');
                        $type = FileTypeConstants::FILE_TYPE_VIDEO;
                    } elseif (in_array($extension, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'xml', 'ppt', 'pptx'])) {
                        $path = $file->storeAs('purchase-Invoice-File', $newName, 'files');
                        $type = FileTypeConstants::FILE_TYPE_FILE;
                    }
                    PurchaseInvoiceFile::create([
                        'file' => $path,
                        'type' => $type,
                        'purchase_invoice_id' => $purchaseInvoice->id,
                    ]);
                }
            }



            // في حالة عدم نجاح إنشاء الفاتورة
            if (!$purchaseInvoice) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            // إنشاء ملف PDF للفاتورة
            $this->PurchaseInvoicePDF($purchaseInvoice->id, 'store');

            $whatsAppServiceEnabled = config('globals.whatsapp_service');
            if ($purchaseInvoice->customer_id && $whatsAppServiceEnabled) {
                $customerWhatsApp = Customer::find($purchaseInvoice->customer_id)->value('whatsapp');

                if ($customerWhatsApp) {
                    $request['report_currency_id'] = $purchaseInvoice->customer->currency_id;
                    $request['customer_id'] = $purchaseInvoice->customer_id;

                    $whatsApp = $this->whatsAppInvoiceToCustomer($request['customer_id'], $purchaseInvoice->id, 'purchaseInvoice', $request);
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

            // معالجة سجل النموذج المحول إلى فاتورة الشراء
            $convertedItemValidation = $this->handleConvertedItemToPurchase($purchaseInvoice, $request->input('convertible_type'), $request->input('convertible_id'));
            if ($convertedItemValidation === 'model_does_not_exist') {
                return $this->apiResponse(null, 'العنصر الذي يتم تحويله غير موجود!', 403);
            } elseif ($convertedItemValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ الفاتورة يجب ان يكون بعد او مساوي لتاريخ العنصر المحولة منه!', 403);
            } elseif ($convertedItemValidation === 'already_converted') {
                return $this->apiResponse(null, 'العنصر الذي يتم تحويله محول بالفعل!', 403);
            } elseif ($convertedItemValidation === 'out_storehouse_not_allowed') {
                return $this->apiResponse(null, 'لا يمكن تحويل إخراج مستودع إلى فاتورة شراء!', 403);
            } elseif ($convertedItemValidation === 'order_not_checked') {
                return $this->apiResponse(null, 'طلب توريد المواد الذي يتم تحويله غير مدقق', 403);
            } elseif ($convertedItemValidation === 'in_storehouse_not_checked') {
                return $this->apiResponse(null, 'إدخال المستودع الذي يتم تحويله غير مدقق', 403);
            }

            // إرسال الإشعارات و تخزينها
            $this->handlePurchaseNotifications($purchaseInvoice, 'store');

            // معالجة البيانات الجمركية
            $this->handlePurchaseInvoiceCustomsData($purchaseInvoice->id, $request);

            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات الفاتورة الجديدة
            return $this->apiResponse($purchaseInvoice, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم بعرض تفاصيل فاتورة الشراء المحددة.
     *
     * @param  int  $id معرف الفاتورة.
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        // البحث عن فاتورة الشراء مع البيانات ذات الصلة
        $purchaseInvoice = PurchaseInvoice::with([
            // استرداد تفاصيل المورد
            'supplier' => function ($query) {
                $query->with('branch:id,name');
            },
            // استعلام لجلب بيانات الزبون واختيار الحقول المطلوبة فقط
            'customer' => function ($query) {
                $query->with('branch:id,name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'project' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            // استرداد تفاصيل التثبيت
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'type', 'date', 'quantity', 'value', 'discount', 'category_id')->with('category:id,code,name');
            },
            // استرداد تفاصيل المستخدم الذي أنشأ الفاتورة
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            // استرداد الملفات المرفقة
            'files',
            // استرداد تفاصيل الصندوق
            'box',
            // استرداد تفاصيل نوع السعر
            'priceType',
            // استرداد تفاصيل المستودع
            'storehouse',
            // استرداد تفاصيل العملة
            'currency',
            // استرداد فاتورة المبيع في حال كانت فاتورة الشراء قد تحولت لها
            'convertedToSale',
            'convertedFrom',
            'exchanges',
            'expensesBonds',
            'customsData' => function ($query) {
                $query->with([
                    'product' => function ($proQuery) {
                        $proQuery->select('id', 'code', 'name');
                    },
                    'category' => function ($catQuery) {
                        $catQuery->select('id', 'code', 'name');
                    },
                    'files'
                ]);
            },
            'convertedFrom.convertible.createdBy',
        ])->find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // الحصول على سلسلة تحويلات الفاتورة إن وجدت
        $conversionChain = $this->getConversionChain($purchaseInvoice);
        $purchaseInvoice['conversion_chain'] = $conversionChain;

        $exchanges = $purchaseInvoice->exchanges;
        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['invoicesable_type']);
            unset($exchange['invoicesable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }
        // اذا كان للفاتورة تثبيت, جلب ما تبقى من كميته أو قيمته
        if ($purchaseInvoice->tathbeet) {
            $tathbeet = $purchaseInvoice->tathbeet;
            $data = $this->getTathbeetRemains($tathbeet->id);
            $tathbeet['remain_quantities'] = $data['remain_quantities'];
            $tathbeet['remain_values'] = $data['remain_values'];
            $tathbeetCategory = Category::find($tathbeet['category']['id']);
            $childCategoriesIDs = $tathbeetCategory->allChildren()->pluck('id')->toArray();
            $childCategoriesIDs[] = $tathbeet['category']['id'];
            $tathbeet['category']['children_IDs'] = $childCategoriesIDs;
        }

        $products = $purchaseInvoice->products()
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

        $purchaseInvoice['products'] = $products;

        if ($purchaseInvoice->expensesBonds) {
            $bondsAmount = 0;
            $expensesBonds = $purchaseInvoice->expensesBonds;
            foreach ($expensesBonds as  $bond) {
                $bond->amount = $this->convertBondCurrency($bond, 'ExpensesBond', $purchaseInvoice->currency_id);
                $bondsAmount += $bond->amount;
                $bond->currency;
                $bond->statement;
                $bond->box;
                $bond->category;
            }
            $purchaseInvoice->expenses_bonds = $expensesBonds;
            $purchaseInvoice->expenses_bonds_amount = $bondsAmount;
        }
        if ($purchaseInvoice->box) {


            $boxController = new BoxReportController();
            $request = new Request();

            // إعداد طلب جديد يحتوي على معرف الصندوق
            $request['box_id'] = $purchaseInvoice->box->id;

            // حساب الرصيد للصندوق الحالي
            $boxController = $boxController->total($request);

            // جلب البيانات الأصلية لنتيجة حساب الرصيد
            $boxControllerData = $boxController->getOriginalContent();

            // تعيين الرصيد للصندوق الحالي
            $purchaseInvoice->box['balance'] = $boxControllerData['data']['balance'];
        }

        // إرجاع استجابة JSON تحتوي على تفاصيل فاتورة الشراء
        return $this->apiResponse($purchaseInvoice, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * يقوم بتحديث الفاتورة المرتبطة بمعرف محدد.
     *
     * @param  \Illuminate\Http\Request  $request البيانات المرسلة في الطلب.
     * @param  int  $id معرف الفاتورة التي تحتاج إلى التحديث.
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            // تحقق من تاريخ الفاتورة
            'date' => 'required|date',
            // تحقق من حالة الفاتورة
            'status' => 'required|in:1,2,4',
            // تحقق من نوع الفاتورة داخلية أم خارجية
            'type' => 'required|in:1,2',
            // تحقق من معدل تبادل الأسهم
            'stock_exchange' => 'nullable',
            // تحقق من مكان التسليم
            'delivery_place' => 'nullable',
            // تحقق من مكتب الشحن
            'shipping_office' => 'nullable',
            // تحقق من الملاحظات
            'note' => 'nullable',
            // تحقق من نسبة الخصم
            'percent_discount' => 'nullable',
            // تحقق من الخصم الثابت
            'const_discount' => 'nullable',
            // تحقق من إجمالي السعر الصافي
            'total_net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'total_net_price_name' => 'required|string|max:255',
            // تحقق من معرف المورد
            'customer_id' => [
                'required_without:supplier_id',
                function ($attribute, $value, $fail) use ($request) {
                    if (!empty($request['customer_id']) && !empty($request['supplier_id'])) {
                        $fail('يرجى إما إرسال الزبون أول المورد, ليس كلاهما!.');
                        return;
                    }
                },
                'exists:customers,id',
            ],
            'supplier_id' => [
                'required_without:customer_id',
                'exists:suppliers,id',
            ],
            // تحقق من معرف الصندوق
            // 'box_id' => 'nullable|exists:boxes,id',

            'box_id' => [
                'required_if:status,1,4',
                'exists:boxes,id',
                function ($attribute, $value, $fail) use ($request) {
                    $box = Box::find($request->box_id);
                    $boxCurrencyId = $box->currency_id;
                    $invoiceCurrencyId = $request->currency_id;
                    if ($invoiceCurrencyId != $boxCurrencyId) {
                        $fail('عملة الفاتورة لا تتوافق مع عملة الصندوق!');
                        return;
                    }
                    if ($value && $request->status == 2) {
                        $fail('لا يمكن ارسال صندوق لفاتورة آجلة !');
                        return;
                    }
                }
            ],

            // تحقق من معرف نوع السعر
            'price_type_id' => 'required|exists:price_types,id',
            // تحقق من معرف المستودع
            'storehouse_id' => 'required|exists:storehouses,id',
            // تحقق من معرف التثبيت
            'tathbeet_id' => 'nullable|exists:tathbeets,id',
            // تحقق من معرف المشروع
            'project_id' => 'nullable|exists:projects,id',
            // تحقق من معرف العملة
            'currency_id' => 'required|exists:currencies,id',
            // تحقق من المنتجات المرسلة
            'products' => 'required|array',
            // تحقق من معرفات المنتجات
            'products.*.product_id' => 'required|exists:products,id',
            // تحقق من أسعار المنتجات
            'products.*.price' => 'required|numeric|between:0.001,99999999999999.999',
            // تحقق من كميات المنتجات
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            // تحقق من نسب الخصم على المنتجات
            'products.*.percent_discount' => 'nullable',
            // تحقق من الأسعار الصافية للمنتجات
            'products.*.net_price' => 'required|numeric|between:0.001,99999999999999.999',
            // تحقق من الملاحظات على المنتجات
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

            'customs_data' => 'nullable|array',
            'customs_data.*.type' => 'required|in:add,edit,delete',
            'customs_data.*.id' => 'required_if:customs_data.*.type,edit,delete|exists:customs_data,id',
            'customs_data.*.category_id' => 'exists:categories,id',
            'customs_data.*.product_id' => 'exists:products,id',
            'customs_data.*.files' => 'nullable|array',
            'customs_data.*.files.*.type' => 'required|in:add,edit,delete',
            'customs_data.*.files.*.id' => 'required_if:customs_data.*.files.*.type,edit,delete|exists:customs_data_files,id',
            'customs_data.*.files.*.file' => 'required_if:customs_data.*.files.*.type,add,edit|mimes:jpeg,jpg,png,gif,svg,mp4,avi,mov,pdf',


            'files' => 'nullable|array', // الملفات اختيارية
            'files.*.mod' => 'required|in:add,edit,delete', // العملية المطلوبة: إضافة، تعديل، حذف
            'files.*.file' => 'required_if:files.*.mod,add|mimes:jpeg,png,gif,svg,jpg,mp4,avi,mov,pdf,doc,docx,xls,xlsx,csv,xml,ppt,pptx,dwg,dxf', // الملف مطلوب عند الإضافة
            'files.*.id' => 'required_if:files.*.mod,edit,delete|exists:purchase_invoice_files,id', // معرف الملف مطلوب عند التعديل أو الحذف
            'branch_id' => 'required|exists:branches,id',
        ]);

        // إذا كان هناك أخطاء في التحقق من الصحة، يتم إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // البحث عن الفاتورة المرتبطة بالمعرف المحدد
        $purchaseInvoice = PurchaseInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();

        try {
            // التحقق من إجمالي السعر الصافي للمنتجات ومطابقته للقيمة المطلوبة
            $products = $request->input('products');
            // if (!$this->validateTotalNetPrice($products, $request->percent_discount, $request->const_discount, $request->total_net_price)) {
            //     return $this->apiResponse(null, 'حدث خطأ في حساب مجموع صافي قلم الفاتورة!', 400);
            // }

            // إضافة معرف فاتورة المبيع إلى البيانات الواردة للطلب
            $request['purchase_invoice_id'] = $id;

            // التحقق من صحة تثبيت الفاتورة
            $tathbeetValidation = $this->validateTethbeetForPurchase($request, 'update');

            // معالجة نتائج التحقق من تثبيت الفاتورة
            if (strpos($tathbeetValidation, 'products_dont_belong') !== false) {
                $productsNames = substr($tathbeetValidation, strlen('products_dont_belong: '));
                return $this->apiResponse(null, "المواد التالية لا تنتمي لصنف التثبيت: $productsNames", 403);
            } elseif ($tathbeetValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ الفاتورة يجب ان يكون بعد او مساوي لتاريخ التثبيت!', 403);
            } elseif ($tathbeetValidation === 'quantity_exceeded') {
                return $this->apiResponse(null, 'تم تجاوز كمية التثبيت', 403);
            } elseif ($tathbeetValidation === 'value_exceeded') {
                return $this->apiResponse(null, 'تم تجاوز قيمة التثبيت', 403);
            }

            if ($purchaseInvoice->type == 2 && count($purchaseInvoice->expensesBonds) > 0 && $request->type == 1)
                return $this->apiResponse(null, 'لا يمكن تحويل الفاتورة لداخلية لوجود سندات مصروفات متعلقة بها!', 403);

            // تحديث سجل التحديثات للفاتورة
            $updateHistory = $purchaseInvoice->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];
            $purchaseInvoice->update_history = $updateHistory;

            if (isset($request['customer_id'])) {
                $purchaseInvoice->supplier()->dissociate();
            } else {
                $purchaseInvoice->customer()->dissociate();
            }

            if (isset($request['percent_discount'])) {
                $purchaseInvoice->percent_discount = null;
            } elseif (isset($request['const_discount'])) {
                $purchaseInvoice->const_discount = null;
            }
            // تحديث بيانات الفاتورة



            if ($request->has('files')) {
                $filesToAdd = [];
                foreach ($request['files'] as $fileEntry) {
                    $mod = $fileEntry['mod'];
                    if ($mod === 'add') {
                        $file = $fileEntry['file'];
                        $extension = $file->getClientOriginalExtension();
                        $originalName = $file->getClientOriginalName();
                        $code = $purchaseInvoice->code;
                        $date = date('Y.m.d_His');

                        $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                        if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $path = $file->storeAs(
                                'purchase-Invoice-File',
                                $newName,
                                'images'
                            );
                            $type = FileTypeConstants::FILE_TYPE_IMAGE;
                        } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {
                            $path = $file->storeAs(
                                'purchase-Invoice-File',
                                $newName,
                                'videos'
                            );
                            $type = FileTypeConstants::FILE_TYPE_VIDEO;
                        } else {
                            $path = $file->storeAs(
                                'purchase-Invoice-File',
                                $newName,
                                'files'
                            );
                            $type = FileTypeConstants::FILE_TYPE_FILE;
                        }

                        $filesToAdd[] = [
                            'file' => $path,
                            'type' => $type,
                            'purchase_invoice_id' => $purchaseInvoice->id,
                        ];
                    } elseif ($mod === 'edit') {
                        $PurchaseInvoiceFile = PurchaseInvoiceFile::find($fileEntry['id']);

                        if (!$PurchaseInvoiceFile) {
                            continue;
                        }
                        if (isset($fileEntry['file'])) {
                            $file_path = $PurchaseInvoiceFile->file;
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
                            $code = $purchaseInvoice->code;
                            $date = date('Y.m.d_His');

                            $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                            if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                                $path = $file->storeAs('purchase-Invoice-File', $newName, 'images');
                                $type = FileTypeConstants::FILE_TYPE_IMAGE;
                            } elseif (in_array($extension, [
                                'mp4',
                                'avi',
                                'mov'
                            ])) {
                                $path = $file->storeAs('purchase-Invoice-File', $newName, 'videos');
                                $type = FileTypeConstants::FILE_TYPE_VIDEO;
                            } else {
                                $path = $file->storeAs('purchase-Invoice-File', $newName, 'files');
                                $type = FileTypeConstants::FILE_TYPE_FILE;
                            }

                            $PurchaseInvoiceFile->update([
                                'file' => $path,
                                'type' => $type,

                            ]);
                        }
                    } elseif ($mod === 'delete') {
                        $PurchaseInvoiceFile = PurchaseInvoiceFile::find($fileEntry['id']);
                        if (!$PurchaseInvoiceFile) {
                            continue;
                        }
                        $file_path = $PurchaseInvoiceFile->file;
                        $file_extension = pathinfo($file_path, PATHINFO_EXTENSION);

                        if (in_array($file_extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_IMAGE);
                        } elseif (in_array($file_extension, ['mp4', 'avi', 'mov'])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_VIDEO);
                        } else {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_FILE);
                        }

                        $PurchaseInvoiceFile->delete();
                    }
                }

                if (!empty($filesToAdd)) {
                    PurchaseInvoiceFile::insert($filesToAdd);
                }
            }

            $purchaseInvoice->update($request->all());


            // معالجة أسعار الصرف
            $this->handleExchanges($request, $purchaseInvoice->id, 'PurchaseInvoice');

            // فصل المنتجات المرتبطة بالفاتورة القديمة
            $purchaseInvoice->products()->detach();

            // إضافة المنتجات الجديدة إلى الفاتورة
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'purchase_invoice_id' => $purchaseInvoice->id,
                    'product_id' => $product['product_id'],
                    'price' => $product['price'],
                    'quantity' => $product['quantity'],
                    'percent_discount' => $product['percent_discount'],
                    'net_price' => $product['net_price'],
                    'note' => $product['note'],
                ];
                $this->updateLastPurchasePrice($product, $purchaseInvoice);
            }
            PurchaseInvoiceProduct::insert($productsData);

            $this->handleAvgPrice($purchaseInvoice->products);


            // إنشاء ملف PDF للفاتورة بعد التحديث
            $this->purchaseInvoicePDF($purchaseInvoice->id, 'update');

            $whatsAppServiceEnabled = config('globals.whatsapp_service');
            if ($purchaseInvoice->customer_id && $whatsAppServiceEnabled) {
                if (Customer::find($purchaseInvoice->customer_id)->value('whatsapp')) {
                    $request['report_currency_id'] = $purchaseInvoice->customer->currency_id;
                    $request['customer_id'] = $purchaseInvoice->customer_id;

                    // إرسال فاتورة البيع للزبون عبر التليجرام
                    $whatsApp = $this->whatsAppInvoiceToCustomer($request['customer_id'], $purchaseInvoice->id, 'purchaseInvoice', $request);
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
            $this->handlePurchaseNotifications($purchaseInvoice, 'update');

            // إذا كانت الفاتورة خارجية و لديها سندات مصروفات فنعالج اسعار تكلفة موادها
            if ($purchaseInvoice->type == 2 && count($purchaseInvoice->expensesBonds) > 0)
                $this->handlePurchaseInvoiceProductsCosts($purchaseInvoice->id);

            // معالجة البيانات الجمركية
            $this->handlePurchaseInvoiceCustomsData($purchaseInvoice->id, $request);

            DB::commit();
            // إرجاع استجابة ناجحة تحتوي على الفاتورة المحدثة
            return $this->apiResponse($purchaseInvoice, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * يقوم بحذف الفاتورة المرتبطة بمعرف محدد.
     *
     * @param  int  $id معرف الفاتورة التي تحتاج إلى الحذف.
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        // البحث عن الفاتورة المرتبطة بالمعرف المحدد
        $purchaseInvoice = PurchaseInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة نجاح
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }

        DB::beginTransaction();
        try {
            $products = PurchaseInvoiceProduct::where('purchase_invoice_id', $purchaseInvoice->id)->get();
            // التحقق من كميات المنتجات
            $productsValidator = $this->validateProductsQuantities($products, $purchaseInvoice->storehouse_id);

            if (!empty($productsValidator) || $purchaseInvoice->expensesBonds->count() > 0 || $purchaseInvoice->customsData->count() > 0) {
                // إرجاع الرسالة كجزء من الاستجابة
                return $this->apiResponse(null, 'لا يمكن حذف هذه الفاتورة!', 403);
            }
            // حذف الفاتورة
            $purchaseInvoice->delete();

            // إرسال الإشعارات و تخزينها
            $this->handlePurchaseNotifications($purchaseInvoice, 'archive');

            // معالجة متوسط سعر الشراء لمواد الفاتورة عند الحذف
            $this->handleAvgPrice($purchaseInvoice->products);

            DB::commit();
            // إرجاع رسالة نجاح
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم بإسترجاع الفواتير المحذوفة وفقاً للمعايير المحددة.
     *
     * @param  \Illuminate\Http\Request  $request البيانات المرسلة في الطلب.
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedPurchaseInvoices(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استخراج بيانات البحث من الطلب
        $searchCode = $request->input('code');
        $searchStatus = $request->input('status');
        $searchDate = $request->input('date');
        $searchSupplier = $request->input('supplier');
        $searchStorhouse = $request->input('storhouse');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // إعداد الاستعلام لاسترجاع الفواتير المحذوفة مع العلاقات
        $query = PurchaseInvoice::with([
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'quantity');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'files',
            'box',
            'priceType',
            'storehouse',
            'currency',
            'products',
        ]);

        // التحقق مما إذا كان هناك بيانات بحث محددة
        if ($searchCode || $searchStatus || $searchDate || $searchSupplier || $searchStorhouse || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchSupplier, $searchCurrency, $searchStorhouse, $searchDate, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                // التحقق مما إذا كان هناك رقم فاتورة محدد
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                // التحقق مما إذا كان هناك حالة محددة
                if (!empty($searchStatus)) {
                    $q->where('status', 'like', '%' . $searchStatus . '%');
                }
                // التحقق مما إذا كان هناك تاريخ محدد
                if (!empty($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }

                // التحقق مما إذا كان هناك مورد محدد
                if (!empty($searchSupplier)) {
                    $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }
                // التحقق مما إذا كان هناك مستودع محدد
                if (!empty($searchStorhouse)) {
                    $q->whereHas('storehouse', function ($query) use ($searchStorhouse) {
                        $query->where('name', 'like', '%' . $searchStorhouse . '%');
                    });
                }
                // التحقق مما إذا كان هناك عملة محددة
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        // استرجاع الفواتير المحذوفة وتقسيمها لصفحات بحجم 50 فاتورة لكل صفحة
        $purchaseInvoices = $query->onlyTrashed()->paginate(50);

        // إرجاع الاستجابة بالبيانات المسترجعة
        return $this->apiResponse($purchaseInvoices, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * يقوم بإعادة استعادة الفاتورة المحذوفة المرتبطة بمعرف محدد.
     *
     * @param  int  $id معرف الفاتورة التي تحتاج إلى الاستعادة.
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        // البحث عن الفاتورة المحذوفة المرتبطة بالمعرف المحدد
        $purchaseInvoice = PurchaseInvoice::onlyTrashed()->find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // التحقق من صحة تثبيت الفاتورة
        $tathbeetValidation = $this->validatePurchaseForRestore($id);

        if (!$tathbeetValidation) {
            return $this->apiResponse(null, 'لا يمكن استعادة الفاتورة بسبب عدم وجود كمية او قيمة بالتثبيت الخاص بالفاتورة', 404);
        }
        // استعادة الفاتورة المحذوفة
        $purchaseInvoice->restore();

        // إرسال الإشعارات و تخزينها
        $this->handlePurchaseNotifications($purchaseInvoice, 'restore');

        // معالجة متوسط سعر الشراء لمواد الفاتورة عند الاسترجاع
        $this->handleAvgPrice($purchaseInvoice->products);

        // إرجاع رسالة نجاح مع الفاتورة المستعادة
        return $this->apiResponse($purchaseInvoice, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * يقوم بحذف الفاتورة نهائيًا (بشكل دائم) بمعرف محدد.
     *
     * @param  int  $id معرف الفاتورة التي تحتاج إلى الحذف النهائي.
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        // البحث عن الفاتورة المحذوفة المرتبطة بالمعرف المحدد مع استرجاع الفواتير المحذوفة
        $purchaseInvoice = PurchaseInvoice::withTrashed()->find($id);

        // البحث عن الملفات المرتبطة بالفاتورة
        $files = PurchaseInvoiceFile::where('purchase_invoice_id', $id)->get();

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء ملف PDF للفاتورة قبل حذفها نهائيًا
        $this->purchaseInvoicePDF($purchaseInvoice->id, 'forceDelete');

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



        // حذف الفاتورة نهائيًا من قاعدة البيانات
        $purchaseInvoice->forceDelete();

        $purchaseInvoice->exchanges()->delete();

        // إرسال الإشعارات و تخزينها
        $this->handlePurchaseNotifications($purchaseInvoice, 'delete');

        // إرجاع رسالة نجاح
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

    /**
     * يقوم بتوليد وتنزيل ملف PDF يحتوي على بيانات فاتورة الشراء المحددة.
     *
     * @param  int  $id معرف فاتورة الشراء التي تحتاج إلى تنزيلها.
     * @return \Illuminate\Http\Response
     */
    public function downloadPdf($id)
    {
        // البحث عن فاتورة الشراء المرتبطة بالمعرف المحدد
        $purchaseInvoice = PurchaseInvoice::find($id);

        // التحقق مما إذا كانت الفاتورة موجودة
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // استعداد البيانات المطلوبة لتوليد ملف PDF
        $unitCounts = $purchaseInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/purchases/details/' . $purchaseInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfForm::where('type', 'Purchase')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'Purchase')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $purchaseInvoice->code;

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

        // التحقق إذا كانت هناك أي تقاطع بين ال index لـ title و code

        $company = CompanySetting::first();

        $data = [
            'purchaseInvoice' => $purchaseInvoice,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'qrCode' => $qrCode,
            'company' => $company,

        ];
        // return $data;
        $html = view('pdf.purchaseInvoice', $data)->render();

        $pdf = $this->pdf($html, 'purchaseInvoice');
        return $pdf;
    }

    /**
     * يقوم بإرسال الفاتورة عبر البريد الإلكتروني إلى المستلمين المحددين.
     *
     * @param  \Illuminate\Http\Request  $request البيانات المرسلة في الطلب.
     * @param  int  $id معرف الفاتورة التي سيتم إرسالها.
     * @return \Illuminate\Http\JsonResponse
     */
    public function email(Request $request, $id)
    {
        // التحقق من صحة البيانات المدخلة باستخدام الفاليديتور
        $validator = Validator::make($request->all(), [
            'recipients' => 'required|array',
            'recipients.*' => 'email',
        ]);

        // في حالة فشل التحقق، يتم إرجاع رسالة الخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استخراج عناوين البريد الإلكتروني للمستلمين من الطلب
        $recipientEmails = $request->input('recipients');

        // البحث عن الفاتورة المرتبطة بالمعرف المحدد
        $purchaseInvoice = PurchaseInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إعداد البيانات المطلوبة لإرسال البريد الإلكتروني
        $unitCounts = $purchaseInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/purchases/details/' . $purchaseInvoice->id);
        $qrCode = str_replace(
            '<?xml version="1.0" encoding="UTF-8"?>',
            '',
            $qrCode
        );

        $PdfForms = PdfForm::where('type', 'Purchase')->where(
            'status',
            1
        )->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'Purchase')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $purchaseInvoice->code;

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

        // التحقق إذا كانت هناك أي تقاطع بين ال index لـ title و code

        $company = CompanySetting::first();

        $data = [
            'purchaseInvoice' => $purchaseInvoice,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'qrCode' => $qrCode,
            'company' => $company,

        ];


        // إرسال الفاتورة عبر البريد الإلكتروني لكل مستلم
        foreach ($recipientEmails as $recipient) {
            try {
                $user = auth()->user(); // Get the authenticated user
                $smtpUsername = $user->email;
                $smtpPassword = Crypt::decryptString($user->mailing_password);
                $mailable = new PurchesIncvoiceMail($data, $smtpUsername, $smtpPassword, $user->email, $user->name);
                Mail::to($recipient)->queue($mailable);
            } catch (Exception $ex) {
                $message = $ex->getMessage();
                return $this->apiResponse(null, $message, 500);
            }
        }

        // إرجاع رسالة نجاح في حالة نجاح الإرسال
        return $this->apiResponse(null, 'تم إرسال الفاتورة بنجاح', 200);
    }

    /**
     * يقوم بتصدير جميع فواتير الشراء المطابقة لمعايير البحث إلى ملف Excel.
     *
     * @param  \Illuminate\Http\Request  $request البيانات المرسلة في الطلب.
     * @return \Illuminate\Http\Response
     */
    public function exportALL(Request $request)
    {
        // استخراج معايير البحث من الطلب
        $searchCode = $request->input('code');
        $searchStatus = $request->input('status');
        $searchDate = $request->input('date');
        $searchSupplier = $request->input('supplier');
        $searchStorhouse = $request->input('storhouse');
        $searchCurrency = $request->input('currency');

        // إعداد الاستعلام مع علاقات البيانات الضرورية
        $query = PurchaseInvoice::with([
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'quantity');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'files',
            'box',
            'priceType',
            'storehouse',
            'currency',
            'products',
        ]);

        // تطبيق عمليات البحث إذا كانت هناك معايير بحث محددة
        if ($searchCode || $searchStatus || $searchDate || $searchSupplier || $searchStorhouse || $searchCurrency) {
            $query->where(function ($q) use ($searchCode, $searchSupplier, $searchCurrency, $searchStorhouse) {
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchStatus)) {
                    $q->where('status', 'like', '%' . $searchStatus . '%');
                }
                if (!empty($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }

                if (!empty($searchSupplier)) {
                    $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }
                if (!empty($searchStorhouse)) {
                    $q->whereHas('storehouse', function ($query) use ($searchStorhouse) {
                        $query->where('name', 'like', '%' . $searchStorhouse . '%');
                    });
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        // جلب جميع الفواتير المطابقة لعمليات البحث
        $purchaseInvoices = $query->get();

        // في حالة عدم وجود بيانات للتصدير، يتم إرجاع رسالة خطأ
        if ($purchaseInvoices->isEmpty()) {
            return $this->apiResponse(null, 'No data available for export.', 404);
        }

        // تنفيذ عملية التصدير إلى ملف Excel وتنزيله
        return Excel::download(new purchaseInvoicesExport($purchaseInvoices), 'purchaseInvoices_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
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
        $purchaseInvoice = PurchaseInvoice::with([
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            // استعلام لجلب بيانات الزبون واختيار الحقول المطلوبة فقط
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'quantity');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'files',
            'box',
            'priceType',
            'storehouse',
            'currency',
            'products',
        ])->find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, 'No data available for export.', 404);
        }

        // حساب العدد الإجمالي لكل وحدة في الفاتورة
        $unitCounts = $purchaseInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إعداد البيانات المطلوبة لتصدير الفاتورة
        $data = [
            'purchaseInvoice' => $purchaseInvoice,
            'unitCounts' => $unitCounts,
        ];

        // تنزيل ملف Excel يحتوي على بيانات الفاتورة
        return Excel::download(new PurchaseInvoiceExport($data), 'purchaseInvoice_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * تحويل حالة الفاتورة المحددة من حالة غير محولة إلى حالة محولة إلى فاتورة مبيع.
     *
     * @param  int  $id  معرف الفاتورة المراد تحويلها
     * @return \Illuminate\Http\JsonResponse
     */
    public function convertToSale($id)
    {
        // العثور على الفاتورة المراد تحويلها
        $purchaseInvoice = PurchaseInvoice::find($id);
        // إذا لم يتم العثور على الفاتورة
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        // تعيين الفاتورة كتم تحويله إلى مبيع
        $purchaseInvoice->converted_to_sale = true;

        $purchaseInvoice->save();

        // إرسال الإشعارات و تخزينها
        $this->handlePurchaseNotifications($purchaseInvoice, 'convert-to-sale');

        return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
    }

    // __________ هذه التوابع من أجل جلب الموردين و التثبيتات و المواد أثناء إنشاء فاتورة شراء مع إمكانية الفلترة. __________
    public function viewCustomersAndSuppliers(Request $request)
    {
        $data = $this->getCustomersAndSuppliers($request);
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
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
     * التحقق من صحة بيانات التحقق بواسطة المعرف المحدد.
     *
     * @param \Illuminate\Http\Request $request بيانات الطلب التي تحتوي على تاريخ ومعرف التحقق.
     * @return \Illuminate\Http\Response استجابة تحتوي على بيانات التحقق أو رسالة خطأ إذا فشلت عملية التحقق.
     */
    public function validateTathbeetById(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'tathbeet_id' => 'required|exists:tathbeets,id'
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استرجاع بيانات التحقق بناءً على المعرف المحدد
        $tathbeet = $this->getTathbeetById($request);

        // إرجاع استجابة ناجحة مع بيانات التحقق
        return $this->apiResponse($tathbeet, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * تنزيل فاتورة الشراء بتنسيق PDF بحجم A6.
     *
     * @param int $id المعرف الخاص بالفاتورة.
     * @return \Illuminate\Http\Response استجابة تحتوي على ملف PDF للفاتورة أو رسالة خطأ إذا لم يتم العثور على الفاتورة.
     */
    public function downloadPdfA6($id)
    {
        // البحث عن الفاتورة بالمعرف المحدد
        $purchaseInvoice = PurchaseInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $purchaseInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز الاستجابة السريعة (QR code) لعنوان الفاتورة
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/purchases/details/' . $purchaseInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfFormA6::where('type', 'Purchase')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfFormA6::where('type', 'Purchase')
            ->where('status', 1)
            ->where(function ($query) {
                $query->where('name', 'title')
                    ->orWhere('name', 'code');
            })
            ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where(
            'name',
            'title'
        )->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where(
            'name',
            'title'
        )->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $purchaseInvoice->code;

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

        // التحقق إذا كانت هناك أي تقاطع بين ال index لـ title و code

        $company = CompanySetting::first();

        $data = [
            'purchaseInvoice' => $purchaseInvoice,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'qrCode' => $qrCode,
            'company' => $company,

        ];

        //  return $data ;
        // توليد محتوى HTML للفاتورة بتنسيق PDF
        $html = view('pdf.A6_size.purchaseInvoice', $data)->render();

        // توليد PDF من المحتوى HTML
        $pdf = $this->pdfA6($html, 'purchaseInvoice');

        return $pdf;
    }


    /**
     * إرسال فاتورة الشراء عبر واتساب إلى مجموعة من المستلمين.
     *
     * @param \Illuminate\Http\Request $request كائن الطلب الذي يحتوي على بيانات المستلمين.
     * @param int $id المعرف الخاص بالفاتورة.
     * @return \Illuminate\Http\Response استجابة تحتوي على رسالة نجاح أو رسالة خطأ بناءً على نتيجة العملية.
     */
    public function whatsapp(Request $request, $id)
    {
        // استخراج بيانات المستلمين من الطلب
        $recipientsWhatsApp = $request->input('recipients');

        // البحث عن الفاتورة المرتبطة بالمعرف المحدد
        $purchaseInvoice = PurchaseInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // استعداد البيانات المطلوبة لتوليد ملف PDF
        $unitCounts = $purchaseInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/purchases/details/' . $purchaseInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfForm::where('type', 'Purchase')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'Purchase')
            ->where('status', 1)
            ->where(function ($query) {
                $query->where('name', 'title')
                    ->orWhere('name', 'code');
            })
            ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where('name', 'title')->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where(
            'name',
            'title'
        )->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $purchaseInvoice->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if (
                        $pdfFor['name'] == 'title' || $pdfFor['name'] == 'code'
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

        // التحقق إذا كانت هناك أي تقاطع بين ال index لـ title و code

        $company = CompanySetting::first();

        $data = [
            'purchaseInvoice' => $purchaseInvoice,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'qrCode' => $qrCode,
            'company' => $company,

        ];
        // return $data;
        $html = view('pdf.purchaseInvoice', $data)->render();

        $pdf = $this->pdfForWhatsapp($html, 'purchaseInvoice');

        // إرسال الفاتورة عبر واتساب
        return $this->sendWhatsApp(
            $purchaseInvoice,
            $recipientsWhatsApp,
            'فاتورة الشراء رقم ' . ' ' . $purchaseInvoice->code,

            $pdf
        );
    }

}
