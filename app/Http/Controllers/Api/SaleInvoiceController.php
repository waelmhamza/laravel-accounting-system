<?php

namespace App\Http\Controllers\Api;

use App\Constants\FileTypeConstants;
use App\Constants\MessageConstants;
use App\Exports\SaleInvoiceExport;
use App\Exports\SaleInvoicesExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\AveragePurchasePriceReportController;
use App\Mail\SaleInvoiceMail;
use App\Models\Box;
use App\Models\Category;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\Guide;
use App\Models\InvoicesExchange;
use App\Models\Order;
use App\Models\pdfForm;
use App\Models\PdfFormA6;
use App\Models\PriceType;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\SaleInvoice;
use App\Models\SaleInvoiceFile;
use App\Models\SaleInvoiceProduct;
use App\Models\StockExchange;
use App\Models\Storehouse;
use App\Models\Tathbeet;
use App\Models\Unit;
use App\Models\User;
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

class SaleInvoiceController extends Controller
{
    use ApiResponseTrait,
        InvoicesTrait, // استدعاء هذا الكلاس من أجل التعامل مع عمليات الفواتير الأربعة
        ServicesTrait, // أما هذا الكلاس من أجل عمليات البي دي إف و التيليغرام
        resourceDataTrait,
        NotificationsTrait; // من أجل الاشعارات

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Sale Invoices View Sale Invoices', ['only' => ['index']]);
        $this->middleware('permission:Sale Invoices View Sale Invoice By ID', ['only' => ['show']]);
        $this->middleware('permission:Sale Invoices Add Sale Invoice', ['only' => ['store']]);
        $this->middleware('permission:Sale Invoices Edit Sale Invoice', ['only' => ['update']]);
        $this->middleware('permission:Sale Invoices Edit Sale Invoice|Sale Invoices Add Sale Invoice', ['only' => ['resourceData', 'viewCustomers', 'viewTathbeets', 'viewProducts', 'validateProductsQty', 'validateTathbeetById']]);
        $this->middleware('permission:Sale Invoices Archive Sale Invoice', ['only' => ['delete']]);
        $this->middleware('permission:Sale Invoices View Archived Sale Invoices', ['only' => ['trashedSaleInvoices']]);
        $this->middleware('permission:Sale Invoices Restore Sale Invoice', ['only' => ['restore']]);
        $this->middleware('permission:Sale Invoices Delete Sale Invoice', ['only' => ['forceDelete']]);
        $this->middleware('permission:Sale Invoices Export Sale Invoice', ['only' => ['export']]);
        $this->middleware('permission:Sale Invoices Export Sale Invoices', ['only' => ['exportAll']]);
        $this->middleware('permission:Sale Invoices Email Sale Invoice', ['only' => ['email']]);
        $this->middleware('permission:Sale Invoices PDF Sale Invoice', ['only' => ['downloadPDF']]);
        $this->middleware('permission:Sale Invoices WhatsApp Sale Invoice', ['only' => ['whatsapp']]);
    }

    /**
     * استرجاع جميع فواتير البيع مع إمكانية تصفية البيانات حسب البحث.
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

        // بناء الاستعلام للحصول على فواتير البيع مع بيانات الزبائن المستودعات
        $query = SaleInvoice::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'convertedFrom',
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
                $q->where('status', 'like', '%' . $searchStatus); // البحث بحالة الفاتورة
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
        $saleInvoices = $query->paginate(50);

        // إرجاع الرد بالبيانات الناتجة مع رسالة نجاح
        return $this->apiResponse($saleInvoices, MessageConstants::INDEX_SUCCESS, 200);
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

        $boxes = Box::with(['currency:id,name,is_default', 'bank:id,name', 'branch:id,name', 'moneyTransfersCompany'])
            ->when($branchId, function ($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            })->get();

        $storehouses = Storehouse::when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get();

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

        $users = User::where('money_transfer', true)
            ->select('id', 'first_name', 'last_name', 'father_name')
            ->when($branchId, function ($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            })
            ->get();

        // تنظيم البيانات في مصفوفة
        $data = [
            'pricesTypes' => $pricesTypes,
            'currencies' => $currencies,
            'categories' => $categories,
            'boxes' => $boxes,
            'storehouses' => $storehouses,
            'lastStockExchange' => $lastStockExchange,
            'exchanges' => $exchanges,
            'money_transfer_users' => $users,
            'guides' => $guides,
        ];

        // إرجاع البيانات كاستجابة API مع رسالة نجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }


    public function store(Request $request)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'pay_date' => 'required|date',
            'status' => 'required|in:1,2,3,4',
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
                'required_if:status,1,3,4',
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
                        $fail('لا يمكن حفظ صندوق لفاتورة آجلة !');
                        return;
                    }
                }
            ],

            'price_type_id' => 'required|exists:price_types,id',
            'currency_id' => 'required|exists:currencies,id',
            'storehouse_id' => 'required|exists:storehouses,id',
            'tathbeet_id' => 'nullable|exists:tathbeets,id',
            'money_transfers' => [
                'required_if:status,3',
                'array',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value && $request->status != 3) {
                        $fail('لا يمكن حفظ حوالات مالية لفاتورة حالتها ليست حوالة !');
                        return;
                    }
                }
            ],
            'money_transfers.*.user_id' => 'required|exists:users,id',
            'money_transfers.*.amount' => 'required|numeric|between:0.001,99999999999999.999',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'products.*.percent_discount' => 'nullable|numeric',
            'products.*.net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.note' => 'nullable|string|max:255',
            'convertible_type' => [
                'nullable',
                'string',
                'in:PurchaseInvoice,InternalOrder,OfferPrice,InOutStorehouse',
            ],
            'convertible_id' => 'required_if:convertible_type,PurchaseInvoice,InternalOrder,OfferPrice,InOutStorehouse|int',


            'files.*' => 'mimes:jpeg,jpg,png,gif,svg,mp4,avi,mov,pdf',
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
            $message = [];

            // التحقق من كميات المنتجات
            if ($exceededProducts = $this->validateProductsQuantities($products, $request->input('storehouse_id'), $request->input('date'))) {
                $message[] = 'المواد التالية لا تمتلك كميات كافية:';
                foreach ($exceededProducts as $product) {
                    $message[] = "المادة: {$product['name']} الكمية المطلوبة: {$product['required_quantity']} الكمية المتاحة: {$product['available_quantity']}";
                }

                // إرجاع الرسالة كجزء من الاستجابة
                return $this->apiResponse(null, $message, 403);
            }



            // التحقق من صحة إجمالي سعر الفاتورة الصافي
            // if (!$this->validateTotalNetPrice($products, $request['percent_discount'], $request['const_discount'], $request['total_net_price'])) {
            //     return $this->apiResponse(null, 'حدث خطأ في حساب مجموع صافي قلم الفاتورة!', 403);
            // }

            // التحقق من صحة تثبيت الفاتورة
            $tathbeetValidation = $this->validateTathbeetForSale($request, 'store');

            if (strpos($tathbeetValidation, 'products_dont_belong') !== false) {
                $productsNames = substr($tathbeetValidation, strlen('products_dont_belong: '));
                return $this->apiResponse(null, "المواد التالية لا تنتمي لصنف التثبيت: $productsNames", 403);
            } elseif ($tathbeetValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ الفاتورة يجب ان يكون بعد او مساوي لتاريخ التثبيت!', 403);
            } elseif ($tathbeetValidation === 'quantity_exceeded') {
                return $this->apiResponse(null, 'تم تجاوز كمية التثبيت', 403);
            }

            $requestData = $request->all();

            //إسناد معرف المستخدم الذي يقوم بإنشاء الفاتورة إلى البيانات الواردة
            $requestData['created_by'] = auth()->user()->id;

            // إنشاء سجل فاتورة مبيع جديد باستخدام البيانات المحققة
            $saleInvoice = SaleInvoice::create($requestData);



 

            // إذا فشل إنشاء فاتورة المبيع, قم بإرجاع رد خطأ
            if (!$saleInvoice) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            // معالجة التحويلات النقدية
            $this->handleMoneyTransfers('store', $saleInvoice, $request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $saleInvoice->id, 'SaleInvoice');

            // لكل منتج في الطلب، قم بإنشاء سجل منتج فاتورة مبيع جديد
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'sale_invoice_id' => $saleInvoice->id,
                    'product_id' => $product['product_id'],
                    'price' => $product['price'],
                    'quantity' => $product['quantity'],
                    'percent_discount' => $product['percent_discount'],
                    'net_price' => $product['net_price'],
                    'note' => $product['note'],
                ];

                $this->updateLastSalePrice($product, $saleInvoice);

            }
            SaleInvoiceProduct::insert($productsData);

            $this->handleAvgPrice($saleInvoice->products);


            // إنشاء ملف بي دي إف لفاتورة البيع
            $this->saleInvoicePDF($saleInvoice->id, 'store');

            $whatsAppServiceEnabled = config('globals.whatsapp_service');
            if ($saleInvoice->customer_id && $whatsAppServiceEnabled) {
                if (Customer::find($saleInvoice->customer_id)->value('whatsapp')) {
                    $request['report_currency_id'] = $saleInvoice->customer->currency_id;
                    $request['customer_id'] = $saleInvoice->customer_id;

                    // إرسال فاتورة البيع للزبون عبر التليجرام
                    $whatsApp = $this->whatsAppInvoiceToCustomer($request['customer_id'], $saleInvoice->id, 'SaleInvoice', $request);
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
            // إذا تم رفع ملفات في البيانات الواردة, قم بتخزينها وإنشاء سجلات لملفات فاتورة المبيع
            if ($request->hasFile('files')) {
                $files = $request->file('files');
                foreach ($files as $file) {
                    $path = null;
                    $type = null;

                    $extension = $file->getClientOriginalExtension();
                    $originalName = $file->getClientOriginalName();
                    $code = $saleInvoice->code;
                    $date = date('Y.m.d_His');

                    $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                    if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                        $path = $file->storeAs('Sale-Invoice-File', $newName, 'images');
                        $type = FileTypeConstants::FILE_TYPE_IMAGE;
                    } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {
                        $path = $file->storeAs('Sale-Invoice-File', $newName, 'videos');
                        $type = FileTypeConstants::FILE_TYPE_VIDEO;
                    } elseif (in_array($extension, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'xml', 'ppt', 'pptx'])) {
                        $path = $file->storeAs('Sale-Invoice-File', $newName, 'files');
                        $type = FileTypeConstants::FILE_TYPE_FILE;
                    }

                    SaleInvoiceFile::create([
                        'file' => $path,
                        'type' => $type,
                        'sale_invoice_id' => $saleInvoice->id,
                    ]);
                }
            }

            // معالجة سجل النموذج المحول إلى فاتورة المبيع
            $convertedItemValidation = $this->handleConvertedItemToSale($saleInvoice, $request->input('convertible_type'), $request->input('convertible_id'));
            if ($convertedItemValidation === 'model_does_not_exist') {
                return $this->apiResponse(null, 'العنصر الذي يتم تحويله غير موجود!', 403);
            } elseif ($convertedItemValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ الفاتورة يجب ان يكون بعد او مساوي لتاريخ العنصر المحولة منه!', 403);
            } elseif ($convertedItemValidation === 'already_converted') {
                return $this->apiResponse(null, 'العنصر الذي يتم تحويله محول بالفعل!', 403);
            } elseif ($convertedItemValidation === 'in_storehouse_not_allowed') {
                return $this->apiResponse(null, 'لا يمكن تحويل إدخال مستودع إلى فاتورة مبيع!', 403);
            } elseif ($convertedItemValidation === 'out_storehouse_not_checked') {
                return $this->apiResponse(null, 'إخراج المستودع الذي يتم تحويله غير مدقق', 403);
            } elseif ($convertedItemValidation === 'internal_order_not_prepared') {
                return $this->apiResponse(null, 'طلب التجهيز الداخلي الذي يتم تحويله غير مجهز', 403);
            }

            // إرسال الإشعارات و تخزينها
            $this->handleSaleNotifications($saleInvoice, 'store');

            // التحقق مما إذا كان هناك منتجات قد بلغت كمياتها حدها الأدنى
            $this->handleUnderMinQtyProductsNotifications($products, $request->input('storehouse_id'));

            // التحقق من زبون الفاتورة اذا كان رصيده قد تخطى الرصيد الأعظمي
            $this->handleCustomerMaxBalanceNotifications($saleInvoice->customer_id);

            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات فاتورة المبيع المنشأة
            return $this->apiResponse($saleInvoice, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * استعراض بيانات فاتورة المبيعات.
     *
     * يقوم هذا التابع بجلب بيانات فاتورة المبيعات بناءً على معرف الفاتورة المحدد.
     *
     * @param int $id معرف فاتورة المبيعات
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات فاتورة المبيعات، أو رسالة خطأ إذا لم يتم العثور على الفاتورة
     */
    public function show(Request $request, $id)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // جلب بيانات فاتورة المبيع مع العلاقات
        $saleInvoice = SaleInvoice::with([
            // استعلام لجلب بيانات الزبون واختيار الحقول المطلوبة فقط
            'customer' => function ($query) {
                $query->with('branch:id,name');
            },
            // استعلام لجلب بيانات الصندوق واختيار الحقول المطلوبة فقط
            'box' => function ($query) {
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
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            // استعلام لجلب بيانات التثبيت واختيار الحقول المطلوبة فقط
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'type', 'date', 'value', 'quantity', 'discount', 'category_id')->with('category:id,code,name');
            },
            // استعلام لجلب بيانات التحويلات النقدية مع بيانات المستخدم المرتبط بها واختيار الحقول المطلوبة فقط
            'moneyTransfers' => function ($query) {
                $query->with([
                    'user' => function ($q) {
                        $q->select('id', 'first_name', 'last_name');
                    }
                ]);
            },
            'convertedFrom.convertible.createdBy',

            // جلب بيانات الملفات المرتبطة بالفاتورة
            'files',
            'exchanges',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ])->find($id);

        // إذا لم يتم العثور على فاتورة المبيع، قم بإرجاع رد برسالة خطأ
        if (!$saleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // الحصول على سلسلة تحويلات الفاتورة إن وجدت
        $conversionChain = $this->getConversionChain($saleInvoice);
        $saleInvoice['conversion_chain'] = $conversionChain;

        $exchanges = $saleInvoice->exchanges;

        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['invoicesable_type']);
            unset($exchange['invoicesable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        $products = $saleInvoice->products()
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

        $saleInvoice['products'] = $products;

        if ($saleInvoice->tathbeet) {
            $tathbeet = $saleInvoice->tathbeet;
            $data = $this->getTathbeetRemains($tathbeet->id, $saleInvoice->date);
            $tathbeet['remain_quantities'] = $data['remain_quantities'];
            $tathbeetCategory = Category::find($tathbeet['category']['id']);
            $childCategoriesIDs = $tathbeetCategory->allChildren()->pluck('id')->toArray();
            $childCategoriesIDs[] = $tathbeet['category']['id'];
            $tathbeet['category']['children_IDs'] = $childCategoriesIDs;
        }


        // إرجاع استجابة ناجحة مع بيانات فاتورة المبيع المطلوبة
        return $this->apiResponse($saleInvoice, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * تحديث بيانات فاتورة المبيعات.
     *
     * يستخدم هذا التابع لتحديث بيانات فاتورة المبيعات بناءً على معرف الفاتورة المحدد.
     *
     * @param \Illuminate\Http\Request $request الطلب الوارد
     * @param int $id معرف فاتورة المبيعات التي سيتم تحديثها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات الفاتورة المحدثة أو رسالة خطأ إذا فشل التحديث
     */
    public function update(Request $request, $id)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'pay_date' => 'required|date',
            'status' => 'required|in:1,2,3,4',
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
            'checked' => 'nullable|boolean',
            'customer_id' => 'required|exists:customers,id',
            'box_id' => [
                'required_if:status,1,3,4',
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
                        $fail('لا يمكن حفظ صندوق لفاتورة آجلة !');
                        return;
                    }
                }
            ],

            'price_type_id' => 'required|exists:price_types,id',
            'currency_id' => 'required|exists:currencies,id',
            'storehouse_id' => 'required|exists:storehouses,id',
            'tathbeet_id' => 'nullable|exists:tathbeets,id',
            'money_transfers' => [
                'required_if:status,3',
                'array',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value && $request->status != 3) {
                        $fail('لا يمكن حفظ حوالات مالية لفاتورة حالتها ليست حوالة !');
                        return;
                    }
                }
            ],
            'money_transfers.*.user_id' => 'required|exists:users,id',
            'money_transfers.*.amount' => 'required|numeric|between:0.001,99999999999999.999',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'products.*.percent_discount' => 'nullable|numeric',
            'products.*.net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.note' => 'nullable|string|max:255',


            'files' => 'nullable|array', // الملفات اختيارية
            'files.*.mod' => 'required|in:add,edit,delete', // العملية المطلوبة: إضافة، تعديل، حذف
            'files.*.file' => 'required_if:files.*.mod,add|mimes:jpeg,png,gif,svg,jpg,mp4,avi,mov,pdf,doc,docx,xls,xlsx,csv,xml,ppt,pptx,dwg,dxf', // الملف مطلوب عند الإضافة
            'files.*.id' => 'required_if:files.*.mod,edit,delete|exists:sale_invoice_files,id', // معرف الملف مطلوب عند التعديل أو الحذف

            'branch_id' => 'required|exists:branches,id',

        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // العثور على فاتورة المبيع بناءً على المعرف المحدد
        $saleInvoice = SaleInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$saleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();

        try {

            // استخراج بيانات المنتجات من الطلب
            $products = $request->input('products');

            // التحقق من كميات المنتجات
            if ($exceededProducts = $this->validateProductsQuantities($products, $request->input('storehouse_id'), $request->input('date'), 'update', $id)) {
                $message[] = 'المواد التالية لا تمتلك كميات كافية:';
                foreach ($exceededProducts as $product) {
                    $message[] = "المادة: {$product['name']} الكمية المطلوبة: {$product['required_quantity']} الكمية المتاحة: {$product['available_quantity']}";
                }

                return $this->apiResponse(null, $message, 403);
            }

            // التحقق من صحة إجمالي سعر الفاتورة الصافي
            // if (!$this->validateTotalNetPrice($products, $request['percent_discount'], $request['const_discount'], $request['total_net_price'])) {
            //     return $this->apiResponse(null, 'حدث خطأ في حساب مجموع صافي قلم الفاتورة!', 403);
            // }

            // إضافة معرف فاتورة المبيع إلى البيانات الواردة للطلب
            $request['sale_invoice_id'] = $id;

            // التحقق من صحة تثبيت الفاتورة
            $tathbeetValidation = $this->validateTathbeetForSale($request, 'update');

            // معالجة نتائج التحقق من تثبيت الفاتورة
            if (strpos($tathbeetValidation, 'products_dont_belong') !== false) {
                $productsNames = substr($tathbeetValidation, strlen('products_dont_belong: '));
                return $this->apiResponse(null, "المواد التالية لا تنتمي لصنف التثبيت: $productsNames", 403);
            } elseif ($tathbeetValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ الفاتورة يجب ان يكون بعد او مساوي لتاريخ التثبيت!', 403);
            } elseif ($tathbeetValidation === 'quantity_exceeded') {
                return $this->apiResponse(null, 'تم تجاوز كمية التثبيت', 403);
            }

            // تحديث سجل تاريخ التحديث في فاتورة المبيع
            $updateHistory = $saleInvoice->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $saleInvoice->update_history = $updateHistory;

            if (isset($request['percent_discount'])) {
                $saleInvoice->percent_discount = null;
            } elseif (isset($request['const_discount'])) {
                $saleInvoice->const_discount = null;
            }



            if ($request->has('files')) {
                $filesToAdd = [];
                foreach ($request['files'] as $fileEntry) {
                    $mod = $fileEntry['mod'];
                    if ($mod === 'add') {
                        $file = $fileEntry['file'];
                        $extension = $file->getClientOriginalExtension();
                        $originalName = $file->getClientOriginalName();
                        $code = $saleInvoice->code;
                        $date = date('Y.m.d_His');

                        $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                        if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $path = $file->storeAs(
                                'Sale-Invoice-File',
                                $newName,
                                'images'
                            );
                            $type = FileTypeConstants::FILE_TYPE_IMAGE;
                        } elseif (
                            in_array($extension, [
                                'mp4',
                                'avi',
                                'mov'
                            ])
                        ) {
                            $path = $file->storeAs(
                                'Sale-Invoice-File',
                                $newName,
                                'videos'
                            );
                            $type = FileTypeConstants::FILE_TYPE_VIDEO;
                        } else {
                            $path = $file->storeAs(
                                'Sale-Invoice-File',
                                $newName,
                                'files'
                            );
                            $type = FileTypeConstants::FILE_TYPE_FILE;
                        }

                        $filesToAdd[] = [
                            'file' => $path,
                            'type' => $type,
                            'sale_invoice_id' => $saleInvoice->id,
                        ];
                    } elseif (
                        $mod === 'edit'
                    ) {
                        $SaleInvoiceFile = SaleInvoiceFile::find($fileEntry['id']);

                        if (!$SaleInvoiceFile) {
                            continue;
                        }
                        if (isset($fileEntry['file'])) {
                            $file_path = $SaleInvoiceFile->file;
                            $file_extension = pathinfo(
                                $file_path,
                                PATHINFO_EXTENSION
                            );

                            if (
                                in_array($file_extension, [
                                    'jpeg',
                                    'png',
                                    'gif',
                                    'svg',
                                    'jpg'
                                ])
                            ) {
                                $this->deleteFile(
                                    $file_path,
                                    FileTypeConstants::FILE_TYPE_IMAGE
                                );
                            } elseif (in_array($file_extension, ['mp4', 'avi', 'mov'])) {
                                $this->deleteFile(
                                    $file_path,
                                    FileTypeConstants::FILE_TYPE_VIDEO
                                );
                            } else {
                                $this->deleteFile(
                                    $file_path,
                                    FileTypeConstants::FILE_TYPE_FILE
                                );
                            }
                            $file = $fileEntry['file'];
                            $extension = $file->getClientOriginalExtension();
                            $originalName = $file->getClientOriginalName();
                            $code = $saleInvoice->code;
                            $date = date('Y.m.d_His');

                            $newName = pathinfo(
                                $originalName,
                                PATHINFO_FILENAME
                            ) . '_' . $code . '_' . $date . '.' . $extension;

                            if (
                                in_array($extension, [
                                    'jpeg',
                                    'png',
                                    'gif',
                                    'svg',
                                    'jpg'
                                ])
                            ) {
                                $path = $file->storeAs('Sale-Invoice-File', $newName, 'images');
                                $type = FileTypeConstants::FILE_TYPE_IMAGE;
                            } elseif (
                                in_array($extension, [
                                    'mp4',
                                    'avi',
                                    'mov'
                                ])
                            ) {
                                $path = $file->storeAs('Sale-Invoice-File', $newName, 'videos');
                                $type = FileTypeConstants::FILE_TYPE_VIDEO;
                            } else {
                                $path = $file->storeAs('Sale-Invoice-File', $newName, 'files');
                                $type = FileTypeConstants::FILE_TYPE_FILE;
                            }

                            $SaleInvoiceFile->update([
                                'file' => $path,
                                'type' => $type,

                            ]);
                        }
                    } elseif (
                        $mod === 'delete'
                    ) {
                        $SaleInvoiceFile = SaleInvoiceFile::find($fileEntry['id']);
                        if (!$SaleInvoiceFile) {
                            continue;
                        }
                        $file_path = $SaleInvoiceFile->file;
                        $file_extension = pathinfo(
                            $file_path,
                            PATHINFO_EXTENSION
                        );

                        if (
                            in_array($file_extension, [
                                'jpeg',
                                'png',
                                'gif',
                                'svg',
                                'jpg'
                            ])
                        ) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_IMAGE);
                        } elseif (in_array($file_extension, ['mp4', 'avi', 'mov'])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_VIDEO);
                        } else {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_FILE);
                        }

                        $SaleInvoiceFile->delete();
                    }
                }

                if (!empty($filesToAdd)) {
                    SaleInvoiceFile::insert($filesToAdd);
                }
            }

            // تحديث بيانات فاتورة المبيع باستخدام البيانات الواردة في الطلب
            $saleInvoice->update($request->all());

            // معالجة التحويلات النقدية
            $this->handleMoneyTransfers('update', $saleInvoice, $request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $saleInvoice->id, 'SaleInvoice');

            // إزالة جميع المنتجات المرتبطة بفاتورة المبيع القديمة
            $saleInvoice->products()->detach();

            // إضافة المنتجات الجديدة إلى فاتورة المبيع
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'sale_invoice_id' => $saleInvoice->id,
                    'product_id' => $product['product_id'],
                    'price' => $product['price'],
                    'quantity' => $product['quantity'],
                    'percent_discount' => $product['percent_discount'],
                    'net_price' => $product['net_price'],
                    'note' => $product['note'],
                ];

                $this->updateLastSalePrice($product, $saleInvoice);

            }
            SaleInvoiceProduct::insert($productsData);

            $this->handleAvgPrice($saleInvoice->products);

            // إذا تم تحديث فاتورة المبيع بنجاح
            if ($saleInvoice) {

                // إنشاء ملف بي دي إف لفاتورة المبيع المحدثة
                $this->saleInvoicePDF($saleInvoice->id, 'update');

                $whatsAppServiceEnabled = config('globals.whatsapp_service');
                if ($saleInvoice->customer_id && $whatsAppServiceEnabled) {
                    if (Customer::find($saleInvoice->customer_id)->value('whatsapp')) {
                        $request['report_currency_id'] = $saleInvoice->customer->currency_id;
                        $request['customer_id'] = $saleInvoice->customer_id;

                        // إرسال فاتورة البيع للزبون عبر التليجرام
                        $whatsApp = $this->whatsAppInvoiceToCustomer($request['customer_id'], $saleInvoice->id, 'SaleInvoice', $request);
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
                $this->handleSaleNotifications($saleInvoice, 'update');

                // التحقق مما إذا كان هناك منتجات قد بلغت كمياتها حدها الأدنى
                $this->handleUnderMinQtyProductsNotifications($products, $request->input('storehouse_id'));

                // التحقق من زبون الفاتورة اذا كان رصيده قد تخطى الرصيد الأعظمي
                $this->handleCustomerMaxBalanceNotifications($saleInvoice->customer_id);

                DB::commit();
                // إرجاع استجابة ناجحة مع بيانات فاتورة المبيع المحدثة
                return $this->apiResponse($saleInvoice, MessageConstants::UPDATE_SUCCESS, 200); // 
            }
            // إذا فشل تحديث فاتورة المبيع، قم بإرجاع رسالة خطأ
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400); // 
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * أرشفة فاتورة المبيع.
     *
     * يقوم هذا التابع بأرشفة فاتورة المبيع بناءً على معرف الفاتورة المحدد.
     *
     * @param int $id معرف فاتورة المبيع التي سيتم حذفها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تمت أرشفة الفاتورة بنجاح، ورسالة خطأ إذا فشلت الأرشفة
     */
    public function delete($id)
    {
        // العثور على فاتورة المبيع بناءً على المعرف المحدد
        $saleInvoice = SaleInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$saleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // أرشفة فاتورة المبيع
        $saleInvoice->delete();

        // إرسال الإشعارات و تخزينها
        $this->handleSaleNotifications($saleInvoice, 'archive');

        // معالجة متوسط سعر الشراء لمواد الفاتورة عند الحذف
        $this->handleAvgPrice($saleInvoice->products);

        // إذا تمت أرشفة فاتورة المبيع بنجاح
        if ($saleInvoice) {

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
    public function trashedSaleInvoices(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }


        // استقبال معايير البحث من الطلب
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchStatus = $request->input('status');
        $searchCustomer = $request->input('customer');
        $searchStorehouse = $request->input('storehouse');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بناء الاستعلام لعرض الفواتير المؤرشفة مع العلاقات
        $query = SaleInvoice::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        // إضافة شروط البحث
        $query->where(function ($q) use ($searchCode, $searchDate, $searchStatus, $searchCustomer, $searchStorehouse, $searchCurrency, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
            }
            if (!empty($searchCode)) {
                $q->orWhere('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%');
            }
            if (!empty($searchStatus)) {
                $q->where('status', 'like', '%' . $searchStatus . '%');
            }
            if (!empty($searchCustomer)) {
                $q->orWhereHas('customer', function ($query) use ($searchCustomer) {
                    $query->where('name', 'like', '%' . $searchCustomer . '%');
                });
            }
            if (!empty($searchCurrency)) {
                $q->orWhereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%'); // البحث بإسم الزبون
                });
            }
            if (!empty($searchStorehouse)) {
                $q->orWhereHas('storehouse', function ($query) use ($searchStorehouse) {
                    $query->where('name', 'like', '%' . $searchStorehouse . '%');
                });
            }
        });

        // عرض الفواتير المؤرشفة وتقسيمها على صفحات لتسهيل العرض
        $saleInvoices = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($saleInvoices, MessageConstants::INDEX_SUCCESS, 200);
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
        $saleInvoice = SaleInvoice::onlyTrashed()->find($id);

        // التحقق مما إذا كانت الفاتورة المؤرشفة موجودة
        if (!$saleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }


        // التحقق من صحة تثبيت الفاتورة
        $tathbeetValidation = $this->validateSalesForRestore($id);

        if (!$tathbeetValidation) {
            return $this->apiResponse(null, 'لا يمكن استعادة الفاتورة بسبب عدم وجود كمية او قيمة بالتثبيت الخاص بالفاتورة', 404);
        }

        // استعادة الفاتورة المؤرشفة
        $saleInvoice->restore();

        // إرسال الإشعارات و تخزينها
        $this->handleSaleNotifications($saleInvoice, 'restore');

        // معالجة متوسط سعر الشراء لمواد الفاتورة عند الاستعادة
        $this->handleAvgPrice($saleInvoice->products);

        // التحقق من زبون الفاتورة اذا كان رصيده قد تخطى الرصيد الأعظمي
        $this->handleCustomerMaxBalanceNotifications($saleInvoice->customer_id);

        // إرجاع رد الاستجابة بنجاح الاستعادة
        return $this->apiResponse($saleInvoice, MessageConstants::RESTORE_SUCCESS, 200);
    }


    /**
     * حذف دائم لفاتورة المبيع.
     *
     * يقوم هذا التابع بحذف فاتورة المبيع بشكل دائم (بدون إمكانية استرجاعها) بناءً على معرف الفاتورة المحدد.
     *
     * @param int $id معرف فاتورة المبيع التي سيتم حذفها بشكل دائم
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تم حذف الفاتورة بشكل دائم 
     */
    public function forceDelete($id)
    {
        // العثور على فاتورة المبيع (حتى المحذوفة) بناءً على المعرف المحدد
        $saleInvoice = SaleInvoice::withTrashed()->find($id);

        // البحث عن الملفات المرتبطة بالفاتورة
        $files = SaleInvoiceFile::where('sale_invoice_id', $id)->get();

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$saleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();
        try {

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
            $this->saleInvoicePDF($saleInvoice->id, 'forceDelete');

            // حذف  أسعار العملات الفاتورة
            $saleInvoice->exchanges()->delete();



            // حذف فاتورة المبيع بشكل دائم
            $saleInvoice->forceDelete();

            // إرسال الإشعارات و تخزينها
            $this->handleSaleNotifications($saleInvoice, 'delete');
            DB::commit();
            // إرجاع استجابة ناجحة بعد حذف الفاتورة بشكل دائم
            return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();
            if ($e->getCode() == '23000') {
                return $this->apiResponse(null, 'لا يمكن حذف هذه الفاتورة لأنها مرتبطة بسجلات أخرى.', 400);
            }
            // Handle other query exceptions
            return $this->apiResponse(null, 'حدث خطأ في قاعدة البيانات.', 400);
        } catch (\Exception $e) {
            // Handle general exceptions
            return $this->apiResponse(null, 'حدث خطأ غير متوقع.', 400);
        }
    }

    /**
     * تصدير فاتورة المبيعات إلى ملف إكسل.
     *
     * @param int $id معرف الفاتورة
     * @return \Illuminate\Http\Response|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function export($id)
    {
        // البحث عن فاتورة المبيعات باستخدام المعرف
        $saleInvoice = SaleInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$saleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء تجميع للمنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $saleInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // تنزيل ملف إكسل لتصدير فاتورة المبيعات
        return Excel::download(new SaleInvoiceExport($saleInvoice, $unitCounts), 'sale_invoice_number_' . $saleInvoice->code . '_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }



    /**
     * تصدير جميع فواتير المبيعات إلى ملف إكسل استنادًا إلى المعلومات المطلوبة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|\Illuminate\Http\Response
     */
    public function exportAll(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $branchId = $request->input('branch_id');

        // استخراج معلومات البحث من الطلب
        $searchCode = $request->input('code');
        $searchStatus = $request->input('status');
        $searchDate = $request->input('date');
        $searchCustomer = $request->input('customer');
        $searchStorehouse = $request->input('storehouse');
        $searchCurrency = $request->input('currency');

        // إعداد الاستعلام مع استرجاع بعض العلاقات الضرورية
        $query = SaleInvoice::with([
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

        // التحقق مما إذا كان هناك بحث محدد
        if ($searchCode || $searchStatus || $searchDate || $searchCustomer || $searchStorehouse || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchCustomer, $searchCurrency, $searchStorehouse, $branchId) {
                // تطبيق شروط البحث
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
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty($searchCustomer)) {
                    $q->whereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%');
                    });
                }
                if (!empty($searchStorehouse)) {
                    $q->whereHas('storehouse', function ($query) use ($searchStorehouse) {
                        $query->where('name', 'like', '%' . $searchStorehouse . '%');
                    });
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        // استرجاع جميع فواتير المبيعات المطابقة
        $saleInvoices = $query->get();

        // تنزيل ملف Excel لتصدير جميع فواتير المبيعات
        return Excel::download(new SaleInvoicesExport($saleInvoices), 'sale_invoices_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * إرسال فاتورة البيع عبر البريد الإلكتروني إلى المستلمين المحددين.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id معرف فاتورة البيع التي يجب إرسالها.
     * @return \Illuminate\Http\JsonResponse
     */
    public function email(Request $request, $id)
    {
        // تحديد قواعد التحقق من صحة المدخلات
        $validator = Validator::make($request->all(), [
            'recipients' => 'required|array',
            'recipients.*' => 'email',
        ]);

        // التحقق من نجاح أو فشل التحقق السابق
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على عناوين البريد الإلكتروني للمستلمين من الطلب
        $recipientEmails = $request->input('recipients');

        // العثور على فاتورة البيع باستخدام معرفها
        $saleInvoice = SaleInvoice::find($id);

        // التحقق من وجود فاتورة البيع
        if (!$saleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب العدد الإجمالي لكل وحدة
        $unitCounts = $saleInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز كيو آر لرابط فاتورة البيع
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/sales/details/' . $saleInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);
        $PdfForms = PdfForm::where('type', 'Sale')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'Sale')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $saleInvoice->code;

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

        //
        $company = CompanySetting::first();



        // تجهيز البيانات التي ستمرر إلى قالب البريد الإلكتروني
        $data = [
            'saleInvoice' => $saleInvoice,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,
        ];

        // التحقق من وجود البيانات
        if (!$data) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إرسال البريد الإلكتروني إلى كل مستلم
        foreach ($recipientEmails as $recipientEmail) {
            try {
                $user = auth()->user(); // Get the authenticated user
                $smtpUsername = $user->email;
                $smtpPassword = Crypt::decryptString($user->mailing_password);
                // إنشاء قالب الإيميل لفاتورة البيع الذي سيتم تمرير البيانات السابقة له 
                $mailable = new SaleInvoiceMail($data, $smtpUsername, $smtpPassword, $user->email, $user->name);
                // إرسال البريد الإلكتروني للمستلم
                Mail::to($recipientEmail)->queue($mailable);
            } catch (Exception $ex) {
                // إذا حدث خطأ أثناء إرسال البريد الإلكتروني، يتم إرجاع رسالة خطأ
                $message = $ex->getMessage();
                return $this->apiResponse(null, $message, 500);
            }
        }

        // إرجاع استجابة ناجحة بعد إرسال البريد الإلكتروني بنجاح
        return $this->apiResponse(null, 'تم إرسال فاتورة البيع بنجاح.', 200);
    }



    /**
     * تنزيل ملف بي دي إف لفاتورة البيع.
     *
     * @param int $id معرف فاتورة البيع التي يجب تنزيلها.
     * @return \Illuminate\Http\Response
     */
    public function downloadPDF($id)
    {
        // العثور على فاتورة البيع باستخدام معرفها
        $saleInvoice = SaleInvoice::find($id);

        // التحقق من وجود فاتورة البيع
        if (!$saleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب العدد الإجمالي لكل وحدة
        $unitCounts = $saleInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز كيو آر لرابط فاتورة البيع
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/sales/details/' . $saleInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        //

        $PdfForms = PdfForm::where('type', 'Sale')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'Sale')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $saleInvoice->code;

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

        //
        $company = CompanySetting::first();
        $data = [
            'saleInvoice' => $saleInvoice,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,
        ];
        // return $data;   // تحميل قالب ال بي دي إف لفاتورة البيع باستخدام البيانات المجهزة
        $html = view('pdf.saleInvoice', $data)->render();
        $pdf = $this->pdf($html, 'sale_invoice');
        return $pdf;
    }

    // __________ هذه التوابع من أجل جلب الزبائن و التثبيتات و المواد أثناء إنشاء فاتورة مبيع مع إمكانية الفلترة. __________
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

    public function validateProductsQty(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'products_ids' => 'required|array',
            'products_ids.*' => 'required|exists:products,id'
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $products = $this->getProductsByIDs($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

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
        // العثور على فاتورة البيع باستخدام معرفها
        $saleInvoice = SaleInvoice::find($id);

        // التحقق من وجود فاتورة البيع
        if (!$saleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب العدد الإجمالي لكل وحدة
        $unitCounts = $saleInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز كيو آر لرابط فاتورة البيع
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/sales/details/' . $saleInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);
        $PdfForms = PdfFormA6::where('type', 'Sale')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfFormA6::where('type', 'Sale')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $saleInvoice->code;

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

        // تجهيز البيانات التي ستمرر إلى قالب البريد الإلكتروني
        $data = [
            'saleInvoice' => $saleInvoice,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,
        ];

        $html = view('pdf.A6_size.saleInvoice', $data)->render();
        $pdf = $this->pdfA6($html, 'saleInvoice');
        return $pdf;
    }

    public function consignmentStocks($id)
    {
        // العثور على فاتورة البيع باستخدام معرفها
        $saleInvoice = SaleInvoice::find($id);

        // التحقق من وجود فاتورة البيع
        if (!$saleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب العدد الإجمالي لكل وحدة
        $unitCounts = $saleInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز كيو آر لرابط فاتورة البيع
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/sales/details/' . $saleInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);


        //

        $PdfForms = PdfForm::where('type', 'ConsignmentStocks')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'ConsignmentStocks')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $saleInvoice->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] != 'title' && $pdfFor['name'] != 'code') {
                        $filteredPdfForms[] = $pdfFor;
                    }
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

        //
        $company = CompanySetting::first();
        //


        // تجهيز البيانات التي ستمرر إلى قالب البريد الإلكتروني
        $data = [
            'saleInvoice' => $saleInvoice,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,
        ];

        // تحميل قالب ال بي دي إف لفاتورة البيع باستخدام البيانات المجهزة
        $html = view('pdf.consignmentStocks', $data)->render();
        $pdf = $this->pdf($html, 'consignment_Stocks');
        return $pdf;
    }


    public function whatsapp(Request $request, $id)
    {


        $recipientsWhatsApp = $request->input('recipients');

        // البحث عن فاتورة إرجاع المبيعات بناءً على المعرف المحدد
        $saleInvoice = SaleInvoice::find($id);
        if (!$saleInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب العدد الإجمالي لكل وحدة
        $unitCounts = $saleInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز كيو آر لرابط فاتورة البيع
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/sales/details/' . $saleInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        //

        $PdfForms = PdfForm::where('type', 'Sale')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'Sale')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $saleInvoice->code;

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

        //
        $company = CompanySetting::first();
        $data = [
            'saleInvoice' => $saleInvoice,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,
        ];
        // return $data;   // تحميل قالب ال بي دي إف لفاتورة البيع باستخدام البيانات المجهزة
        $html = view('pdf.saleInvoice', $data)->render();
        $pdf = $this->pdfForWhatsapp($html, 'sale_invoice');

        return $this->sendWhatsApp($saleInvoice, $recipientsWhatsApp, 'فاتورة المبيع رقم' . "  " . $saleInvoice->code, $pdf);
    }
}

