<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\DifferenceBond;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;


class DifferenceBondController extends Controller
{
    use ApiResponseTrait, InvoicesTrait, ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Difference Bonds View Difference Bonds', ['only' => ['index']]);
        $this->middleware('permission:Difference Bonds View Difference Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:Difference Bonds Add Difference Bond', ['only' => ['store']]);
        $this->middleware('permission:Difference Bonds Edit Difference Bond', ['only' => ['update']]);
        $this->middleware('permission:Difference Bonds Archive Difference Bond', ['only' => ['delete']]);
        $this->middleware('permission:Difference Bonds View Archived Difference Bonds', ['only' => ['trashedDifferenceBonds']]);
        $this->middleware('permission:Difference Bonds Restore Difference Bond', ['only' => ['restore']]);
        $this->middleware('permission:Difference Bonds Delete Difference Bond', ['only' => ['forceDelete']]);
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
        $searchDate = $request->input('date');
        $branchId = $request->input('branch_id');

        $query = DifferenceBond::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        $query->where(function ($q) use ($searchCode, $searchDate, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->orWhere('code', 'like', '%' . $searchCode . '%'); // البحث برمز الفاتورة
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الفاتورة
            }
        });

        // جلب الفواتير الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $differenceBonds = $query->paginate(50);
        return $this->apiResponse($differenceBonds, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'bonds' => 'required|array',
            'bonds.*.date' => 'required|date',
            'bonds.*.old_price' => 'required||numeric|between:-999999999.999,999999999.999',
            'bonds.*.current_price' => 'required||numeric|between:-999999999.999,999999999.999',
            'bonds.*.percentage' => 'required|numeric|between:-999999999.999,999999999.999',
            'bonds.*.current_customer_balance' => 'required|numeric|between:-999999999.999,999999999.999',
            'bonds.*.new_customer_balance' => 'required|numeric|between:-999999999.999,999999999.999',
            'bonds.*.balance_difference' => 'required|numeric|between:-999999999.999,999999999.999',

            'bonds.*.currency_id' => 'required|exists:currencies,id',
            'bonds.*.customer_id' => 'required|exists:customers,id',
            'bonds.*.branch_id' => 'required|exists:branches,id',

            'bonds.*.exchanges' => 'required|array',
            'bonds.*.exchanges.*.currency_id' => [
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
            'bonds.*.exchanges.*.exchange' => 'required|numeric',
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();
        try {

            $differenceBonds = $request->input('bonds');
            // return $differenceBonds;
            foreach ($differenceBonds as $differenceBond) {
                $request['exchanges'] = $differenceBond['exchanges'];
                // إضافة معرف المستخدم الذي أنشأ السند إلى الطلب
                $differenceBond['created_by'] = auth()->user()->id;
                // إنشاء سند رصيد الصندوق باستخدام البيانات المرسلة
                $differenceBond = DifferenceBond::create($differenceBond);
                
                $this->handleExchanges($request, $differenceBond->id, 'DifferenceBond');
                $this->differenceBondPDF($differenceBond->id, 'store');
                if($differenceBond->balance_difference > 0){
                $this->handleCustomerMaxBalanceNotifications($differenceBond->customer_id);
                }
            }
            DB::commit();
            return $this->apiResponse($differenceBond, MessageConstants::STORE_SUCCESS, 201);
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
        // جلب بيانات السند مع الصندوق والعملة والمستخدم الذي أنشأ السند
        $differenceBond = DifferenceBond::with([
            'customer' => function ($query) {
                $query->with('branch:id,name')->select('id', 'name', 'branch_id');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'currency' => function ($query) {
                $query->select('currencies.id','currencies.name', 'currencies.type');
            },
            'createdBy' => function ($query) {
                $query->select('users.id', 'users.first_name', 'users.last_name');
            }
        ])->find($id);
        // إذا تم العثور على السند، قم بتحديث بيانات أسعار الصرف
        if ($differenceBond) {
            $exchanges = $differenceBond->exchanges;
            foreach ($exchanges as $exchange) {
                $currency = Currency::select('name')->find($exchange->currency_id);
                $exchange['currency_name'] = $currency->name;
                // إزالة الحقول الغير مطلوبة من البيانات المسترجعة
                unset($exchange['id']);
                unset($exchange['bondsable_type']);
                unset($exchange['bondsable_id']);
                unset($exchange['currency_id']);
                unset($exchange['created_at']);
                unset($exchange['updated_at']);
            }

            // إرجاع بيانات السند مع رسالة النجاح
            return $this->apiResponse($differenceBond, MessageConstants::SHOW_SUCCESS, 200);
        }

        // إذا لم يتم العثور على السند، قم بإرجاع رسالة الخطأ
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function delete($id)
    {
        // البحث عن السند بمروره عبر مرحلة الحذف الناعم بناءً على المعرف المحدد
        $differenceBond = DifferenceBond::find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رسالة الخطأ
        if (!$differenceBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف جميع سجلات أسعار الصرف المرتبطة بالسند
        // $differenceBond->exchanges()->delete();

        // حذف السند نهائيًا
        $differenceBond->delete();

        // إرجاع رسالة النجاح بعد حذف السند نهائيًا
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }



    /**
     * جلب سندات رصيد الصندوق المحذوفة مع إمكانية البحث.
     * 
     * @param Request $request الطلب الوارد.
     * @return mixed استجابة API تحتوي على قائمة سندات رصيد الصندوق المحذوفة المطابقة لمعايير البحث.
     */
    public function trashedDifferenceBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $branchId = $request->input('branch_id');

        $query = DifferenceBond::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        $query->where(function ($q) use ($searchCode, $searchDate, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
                if (!empty($searchCode)) {
                $q->orWhere('code', 'like', '%' . $searchCode . '%'); // البحث برمز الفاتورة
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الفاتورة
            }
        });

        // جلب الفواتير الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $DifferenceBonds = $query->onlyTrashed()->paginate(50);

        // إرجاع الاستجابة بالنتائج ورسالة النجاح
        return $this->apiResponse($DifferenceBonds, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * استعادة سند فرق حساب المحذوف.
     * 
     * @param int $id معرف السند المحذوف.
     * @return mixed استجابة API تحتوي على السند المستعاد أو رسالة الخطأ.
     */
    public function restore($id)
    {
        // البحث عن السند المحذوف بناءً على المعرف المحدد
        $DifferenceBond = DifferenceBond::withTrashed()->find($id);

        // إذا لم يتم العثور على السند المحذوف، قم بإرجاع رسالة الخطأ
        if (!$DifferenceBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // استعادة السند المحذوف
        $DifferenceBond->restore();

        if ($DifferenceBond->balance_difference > 0) {
            $this->handleCustomerMaxBalanceNotifications($DifferenceBond->customer_id);
        }

        // إرجاع الاستجابة بالسند المستعاد ورسالة النجاح
        return $this->apiResponse($DifferenceBond, MessageConstants::RESTORE_SUCCESS, 200);
    }


    /**
     * حذف سند فرق حساب نهائيًا.
     * 
     * @param int $id معرف السند.
     * @return mixed استجابة API تحتوي على رسالة النجاح أو رسالة الخطأ.
     */
    public function forceDelete($id)
    {
        // البحث عن السند بمروره عبر مرحلة الحذف الناعم بناءً على المعرف المحدد
        $DifferenceBond = DifferenceBond::withTrashed()->find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رسالة الخطأ
        if (!$DifferenceBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف جميع سجلات أسعار الصرف المرتبطة بالسند
        $DifferenceBond->exchanges()->delete();

        // حذف السند نهائيًا
        $DifferenceBond->forceDelete();

        // إرجاع رسالة النجاح بعد حذف السند نهائيًا
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }
}
