<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\BoxReportController;
use App\Mail\MoneyTransferBondMail;
use App\Models\Box;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\Guide;
use App\Models\MoneyTransferBond;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;


class MoneyTransferBondController extends Controller
{
    use ApiResponseTrait, ServicesTrait, InvoicesTrait, resourceDataTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Money Transfer Bonds View Money Transfer Bonds', ['only' => ['index']]);
        $this->middleware('permission:Money Transfer Bonds View Money Transfer Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:Money Transfer Bonds Add Money Transfer Bond', ['only' => ['store']]);
        $this->middleware('permission:Money Transfer Bonds Edit Money Transfer Bond', ['only' => ['update']]);
        $this->middleware('permission:Money Transfer Bonds Edit Money Transfer Bond|Money Transfer Bonds Add Money Transfer Bond', ['only' => ['resourceData']]);
        $this->middleware('permission:Money Transfer Bonds Archive Money Transfer Bond', ['only' => ['delete']]);
        $this->middleware('permission:Money Transfer Bonds View Archived Money Transfer Bonds', ['only' => ['trashedMoneyTransferBonds']]);
        $this->middleware('permission:Money Transfer Bonds Restore Money Transfer Bond', ['only' => ['restore']]);
        $this->middleware('permission:Money Transfer Bonds Delete Money Transfer Bond', ['only' => ['forceDelete']]);
        $this->middleware('permission:Money Transfer Bonds Email Money Transfer Bond', ['only' => ['email']]);
        $this->middleware('permission:Money Transfer Bonds WhatsApp Money Transfer Bond', ['only' => ['whatsApp']]);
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
        $searchBoxExternal = $request->input('box_external');
        $searchCurrencyExternal = $request->input('currency_external');
        $searchBoxIncoming = $request->input('box_incoming');
        $searchCurrencyIncoming = $request->input('currency_incoming');
        $branchId = $request->input('branch_id');


        // إعداد الاستعلام لاسترجاع سندات التحويل المالي مع البيانات ذات الصلة
        $query = MoneyTransferBond::with([
            'externalBox' => function ($query) {
                $query->select('boxes.id', 'boxes.name');
            },
            'incomingBox' => function ($query) {
                $query->select('boxes.id', 'boxes.name');
            },
            'externalCurrency' => function ($query) {
                $query->select('currencies.id', 'currencies.name');
            },
            'incomingCurrency' => function ($query) {
                $query->select('currencies.id', 'currencies.name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('users.id', 'users.first_name', 'users.last_name');
            }
        ]);

        // إضافة شروط البحث إذا تم تقديم أي منها
        if ($searchCode || $searchRecipient || $searchBoxExternal || $searchCurrencyExternal || $searchBoxIncoming || $searchCurrencyIncoming || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchRecipient, $searchBoxExternal, $searchCurrencyExternal, $searchBoxIncoming, $searchCurrencyIncoming, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty ($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty ($searchRecipient)) {
                    $q->where('recipient', 'like', '%' . $searchRecipient . '%');
                }
                if (!empty ($searchBoxExternal)) {
                    $q->whereHas('externalBox', function ($query) use ($searchBoxExternal) {
                        $query->where('name', 'like', '%' . $searchBoxExternal . '%');
                    });
                }
                if (!empty ($searchCurrencyExternal)) {
                    $q->whereHas('externalCurrency', function ($query) use ($searchCurrencyExternal) {
                        $query->where('name', 'like', '%' . $searchCurrencyExternal . '%');
                    });
                }
                if (!empty ($searchBoxIncoming)) {
                    $q->whereHas('incomingBox', function ($query) use ($searchBoxIncoming) {
                        $query->where('name', 'like', '%' . $searchBoxIncoming . '%');
                    });
                }
                if (!empty ($searchCurrencyIncoming)) {
                    $q->whereHas('incomingCurrency', function ($query) use ($searchCurrencyIncoming) {
                        $query->where('name', 'like', '%' . $searchCurrencyIncoming . '%');
                    });
                }
            });
        }

        // استرجاع سندات التحويل المالي مع تقسيم النتائج إلى صفحات
        $moneyTransferBonds = $query->paginate(50);

        // إرجاع الاستجابة بالنتائج ورسالة النجاح
        return $this->apiResponse($moneyTransferBonds, MessageConstants::INDEX_SUCCESS, 200);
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
        $boxes = $this->getBoxesWithBalances($branchId);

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
            'box_id_external' => 'required|exists:boxes,id',
            'external_amount' => 'required|numeric',
            'amount_name_external' => 'required|string|max:255',
            'currency_id_external' => 'required|exists:currencies,id',
            'box_id_incoming' => 'required|exists:boxes,id',
            'incoming_amount' => 'required|numeric',
            'amount_name_incoming' => 'required|string|max:255',
            'currency_id_incoming' => 'required|exists:currencies,id',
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
        $box_id_external = $request->input('box_id_external');
        $box_id_incoming = $request->input('box_id_incoming');

        // البحث عن صندوق البريد الخارجي والوارد
        $boxExternal = Box::find($box_id_external);
        $boxIncoming = Box::find($box_id_incoming);

        // في حالة وجود الصندوقين
        if ($boxExternal && $boxIncoming) {
            $boxExternalCurrency = $boxExternal->currency_id;
            $boxIncomingCurrency = $boxIncoming->currency_id;

            // في حالة تطابق عملتي الصندوقين
            if ($boxExternalCurrency == $boxIncomingCurrency) {
                return $this->apiResponse(null, 'لا يمكنك إنشاء  سند تحويل لأن عملات الصناديق متساوية.', 400);
            }
        }

        // إضافة معرف المستخدم المنشئ للنقل
        $request['created_by'] = auth()->user()->id;

        // إنشاء عملية نقل الأموال
        $moneyTransferBond = MoneyTransferBond::create($request->all());

        // في حالة نجاح إنشاء عملية نقل الأموال
        if ($moneyTransferBond) {

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $moneyTransferBond->id, 'MoneyTransferBond');

            // إنشاء ملف PDF لعملية نقل الأموال
            $this->moneyTransferBondPDF($moneyTransferBond->id, 'store');
            DB::commit();
            // إرجاع رد ناجح مع بيانات عملية نقل الأموال
            return $this->apiResponse($moneyTransferBond, MessageConstants::STORE_SUCCESS, 201);
        }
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
        $moneyTransferBond = MoneyTransferBond::with([
            'externalBox' => function ($query) {
                $query->select('boxes.id', 'boxes.name');
            },
            'incomingBox' => function ($query) {
                $query->select('boxes.id', 'boxes.name');
            },
            'externalCurrency' => function ($query) {
                $query->select('currencies.id', 'currencies.name', 'currencies.type', 'currencies.is_default');
            },
            'incomingCurrency' => function ($query) {
                $query->select('currencies.id', 'currencies.name', 'currencies.type', 'currencies.is_default');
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
        if ($moneyTransferBond) {
            // جلب بيانات تبادل العملات المرتبطة بالوثيقة وتعديل البيانات لإضافة اسم العملة
            $exchanges = $moneyTransferBond->exchanges;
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
            $request['box_id'] = $moneyTransferBond->externalBox->id;

            // حساب الرصيد للصندوق الحالي
            $boxController = $boxController->total($request);

            // جلب البيانات الأصلية لنتيجة حساب الرصيد
            $boxControllerData = $boxController->getOriginalContent();

            // تعيين الرصيد للصندوق الحالي
            $moneyTransferBond->externalBox['balance'] = $boxControllerData['data']['balance'];

            // إرجاع الوثيقة مع رسالة نجاح
            return $this->apiResponse($moneyTransferBond, MessageConstants::SHOW_SUCCESS, 200);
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
            'box_id_external' => 'required|exists:boxes,id',
            'external_amount' => 'required|numeric',
            'amount_name_external' => 'required|string|max:255',
            'currency_id_external' => 'required|exists:currencies,id',
            'box_id_incoming' => 'required|exists:boxes,id',
            'incoming_amount' => 'required|numeric',
            'amount_name_incoming' => 'required|string|max:255',
            'currency_id_incoming' => 'required|exists:currencies,id',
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
        $moneyTransferBond = MoneyTransferBond::find($id);

        // في حالة عدم العثور على السند
        if (!$moneyTransferBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();
        try {
            // قراءة بيانات الصناديق الخارجية والواردة
            $box_id_external = $request->input('box_id_external');
            $box_id_incoming = $request->input('box_id_incoming');

            $boxExternal = Box::find($box_id_external);
            $boxIncoming = Box::find($box_id_incoming);

            // التحقق من تعدد العملات في الصناديق
            if ($boxExternal && $boxIncoming) {
                $boxExternalCurrency = $boxExternal->currency_id;
                $boxIncomingCurrency = $boxIncoming->currency_id;

                // التحقق من تساوي عملات الصناديق
                if ($boxExternalCurrency == $boxIncomingCurrency) {
                    return $this->apiResponse(null, 'لا يمكنك إنشاء مستند تحويل لأن عملات الصناديق متساوية.', 400);
                }
            }

            // تسجيل سجل لتاريخ التحديث
            $updateHistory = $moneyTransferBond->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];
            $moneyTransferBond->update_history = $updateHistory;

            // تحديث بيانات سند تحويل الأموال
            $moneyTransferBond->update($request->all());

            // في حالة نجاح التحديث
            if ($moneyTransferBond) {
                // معالجة أسعار الصرف
                $this->handleExchanges($request, $moneyTransferBond->id, 'MoneyTransferBond');

                // إنشاء ملف PDF جديد لسند التحويل
                $this->moneyTransferBondPDF($moneyTransferBond->id, 'update');
                DB::commit();

                // إرجاع استجابة ناجحة مع بيانات سند التحويل المحدثة
                return $this->apiResponse($moneyTransferBond, MessageConstants::UPDATE_SUCCESS, 200);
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
        $moneyTransferBond = MoneyTransferBond::find($id);

        // في حالة عدم العثور على السند
        if (!$moneyTransferBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف السند
        $moneyTransferBond->delete();

        // إرجاع استجابة بنجاح بعد حذف السند
        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }


    /**
     * جلب السندات المحذوفة مع إمكانية البحث.
     *
     * @param \Illuminate\Http\Request $request طلب المستخدم الذي يحتوي على معايير البحث.
     * @return \Illuminate\Http\Response استجابة تحتوي على قائمة بالسندات المحذوفة.
     */
    public function trashedMoneyTransferBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استخلاص معايير البحث من الطلب
        $searchCode = $request->input('code');
        $searchRecipient = $request->input('recipient');
        $searchBoxExternal = $request->input('box_external');
        $searchCurrencyExternal = $request->input('currency_external');
        $searchBoxIncoming = $request->input('box_incoming');
        $searchCurrencyIncoming = $request->input('currency_incoming');
        $branchId = $request->input('branch_id');


        // إنشاء استعلام لجلب السندات المحذوفة مع البيانات المرتبطة
        $query = MoneyTransferBond::with([
            'externalBox' => function ($query) {
                $query->select('boxes.id', 'boxes.name');
            },
            'incomingBox' => function ($query) {
                $query->select('boxes.id', 'boxes.name');
            },
            'externalCurrency' => function ($query) {
                $query->select('currencies.id', 'currencies.name');
            },
            'incomingCurrency' => function ($query) {
                $query->select('currencies.id', 'currencies.name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('users.id', 'users.first_name', 'users.last_name');
            }
        ]);

        // إضافة شروط البحث إذا تم تقديمها
        if ($searchCode || $searchRecipient || $searchBoxExternal || $searchCurrencyExternal || $searchBoxIncoming || $searchCurrencyIncoming || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchRecipient, $searchBoxExternal, $searchCurrencyExternal, $searchBoxIncoming, $searchCurrencyIncoming, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchRecipient)) {
                    $q->where('recipient', 'like', '%' . $searchRecipient . '%');
                }
                if (!empty($searchBoxExternal)) {
                    $q->whereHas('externalBox', function ($query) use ($searchBoxExternal) {
                        $query->where('name', 'like', '%' . $searchBoxExternal . '%');
                    });
                }
                if (!empty($searchCurrencyExternal)) {
                    $q->whereHas('externalCurrency', function ($query) use ($searchCurrencyExternal) {
                        $query->where('name', 'like', '%' . $searchCurrencyExternal . '%');
                    });
                }
                if (!empty($searchBoxIncoming)) {
                    $q->whereHas('incomingBox', function ($query) use ($searchBoxIncoming) {
                        $query->where('name', 'like', '%' . $searchBoxIncoming . '%');
                    });
                }
                if (!empty($searchCurrencyIncoming)) {
                    $q->whereHas('incomingCurrency', function ($query) use ($searchCurrencyIncoming) {
                        $query->where('name', 'like', '%' . $searchCurrencyIncoming . '%');
                    });
                }
            });
        }

        // جلب السندات المحذوفة بتقسيمها إلى صفحات
        $moneyTransferBonds = $query->onlyTrashed()->paginate(50);

        // إرجاع البيانات مع رسالة نجاح
        return $this->apiResponse($moneyTransferBonds, MessageConstants::INDEX_SUCCESS, 200);
    }


    public function restore($id)
    {
        // البحث عن سند تحويل الأموال المحذوف بالمعرف المحدد
        $moneyTransferBond = MoneyTransferBond::withTrashed()->find($id);

        // في حالة عدم العثور على السند المحذوف
        if (!$moneyTransferBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // استعادة السند
        $moneyTransferBond->restore();

        // إرجاع استجابة بنجاح بعد استعادة السند
        return $this->apiResponse($moneyTransferBond, MessageConstants::RESTORE_SUCCESS, 200);
    }

    public function forceDelete($id)
    {
        // البحث عن سند تحويل الأموال بمعرفه حتى لو كان محذوفاً
        $moneyTransferBond = MoneyTransferBond::withTrashed()->find($id);

        // في حالة عدم العثور على السند
        if (!$moneyTransferBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء ملف PDF لسند التحويل قبل حذفه نهائياً
        $this->moneyTransferBondPDF($moneyTransferBond->id, 'forceDelete');

        // حذف سجلات الصرف المرتبطة بالسند
        $moneyTransferBond->exchanges()->delete();

        // حذف السند نهائياً من قاعدة البيانات
        $moneyTransferBond->forceDelete();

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
        $moneyTransferBond = MoneyTransferBond::with([
            'externalBox' => function ($query) {
                $query->select('boxes.id', 'boxes.name');
            },
            'incomingBox' => function ($query) {
                $query->select('boxes.id', 'boxes.name');
            },
            'externalCurrency' => function ($query) {
                $query->select('currencies.id', 'currencies.name');
            },
            'incomingCurrency' => function ($query) {
                $query->select('currencies.id', 'currencies.name');
            },
            'createdBy' => function ($query) {
                $query->select('users.id', 'users.first_name', 'users.last_name');
            },
            'exchanges'
        ])->find($id);

        // في حالة عدم العثور على سند تحويل الأموال
        if (!$moneyTransferBond) {
            // إرجاع استجابة بالخطأ "غير موجود" (404)
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء رمز كيو آر لرابط السند
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/money-transfers/details/' . $moneyTransferBond->id);

        // إزالة العلامة XML من رمز كيو آر
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // إعداد البيانات لإرسالها عبر البريد الإلكتروني
        $data = [
            'moneyTransferBond' => $moneyTransferBond,
            'qrCode' => $qrCode,
        ];

        // إرسال سند التحويل عبر البريد الإلكتروني إلى كل مستلم
        foreach ($recipientEmails as $recipientEmail) {
            try {
                $user = auth()->user(); // Get the authenticated user
                $smtpUsername = $user->email;
                $smtpPassword = Crypt::decryptString($user->mailing_password);                // إنشاء رسالة بريد إلكتروني جديدة تحتوي على سند التحويل والرمز
                $mailable = new MoneyTransferBondMail($data,$smtpUsername, $smtpPassword, $user->email, $user->name);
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
        $MoneyTransferBond = MoneyTransferBond::find($id);

        // التحقق مما إذا كان سند تحويل الأموال موجودًا
        if (!$MoneyTransferBond) {
            // إذا لم يتم العثور على السند، إرجاع استجابة بالخطأ
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/money-transfers/details/' . $MoneyTransferBond->id);

        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $data = [
            'moneyTransferBond' => $MoneyTransferBond,
            'qrCode' => $qrCode,
        ];


        $html = view('pdf.moneyTransferBond', $data)->render();
        $pdf = $this->pdfForWhatsapp($html, 'moneyTransferBond');
        // إرسال إشعار عبر WhatsApp باستخدام معلومات سند التحويل والمستلمين
        return $this->sendWhatsApp($MoneyTransferBond, $recipientsWhatsApp, 'سند تحويل رقم ' . ' ' . $MoneyTransferBond->code, $pdf);
    }



}
