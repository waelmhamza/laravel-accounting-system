<?php

namespace App\Http\Controllers\Api;

use App\Constants\FileTypeConstants;
use App\Constants\MessageConstants;
use App\Exports\ReturnPurchaseInvoiceExport;
use App\Exports\ReturnPurchaseInvoicesExport;
use App\Http\Controllers\Controller;
use App\Mail\ReturnPurchaseInvoiceMail;
use App\Models\Box;
use App\Models\Category;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\Guide;
use App\Models\InvoicesExchange;
use App\Models\pdfForm;
use App\Models\PdfFormA6;
use App\Models\PriceType;
use App\Models\Product;
use App\Models\ReturnPurchaseInvoice;
use App\Models\ReturnPurchaseInvoiceFile;
use App\Models\ReturnPurchaseInvoiceProduct;
use App\Models\StockExchange;
use App\Models\Storehouse;
use App\Models\Supplier;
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
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use PDF;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ReturnPurchaseInvoiceController extends Controller
{
    use ApiResponseTrait, ServicesTrait, resourceDataTrait, InvoicesTrait, NotificationsTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Return Purchase Invoices View Return Purchase Invoices', ['only' => ['index']]);
        $this->middleware('permission:Return Purchase Invoices View Return Purchase Invoice By ID', ['only' => ['show']]);
        $this->middleware('permission:Return Purchase Invoices Add Return Purchase Invoice', ['only' => ['store']]);
        $this->middleware('permission:Return Purchase Invoices Edit Return Purchase Invoice', ['only' => ['update']]);
        $this->middleware('permission:Return Purchase Invoices Edit Return Purchase Invoice|Return Purchase Invoices Add Return Purchase Invoice', ['only' => ['resourceData', 'viewSuppliers', 'viewTathbeets', 'viewProducts', 'validateProductsQty', 'validateTathbeetById']]);
        $this->middleware('permission:Return Purchase Invoices Archive Return Purchase Invoice', ['only' => ['delete']]);
        $this->middleware('permission:Return Purchase Invoices View Archived Return Purchase Invoices', ['only' => ['trashedReturnPurchaseInvoice']]);
        $this->middleware('permission:Return Purchase Invoices Restore Return Purchase Invoice', ['only' => ['restore']]);
        $this->middleware('permission:Return Purchase Invoices Delete Return Purchase Invoice', ['only' => ['forceDelete']]);
        $this->middleware('permission:Return Purchase Invoices Export Return Purchase Invoices', ['only' => ['exportALL']]);
        $this->middleware('permission:Return Purchase Invoices Export Return Purchase Invoice', ['only' => ['export']]);
        $this->middleware('permission:Return Purchase Invoices Email Return Purchase Invoice', ['only' => ['email']]);
        $this->middleware('permission:Return Purchase Invoices PDF Return Purchase Invoice', ['only' => ['dwonloadPdf']]);
        $this->middleware('permission:Return Purchase Invoices WhatsApp Return Purchase Invoice', ['only' => ['whatsapp']]);
    }

    /**
     * استرداد قائمة متسلسلة مفرغة لفواتير الشراء المرتجعة مع البيانات ذات الصلة.
     *
     * @return \Illuminate\Http\JsonResponse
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
        $searchStorehouse = $request->input('storehouse');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بناء الاستعلام لاسترداد فواتير الشراء المرتجعة مع العلاقات ذات الصلة
        $query = ReturnPurchaseInvoice::with([
            'supplier' => function ($query) {
                $query->select('suppliers.id', 'suppliers.code', 'suppliers.name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'products',
            'currency',
        ]);

        // إضافة شروط البحث إذا كانت البيانات المقدمة موجودة
        if ($searchCode || $searchStatus || $searchDate || $searchSupplier || $searchStorehouse || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchSupplier, $searchCurrency, $searchStorehouse, $searchStatus, $searchDate, $branchId) {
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
                if (!empty($searchSupplier)) {
                    $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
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

        // استرداد النتائج وتقسيمها إلى صفحات متعددة
        $returnPurchaseInvoices = $query->paginate(50);

        // إرجاع استجابة JSON تحتوي على قائمة متسلسلة لفواتير الشراء المرتجعة
        return $this->apiResponse($returnPurchaseInvoices, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * استرداد بيانات الموارد المستخدمة في الواجهة.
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

        $boxes = Box::with(['currency:id,name,is_default', 'bank:id,name', 'branch:id,name'])
        ->when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get();
        $priceTypes = PriceType::get();
        $currencies = Currency::get();
        $categories = Category::get();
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

        // تجميع البيانات في مصفوفة
        $data = [
            'boxes' => $boxes,
            'priceTypes' => $priceTypes,
            'currencies' => $currencies,
            'categories' => $categories,
            'storehouses' => $storehouses,
            'exchanges' => $exchanges,
            'lastStockExchange' => $lastStockExchange,
            'guides' => $guides,
        ];

        // إرجاع استجابة JSON تحتوي على بيانات الموارد
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    public function store(Request $request)
    {
        // تحقق من صحة البيانات الواردة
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

            // // التحقق من كميات المنتجات
            if ($exceededProducts = $this->validateProductsQuantities($products, $request->input('storehouse_id'), $request->input('date'))) {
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

            // التحقق من صحة تثبيت الفاتورة
            $tathbeetValidation = $this->validateTathbeetForReturnPurchase($request, 'store');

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

            $requestData = $request->all();

            //إسناد معرف المستخدم الذي يقوم بإنشاء الفاتورة إلى البيانات الواردة
            $requestData['created_by'] = auth()->user()->id;

            // إنشاء سجل فاتورة مبيع جديد باستخدام البيانات المحققة
            $returnPurchaseInvoice = ReturnPurchaseInvoice::create($requestData);

   

            // إذا فشل إنشاء فاتورة المبيع, قم بإرجاع رد خطأ
            if (!$returnPurchaseInvoice) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $returnPurchaseInvoice->id, 'ReturnPurchaseInvoice');

            // لكل منتج في الطلب، قم بإنشاء سجل منتج فاتورة مبيع جديد
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'return_purchase_invoice_id' => $returnPurchaseInvoice->id,
                    'product_id' => $product['product_id'],
                    'price' => $product['price'],
                    'quantity' => $product['quantity'],
                    'percent_discount' => $product['percent_discount'],
                    'net_price' => $product['net_price'],
                    'note' => $product['note'],
                ];
            }
            ReturnPurchaseInvoiceProduct::insert($productsData);

            $this->handleAvgPrice($returnPurchaseInvoice->products);

            // إنشاء ملف بي دي إف لفاتورة البيع
            $this->returnPurchaseInvoicePDF($returnPurchaseInvoice->id, 'store');

            // إذا تم رفع ملفات في البيانات الواردة, قم بتخزينها وإنشاء سجلات لملفات فاتورة المبيع
            if ($request->hasFile('files')) {
                $files = $request->file('files');
                foreach ($files as $file) {
                    $path = null;
                    $type = null;

                    $extension = $file->getClientOriginalExtension();
                    $originalName = $file->getClientOriginalName();
                    $code = $returnPurchaseInvoice->code;
                    $date = date('Y.m.d_His');

                    $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                    if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                        $path = $file->storeAs('Return-Purchase-Invoice-File', $newName, 'images');
                        $type = FileTypeConstants::FILE_TYPE_IMAGE;
                    } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {
                        $path = $file->storeAs('Return-Purchase-Invoice-File', $newName, 'videos');
                        $type = FileTypeConstants::FILE_TYPE_VIDEO;
                    } elseif (in_array($extension, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'xml', 'ppt', 'pptx'])) {
                        $path = $file->storeAs('Return-Purchase-Invoice-File', $newName, 'files');
                        $type = FileTypeConstants::FILE_TYPE_FILE;
                    }

                    ReturnPurchaseInvoiceFile::create([
                        'file' => $path,
                        'type' => $type,
                        'return_purchase_invoice_id' => $returnPurchaseInvoice->id,
                    ]);
                }
            }
            $whatsAppServiceEnabled = config('globals.whatsapp_service');
            if ($returnPurchaseInvoice->customer_id && $whatsAppServiceEnabled) {

                if (Customer::find($returnPurchaseInvoice->customer_id)->value('whatsapp')) {
                    $request['report_currency_id'] = $returnPurchaseInvoice->customer->currency_id;
                    $request['customer_id'] = $returnPurchaseInvoice->customer_id;

                    // إرسال فاتورة البيع للزبون عبر التليجرام
                    $whatsApp = $this->whatsAppInvoiceToCustomer($request['customer_id'], $returnPurchaseInvoice->id, 'returnPurchaseInvoice', $request);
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
            $this->handleReturnPurchaseNotifications($returnPurchaseInvoice, 'store');

            // التحقق مما إذا كان هناك منتجات قد بلغت كمياتها حدها الأدنى
            $this->handleUnderMinQtyProductsNotifications($products, $request->input('storehouse_id'));

            if ($returnPurchaseInvoice->customer_id) {
                // التحقق من زبون الفاتورة اذا كان رصيده قد تخطى الرصيد الأعظمي
                $this->handleCustomerMaxBalanceNotifications($returnPurchaseInvoice->customer_id);
            }

            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات فاتورة المبيع المنشأة
            return $this->apiResponse($returnPurchaseInvoice, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم بعرض بيانات فاتورة مرتجع الشراء.
     *
     * @param int $id معرف الفاتورة
     * @return \Illuminate\Http\JsonResponse الاستجابة ببيانات الفاتورة أو رسالة الخطأ
     */
    public function show($id)
    {
        // البحث عن بيانات فاتورة مرتجع الشراء مع العلاقات
        $returnPurchaseInvoice = ReturnPurchaseInvoice::with([
            'supplier' => function ($query) {
                $query->with('branch:id,name');
            },
            'customer' => function ($query) {
                $query->with('branch:id,name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'box' => function ($query) {
                $query->select('boxes.id', 'boxes.name');
            },
            'priceType' => function ($query) {
                $query->select('price_types.id', 'price_types.name');
            },
            'currency' => function ($query) {
                $query->select('currencies.id', 'currencies.name', 'currencies.type');
            },
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'type', 'date','value', 'quantity', 'discount', 'category_id')->with('category:id,code,name');
            },
            'exchanges',
            'storehouse',
            'files',
            'createdBy' => function ($query) {
                $query->select('users.id', 'users.first_name', 'users.last_name');
            },
        ])->find($id);

        // إذا لم يتم العثور على الفاتورة، أرجع رسالة خطأ
        if (!$returnPurchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchanges = $returnPurchaseInvoice->exchanges;

        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['invoicesable_type']);
            unset($exchange['invoicesable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        $products = $returnPurchaseInvoice->products()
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

        $returnPurchaseInvoice['products'] = $products;


        // إضافة بيانات التثبيت إذا كانت متاحة
        if ($returnPurchaseInvoice->tathbeet) {
            $tathbeet = $returnPurchaseInvoice->tathbeet;

            // جلب بيانات التثبيت المتبقية
            $data = $this->getTathbeetRemains($tathbeet->id, $returnPurchaseInvoice->date);

            // إضافة بيانات التثبيت المتبقية للفاتورة
            $tathbeet['remain_quantities'] = $data['remain_quantities'];
            $tathbeet['remain_values'] = $data['remain_values'];
            $tathbeetCategory = Category::find($tathbeet['category']['id']);
            $childCategoriesIDs = $tathbeetCategory->allChildren()->pluck('id')->toArray();
            $childCategoriesIDs[] = $tathbeet['category']['id'];
            $tathbeet['category']['children_IDs'] = $childCategoriesIDs;
        }


        // أرجع بيانات الفاتورة
        return $this->apiResponse($returnPurchaseInvoice, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * تحديث بيانات فاتورة مرتجع الشراء.
     *
     * @param \Illuminate\Http\Request $request الطلب الوارد
     * @param int $id معرف الفاتورة
     * @return \Illuminate\Http\JsonResponse الاستجابة ببيانات الفاتورة المحدثة أو رسالة الخطأ
     */
    public function update(Request $request, $id)
    {
        // تحقق من صحة البيانات الواردة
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


            'files' => 'nullable|array', // الملفات اختيارية
            'files.*.mod' => 'required|in:add,edit,delete', // العملية المطلوبة: إضافة، تعديل، حذف
            'files.*.file' => 'required_if:files.*.mod,add|mimes:jpeg,png,gif,svg,jpg,mp4,avi,mov,pdf,doc,docx,xls,xlsx,csv,xml,ppt,pptx,dwg,dxf', // الملف مطلوب عند الإضافة
            'files.*.id' => 'required_if:files.*.mod,edit,delete|exists:return_purchase_invoice_files,id', // معرف الملف مطلوب عند التعديل أو الحذف
            'branch_id' => 'required|exists:branches,id',
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // العثور على فاتورة المبيع بناءً على المعرف المحدد
        $returnPurchaseInvoice = ReturnPurchaseInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، قم بإرجاع رد خطأ
        if (!$returnPurchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();

        try {
            // استخراج بيانات المنتجات من الطلب
            $products = $request->input('products');

            // // التحقق من كميات المنتجات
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
            $request['return_purchase_invoice_id'] = $id;

            // التحقق من صحة تثبيت الفاتورة
            $tathbeetValidation = $this->validateTathbeetForReturnPurchase($request, 'update');

            // معالجة نتائج التحقق من تثبيت الفاتورة
            if (strpos($tathbeetValidation, 'products_dont_belong') !== false) {
                $productsNames = substr($tathbeetValidation, strlen('products_dont_belong: '));
                return $this->apiResponse(null, "المواد التالية لا تنتمي لصنف التثبيت: $productsNames", 403);
            } elseif ($tathbeetValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ الفاتورة يجب ان يكون بعد او مساوي لتاريخ التثبيت!', 403);
            } elseif ($tathbeetValidation === 'quantity_exceeded') {
                return $this->apiResponse(null, 'كمية المرتجعات تجاوزت كميات الشراء لهذا التثبيت', 403);
            } elseif ($tathbeetValidation === 'value_exceeded') {
                return $this->apiResponse(null, 'قيمة المرتجعات تجاوزت قيم الشراء لهذا التثبيت', 403);
            }

            // تحديث سجل تاريخ التحديث في فاتورة المبيع
            $updateHistory = $returnPurchaseInvoice->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $returnPurchaseInvoice->update_history = $updateHistory;

            if (isset($request['customer_id'])) {
                $returnPurchaseInvoice->supplier()->dissociate();
            } else {
                $returnPurchaseInvoice->customer()->dissociate();
            }

            if (isset($request['percent_discount'])) {
                $returnPurchaseInvoice->percent_discount = null;
            } elseif (isset($request['const_discount'])) {
                $returnPurchaseInvoice->const_discount = null;
            }



            if ($request->has('files')) {
                $filesToAdd = [];
                foreach ($request['files'] as $fileEntry) {
                    $mod = $fileEntry['mod'];
                    if ($mod === 'add') {
                        $file = $fileEntry['file'];
                        $extension = $file->getClientOriginalExtension();
                        $originalName = $file->getClientOriginalName();
                        $code = $returnPurchaseInvoice->code;
                        $date = date('Y.m.d_His');

                        $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                        if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $path = $file->storeAs(
                                'Return-Purchase-Invoice-File',
                                $newName,
                                'images'
                            );
                            $type = FileTypeConstants::FILE_TYPE_IMAGE;
                        } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {
                            $path = $file->storeAs(
                                'Return-Purchase-Invoice-File',
                                $newName,
                                'videos'
                            );
                            $type = FileTypeConstants::FILE_TYPE_VIDEO;
                        } else {
                            $path = $file->storeAs(
                                'Return-Purchase-Invoice-File',
                                $newName,
                                'files'
                            );
                            $type = FileTypeConstants::FILE_TYPE_FILE;
                        }

                        $filesToAdd[] = [
                            'file' => $path,
                            'type' => $type,
                            'return_purchase_invoice_id' => $returnPurchaseInvoice->id,
                        ];
                    } elseif ($mod === 'edit') {
                        $ReturnPurchaseInvoiceFile = ReturnPurchaseInvoiceFile::find($fileEntry['id']);

                        if (!$ReturnPurchaseInvoiceFile) {
                            continue;
                        }
                        if (isset($fileEntry['file'])) {
                            $file_path = $ReturnPurchaseInvoiceFile->file;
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
                            $code = $returnPurchaseInvoice->code;
                            $date = date('Y.m.d_His');

                            $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                            if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                                $path = $file->storeAs('Return-Purchase-Invoice-File', $newName, 'images');
                                $type = FileTypeConstants::FILE_TYPE_IMAGE;
                            } elseif (in_array($extension, [
                                'mp4',
                                'avi',
                                'mov'
                            ])) {
                                $path = $file->storeAs('Return-Purchase-Invoice-File', $newName, 'videos');
                                $type = FileTypeConstants::FILE_TYPE_VIDEO;
                            } else {
                                $path = $file->storeAs('Return-Purchase-Invoice-File', $newName, 'files');
                                $type = FileTypeConstants::FILE_TYPE_FILE;
                            }

                            $ReturnPurchaseInvoiceFile->update([
                                'file' => $path,
                                'type' => $type,

                            ]);
                        }
                    } elseif ($mod === 'delete'
                    ) {
                        $PurchaseInvoiceFile = ReturnPurchaseInvoiceFile::find($fileEntry['id']);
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
                    ReturnPurchaseInvoiceFile::insert($filesToAdd);
                }
            }

            // تحديث بيانات فاتورة المبيع باستخدام البيانات الواردة في الطلب
            $returnPurchaseInvoice->update($request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $returnPurchaseInvoice->id, 'ReturnPurchaseInvoice');

            // إزالة جميع المنتجات المرتبطة بفاتورة المبيع القديمة
            $returnPurchaseInvoice->products()->detach();

            // إضافة المنتجات الجديدة إلى فاتورة المبيع
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'return_purchase_invoice_id' => $returnPurchaseInvoice->id,
                    'product_id' => $product['product_id'],
                    'price' => $product['price'],
                    'quantity' => $product['quantity'],
                    'percent_discount' => $product['percent_discount'],
                    'net_price' => $product['net_price'],
                    'note' => $product['note'],
                ];
            }
            ReturnPurchaseInvoiceProduct::insert($productsData);

            $this->handleAvgPrice($returnPurchaseInvoice->products);
            
            $whatsAppServiceEnabled = config('globals.whatsapp_service');
            if ($returnPurchaseInvoice->customer_id && $whatsAppServiceEnabled) {

                if (Customer::find($returnPurchaseInvoice->customer_id)->value('whatsapp')) {
                    $request['report_currency_id'] = $returnPurchaseInvoice->customer->currency_id;
                    $request['customer_id'] = $returnPurchaseInvoice->customer_id;

                    // إرسال فاتورة البيع للزبون عبر التليجرام
                    $whatsApp = $this->whatsAppInvoiceToCustomer($request['customer_id'], $returnPurchaseInvoice->id, 'returnPurchaseInvoice', $request);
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

            // إذا تم تحديث فاتورة المبيع بنجاح
            if ($returnPurchaseInvoice) {

                // إنشاء ملف بي دي إف لفاتورة المبيع المحدثة
                $this->returnPurchaseInvoicePDF($returnPurchaseInvoice->id, 'update');

                // إرسال الإشعارات و تخزينها
                $this->handleReturnPurchaseNotifications($returnPurchaseInvoice, 'update');

                // التحقق مما إذا كان هناك منتجات قد بلغت كمياتها حدها الأدنى
                $this->handleUnderMinQtyProductsNotifications($products, $request->input('storehouse_id'));

                if ($returnPurchaseInvoice->customer_id) {
                    // التحقق من زبون الفاتورة اذا كان رصيده قد تخطى الرصيد الأعظمي
                    $this->handleCustomerMaxBalanceNotifications($returnPurchaseInvoice->customer_id);
                }

                DB::commit();
                // إرجاع استجابة ناجحة مع بيانات فاتورة المبيع المحدثة
                return $this->apiResponse($returnPurchaseInvoice, MessageConstants::UPDATE_SUCCESS, 200); // 
            }

            // إذا فشل تحديث فاتورة المبيع، قم بإرجاع رسالة خطأ
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400); // 
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم بحذف فاتورة مرتجع الشراء.
     *
     * @param int $id معرف الفاتورة
     * @return \Illuminate\Http\JsonResponse الرد برسالة نجاح أو رسالة خطأ
     */
    public function delete($id)
    {
        $returnPurchaseInvoice = ReturnPurchaseInvoice::find($id);

        if (!$returnPurchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $returnPurchaseInvoice->delete();

        // إرسال الإشعارات و تخزينها
        $this->handleReturnPurchaseNotifications($returnPurchaseInvoice, 'archive');

        // معالجة متوسط سعر الشراء لمواد الفاتورة عند الحذف
        $this->handleAvgPrice($returnPurchaseInvoice->products);

        if ($returnPurchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }

    /**
     * يقوم بعرض فواتير مرتجع الشراء المحذوفة.
     *
     * @return \Illuminate\Http\JsonResponse الرد ببيانات الفواتير المحذوفة أو رسالة خطأ
     */
    public function trashedReturnPurchaseInvoice(Request $request)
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
        $searchStorehouse = $request->input('storehouse');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بناء الاستعلام لاسترداد فواتير الشراء المرتجعة مع العلاقات ذات الصلة
        $query = ReturnPurchaseInvoice::with([
            'supplier' => function ($query) {
                $query->select('suppliers.id', 'suppliers.code', 'suppliers.name');
            },
            'storehouse' => function ($query) {
                $query->select('storehouses.id', 'storehouses.name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'products'
        ]);

        // إضافة شروط البحث إذا كانت البيانات المقدمة موجودة
        if ($searchCode || $searchStatus || $searchDate || $searchSupplier || $searchStorehouse || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchSupplier, $searchCurrency, $searchStorehouse, $searchStatus, $searchDate, $branchId) {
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
                    $q->where('date', $searchDate);
                }
                if (!empty($searchSupplier)) {
                    $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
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

        // استرداد النتائج وتقسيمها إلى صفحات متعددة
        $returnPurchaseInvoices = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($returnPurchaseInvoices, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * يقوم بإعادة استعادة فاتورة مرتجع الشراء المحذوفة.
     *
     * @param int $id معرف الفاتورة المحذوفة
     * @return \Illuminate\Http\JsonResponse الرد ببيانات الفاتورة المستعادة أو رسالة خطأ
     */
    public function restore($id)
    {

        $returnPurchaseInvoice = ReturnPurchaseInvoice::onlyTrashed()->find($id);

        if (!$returnPurchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // التحقق من صحة تثبيت الفاتورة
        $tathbeetValidation = $this->validateReturnPurchaseForRestore($id);
        if (!$tathbeetValidation) {
            return $this->apiResponse(null, 'لا يمكن استعادة الفاتورة بسبب عدم وجود كمية او قيمة بالتثبيت الخاص بالفاتورة', 404);
        }

        $returnPurchaseInvoice->restore();

        // إرسال الإشعارات و تخزينها
        $this->handleReturnPurchaseNotifications($returnPurchaseInvoice, 'restore');

        // معالجة متوسط سعر الشراء لمواد الفاتورة عند استعادة
        $this->handleAvgPrice($returnPurchaseInvoice->products);

        if ($returnPurchaseInvoice->customer_id) {
            // التحقق من زبون الفاتورة اذا كان رصيده قد تخطى الرصيد الأعظمي
            $this->handleCustomerMaxBalanceNotifications($returnPurchaseInvoice->customer_id);
        }

        return $this->apiResponse($returnPurchaseInvoice, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * يقوم بحذف نهائي لفاتورة مرتجع الشراء المحذوفة.
     *
     * @param int $id معرف الفاتورة المحذوفة
     * @return \Illuminate\Http\JsonResponse الرد برسالة نجاح أو رسالة خطأ
     */
    public function forceDelete($id)
    {
        $returnPurchaseInvoice = ReturnPurchaseInvoice::withTrashed()->find($id);

        if (!$returnPurchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }



        $files = ReturnPurchaseInvoiceFile::where('return_purchase_invoice_id', $id)->get();


        foreach ($files as $file) {
            if ($file->type == FileTypeConstants::FILE_TYPE_IMAGE) {
                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_IMAGE);
            } elseif ($file->type == FileTypeConstants::FILE_TYPE_VIDEO) {
                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_VIDEO);
            } elseif ($file->type == FileTypeConstants::FILE_TYPE_FILE) {
                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_FILE);
            }
        }
        $this->returnPurchaseInvoicePDF($returnPurchaseInvoice->id, 'forceDelete');
        $returnPurchaseInvoice->exchanges()->delete();
        $returnPurchaseInvoice->forceDelete();

        // إرسال الإشعارات و تخزينها
        $this->handleReturnPurchaseNotifications($returnPurchaseInvoice, 'delete');


        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

    public function exportALL(Request $request)
    {
        // استرجاع بيانات البحث من الطلب
        $searchCode = $request->input('code');
        $searchStatus = $request->input('status');
        $searchDate = $request->input('date');
        $searchSupplier = $request->input('supplier');
        $searchStorehouse = $request->input('storehouse');
        $searchCurrency = $request->input('currency');

        // بناء الاستعلام لاسترداد فواتير الشراء المرتجعة مع العلاقات ذات الصلة
        $query = ReturnPurchaseInvoice::with([
            'supplier' => function ($query) {
                $query->select('suppliers.id', 'suppliers.code', 'suppliers.name');
            },
            'storehouse' => function ($query) {
                $query->select('storehouses.id', 'storehouses.name');
            }
        ]);

        // إضافة شروط البحث إذا كانت البيانات المقدمة موجودة
        if ($searchCode || $searchStatus || $searchDate || $searchSupplier || $searchStorehouse || $searchCurrency) {
            $query->where(function ($q) use ($searchCode, $searchSupplier, $searchCurrency, $searchStorehouse, $searchStatus, $searchDate) {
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

        // استرداد النتائج وتقسيمها إلى صفحات متعددة
        $returnPurchaseInvoices = $query->get();

        return Excel::download(new ReturnPurchaseInvoicesExport($returnPurchaseInvoices), 'returnPurchaseInvoices_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }


    /**
     * يقوم بتصدير بيانات فاتورة مرتجع الشراء إلى ملف Excel.
     *
     * @param int $id معرف الفاتورة
     * @return \Illuminate\Http\Response الرد بملف Excel يحتوي على بيانات الفاتورة أو رسالة خطأ
     */
    public function export($id)
    {
        $returnPurchaseInvoice = ReturnPurchaseInvoice::find($id);

        if (!$returnPurchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء تجميع للمنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $returnPurchaseInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        return Excel::download(new ReturnPurchaseInvoiceExport($returnPurchaseInvoice, $unitCounts), 'return_purchase_invoice_number_' . $returnPurchaseInvoice->code . '_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * يقوم بإرسال فاتورة مرتجع الشراء عبر البريد الإلكتروني.
     *
     * @param \Illuminate\Http\Request $request الطلب
     * @param int $id معرف الفاتورة
     * @return \Illuminate\Http\JsonResponse الرد برسالة نجاح أو رسالة خطأ
     */
    public function email(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'recipients' => 'required|array',
            'recipients.*' => 'email',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $recipientEmails = $request->input('recipients');

        $returnPurchaseInvoice = ReturnPurchaseInvoice::find($id);

        if (!$returnPurchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $unitCounts = $returnPurchaseInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/returnPurchases/details/' . $returnPurchaseInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        //
        $PdfForms = PdfForm::where('type', 'ReturnPurchase')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'ReturnPurchase')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $returnPurchaseInvoice->code;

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
            'returnPurchaseInvoice' => $returnPurchaseInvoice,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,
        ];

        if (!$data) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }


        foreach ($recipientEmails as $recipientEmail) {
            try {
                $user = auth()->user(); // Get the authenticated user
                $smtpUsername = $user->email;
                $smtpPassword = Crypt::decryptString($user->mailing_password);   
                $mailable = new ReturnPurchaseInvoiceMail($data, $smtpUsername, $smtpPassword, $user->email, $user->name);
                Mail::to($recipientEmail)->queue($mailable);
            } catch (Exception $ex) {
                $message = $ex->getMessage();
                return $this->apiResponse(null, $message, 500);
            }
        }

        return $this->apiResponse(null, 'تم إرسال الفاتورة بنجاح', 200);
    }

    /**
     * يقوم بتنزيل ملف PDF يحتوي على بيانات فاتورة مرتجع الشراء.
     *
     * @param int $id معرف الفاتورة
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse استجابة تنزيل الملف PDF
     */
    public function downloadPdf($id)
    {
        $returnPurchaseInvoice = ReturnPurchaseInvoice::with([])->find($id);

        if (!$returnPurchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        // return $returnPurchaseInvoice;
        $unitCounts = $returnPurchaseInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/returnPurchases/details/' . $returnPurchaseInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfForm::where('type', 'ReturnPurchase')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'ReturnPurchase')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $returnPurchaseInvoice->code;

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
            'returnPurchaseInvoice' => $returnPurchaseInvoice,
            'selectedFields' => $PdfForms,
            'unitCounts' => $unitCounts,
            'qrCode' => $qrCode,
            'company' => $company,
        ];

        // return $data;

        $html = view('pdf.returnPurchaseInvoice', $data)->render();

        $pdf = $this->pdf($html, 'return_Purchase_Invoice');
        return $pdf;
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
     * التحقق من كميات المنتجات بناءً على الطلب.
     *
     * هذه الطريقة تتحقق من صحة البيانات المدخلة وتقوم بإرجاع معلومات عن المنتجات المحددة. 
     * تقوم بإرجاع تفاصيل المنتجات عبر واجهة برمجة التطبيقات.
     *
     * @param \Illuminate\Http\Request $request بيانات الطلب.
     * @return \Illuminate\Http\Response استجابة تحتوي على معلومات المنتجات أو رسالة خطأ إذا فشلت عملية التحقق.
     */
    public function validateProductsQty(Request $request)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'products_ids' => 'required|array',
            'products_ids.*' => 'required|exists:products,id'
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على بيانات المنتجات بناءً على المعرفات المقدمة في الطلب
        $products = $this->getProductsByIDs($request);

        // إرجاع استجابة ناجحة تحتوي على معلومات المنتجات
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
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'tathbeet_id' => 'required|exists:tathbeets,id'
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على بيانات التثبيت بناءً على المعرف المحدد
        $tathbeet = $this->getTathbeetById($request);

        // إرجاع استجابة ناجحة تحتوي على تفاصيل التثبيت
        return $this->apiResponse($tathbeet, MessageConstants::INDEX_SUCCESS, 200);
    }


    public function downloadPdfA6($id)
    {
        $returnPurchaseInvoice = ReturnPurchaseInvoice::with([])->find($id);

        if (!$returnPurchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        // return $returnPurchaseInvoice;
        $unitCounts = $returnPurchaseInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/returnPurchases/details/' . $returnPurchaseInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfFormA6::where('type', 'ReturnPurchase')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfFormA6::where('type', 'ReturnPurchase')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $returnPurchaseInvoice->code;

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
            'returnPurchaseInvoice' => $returnPurchaseInvoice,
            'selectedFields' => $PdfForms,
            'unitCounts' => $unitCounts,
            'qrCode' => $qrCode,
            'company' => $company,
        ];

        $html = view('pdf.A6_size.returnPurchaseInvoice', $data)->render();
        $pdf = $this->pdfA6($html, 'returnPurchaseInvoice');
        return $pdf;
    }

    public function whatsapp(Request $request, $id)
    {
        $recipientsWhatsApp = $request->input('recipients');

        $returnPurchaseInvoice = ReturnPurchaseInvoice::find($id);

        if (!$returnPurchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // return $returnPurchaseInvoice;
        $unitCounts = $returnPurchaseInvoice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;

            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/returnPurchases/details/' . $returnPurchaseInvoice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfForm::where('type', 'ReturnPurchase')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'ReturnPurchase')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $returnPurchaseInvoice->code;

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
            'returnPurchaseInvoice' => $returnPurchaseInvoice,
            'selectedFields' => $PdfForms,
            'unitCounts' => $unitCounts,
            'qrCode' => $qrCode,
            'company' => $company,
        ];

        // return $data;

        $html = view('pdf.returnPurchaseInvoice', $data)->render();

        $pdf = $this->pdfForWhatsapp($html, 'return_Purchase_Invoice');
        
        return $this->sendWhatsApp($returnPurchaseInvoice, $recipientsWhatsApp, 'فاتورة مرتجع الشراء رقم ' . " " . $returnPurchaseInvoice->code ,$pdf);
    }
}
