<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\BoxReportController;
use App\Models\Box;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\Partner;
use App\Models\PartnerPayBond;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\NotificationsTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class PartnerPayBondController extends Controller
{
    use ApiResponseTrait, NotificationsTrait, InvoicesTrait, ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:PartnerPayBonds View PartnerPayBonds', ['only' => ['index']]);
        $this->middleware('permission:PartnerPayBonds View PartnerPayBond By ID', ['only' => ['show']]);
        $this->middleware('permission:PartnerPayBonds Add PartnerPayBond', ['only' => ['store']]);
        $this->middleware('permission:PartnerPayBonds Edit PartnerPayBond', ['only' => ['update']]);
        $this->middleware('permission:PartnerPayBonds Edit PartnerPayBond|PartnerPayBonds Add PartnerPayBond', ['only' => ['resourceData']]);
        $this->middleware('permission:PartnerPayBonds Archive PartnerPayBond', ['only' => ['delete']]);
        $this->middleware('permission:PartnerPayBonds View Archived PartnerPayBonds', ['only' => ['trashedPartnerPayBonds']]);
        $this->middleware('permission:PartnerPayBonds Restore PartnerPayBond', ['only' => ['restore']]);
        $this->middleware('permission:PartnerPayBonds Delete PartnerPayBond', ['only' => ['forceDelete']]);
    }
    
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {

        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code');
        $searchCurrency = $request->input('currency');
        $searchPartner = $request->input('partner');
        $branchId = $request->input('branch_id');

        $query = PartnerPayBond::with([
            'box',
            'currency',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'partner' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        $query->where(function ($q) use ($searchPartner, $searchCode, $searchCurrency, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }

            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }

            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%');
                });
            }

            if (!empty($searchPartner)) {
                $q->whereHas('partner', function ($query) use ($searchPartner) {
                    $query->where('name', 'like', '%' . $searchPartner . '%');
                });
            }
        });

        $partnerPayBonds = $query->paginate(50);
        return $this->apiResponse($partnerPayBonds, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * يقوم هذا الدالة بإرجاع بيانات ثابتة لاستخدامها في صفحة الإضافة أو التعديل.
     * تتضمن البيانات كل من الفئات، العملات، والوحدات.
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

        // $boxes = Box::get();
        $boxes = Box::with(['currency:id,name,is_default', 'branch:id,name'])
        ->whereDoesntHave('bank')
        ->whereDoesntHave('moneyTransfersCompany')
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
        $currencies = Currency::get();

        $partner = Partner::get();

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
            'boxes' => $boxes,
            'currencies' => $currencies,
            'partner' => $partner,
            'exchanges' => $exchanges,

        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'required|string|max:255',
            'details' => 'nullable',
            'box_id' => 'required|exists:boxes,id',
            'partner_id' => 'required|exists:partners,id',
            'currency_id' => 'required|exists:currencies,id',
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

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        DB::beginTransaction();
        try {
            $request['created_by'] = auth()->user()->id;
            $partnerPayBond = PartnerPayBond::create($request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $partnerPayBond->id, 'PartnerPayBond');

            // إرسال الإشعارات و تخزينها
            $this->handlePartnersPayBondNotifications($partnerPayBond, 'store');

            $this->partnerPayBondPDF($partnerPayBond->id, 'store');

            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات الفاتورة الجديدة
            return $this->apiResponse($partnerPayBond, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $partnerPayBond = PartnerPayBond::with([
            'box',
            'currency',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'partner' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'exchanges',

        ])->find($id);

        if (!$partnerPayBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchanges = $partnerPayBond->exchanges;

        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['bondsable_type']);
            unset($exchange['bondsable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        return $this->apiResponse($partnerPayBond, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request,  $id)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'required|string|max:255',
            'details' => 'nullable',
            'box_id' => 'required|exists:boxes,id',
            'currency_id' => 'required|exists:currencies,id',
            'partner_id' => 'required|exists:partners,id',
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

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $partnerPayBond = PartnerPayBond::find($id);
        if (!$partnerPayBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();
        try {
            $updateHistory = $partnerPayBond->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $partnerPayBond->update_history = $updateHistory;

            $partnerPayBond->update($request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $partnerPayBond->id, 'PartnerPayBond');

            // إرسال الإشعارات و تخزينها
            $this->handlePartnersPayBondNotifications($partnerPayBond, 'update');
            $this->partnerPayBondPDF($partnerPayBond->id, 'update');

            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات الفاتورة الجديدة
            return $this->apiResponse($partnerPayBond, MessageConstants::UPDATE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->apiResponse(null, $e->getMessage(), 500);
        }

    }

    /**
     * الدالة delete تقوم بحذف شريك معين بناءً على معرف العميل المقدم.
     * إذا لم يتم العثور على الشريك يتم إرجاع استجابة JSON تحتوي على رسالة بأن العميل غير موجود.
     * في حالة نجاح الحذف، يتم حذف العميل وإرجاع استجابة JSON تحتوي على رسالة بأن الحذف ناجح.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $partnerPayBond = PartnerPayBond::find($id);

        if (!$partnerPayBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $partnerPayBond->delete();

        // إرسال الإشعارات و تخزينها
        $this->handlePartnersPayBondNotifications($partnerPayBond, 'archive');

        if ($partnerPayBond) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }

    /**
     * الدالة trashedpartners تقوم بإرجاع قائمة بالعملاء المحذوفين.
     * تقوم بجلب بيانات العملاء المحذوفين وتضمين بعض العلاقات مثل الفئة والعملة والنوع.
     * إذا لم يتم العثور على بيانات للعملاء المحذوفين، يتم إرجاع استجابة JSON تحتوي على رسالة بأنه لا توجد بيانات متاحة للتصدير.
     * في حالة وجود بيانات، يتم إرجاع استجابة JSON تحتوي على قائمة العملاء المحذوفين.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedPartnerPayBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code');
        $searchCurrency = $request->input('currency');
        $searchPartner = $request->input('partner');
        $branchId = $request->input('branch_id');

        $query = PartnerPayBond::with([
            'box',
            'currency',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'partner' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        $query->where(function ($q) use ($searchPartner, $searchCode, $searchCurrency, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }

            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }

            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%');
                });
            }
            if (!empty($searchPartner)) {
                $q->whereHas('partner', function ($query) use ($searchPartner) {
                    $query->where('name', 'like', '%' . $searchPartner . '%');
                });
            }
        });

        $partnerPayBonds = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($partnerPayBonds, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * الدالة restore تقوم بإستعادة شريك محذوف بناءً على معرف الشريك المقدم.
     * تقوم بالبحث عن الشريك المحذوف وإعادته إلى الحالة الأصلية.
     * إذا لم يتم العثور على الشريك، يتم إرجاع استجابة JSON تحتوي على رسالة بأن الشريك غير موجود.
     * في حالة نجاح إستعادة الشريك، يتم إرجاع استجابة JSON تحتوي على الشريك المستعاد.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $partnerPayBond = PartnerPayBond::withTrashed()->find($id);

        if (!$partnerPayBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $partnerPayBond->restore();

        // إرسال الإشعارات و تخزينها
        $this->handlePartnersPayBondNotifications($partnerPayBond, 'restore');

        return $this->apiResponse($partnerPayBond, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * الدالة forceDelete تقوم بحذف شريك نهائياً بشكل دائم بناءً على معرف الشريك المقدم.
     * تقوم بالبحث عن الشريك، حتى لو كان محذوفاً، ثم تقوم بحذفه نهائياً بشكل دائم.
     * إذا لم يتم العثور على الشريك، يتم إرجاع استجابة JSON تحتوي على رسالة بأن الشريك غير موجود.
     * في حالة نجاح حذف الشريك بشكل دائم، يتم إرجاع استجابة JSON تحتوي على رسالة بأن الحذف بشكل دائم ناجح.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $partnerPayBond = PartnerPayBond::withTrashed()->find($id);

        if (!$partnerPayBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف  أسعار العملات السند
        $partnerPayBond->exchanges()->delete();

        $this->partnerPayBondPDF($partnerPayBond->id, 'forceDelete');
        
        $partnerPayBond->forceDelete();


        // إرسال الإشعارات و تخزينها
        $this->handlePartnersPayBondNotifications($partnerPayBond, 'delete');

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }
}
