<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\BoxReportController;
use App\Models\Box;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\PersonalExpensesBond;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use PDF;
use Illuminate\Support\Facades\DB;

class PersonalExpensesBondController extends Controller
{

    use ApiResponseTrait,
        InvoicesTrait,
        ServicesTrait,
        resourceDataTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Personal Expenses Bonds View Personal Expenses Bonds', ['only' => ['index']]);
        $this->middleware('permission:Personal Expenses Bonds View Personal Expenses Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:Personal Expenses Bonds Add Personal Expenses Bond', ['only' => ['store']]);
        $this->middleware('permission:Personal Expenses Bonds Edit Personal Expenses Bond', ['only' => ['update']]);
        $this->middleware('permission:Personal Expenses Bonds Edit Personal Expenses Bond|Personal Expenses Bonds Add Personal Expenses Bond', ['only' => ['resourceData']]);
        $this->middleware('permission:Personal Expenses Bonds Archive Personal Expenses Bond', ['only' => ['delete']]);
        $this->middleware('permission:Personal Expenses Bonds View Archived Personal Expenses Bonds', ['only' => ['trashedPersonalExpensesBonds']]);
        $this->middleware('permission:Personal Expenses Bonds Restore Personal Expenses Bond', ['only' => ['restore']]);
        $this->middleware('permission:Personal Expenses Bonds Delete Personal Expenses Bond', ['only' => ['forceDelete']]);
        $this->middleware('permission:Personal Expenses Bonds PDF Personal Expenses Bond', ['only' => ['downloadPdf']]);
        $this->middleware('permission:Personal Expenses Bonds WhatsApp Personal Expenses Bond', ['only' => ['whatsApp']]);
    }

    /**
     * استرجاع جميع سندات المسحوبات الشخصية مع إمكانية تصفية البيانات حسب البحث.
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
        $searchPerson = $request->input('person');
        $searchBox = $request->input('box');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');


        // بناء الاستعلام للحصول على سندات المسحوبات الشخصية
        $query = PersonalExpensesBond::with([
            'box' => function ($query) {
                $query->select('id', 'name');
            },
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'person' => function ($query) {
                $query->select(
                    'id',
                    'first_name',
                    'last_name',
                );
            },
        ]);

        // إضافة شروط البحث إلى الاستعلام
        $query->where(function ($q) use ($searchCode, $searchDate, $searchPerson, $searchBox, $searchCurrency,$branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز السند
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ السند
            }
            if (!empty($searchPerson)) {
                $q->whereHas('person', function ($query) use ($searchPerson) {
                    $query->where('first_name', 'like', '%' . $searchPerson . '%'); // البحث بإسم الزبون
                });
            }
            if (!empty($searchBox)) {
                $q->whereHas('box', function ($query) use ($searchBox) {
                    $query->where('name', 'like', '%' . $searchBox . '%'); // البحث بإسم الصندوق
                });
            }
            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%'); // البحث بإسم الزبون
                });
            }
        });

        // جلب السندات الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $personalExpensesBonds = $query->paginate(50);

        // إرجاع الرد بالبيانات الناتجة مع رسالة نجاح
        return $this->apiResponse($personalExpensesBonds, MessageConstants::INDEX_SUCCESS, 200);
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
        $users = User::when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })
        ->with('branch:id,name')
        ->get();

        $boxes = $this->getBoxesWithBalances($branchId);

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
            'persons' => $users,
            'exchanges' => $exchanges,
        ];

        // إرجاع البيانات كاستجابة API مع رسالة نجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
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
            'currency_id' => 'required|exists:currencies,id',
            'person_id' => 'required|exists:users,id',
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
        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();

        try {
            $requestData = $request->all();

            //إسناد معرف المستخدم الذي يقوم بإنشاء السند إلى البيانات الواردة
            $requestData['created_by'] = auth()->user()->id;

            // إنشاء سجل سند مسحوبات شخصية جديد باستخدام البيانات المحققة
            $personalExpensesBond = PersonalExpensesBond::create($requestData);

            // إذا فشل إنشاء سند المسحوبات الشخصية, قم بإرجاع رد خطأ
            if (!$personalExpensesBond) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $personalExpensesBond->id, 'PersonalExpensesBond');

            // إنشاء ملف بي دي إف للسند
            $this->personalExpensesBondPDF($personalExpensesBond->id, 'store');
            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات سند المسحوبات الشخصية المنشأة
            return $this->apiResponse($personalExpensesBond, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * استعراض بيانات سند المسحوبات الشخصية.
     *
     * يقوم هذا التابع بجلب بيانات سند المسحوبات الشخصية بناءً على معرف السند المحدد.
     *
     * @param int $id معرف سند المسحوبات الشخصية
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات سند الدفعات، أو رسالة خطأ إذا لم يتم العثور على السند
     */
    public function show($id)
    {
        // جلب بيانات سند المسحوبات الشخصية مع العلاقات
        $personalExpensesBond = PersonalExpensesBond::with([
            // استعلام لجلب بيانات الصندوق واختيار الحقول المطلوبة فقط
            'box' => function ($query) {
                $query->with('branch:id,name')->select('id,name,branch_id');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'person' => function ($query) {
                $query->select(
                    'id',
                    'first_name',
                    'last_name',
                );
            },
            // استعلام لجلب بيانات العملة واختيار الحقول المطلوبة فقط
            'currency' => function ($query) {
                $query->select('id', 'name', 'type');
            },
            'exchanges',
        ])->find($id);

        // إذا لم يتم العثور على سند الدفع، قم بإرجاع رد برسالة خطأ
        if (!$personalExpensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchanges = $personalExpensesBond->exchanges;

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
        $request['box_id'] = $personalExpensesBond->box->id;

        // حساب الرصيد للصندوق الحالي
        $boxController = $boxController->total($request);

        // جلب البيانات الأصلية لنتيجة حساب الرصيد
        $boxControllerData = $boxController->getOriginalContent();

        // تعيين الرصيد للصندوق الحالي
        $personalExpensesBond->box['balance'] = $boxControllerData['data']['balance'];

        // إرجاع استجابة ناجحة مع بيانات سند المسحوبات الشخصية المطلوبة
        return $this->apiResponse($personalExpensesBond, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * تحديث بيانات سند المسحوبات الشخصية.
     *
     * يستخدم هذا التابع لتحديث بيانات سند المسحوبات الشخصية بناءً على معرف السند المحدد.
     *
     * @param \Illuminate\Http\Request $request الطلب الوارد
     * @param int $id معرف سند المسحوبات الشخصية التي سيتم تحديثها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات السند المحدثة أو رسالة خطأ إذا فشل التحديث
     */
    public function update(Request $request, $id)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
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
            'currency_id' => 'required|exists:currencies,id',
            'person_id' => 'required|exists:users,id',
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

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // العثور على سند المسحوبات الشخصية بناءً على المعرف المحدد
        $personalExpensesBond = PersonalExpensesBond::find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رد خطأ
        if (!$personalExpensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();

        try {
            // تحديث سجل تاريخ التحديث في سند المسحوبات الشخصية
            $updateHistory = $personalExpensesBond->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $personalExpensesBond->update_history = $updateHistory;

            // تحديث بيانات سند المسحوبات الشخصية باستخدام البيانات الواردة في الطلب
            $personalExpensesBond->update($request->all());

            // إذا تم تحديث سند المسحوبات الشخصية بنجاح
            if ($personalExpensesBond) {
                // معالجة أسعار الصرف
                $this->handleExchanges($request, $personalExpensesBond->id, 'PersonalExpensesBond');

                // إنشاء ملف بي دي إف للسند
                $this->personalExpensesBondPDF($personalExpensesBond->id, 'update');
                DB::commit();
                // إرجاع استجابة ناجحة مع بيانات سند المسحوبات الشخصية المحدثة
                return $this->apiResponse($personalExpensesBond, MessageConstants::UPDATE_SUCCESS, 200);
            }

            // إذا فشل تحديث سند الدفع، قم بإرجاع رسالة خطأ
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400); // 
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * أرشفة سند المسحوبات الشخصية.
     *
     * يقوم هذا التابع بأرشفة سند المسحوبات الشخصية بناءً على معرف السند المحدد.
     *
     * @param int $id معرف سند المسحوبات الشخصية التي سيتم حذفها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تمت أرشفة السند بنجاح، ورسالة خطأ إذا فشلت الأرشفة
     */
    public function delete($id)
    {
        // العثور على سند المسحوبات الشخصية بناءً على المعرف المحدد
        $personalExpensesBond = PersonalExpensesBond::find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رد خطأ
        if (!$personalExpensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // أرشفة سند المسحوبات الشخصية
        $personalExpensesBond->delete();

        // إذا تمت أرشفة سند المسحوبات الشخصية بنجاح
        if ($personalExpensesBond) {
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
    public function trashedPersonalExpensesBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استقبال البيانات المرسلة في الطلب، مثل رمز البحث، التاريخ، اسم الزبون واسم المورد
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchPerson = $request->input('person');
        $searchBox = $request->input('box');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بناء الاستعلام للحصول على سندات المسحوبات الشخصية
        $query = PersonalExpensesBond::with([
            'box' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'person' => function ($query) {
                $query->select(
                    'id',
                    'first_name',
                    'last_name',
                );
            },
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        // إضافة شروط البحث إلى الاستعلام
        $query->where(function ($q) use ($searchCode, $searchDate, $searchPerson, $searchBox, $searchCurrency,$branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
                if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز السند
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ السند
            }
            if (!empty($searchPerson)) {
                $q->whereHas('user', function ($query) use ($searchPerson) {
                    $query->where('first_name', 'like', '%' . $searchPerson . '%'); // البحث بإسم الزبون
                });
            }
            if (!empty($searchBox)) {
                $q->whereHas('box', function ($query) use ($searchBox) {
                    $query->where('name', 'like', '%' . $searchBox . '%'); // البحث بإسم الصندوق
                });
            }
            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%'); // البحث بإسم الزبون
                });
            }
        });

        // جلب السندات الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $personalExpensesBonds = $query->onlyTrashed()->paginate(50);


        return $this->apiResponse($personalExpensesBonds, MessageConstants::INDEX_SUCCESS, 200);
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
        $personalExpensesBonds = PersonalExpensesBond::onlyTrashed()->find($id);

        // التحقق مما إذا كانت السند المؤرشفة موجودة
        if (!$personalExpensesBonds) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // استعادة السند المؤرشفة
        $personalExpensesBonds->restore();

        // إرجاع رد الاستجابة بنجاح الاستعادة
        return $this->apiResponse($personalExpensesBonds, MessageConstants::RESTORE_SUCCESS, 200);
    }


    /**
     * حذف دائم لسند المسحوبات الشخصية.
     *
     * يقوم هذا التابع بحذف سند المسحوبات الشخصية بشكل دائم (بدون إمكانية استرجاعها) بناءً على معرف السند المحدد.
     *
     * @param int $id معرف سند المسحوبات الشخصية التي سيتم حذفها بشكل دائم
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تم حذف السند بشكل دائم 
     */
    public function forceDelete($id)
    {
        // العثور على سند المسحوبات الشخصية (حتى المحذوفة) بناءً على المعرف المحدد
        $personalExpensesBonds = PersonalExpensesBond::onlyTrashed()->find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رد خطأ
        if (!$personalExpensesBonds) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف ملف ال بي دي إف لسند المسحوبات الشخصية قبل حذفها بشكل دائم
        $this->personalExpensesBondPDF($personalExpensesBonds->id, 'forceDelete');

        // حذف  أسعار العملات السند
        $personalExpensesBonds->exchanges()->delete();

        // حذف سند المسحوبات الشخصية بشكل دائم
        $personalExpensesBonds->forceDelete();

        // إرجاع استجابة ناجحة بعد حذف السند بشكل دائم
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }


    /**
     * تنزيل ملف بي دي إف لسند المسحوبات الشخصية.
     *
     * @param int $id معرف سند المسحوبات الشخصية التي يجب تنزيلها.
     * @return \Illuminate\Http\Response
     */
    public function downloadPdf($id)
    {
        // العثور على سند المسحوبات الشخصية باستخدام معرفها
        $personalExpensesBond = PersonalExpensesBond::find($id);

        // التحقق من وجود سند المسحوبات الشخصية
        if (!$personalExpensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء رمز كيو آر لرابط سند المسحوبات الشخصية
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/personal-expenses/details/' . $personalExpensesBond->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // تجهيز البيانات التي ستمرر إلى قالب ال بي دي إف
        $data = [
            'personalExpensesBond' => $personalExpensesBond,
            'qrCode' => $qrCode,
        ];

        $html = view('pdf.personalExpensesBond', $data)->render();
        $pdf = $this->pdf($html, 'personal_Expenses_Bond');
        return $pdf;
    }

    /**
     * إرسال سند المصروفات الشخصية عبر واتساب إلى مجموعة من المستلمين.
     *
     * @param \Illuminate\Http\Request $request كائن الطلب الذي يحتوي على بيانات المستلمين.
     * @param int $id المعرف الخاص بسند المصروفات الشخصية.
     * @return \Illuminate\Http\Response استجابة تحتوي على رسالة نجاح أو رسالة خطأ بناءً على نتيجة العملية.
     */
    public function whatsApp(Request $request, $id)
    {
        
        // الحصول على عناوين واتساب للمستلمين من الطلب
        $recipientsWhatsApp = $request->input('recipients');

        // البحث عن سند المصروفات الشخصية بالمعرف المحدد
        $personalExpensesBond = PersonalExpensesBond::find($id);

        // التحقق مما إذا كان السند موجودًا
        if (!$personalExpensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/personal-expenses/details/' . $personalExpensesBond->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // تجهيز البيانات التي ستمرر إلى قالب ال بي دي إف
        $data = [
            'personalExpensesBond' => $personalExpensesBond,
            'qrCode' => $qrCode,
        ];

        $html = view('pdf.personalExpensesBond', $data)->render();
        $pdf = $this->pdfForWhatsapp($html, 'personal_Expenses_Bond');
        // إرسال السند عبر واتساب
        return $this->sendWhatsApp(
            $personalExpensesBond,
            $recipientsWhatsApp,
            'سند مسحوبات شخصية رقم ' . ' ' . $personalExpensesBond->code , 
            $pdf
        );
    }

}
