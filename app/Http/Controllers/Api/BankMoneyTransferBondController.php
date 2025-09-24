<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\BoxReportController;
use App\Mail\BankMoneyTransferBondMail;
use App\Mail\MoneyTransferBondMail;
use App\Models\BankMoneyTransferBond;
use App\Models\Box;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\Guide;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ServicesTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BankMoneyTransferBondController extends Controller
{
    use ApiResponseTrait, ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Bank Money Transfer Bonds View Bank Money Transfer Bonds', ['only' => ['index']]);
        $this->middleware('permission:Bank Money Transfer Bonds View Bank Money Transfer Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:Bank Money Transfer Bonds Add Bank Money Transfer Bond', ['only' => ['store']]);
        $this->middleware('permission:Bank Money Transfer Bonds Edit Bank Money Transfer Bond', ['only' => ['update']]);
        $this->middleware('permission:Bank Money Transfer Bonds Add Bank Money Transfer Bond|Bank Money Transfer Bonds Edit Bank Money Transfer Bond', ['only' => ['resourceData']]);
        $this->middleware('permission:Bank Money Transfer Bonds Archive Bank Money Transfer Bond', ['only' => ['delete']]);
        $this->middleware('permission:Bank Money Transfer Bonds View Archived Bank Money Transfer Bonds', ['only' => ['trashedBankMoneyTransferBonds']]);
        $this->middleware('permission:Bank Money Transfer Bonds Restore Bank Money Transfer Bond', ['only' => ['restore']]);
        $this->middleware('permission:Bank Money Transfer Bonds Delete Bank Money Transfer Bond', ['only' => ['forceDelete']]);
        $this->middleware('permission:Bank Money Transfer Bonds Email Bank Money Transfer Bond', ['only' => ['email']]);
        $this->middleware('permission:Bank Money Transfer Bonds WhatsApp Bank Money Transfer Bond', ['only' => ['whatsApp']]);
    }

    /**
     * استعراض قائمة سندات التحويل المالي مع إمكانية البحث.
     * 
     * @param Request $request الطلب الوارد.
     * @return mixed استجابة API تحتوي على قائمة سندات التحويل المالي المطابقة لمعايير البحث.
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استقبال المعايير البحثية من الطلب
        $searchCode = $request->input('code');
        $searchRecipient = $request->input('recipient');
        $fromBox = $request->input('from_box');
        $toBox = $request->input('to_box');
        $branchId = $request->input('branch_id');

        // إعداد الاستعلام لاسترجاع سندات التحويل المالي مع البيانات ذات الصلة
        $query = BankMoneyTransferBond::with([
            'fromBox' => function ($query) {
                $query->with('currency:id,name')->select('id', 'name', 'currency_id');
            },
            'toBox' => function ($query) {
                $query->with('currency:id,name')->select('id', 'name', 'currency_id');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('users.id', 'users.first_name', 'users.last_name');
            }
        ]);

        // إضافة شروط البحث إذا تم تقديم أي منها
        $query->where(function ($q) use ($searchCode, $searchRecipient, $fromBox, $toBox, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }

            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty($searchRecipient)) {
                $q->where('recipient', 'like', '%' . $searchRecipient . '%');
            }
            if (!empty($fromBox)) {
                $q->whereHas('fromBox', function ($query) use ($fromBox) {
                    $query->where('name', 'like', '%' . $fromBox . '%');
                });
            }
            if (!empty($toBox)) {
                $q->whereHas('toBox', function ($query) use ($toBox) {
                    $query->where('name', 'like', '%' . $toBox . '%');
                });
            }
        });


        // استرجاع سندات التحويل المالي مع تقسيم النتائج إلى صفحات
        $bankMoneyTransferBonds = $query->paginate(50);

        // إرجاع الاستجابة بالنتائج ورسالة النجاح
        return $this->apiResponse($bankMoneyTransferBonds, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * استرجاع بيانات الموارد المطلوبة للواجهة الأمامية.
     *
     * @return mixed استجابة API تحتوي على بيانات الموارد المطلوبة.
     */
    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->query('branch_id');
        // جلب بيانات صناديق البريد بتقسيمها إلى صفحات
        $boxes = Box::with(['currency:id,name,is_default,type', 'bank:id,name'])
        ->when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get();
        // المرور عبر كل صندوق لحساب الرصيد
        foreach ($boxes as $box) {
            // إنشاء كائن جديد من BoxReportController لحساب الرصيد
            $boxController = new BoxReportController();
            $request = new Request();

            // إعداد طلب جديد يحتوي على معرف الصندوق
            $request['box_id'] = $box->id;

            // حساب الرصيد للصندوق الحالي
            $boxController = $boxController->total($request);

            // جلب البيانات الأصلية لنتيجة حساب الرصيد
            $boxControllerData = $boxController->getOriginalContent();

            // تعيين الرصيد للصندوق الحالي
            $box['balance'] = $boxControllerData['data']['balance'];
        }

        // جلب بيانات العملات بتقسيمها إلى صفحات
        $currencies = Currency::get();

        // جلب بيانات المرشدين بتقسيمها إلى صفحات
        $guides = Guide::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
        ])->get();

        // مصفوفة لحفظ بيانات أحدث سعر صرف لكل عملة
        $exchanges = [];
        foreach ($currencies as $currency) {
            // البحث عن أحدث سعر صرف للعملة
            $exchange = Exchange::where('currency_id', $currency->id)->select('value')->latest()->first();

            // في حالة وجود سعر صرف
            if ($exchange) {
                // إضافة بيانات السعر الصرف إلى المصفوفة
                $exchanges[] = [
                    "exchange" => $exchange->value,
                    "currency_name" => $currency->name,
                    "currency_id" => $currency->id,
                ];
            }
        }

        // تجميع جميع البيانات في مصفوفة واحدة
        $data = [
            'boxes' => $boxes,
            'currencies' => $currencies,
            'exchanges' => $exchanges,
            'guides' => $guides,
        ];

        // إرجاع البيانات مع رسالة نجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * حفظ بيانات عملية نقل الأموال.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return mixed استجابة API تحتوي على النتائج ورسائل الخطأ إن وجدت.
     */
    public function store(Request $request)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'recipient' => 'required|string|max:255',
            'from_box_id' => 'required|exists:boxes,id',
            'to_box_id' => 'required|exists:boxes,id',
            'amount' => 'required|numeric',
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
            'branch_id' => 'required|exists:branches,id',
        ]);

        // في حالة عدم صحة البيانات المرسلة
        if ($validator->fails()) {
            // إرجاع رسالة الخطأ
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();
        try {
            // جلب معرف الصندوق الخارجي والصندوق الوارد من الطلب
            if ($request->input('from_box_id') == $request->input('to_box_id')) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            $fromBox = Box::find($request->input('from_box_id'));
            $toBox = Box::find($request->input('to_box_id'));
            if ($fromBox->currency_id != $toBox->currency_id) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            // إضافة معرف المستخدم المنشئ للنقل
            $request['created_by'] = auth()->user()->id;

            // إنشاء عملية نقل الأموال
            $bankMoneyTransferBond = BankMoneyTransferBond::create($request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $bankMoneyTransferBond->id, 'BankMoneyTransferBond');

            // إنشاء ملف PDF لعملية نقل الأموال
            $this->bankMoneyTransferBondPDF($bankMoneyTransferBond->id, 'store');
            DB::commit();
            // إرجاع رد ناجح مع بيانات عملية نقل الأموال
            return $this->apiResponse($bankMoneyTransferBond, MessageConstants::STORE_SUCCESS, 201);

            // في حالة فشل إنشاء عملية نقل الأموال
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * عرض تفاصيل وثيقة تحويل الأموال.
     *
     * @param  int  $id معرف الوثيقة
     * @return mixed استجابة API تحتوي على تفاصيل الوثيقة المطلوبة أو رسالة بعدم العثور عليها.
     */
    public function show($id)
    {
        // البحث عن وثيقة تحويل الأموال بالمعرف وجلب البيانات المرتبطة معها
        $bankMoneyTransferBond = BankMoneyTransferBond::with([
            'fromBox' => function ($query) {
                $query->with('currency:id,name,type', 'branch:id,name')->select('id', 'name', 'currency_id', 'branch_id');
            },
            'toBox' => function ($query) {
                $query->with('currency:id,name,type', 'branch:id,name')->select('id', 'name', 'currency_id', 'branch_id');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('users.id', 'users.first_name', 'users.last_name');
            },
            'exchanges'
        ])->find($id);

        // في حالة وجود الوثيقة
        if ($bankMoneyTransferBond) {
            // جلب بيانات تبادل العملات المرتبطة بالوثيقة وتعديل البيانات لإضافة اسم العملة
            $exchanges = $bankMoneyTransferBond->exchanges;
            foreach ($exchanges as $exchange) {
                $currency = Currency::select('name')->find($exchange->currency_id);
                $exchange['currency_name'] = $currency->name;
                unset($exchange['id']);
                unset($exchange['bondsable_type']);
                unset($exchange['bondsable_id']);
                unset($exchange['created_at']);
                unset($exchange['updated_at']);
            }

            $boxController = new BoxReportController();
            $request = new Request();

            // إعداد طلب جديد يحتوي على معرف الصندوق
            $request['box_id'] = $bankMoneyTransferBond->fromBox->id;

            // حساب الرصيد للصندوق الحالي
            $boxController = $boxController->total($request);

            // جلب البيانات الأصلية لنتيجة حساب الرصيد
            $boxControllerData = $boxController->getOriginalContent();

            // تعيين الرصيد للصندوق الحالي
            $bankMoneyTransferBond->fromBox['balance'] = $boxControllerData['data']['balance'];

            // إرجاع الوثيقة مع رسالة نجاح
            return $this->apiResponse($bankMoneyTransferBond, MessageConstants::SHOW_SUCCESS, 200);
        }

        // في حالة عدم العثور على الوثيقة
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * تحديث بيانات سند تحويل الأموال بناءً على المعرف.
     *
     * @param \Illuminate\Http\Request $request بيانات التحديث.
     * @param int $id معرف سند تحويل الأموال.
     * @return \Illuminate\Http\Response استجابة تحتوي على حالة العملية وبيانات السند المحدث.
     */
    public function update(Request $request, $id)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'recipient' => 'required|string|max:255',
            'from_box_id' => 'required|exists:boxes,id',
            'to_box_id' => 'required|exists:boxes,id',
            'amount' => 'required|numeric',
            'amount_name' => 'required|string|max:255',
            'exchanges' => 'required|array',
            'exchanges.*.currency_id' => [
                'required',
                'exists:currencies,id',
                function ($attribute, $value, $fail) {
                    // التحقق من عدم استخدام عملة افتراضية في سجل الصرف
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

        // في حالة فشل التحقق
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // البحث عن سند تحويل الأموال بالمعرف المحدد
        $bankMoneyTransferBond = BankMoneyTransferBond::find($id);

        // في حالة عدم العثور على السند
        if (!$bankMoneyTransferBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();
        try {
            if ($request->input('from_box_id') == $request->input('to_box_id')) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            $fromBox = Box::find($request->input('from_box_id'));
            $toBox = Box::find($request->input('to_box_id'));
            if ($fromBox->currency_id != $toBox->currency_id) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            // تسجيل سجل لتاريخ التحديث
            $updateHistory = $bankMoneyTransferBond->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];
            $bankMoneyTransferBond->update_history = $updateHistory;

            // تحديث بيانات سند تحويل الأموال
            $bankMoneyTransferBond->update($request->all());

            // في حالة نجاح التحديث
            if ($bankMoneyTransferBond) {
                // معالجة أسعار الصرف
                $this->handleExchanges($request, $bankMoneyTransferBond->id, 'BankMoneyTransferBond');

                // إنشاء ملف PDF جديد لسند التحويل
                $this->bankMoneyTransferBondPDF($bankMoneyTransferBond->id, 'update');
                DB::commit();

                // إرجاع استجابة ناجحة مع بيانات سند التحويل المحدثة
                return $this->apiResponse($bankMoneyTransferBond, MessageConstants::UPDATE_SUCCESS, 200);
            }

            // في حالة فشل التحديث
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            // التراجع عن المعاملات في حالة حدوث استثناء
            DB::rollBack();

            // إرجاع استجابة تحتوي على رسالة خطأ
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * حذف سند تحويل الأموال بناءً على المعرف.
     *
     * @param int $id معرف سند تحويل الأموال الذي سيتم حذفه.
     * @return \Illuminate\Http\Response استجابة تحتوي على حالة العملية.
     */
    public function delete($id)
    {
        // البحث عن سند تحويل الأموال بالمعرف المحدد
        $bankMoneyTransferBond = BankMoneyTransferBond::find($id);

        // في حالة عدم العثور على السند
        if (!$bankMoneyTransferBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف السند
        $bankMoneyTransferBond->delete();

        // إرجاع استجابة بنجاح بعد حذف السند
        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }


    /**
     * جلب السندات المحذوفة مع إمكانية البحث.
     *
     * @param \Illuminate\Http\Request $request طلب المستخدم الذي يحتوي على معايير البحث.
     * @return \Illuminate\Http\Response استجابة تحتوي على قائمة بالسندات المحذوفة.
     */
    public function trashedBankMoneyTransferBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استخلاص معايير البحث من الطلب
        $searchCode = $request->input('code');
        $searchRecipient = $request->input('recipient');
        $fromBox = $request->input('from_box');
        $toBox = $request->input('to_box');
        $branchId = $request->input('branch_id');

        // إعداد الاستعلام لاسترجاع سندات التحويل المالي مع البيانات ذات الصلة
        $query = BankMoneyTransferBond::with([
            'fromBox' => function ($query) {
                $query->with('currency:id,name')->select('id', 'name', 'currency_id');
            },
            'toBox' => function ($query) {
                $query->with('currency:id,name')->select('id', 'name', 'currency_id');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('users.id', 'users.first_name', 'users.last_name');
            }
        ]);

        // إضافة شروط البحث إذا تم تقديم أي منها
        $query->where(function ($q) use ($searchCode, $searchRecipient, $fromBox, $toBox, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty($searchRecipient)) {
                $q->where('recipient', 'like', '%' . $searchRecipient . '%');
            }
            if (!empty($fromBox)) {
                $q->whereHas('fromBox', function ($query) use ($fromBox) {
                    $query->where('name', 'like', '%' . $fromBox . '%');
                });
            }
            if (!empty($toBox)) {
                $q->whereHas('toBox', function ($query) use ($toBox) {
                    $query->where('name', 'like', '%' . $toBox . '%');
                });
            }
        });

        // جلب السندات المحذوفة بتقسيمها إلى صفحات
        $bankMoneyTransferBonds = $query->onlyTrashed()->paginate(50);

        // إرجاع البيانات مع رسالة نجاح
        return $this->apiResponse($bankMoneyTransferBonds, MessageConstants::INDEX_SUCCESS, 200);
    }


    public function restore($id)
    {
        // البحث عن سند تحويل الأموال المحذوف بالمعرف المحدد
        $bankMoneyTransferBond = BankMoneyTransferBond::withTrashed()->find($id);

        // في حالة عدم العثور على السند المحذوف
        if (!$bankMoneyTransferBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // استعادة السند
        $bankMoneyTransferBond->restore();

        // إرجاع استجابة بنجاح بعد استعادة السند
        return $this->apiResponse($bankMoneyTransferBond, MessageConstants::RESTORE_SUCCESS, 200);
    }

    public function forceDelete($id)
    {
        // البحث عن سند تحويل الأموال بمعرفه حتى لو كان محذوفاً
        $bankMoneyTransferBond = BankMoneyTransferBond::withTrashed()->find($id);

        // في حالة عدم العثور على السند
        if (!$bankMoneyTransferBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء ملف PDF لسند التحويل قبل حذفه نهائياً
        $this->bankMoneyTransferBondPDF($bankMoneyTransferBond->id, 'forceDelete');

        // حذف سجلات الصرف المرتبطة بالسند
        $bankMoneyTransferBond->exchanges()->delete();

        // حذف السند نهائياً من قاعدة البيانات
        $bankMoneyTransferBond->forceDelete();

        // إرجاع استجابة بنجاح بعد حذف السند نهائياً
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

    /**
     * إرسال سند تحويل الأموال عبر البريد الإلكتروني إلى مجموعة من المستلمين.
     *
     * @param \Illuminate\Http\Request $request طلب المستخدم يحتوي على عناوين البريد الإلكتروني للمستلمين.
     * @param int $id معرف سند تحويل الأموال.
     * @return \Illuminate\Http\Response استجابة تحتوي على نتيجة عملية الإرسال.
     */
    public function email(Request $request, $id)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'recipients' => 'required|array',
            'recipients.*' => 'email',
        ]);

        // في حالة وجود أخطاء في التحقق
        if ($validator->fails()) {
            // إرجاع استجابة بالخطأ مع تفاصيل الأخطاء
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على عناوين البريد الإلكتروني للمستلمين
        $recipientEmails = $request->input('recipients');

        // البحث عن سند تحويل الأموال بالمعرف المحدد مع البيانات المتعلقة به
        $bankMoneyTransferBond = BankMoneyTransferBond::with([
            'fromBox' => function ($query) {
                $query->with('currency:id,name')->select('id', 'name', 'currency_id');
            },
            'toBox' => function ($query) {
                $query->with('currency:id,name')->select('id', 'name', 'currency_id');
            },
            'createdBy' => function ($query) {
                $query->select('users.id', 'users.first_name', 'users.last_name');
            },
            'exchanges'
        ])->find($id);

        // في حالة عدم العثور على سند تحويل الأموال
        if (!$bankMoneyTransferBond) {
            // إرجاع استجابة بالخطأ "غير موجود" (404)
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء رمز كيو آر لرابط السند
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/bank-money-transfers/details/' . $bankMoneyTransferBond->id);

        // إزالة العلامة XML من رمز كيو آر
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // إعداد البيانات لإرسالها عبر البريد الإلكتروني
        $data = [
            'bankMoneyTransferBond' => $bankMoneyTransferBond,
            'qrCode' => $qrCode,
        ];


        // إرسال سند التحويل عبر البريد الإلكتروني إلى كل مستلم
        foreach ($recipientEmails as $recipientEmail) {
            try {
                $user = auth()->user(); // Get the authenticated user
                $smtpUsername = $user->email;
                $smtpPassword = Crypt::decryptString($user->mailing_password);
                // إنشاء رسالة بريد إلكتروني جديدة تحتوي على سند التحويل والرمز
                $mailable = new BankMoneyTransferBondMail($data, $smtpUsername, $smtpPassword, $user->email, $user->name);
                // إرسال البريد الإلكتروني
                Mail::to($recipientEmail)->queue($mailable);
            } catch (Exception $ex) {
                // في حالة حدوث استثناء أثناء إرسال البريد الإلكتروني، إرجاع استجابة بالخطأ
                $message = $ex->getMessage();
                return $this->apiResponse(null, $message, 500);
            }
        }

        // رسالة نجاح بعد إرسال سند التحويل بنجاح
        return $this->apiResponse(null, 'تم إرسال سند التحويل بنجاح!', 200);
    }


    /**
     * إرسال إشعار عبر WhatsApp بشأن سند تحويل الأموال.
     *
     * @param \Illuminate\Http\Request $request طلب المستخدم يحتوي على معلومات المستلمين.
     * @param int $id معرف سند تحويل الأموال.
     * @return \Illuminate\Http\Response استجابة تحتوي على نتيجة عملية الإرسال.
     */
    public function whatsApp(Request $request, $id)
    {
        // استخراج قائمة المستلمين من الطلب
        $recipientsWhatsApp = $request->input('recipients');

        // البحث عن سند تحويل الأموال باستخدام المعرف المحدد
        $BankMoneyTransferBond = BankMoneyTransferBond::find($id);

        // التحقق مما إذا كان سند تحويل الأموال موجودًا
        if (!$BankMoneyTransferBond) {
            // إذا لم يتم العثور على السند، إرجاع استجابة بالخطأ
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء رمز كيو آر لرابط السند
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/bank-money-transfers/details/' . $BankMoneyTransferBond->id);

        // إزالة العلامة XML من رمز كيو آر
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // إعداد البيانات لإرسالها عبر البريد الإلكتروني
        $data = [
            'bankMoneyTransferBond' => $BankMoneyTransferBond,
            'qrCode' => $qrCode,
        ];

        $html = view('pdf.bankMoneyTransferBond', $data)->render();
        $pdf = $this->pdfForWhatsapp($html, 'BankMoneyTransferBond');

        // إرسال إشعار عبر WhatsApp باستخدام معلومات سند التحويل والمستلمين
        return $this->sendWhatsApp($BankMoneyTransferBond, $recipientsWhatsApp, 'سند تحويل رقم ' . ' ' . $BankMoneyTransferBond->code,  $pdf);
    }
}
