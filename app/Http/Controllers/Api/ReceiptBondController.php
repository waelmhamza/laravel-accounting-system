<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Constants\MessageConstants;
use App\Mail\bondReceiptMail;
use App\Mail\ReceiptBondMail;
use App\Models\Box;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\Guide;
use App\Models\ReceiptBond;
use App\Models\Supplier;
use App\Models\Tathbeet;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\NotificationsTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PDF;
use Illuminate\Support\Facades\Mail;
use Exception;
use Illuminate\Support\Facades\Crypt;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;


class ReceiptBondController extends Controller
{
    use ApiResponseTrait, ServicesTrait, InvoicesTrait, resourceDataTrait, NotificationsTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Receipt Bonds View Receipt Bonds', ['only' => ['index']]);
        $this->middleware('permission:Receipt Bonds View Receipt Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:Receipt Bonds Add Receipt Bond', ['only' => ['store']]);
        $this->middleware('permission:Receipt Bonds Edit Receipt Bond', ['only' => ['update']]);
        $this->middleware('permission:Receipt Bonds Edit Receipt Bond|Receipt Bonds Add Receipt Bond', ['only' => ['resourceData', 'viewCustomersAndSuppliers']]);
        $this->middleware('permission:Receipt Bonds Archive Receipt Bond', ['only' => ['delete']]);
        $this->middleware('permission:Receipt Bonds View Archived Receipt Bonds', ['only' => ['trashedReceiptBonds']]);
        $this->middleware('permission:Receipt Bonds Restore Receipt Bond', ['only' => ['restore']]);
        $this->middleware('permission:Receipt Bonds Delete Receipt Bond', ['only' => ['forceDelete']]);
        $this->middleware('permission:Receipt Bonds Email Receipt Bond', ['only' => ['email']]);
        $this->middleware('permission:Receipt Bonds PDF Receipt Bond', ['only' => ['downloadPDF']]);
        $this->middleware('permission:Receipt Bonds WhatsApp Receipt Bond', ['only' => ['whatsApp']]);
    }

    /**
     * استرجاع قائمة سندات القبض بناءً على البيانات المقدمة للبحث.
     *
     * @param  \Illuminate\Http\Request  $request الطلب الوارد.
     * @return \Illuminate\Http\JsonResponse الاستجابة بقائمة سندات القبض المطابقة.
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استرجاع بيانات البحث من الطلب
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCustomer = $request->input('customer');
        $searchSupplier = $request->input('supplier');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بناء استعلام لاسترجاع سندات القبض مع العلاقات ذات الصلة
        $query = ReceiptBond::with([
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'quantity');
            },
            'box',
            'currency',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },

        ]);

        // إضافة شروط البحث إذا كانت البيانات المقدمة موجودة
        if ($searchCode || $searchDate || $searchCustomer || $searchSupplier || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchSupplier, $searchCustomer, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty($searchSupplier)) {
                    $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }
                if (!empty($searchCustomer)) {
                    $q->whereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%');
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
        $receiptBond = $query->paginate(50);

        return $this->apiResponse($receiptBond, MessageConstants::INDEX_SUCCESS, 200);
    }
    /**
     * استرجاع بيانات المورد والزبون والمنتجات للمورد والزبون
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $branchId = $request->query('branch_id');

        $customers = Customer::when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get();

    $suppliers = Supplier::when($branchId, function ($query) use ($branchId) {
        $query->where('branch_id', $branchId);
    })->get();

    $boxes = Box::when($branchId, function ($query) use ($branchId) {
        $query->where('branch_id', $branchId);
    })->get();

        $tathbeets = Tathbeet::get();
        $currencies = Currency::get();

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

        $data = [
            'customers' => $customers,
            'suppliers' => $suppliers,
            'guides' => $guides,
            'tathbeets' => $tathbeets,
            'currencies' => $currencies,
            'box' => $boxes,
            'exchanges' => $exchanges,
        ]; // تجميع البيانات في مصفوفة

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200); // إرجاع البيانات بنجاح
    }
    /**
     * يقوم بتخزين السند الجديدة لعملية القبض.
     *
     * @param  \Illuminate\Http\Request  $request البيانات المرسلة في الطلب.
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'delivery_place' => 'required',
            'deliverer' => 'required|string',
            'recipient' => 'required|string',
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'nullable',
            'note' => 'nullable|string|max:4096',
            'tathbeet_id' => 'nullable|exists:tathbeets,id',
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
            'branch_id' => 'required|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();
        try {

            $request['created_by'] = auth()->user()->id;

            $receiptBond = ReceiptBond::create($request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $receiptBond->id, 'ReceiptBond');

            if ($request->input('customer_id')) {

                $whatsAppServiceEnabled = config('globals.whatsapp_service');
                if (Customer::find($receiptBond->customer_id)->value('whatsapp') && $whatsAppServiceEnabled) {
                    $request['report_currency_id'] = $receiptBond->customer->currency_id;
                    $request['customer_id'] = $receiptBond->customer_id;
                    // إرسال السند للزبون عبر التليجرام
                    $whatsApp = $this->whatsAppBondToCustomer($request['customer_id'], $receiptBond->id, 'ReceiptBond', $request);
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

            $this->receiptBondPDF($receiptBond->id, 'store');

            // إرسال الإشعارات و تخزينها
            $this->handleReceiptNotifications($receiptBond, 'store');

            DB::commit();
            return $this->apiResponse($receiptBond, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم بعرض تفاصيل سند القبض المحدد.
     *
     * @param  int  $id معرف الفاتورة.
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $receiptBond = ReceiptBond::with([
            'supplier' => function ($query) {
                $query->with('branch:id,name');
            },
            'customer' => function ($query) {
                $query->with('branch:id,name');
            },
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'quantity', 'value', 'discount');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'box',
            'currency',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ])->find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$receiptBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchanges = $receiptBond->exchanges;
        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['invoicesable_type']);
            unset($exchange['invoicesable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        return $this->apiResponse($receiptBond, MessageConstants::SHOW_SUCCESS, 200);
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
            'date' => 'required|date',
            'delivery_place' => 'required',
            'deliverer' => 'required|string',
            'recipient' => 'required|string',
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'nullable',
            'note' => 'nullable|string|max:4096',
            'tathbeet_id' => 'nullable|exists:tathbeets,id',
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
            'branch_id' => 'required|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // البحث عن السند المرتبط بالمعرف المحدد
        $receiptBond = ReceiptBond::find($id);

        // إذا لم يتم العثور على السند، يتم إرجاع رسالة خطأ
        if (!$receiptBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();

        try {
            // تحديث سجل التحديثات للسند
            $updateHistory = $receiptBond->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];
            $receiptBond->update_history = $updateHistory;

            if (isset($request['customer_id'])) {
                $receiptBond->supplier()->dissociate();
            } else {
                $receiptBond->customer()->dissociate();
            }

            // تحديث بيانات السند
            $receiptBond->update($request->all());

            if ($receiptBond->customer) {
                $whatsAppServiceEnabled = config('globals.whatsapp_service');
                if (Customer::find($receiptBond->customer_id)->value('whatsapp') && $whatsAppServiceEnabled) {
                    $request['report_currency_id'] = $receiptBond->customer->currency_id;
                    $request['customer_id'] = $receiptBond->customer_id;
                    // إرسال السند للزبون عبر التليجرام
                    $whatsApp = $this->whatsAppBondToCustomer($request['customer_id'], $receiptBond->id, 'ReceiptBond', $request);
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


            // معالجة أسعار الصرف
            $this->handleExchanges($request, $receiptBond->id, 'ReceiptBond');

            // إرسال الإشعارات و تخزينها
            $this->handleReceiptNotifications($receiptBond, 'update');

            DB::commit();
            return $this->apiResponse($receiptBond, MessageConstants::UPDATE_SUCCESS, 200);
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
        $receiptBond = ReceiptBond::find($id);

        if (!$receiptBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $receiptBond->delete(); // حذف الطلب
        // إرسال الإشعارات و تخزينها
        $this->handleReceiptNotifications($receiptBond, 'archive');

        if ($receiptBond) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب بنجاح
        }
    }

    /**
     * عرض الطلبات المحذوفة
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedReceiptBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استرجاع بيانات البحث من الطلب
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCustomer = $request->input('customer');
        $searchSupplier = $request->input('supplier');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بناء استعلام لاسترجاع سندات القبض مع العلاقات ذات الصلة
        $query = ReceiptBond::with([
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'quantity');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'box',
            'currency',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },

        ]);

        // إضافة شروط البحث إذا كانت البيانات المقدمة موجودة
        if ($searchCode || $searchDate || $searchCustomer || $searchSupplier || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchSupplier, $searchCustomer, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty($searchSupplier)) {
                    $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }
                if (!empty($searchCustomer)) {
                    $q->whereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%');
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
        $receiptBond = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($receiptBond, MessageConstants::INDEX_SUCCESS, 200); // إرجاع استجابة نجاح بعد عرض الطلبات المحذوفة
    }

    /**
     * استعادة الطلب المحذوف
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $receiptBond = ReceiptBond::onlyTrashed()->find($id);

        if (!$receiptBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $receiptBond->restore(); // استعادة الطلب المحذوف

        // إرسال الإشعارات و تخزينها
        $this->handleReceiptNotifications($receiptBond, 'restore');

        return $this->apiResponse($receiptBond, MessageConstants::RESTORE_SUCCESS, 200); // إرجاع استجابة نجاح بعد استعادة الطلب بنجاح
    }

    /**
     * حذف الطلب نهائيًا
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $receiptBond = ReceiptBond::withTrashed()->find($id);

        if (!$receiptBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $receiptBond->exchanges()->delete();

        $receiptBond->forceDelete(); // حذف الطلب نهائيًا

        // إرسال الإشعارات و تخزينها
        $this->handleReceiptNotifications($receiptBond, 'delete');

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب نهائيًا
    }

    /**
     * يقوم هذا الدالة بتوليد وتنزيل ملف PDF لتفاصيل الطلب.
     * 
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function downloadPDF($id)
    {
        // استرجاع الطلب 
        // $receiptBond = ReceiptBond::find($id);
        $receiptBond = ReceiptBond::with([
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'quantity');
            },
            'box',
            'currency',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ])->find($id);

        // receiptBond->currency->name


        // التحقق مما إذا كان الطلب موجودًا
        if (!$receiptBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/receipts/details/' . $receiptBond->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $data = [
            'receiptBond' => $receiptBond,
            'qrCode' => $qrCode,
        ];


        $html = view('pdf.receiptBond', $data)->render();
        $pdf = $this->pdf($html, 'receipt_Bond');
        return $pdf;
    }

    /**
     * يقوم هذا الدالة بإرسال بريد إلكتروني يحتوي على تفاصيل الطلب إلى قائمة المستلمين.
     * 
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function email(Request $request, $id)
    {
        // التحقق من صحة البريد الإلكتروني للمستلمين
        $validator = Validator::make($request->all(), [
            'recipients' => 'required|array',
            'recipients.*' => 'email',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400); // إرجاع استجابة خطأ في حالة عدم صحة البريد الإلكتروني المدخل
        }

        $recipientEmails = $request->input('recipients');

        // استرجاع الطلب مع العلاقات المتصلة
        $receiptBond = ReceiptBond::with([
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'quantity');
            },
            'box',
            'currency',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },

        ])->find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$receiptBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $data = [
            'receiptBond' => $receiptBond,
        ];

        // التحقق مما إذا كانت البيانات موجودة
        if (!$data) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        // إرسال بريد إلكتروني لكل مستلم
        foreach ($recipientEmails as $recipientEmail) {
            try {
                $user = auth()->user(); // Get the authenticated user
                $smtpUsername = $user->email;
                $smtpPassword = Crypt::decryptString($user->mailing_password);   
                $mailable = new ReceiptBondMail($data, $smtpUsername, $smtpPassword, $user->email, $user->name);
                Mail::to($recipientEmail)->queue($mailable); // إرسال البريد الإلكتروني
            } catch (Exception $ex) {
                $message = $ex->getMessage();
                return $this->apiResponse(null, $message, 500); // إرجاع استجابة خطأ في حالة حدوث خطأ أثناء الإرسال
            }
        }

        // إرجاع استجابة نجاح بعد إرسال البريد الإلكتروني بنجاح
        return $this->apiResponse(null, 'receiptBond has been sent successfully.', 200);
    }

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
    /**
     * إرسال سند قبض عبر واتساب إلى قائمة المستلمين.
     *
     * @param \Illuminate\Http\Request $request بيانات الطلب التي تحتوي على قائمة المستلمين.
     * @param int $id معرف سند القبض الذي سيتم إرساله.
     * @return \Illuminate\Http\Response استجابة تحتوي على رسالة نجاح إذا تم الإرسال بنجاح، أو رسالة خطأ إذا لم يتم العثور على السند.
     */
    public function whatsApp(Request $request, $id)
    {
        // استخراج بيانات المستلمين من الطلب
        $recipientsWhatsApp = $request->input('recipients');

        // البحث عن سند القبض المرتبط بالمعرف المحدد
        $receiptBond = ReceiptBond::find($id);

        // إذا لم يتم العثور على سند القبض، يتم إرجاع رسالة خطأ
        if (!$receiptBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/receipts/details/' . $receiptBond->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $data = [
            'receiptBond' => $receiptBond,
            'qrCode' => $qrCode,
        ];


        $html = view('pdf.receiptBond', $data)->render();
        $pdf = $this->pdfFwhatsapp($html, 'receipt_Bond');
        // إرسال سند القبض عبر واتساب
        return $this->sendWhatsApp($receiptBond, $recipientsWhatsApp, 'سند قبض رقم ' . ' ' . $receiptBond->code,$pdf);
    }
}
