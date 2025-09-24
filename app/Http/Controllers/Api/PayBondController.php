<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\BoxReportController;
use App\Mail\PayBondMail;
use App\Models\Box;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\Guide;
use App\Models\PayBond;
use App\Models\Supplier;
use App\Models\Tathbeet;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\NotificationsTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Exception;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use PDF;
use Illuminate\Support\Facades\DB;


class PayBondController extends Controller
{
    use ApiResponseTrait,
        InvoicesTrait,
        ServicesTrait,
        resourceDataTrait,
        NotificationsTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Pay Bonds View Pay Bonds', ['only' => ['index']]);
        $this->middleware('permission:Pay Bonds View Pay Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:Pay Bonds Add Pay Bond', ['only' => ['store']]);
        $this->middleware('permission:Pay Bonds Edit Pay Bond', ['only' => ['update']]);
        $this->middleware('permission:Pay Bonds Edit Pay Bond|Pay Bonds Add Pay Bond', ['only' => ['resourceData', 'viewCustomersAndSuppliers']]);
        $this->middleware('permission:Pay Bonds Archive Pay Bond', ['only' => ['delete']]);
        $this->middleware('permission:Pay Bonds View Archived Pay Bonds', ['only' => ['trashedPayBonds']]);
        $this->middleware('permission:Pay Bonds Restore Pay Bond', ['only' => ['restore']]);
        $this->middleware('permission:Pay Bonds Delete Pay Bond', ['only' => ['forceDelete']]);
        $this->middleware('permission:Pay Bonds Email Pay Bond', ['only' => ['email']]);
        $this->middleware('permission:Pay Bonds PDF Pay Bond', ['only' => ['downloadPdf']]);
        $this->middleware('permission:Pay Bonds WhatsApp Pay Bond', ['only' => ['whatsApp']]);
    }

    /**
     * استرجاع جميع سندات الدفع مع إمكانية تصفية البيانات حسب البحث.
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

        // استقبال البيانات المرسلة في الطلب، مثل رمز البحث، التاريخ، اسم الزبون واسم المورد
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCustomer = $request->input('customer');
        $searchSupplier = $request->input('supplier');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بناء الاستعلام للحصول على سندات الدفع مع بيانات الزبائن و الموردين و العملات
        $query = PayBond::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        // إضافة شروط البحث إلى الاستعلام
        $query->where(function ($q) use ($searchCode, $searchDate, $searchCustomer, $searchSupplier, $searchCurrency, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز السند
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ السند
            }
            if (!empty($searchCustomer)) {
                $q->whereHas('customer', function ($query) use ($searchCustomer) {
                    $query->where('name', 'like', '%' . $searchCustomer . '%'); // البحث بإسم الزبون
                });
            }
            if (!empty($searchSupplier)) {
                $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                    $query->where('name', 'like', '%' . $searchSupplier . '%'); // البحث بإسم المستودع
                });
            }
            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%'); // البحث بإسم الزبون
                });
            }
        });

        // جلب السندات الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $payBonds = $query->paginate(50);

        // إرجاع الرد بالبيانات الناتجة مع رسالة نجاح
        return $this->apiResponse($payBonds, MessageConstants::INDEX_SUCCESS, 200);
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

        $boxes = $this->getBoxesWithBalances($branchId);

        $tathbeets = Tathbeet::get();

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
            'currencies' => $currencies,
            'boxes' => $boxes,
            'tathbeets' => $tathbeets,
            'guides' => $guides,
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
            'delivery_place' => 'required|string|max:255',
            'deliverer' => 'required|string|max:255',
            'recipient' => 'required|string|max:255',
            'note' => 'nullable|string|max:4096',
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'required|string|max:255',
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
            'currency_id' => 'required|exists:currencies,id',
            'box_id' => [
                'required',
                'exists:boxes,id',
                function ($attribute, $value, $fail) use ($request) {
                    $boxCurrencyId = Box::find($value)->currency_id;
                    if ($request['currency_id'] != $boxCurrencyId) {
                        $fail('عملة السند لا تتوافق مع عملة الصندوق!');
                        return;
                    }
                }
            ],
            'tathbeet_id' => 'nullable|exists:tathbeets,id',
            'branch_id' => 'required|exists:branches,id',
        ]);
        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();

        try {
            // التحقق من صحة تثبيت السند
            $tathbeetValidation = $this->validateTathbeetForPayBond($request, 'store');

            if ($tathbeetValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ السند يجب ان يكون بعد او مساوي لتاريخ التثبيت!', 403);
            } elseif ($tathbeetValidation === 'value_exceeded') {
                return $this->apiResponse(null, 'تم تجاوز قيمة التثبيت', 403);
            }

            $requestData = $request->all();

            //إسناد معرف المستخدم الذي يقوم بإنشاء السند إلى البيانات الواردة
            $requestData['created_by'] = auth()->user()->id;

            // إنشاء سجل سند دفع جديد باستخدام البيانات المحققة
            $payBond = PayBond::create($requestData);

            // إذا فشل إنشاء سند الدفع, قم بإرجاع رد خطأ
            if (!$payBond) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $payBond->id, 'PayBond');

            // إنشاء ملف بي دي إف للسند
            $this->payBondPDF($payBond->id, 'store');

            if ($request->input('customer_id')) {

                $whatsAppServiceEnabled = config('globals.whatsapp_service');
                if (Customer::find($payBond->customer_id)->value('whatsapp') && $whatsAppServiceEnabled) {

                    $request['report_currency_id'] = $payBond->customer->currency_id;
                    $request['customer_id'] = $payBond->customer_id;
                    // إرسال السند للزبون عبر التليجرام
                    $whatsApp = $this->whatsAppBondToCustomer($request['customer_id'], $payBond->id, 'PayBond', $request);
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

                // التحقق من زبون السند اذا كان رصيده قد تخطى الرصيد الأعظمي
                $this->handleCustomerMaxBalanceNotifications($payBond->customer_id);
            }
            // إرسال الإشعارات و تخزينها
            $this->handlePayNotifications($payBond, 'store');
            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات سند الدفع المنشأة
            return $this->apiResponse($payBond, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * استعراض بيانات سند الدفع.
     *
     * يقوم هذا التابع بجلب بيانات سند الدفع بناءً على معرف السند المحدد.
     *
     * @param int $id معرف سند الدفع
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات سند الدفعات، أو رسالة خطأ إذا لم يتم العثور على السند
     */
    public function show($id)
    {
        // جلب بيانات سند الدفع مع العلاقات
        $payBond = PayBond::with([
            // استعلام لجلب بيانات الزبون واختيار الحقول المطلوبة فقط
            'customer' => function ($query) {
                $query->with('branch:id,name');
            },
            // استعلام لجلب بيانات المورد واختيار الحقول المطلوبة فقط
            'supplier' => function ($query) {
                $query->with('branch:id,name');
            },
            // استعلام لجلب بيانات الصندوق واختيار الحقول المطلوبة فقط
            'box' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            // استعلام لجلب بيانات العملة واختيار الحقول المطلوبة فقط
            'currency' => function ($query) {
                $query->select('id', 'name', 'type');
            },
            // استعلام لجلب بيانات التثبيت واختيار الحقول المطلوبة فقط
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'type', 'value', 'quantity', 'discount');
            },
            'exchanges',
        ])->find($id);

        // إذا لم يتم العثور على سند الدفع، قم بإرجاع رد برسالة خطأ
        if (!$payBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchanges = $payBond->exchanges;

        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['bondsable_type']);
            unset($exchange['bondsable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        if ($payBond->tathbeet) {
            $tathbeet = $payBond->tathbeet;
            $data = $this->getTathbeetRemains($tathbeet->id);
            $tathbeet['remain_pay_bonds_value'] = $data['remain_pay_bonds_value'];
        }

        $boxController = new BoxReportController();
        $request = new Request();

        // إعداد طلب جديد يحتوي على معرف الصندوق
        $request['box_id'] = $payBond->box->id;

        // حساب الرصيد للصندوق الحالي
        $boxController = $boxController->total($request);

        // جلب البيانات الأصلية لنتيجة حساب الرصيد
        $boxControllerData = $boxController->getOriginalContent();

        // تعيين الرصيد للصندوق الحالي
        $payBond->box['balance'] = $boxControllerData['data']['balance'];


        // إرجاع استجابة ناجحة مع بيانات سند الدفع المطلوبة
        return $this->apiResponse($payBond, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * تحديث بيانات سند الدفع.
     *
     * يستخدم هذا التابع لتحديث بيانات سند الدفع بناءً على معرف السند المحدد.
     *
     * @param \Illuminate\Http\Request $request الطلب الوارد
     * @param int $id معرف سند الدفع التي سيتم تحديثها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات السند المحدثة أو رسالة خطأ إذا فشل التحديث
     */
    public function update(Request $request, $id)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'delivery_place' => 'required|string|max:255',
            'deliverer' => 'required|string|max:255',
            'recipient' => 'required|string|max:255',
            'note' => 'nullable|string|max:4096',
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'required|string|max:255',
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
            'currency_id' => 'required|exists:currencies,id',
            'box_id' => [
                'required',
                'exists:boxes,id',
                function ($attribute, $value, $fail) use ($request) {
                    $boxCurrencyId = Box::find($value)->currency_id;
                    if ($request['currency_id'] != $boxCurrencyId) {
                        $fail('عملة السند لا تتوافق مع عملة الصندوق!');
                        return;
                    }
                }
            ],
            'tathbeet_id' => 'nullable|exists:tathbeets,id',
            'branch_id' => 'required|exists:branches,id',
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // العثور على سند الدفع بناءً على المعرف المحدد
        $payBond = PayBond::find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رد خطأ
        if (!$payBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();

        try {
            // إضافة معرف سند الدفع إلى البيانات الواردة للطلب
            $request['pay_bond_id'] = $id;

            // التحقق من صحة تثبيت السند
            $tathbeetValidation = $this->validateTathbeetForPayBond($request, 'update');

            if ($tathbeetValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ السند يجب ان يكون بعد او مساوي لتاريخ التثبيت!', 403);
            } elseif ($tathbeetValidation === 'value_exceeded') {
                return $this->apiResponse(null, 'تم تجاوز قيمة التثبيت', 403);
            }

            // تحديث سجل تاريخ التحديث في سند الدفع
            $updateHistory = $payBond->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $payBond->update_history = $updateHistory;

            if (isset($request['customer_id'])) {
                $payBond->supplier()->dissociate();
            } else {
                $payBond->customer()->dissociate();
            }

            // تحديث بيانات سند الدفع باستخدام البيانات الواردة في الطلب
            $payBond->update($request->all());

            // إذا تم تحديث سند الدفع بنجاح
            if ($payBond) {
                // معالجة أسعار الصرف
                $this->handleExchanges($request, $payBond->id, 'PayBond');

                // إنشاء ملف بي دي إف للسند
                $this->payBondPDF($payBond->id, 'update');

                if ($payBond->customer) {

                    $whatsAppServiceEnabled = config('globals.whatsapp_service');
                    if (Customer::find($payBond->customer_id)->value('whatsapp') && $whatsAppServiceEnabled) {

                        $request['report_currency_id'] = $payBond->customer->currency_id;
                        $request['customer_id'] = $payBond->customer_id;
                        // إرسال السند للزبون عبر التليجرام
                        $whatsApp = $this->whatsAppBondToCustomer($request['customer_id'], $payBond->id, 'PayBond', $request);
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

                    // التحقق من زبون السند اذا كان رصيده قد تخطى الرصيد الأعظمي
                    $this->handleCustomerMaxBalanceNotifications($payBond->customer_id);
                }
                // إرسال الإشعارات و تخزينها
                $this->handlePayNotifications($payBond, 'update');
                DB::commit();
                // إرجاع استجابة ناجحة مع بيانات سند الدفع المحدثة
                return $this->apiResponse($payBond, MessageConstants::UPDATE_SUCCESS, 200);
            }
            // إذا فشل تحديث سند الدفع، قم بإرجاع رسالة خطأ
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * أرشفة سند الدفع.
     *
     * يقوم هذا التابع بأرشفة سند الدفع بناءً على معرف السند المحدد.
     *
     * @param int $id معرف سند الدفع التي سيتم حذفها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تمت أرشفة السند بنجاح، ورسالة خطأ إذا فشلت الأرشفة
     */
    public function delete($id)
    {
        // العثور على سند الدفع بناءً على المعرف المحدد
        $payBond = PayBond::find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رد خطأ
        if (!$payBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // أرشفة سند الدفع
        $payBond->delete();

        // إرسال الإشعارات و تخزينها
        $this->handlePayNotifications($payBond, 'archive');

        // إذا تمت أرشفة سند الدفع بنجاح
        if ($payBond) {

            // ارجاع رسالة نجاح لعملية الأرشفة
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }


    /**
     * عرض السندات المؤرشفة مع إمكانية البحث.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedPayBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }


        // استقبال البيانات المرسلة في الطلب، مثل رمز البحث، التاريخ، اسم الزبون واسم المورد
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCustomer = $request->input('customer');
        $searchSupplier = $request->input('supplier');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');


        // بناء الاستعلام للحصول على سندات الدفع مع بيانات الزبائن و الموردين و العملات
        $query = PayBond::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },

        ]);

        // إضافة شروط البحث إلى الاستعلام
        $query->where(function ($q) use ($searchCode, $searchDate, $searchCustomer, $searchSupplier, $searchCurrency, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز السند
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ السند
            }
            if (!empty($searchCustomer)) {
                $q->whereHas('customer', function ($query) use ($searchCustomer) {
                    $query->where('name', 'like', '%' . $searchCustomer . '%'); // البحث بإسم الزبون
                });
            }
            if (!empty($searchSupplier)) {
                $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                    $query->where('name', 'like', '%' . $searchSupplier . '%'); // البحث بإسم المستودع
                });
            }
            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%'); // البحث بإسم الزبون
                });
            }
        });

        // جلب السندات الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $payBonds = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($payBonds, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * استعادة السند المؤرشفة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        // البحث عن السند المؤرشفة باستخدام المعرف
        $payBond = PayBond::onlyTrashed()->find($id);

        // التحقق مما إذا كانت السند المؤرشفة موجودة
        if (!$payBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $tathbeetValidation = $this->validatePayBondForRestore($id);
        // return   $tathbeetValidation;
        if (!$tathbeetValidation) {
            return $this->apiResponse(null, 'لا يمكن استعادة السند بسبب عدم وجود كمية او قيمة بالتثبيت الخاص بالسند', 404);
        }
        // استعادة السند المؤرشفة
        $payBond->restore();

        // إرسال الإشعارات و تخزينها
        $this->handlePayNotifications($payBond, 'restore');

        if ($payBond->customer_id) {
            // التحقق من زبون السند اذا كان رصيده قد تخطى الرصيد الأعظمي
            $this->handleCustomerMaxBalanceNotifications($payBond->customer_id);
        }

        // إرجاع رد الاستجابة بنجاح الاستعادة
        return $this->apiResponse($payBond, MessageConstants::RESTORE_SUCCESS, 200);
    }


    /**
     * حذف دائم لسند الدفع.
     *
     * يقوم هذا التابع بحذف سند الدفع بشكل دائم (بدون إمكانية استرجاعها) بناءً على معرف السند المحدد.
     *
     * @param int $id معرف سند الدفع التي سيتم حذفها بشكل دائم
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تم حذف السند بشكل دائم 
     */
    public function forceDelete($id)
    {
        // العثور على سند الدفع (حتى المحذوفة) بناءً على المعرف المحدد
        $payBond = PayBond::onlyTrashed()->find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رد خطأ
        if (!$payBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف ملف ال بي دي إف لسند الدفع قبل حذفها بشكل دائم
        $this->payBondPDF($payBond->id, 'forceDelete');

        // حذف  أسعار العملات السند
        $payBond->exchanges()->delete();

        // حذف سند الدفع بشكل دائم
        $payBond->forceDelete();

        // إرسال الإشعارات و تخزينها
        $this->handlePayNotifications($payBond, 'delete');

        // إرجاع استجابة ناجحة بعد حذف السند بشكل دائم
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

    /**
     * إرسال سند الدفع عبر البريد الإلكتروني إلى المستلمين المحددين.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id معرف سند الدفع التي يجب إرسالها.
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

        // العثور على سند الدفع باستخدام معرفها
        $payBond = PayBond::find($id);

        // التحقق من وجود سند الدفع
        if (!$payBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء رمز كيو آر لرابط سند الدفع
        // إنشاء رمز كيو آر لرابط سند الدفع
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/pays/details/' . $payBond->id);

        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // تجهيز البيانات التي ستمرر إلى قالب البريد الإلكتروني
        $data = [
            'payBond' => $payBond,
            'qrCode' => $qrCode,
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
                   // إنشاء قالب الإيميل لسند الدفع الذي سيتم تمرير البيانات السابقة له 
                $mailable = new PayBondMail($data,$smtpUsername, $smtpPassword, $user->email, $user->name);
                // إرسال البريد الإلكتروني للمستلم
                Mail::to($recipientEmail)->queue($mailable);
            } catch (Exception $ex) {
                // إذا حدث خطأ أثناء إرسال البريد الإلكتروني، يتم إرجاع رسالة خطأ
                $message = $ex->getMessage();
                return $this->apiResponse(null, $message, 500);
            }
        }

        // إرجاع استجابة ناجحة بعد إرسال البريد الإلكتروني بنجاح
        return $this->apiResponse(null, 'Pay Bond Sent Successfully!', 200);
    }



    /**
     * تنزيل ملف بي دي إف لسند الدفع.
     *
     * @param int $id معرف سند الدفع التي يجب تنزيلها.
     * @return \Illuminate\Http\Response
     */
    public function downloadPdf($id)
    {
        // العثور على سند الدفع باستخدام معرفها
        $payBond = PayBond::find($id);

        // التحقق من وجود سند الدفع
        if (!$payBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء رمز كيو آر لرابط سند الدفع
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/pays/details/' . $payBond->id);

        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // تجهيز البيانات التي ستمرر إلى قالب ال بي دي إف
        $data = [
            'payBond' => $payBond,
            'qrCode' => $qrCode,
        ];



        $html = view('pdf.payBond', $data)->render();
        $pdf = $this->pdf($html, 'payBond');
        return $pdf;
    }


    public function viewTathbeets(Request $request)
    {
        $tathbeets = $this->getTathbeets($request);
        return $this->apiResponse($tathbeets, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function viewCustomersAndSuppliers(Request $request)
    {
        $data = $this->getCustomersAndSuppliers($request);
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function whatsApp(Request $request, $id)
    {
        $recipientsWhatsApp = $request->input('recipients');
        $payBond = PayBond::find($id);
        if (!$payBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء رمز كيو آر لرابط سند الدفع
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/pays/details/' . $payBond->id);

        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // تجهيز البيانات التي ستمرر إلى قالب ال بي دي إف
        $data = [
            'payBond' => $payBond,
            'qrCode' => $qrCode,
        ];



        $html = view('pdf.payBond', $data)->render();
        $pdf = $this->pdfForWhatsapp($html, 'payBond');
        return $this->sendWhatsApp($payBond, $recipientsWhatsApp, 'سند الدفع رقم ' . ' ' . $payBond->code,$pdf);
    }
}
