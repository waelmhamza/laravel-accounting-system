<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\BoxReportController;
use App\Http\Controllers\Reports\ProfitAndLossReportController;
use App\Models\Box;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\Partner;
use App\Models\PartnersExpensesBond;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;


class PartnersExpensesBondController extends Controller
{
    use ApiResponseTrait, InvoicesTrait, resourceDataTrait, ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Partners Expenses Bonds View Partners Expenses Bonds', ['only' => ['index']]);
        $this->middleware('permission:Partners Expenses Bonds View Partners Expenses Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:Partners Expenses Bonds Add Partners Expenses Bond', ['only' => ['store']]);
        $this->middleware('permission:Partners Expenses Bonds Edit Partners Expenses Bond', ['only' => ['update']]);
        $this->middleware('permission:Partners Expenses Bonds Edit Partners Expenses Bond|Partners Expenses Bonds Add Partners Expenses Bond', ['only' => ['resourceData']]);
        $this->middleware('permission:Partners Expenses Bonds Archive Partners Expenses Bond', ['only' => ['delete']]);
        $this->middleware('permission:Partners Expenses Bonds View Archived Partners Expenses Bonds', ['only' => ['trashedReceiptBonds']]);
        $this->middleware('permission:Partners Expenses Bonds Restore Partners Expenses Bond', ['only' => ['restore']]);
        $this->middleware('permission:Partners Expenses Bonds Delete Partners Expenses Bond', ['only' => ['forceDelete']]);
    }

    /**
     * استرجاع قائمة سندات  مسحوبات الشركاء بناءً على البيانات المقدمة للبحث.
     *
     * @param  \Illuminate\Http\Request  $request الطلب الوارد.
     * @return \Illuminate\Http\JsonResponse الاستجابة بقائمة سند  مسحوبات الشركاء المطابقة.
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        $query = PartnersExpensesBond::with([
            'box',
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'partner' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        if ($searchCode || $searchDate || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty ($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty ($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty ($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }
        $partnersExpensesBonds = $query->paginate(50);

        return $this->apiResponse($partnersExpensesBonds, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * استرجاع بيانات  
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $partners = Partner::with(['currency'])->get();
        foreach ($partners as $partner) {
            // إعداد طلب HTTP للحصول على رصيد الزبون
            $request = new Request;
            $request['report_currency_id'] = $partner->currency_id;
            $request['category_id'] = $partner->category_id;
            $request['price_type_id'] = 3; // متوسط سعر الشراء(من أجل بضاعة آخر مدة)

            // استدعاء تقرير الأرباح و الخسائر
            $profitAndLossReportController = new ProfitAndLossReportController();
            $ans = $profitAndLossReportController->ProfitAndLossReport($request);
            $originalData = $ans->getOriginalContent();
            $profitAndLoss = $originalData['data'];

            $partnerShare = $profitAndLoss['total'] * ($partner->percent_discount / 100);

            $partnerBonds = PartnersExpensesBond::where('partner_id', $partner->id)->get();

            $partnerBondsAmounts = 0;
            foreach ($partnerBonds as $bond) {
                $partnerBondsAmounts += $this->convertBondCurrency($bond, 'PartnersExpensesBond', $partner->currency_id);
            }
            $partner->available_expenses_amount = $partnerShare - $partnerBondsAmounts;
        }

        $categories = Category::where('category_id', null)->get();
        $currencies = Currency::get();
        // $boxes = $this->getBoxesWithBalances();
        $branchId = $request->query('branch_id');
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
            'currencies' => $currencies,
            'categories' => $categories,
            'boxes' => $boxes,
            'partners' => $partners,
            'exchanges' => $exchanges,
        ]; // تجميع البيانات في مصفوفة

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200); // إرجاع البيانات بنجاح
    }

    /**
     * يقوم بتخزين السند الجديدة لعملية  مسحوبات الشركاء.
     *
     * @param  \Illuminate\Http\Request  $request البيانات المرسلة في الطلب.
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
            'box_id' => 'required|exists:boxes,id',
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
        DB::beginTransaction();
        try {
            
            $request['created_by'] = auth()->user()->id;
            $partnersExpensesBond = PartnersExpensesBond::create($request->all());
            
            // معالجة أسعار الصرف
            $this->handleExchanges($request, $partnersExpensesBond->id, 'PartnersExpensesBond');
            
            $this->handlePartnerExpensesNotifications($request->input('partner_id'));

            // إرسال الإشعارات و تخزينها
            $this->handlePartnersExpensesBondNotifications($partnersExpensesBond, 'store');

            $this->partnersExpensesBondPDF($partnersExpensesBond->id, 'store');

            DB::commit();
        return $this->apiResponse($partnersExpensesBond, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم بعرض تفاصيل سند  مسحوبات الشركاء المحدد.
     *
     * @param  int  $id معرف السند.
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $partnersExpensesBond = PartnersExpensesBond::with([
            'box',
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'partner' => function ($query) {
                $query->select('id', 'code', 'name','currency_id')->with(['currency']);
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ])->find($id);

        if (!$partnersExpensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $partner = Partner::find($partnersExpensesBond->partner_id);
        // إعداد طلب HTTP للحصول على رصيد الزبون
        $request = new Request;
        $request['report_currency_id'] = $partner->currency_id;
        $request['category_id'] = $partner->category_id;
        $request['price_type_id'] = 8; // متوسط سعر الشراء(من أجل بضاعة آخر مدة)

        // استدعاء تقرير الأرباح و الخسائر
        $profitAndLossReportController = new ProfitAndLossReportController();
        $ans = $profitAndLossReportController->ProfitAndLossReport($request); 
        $originalData = $ans->getOriginalContent();
        $profitAndLoss = $originalData['data'];

        $partnerShare = $profitAndLoss['total'] * ($partner->percent_discount / 100);

        $partnerBonds = PartnersExpensesBond::where('partner_id', $partner->id)->get();

        $partnerBondsAmounts = 0;
        foreach ($partnerBonds as $bond) {
            $partnerBondsAmounts += $this->convertBondCurrency($bond, 'PartnersExpensesBond', $partner->currency_id);
        }
        $partnersExpensesBond->partner->available_expenses_amount = $partnerShare - $partnerBondsAmounts;

        $exchanges = $partnersExpensesBond->exchanges;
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
        $request['box_id'] = $partnersExpensesBond->box->id;

        // حساب الرصيد للصندوق الحالي
        $boxController = $boxController->total($request);

        // جلب البيانات الأصلية لنتيجة حساب الرصيد
        $boxControllerData = $boxController->getOriginalContent();

        // تعيين الرصيد للصندوق الحالي
        $partnersExpensesBond->box['balance'] = $boxControllerData['data']['balance'];

        return $this->apiResponse($partnersExpensesBond, MessageConstants::SHOW_SUCCESS, 200);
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
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
            'box_id' => 'required|exists:boxes,id',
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
        $partnersExpensesBond = partnersExpensesBond::find($id);
        if (!$partnersExpensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        DB::beginTransaction();

        try {
        // تحديث سجل التحديثات للسند
        $updateHistory = $partnersExpensesBond->update_history ?? [];
        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];
        $partnersExpensesBond->update_history = $updateHistory;
        // تحديث بيانات السند
        $partnersExpensesBond->update($request->all());

        // معالجة أسعار الصرف
        $this->handleExchanges($request, $partnersExpensesBond->id, 'PartnersExpensesBond');

        $this->handlePartnerExpensesNotifications($request->input('partner_id'));

        // إرسال الإشعارات و تخزينها
        $this->handlePartnersExpensesBondNotifications($partnersExpensesBond, 'update');
        
        $this->partnersExpensesBondPDF($partnersExpensesBond->id, 'update');

        DB::commit();
        return $this->apiResponse($partnersExpensesBond, MessageConstants::UPDATE_SUCCESS, 200);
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
        $partnersExpensesBond = PartnersExpensesBond::find($id);

        if (!$partnersExpensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $partnersExpensesBond->delete(); // حذف الطلب

        // إرسال الإشعارات و تخزينها
        $this->handlePartnersExpensesBondNotifications($partnersExpensesBond, 'archive');

        if ($partnersExpensesBond) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب بنجاح
        }
    }

    /**
     * عرض الطلبات المحذوفة
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedpartnersExpensesBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        $query = PartnersExpensesBond::with([
            'box',
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'partner' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        if ($searchCode || $searchDate || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty ($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty ($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty ($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }
        $partnersExpensesBonds = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($partnersExpensesBonds, MessageConstants::INDEX_SUCCESS, 200); // إرجاع استجابة نجاح بعد عرض الطلبات المحذوفة
    }

    /**
     * استعادة الطلب المحذوف
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $partnersExpensesBond = PartnersExpensesBond::onlyTrashed()->find($id);

        if (!$partnersExpensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $partnersExpensesBond->restore(); // استعادة الطلب المحذوف

        // إرسال الإشعارات و تخزينها
        $this->handlePartnersExpensesBondNotifications($partnersExpensesBond, 'restore');

        return $this->apiResponse($partnersExpensesBond, MessageConstants::RESTORE_SUCCESS, 200); // إرجاع استجابة نجاح بعد استعادة الطلب بنجاح
    }

    /**
     * حذف الطلب نهائيًا
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $partnersExpensesBond = PartnersExpensesBond::withTrashed()->find($id);

        if (!$partnersExpensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $partnersExpensesBond->exchanges()->delete();

        $this->partnersExpensesBondPDF($partnersExpensesBond->id, 'forceDelete');


        $partnersExpensesBond->forceDelete(); // حذف الطلب نهائيًا

        // إرسال الإشعارات و تخزينها
        $this->handlePartnersExpensesBondNotifications($partnersExpensesBond, 'delete');

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب نهائيًا
    }
    

}
