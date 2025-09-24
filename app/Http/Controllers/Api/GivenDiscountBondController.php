<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\GivenDiscountBond;
use App\Models\Supplier;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use PDF;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;


class GivenDiscountBondController extends Controller
{
    use ApiResponseTrait,
        InvoicesTrait,
        resourceDataTrait,
        ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Given Discount Bonds View Given Discount Bonds', ['only' => ['index']]);
        $this->middleware('permission:Given Discount Bonds View Given Discount Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:Given Discount Bonds Add Given Discount Bond', ['only' => ['store']]);
        $this->middleware('permission:Given Discount Bonds Edit Given Discount Bond', ['only' => ['update']]);
        $this->middleware('permission:Given Discount Bonds Add Given Discount Bond|Given Discount Bonds Edit Given Discount Bond', ['only' => ['resourceData', 'viewCustomers']]);
        $this->middleware('permission:Given Discount Bonds Archive Given Discount Bond', ['only' => ['delete']]);
        $this->middleware('permission:Given Discount Bonds View Archived Given Discount Bonds', ['only' => ['trashedReceiptBonds']]);
        $this->middleware('permission:Given Discount Bonds Restore Given Discount Bond', ['only' => ['restore']]);
        $this->middleware('permission:Given Discount Bonds Delete Given Discount Bond', ['only' => ['forceDelete']]);
        $this->middleware('permission:Given Discount Bonds PDF Given Discount Bond', ['only' => ['downloadPdf']]);
    }

    /**
     * استرجاع قائمة سندات حسم ممنوح بناءً على البيانات المقدمة للبحث.
     *
     * @param  \Illuminate\Http\Request  $request الطلب الوارد.
     * @return \Illuminate\Http\JsonResponse الاستجابة بقائمة سندات حسم ممنوح المطابقة.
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
        $searchCustomer = $request->input('customer');
        $branchId = $request->input('branch_id');

        $query = GivenDiscountBond::with([
            'currency',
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
        if ($searchCode || $searchDate || $searchCurrency || $searchCustomer || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
                if (!empty($searchCustomer)) {
                    $q->whereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%');
                    });
                }
            });
        }

        $givenDiscountBonds = $query->paginate(50);

        return $this->apiresponse($givenDiscountBonds, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * استرجاع بيانات  
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $currencies = Currency::get();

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
            'exchanges' => $exchanges,
        ]; // تجميع البيانات في مصفوفة

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200); // إرجاع البيانات بنجاح
    }

    /**
     * يقوم بتخزين السند الجديدة لعملية حسم ممنوح.
     *
     * @param  \Illuminate\Http\Request  $request البيانات المرسلة في الطلب.
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'date|required',
            'note' => 'nullable|string|max:4096',
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'required|string|max:255',
            'currency_id' => 'required|exists:currencies,id',
            'customer_id' => 'required|exists:customers,id',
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
            $givenDiscountBond = GivenDiscountBond::create($request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $givenDiscountBond->id, 'GivenDiscountBond');
            
            // إرسال الإشعارات و تخزينها
            $this->handleGivenDiscountNotifications($givenDiscountBond, 'store');
            DB::commit();
            return $this->apiResponse($givenDiscountBond, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم بعرض تفاصيل سند حسم ممنوح المحدد.
     *
     * @param  int  $id معرف السند.
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $givenDiscountBond = GivenDiscountBond::with([
            'currency',
            'customer' => function ($query) {
                $query->with('branch:id,name')->select('id', 'name','branch_id');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'exchanges'
        ])->find($id);

        if (!$givenDiscountBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchanges = $givenDiscountBond->exchanges;
        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['bondsable_type']);
            unset($exchange['bondsable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        return $this->apiResponse($givenDiscountBond, MessageConstants::SHOW_SUCCESS, 200);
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
            'date' => 'date|required',
            'note' => 'nullable|string|max:4096',
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'required|string|max:255',
            'currency_id' => 'required|exists:currencies,id',
            'customer_id' => 'required|exists:customers,id',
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
        $givenDiscountBond = GivenDiscountBond::find($id);
        if (!$givenDiscountBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();
        try {
            // تحديث سجل التحديثات للسند
            $updateHistory = $givenDiscountBond->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];
            $givenDiscountBond->update_history = $updateHistory;
            // تحديث بيانات السند
            $givenDiscountBond->update($request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $givenDiscountBond->id, 'GivenDiscountBond');

            // إرسال الإشعارات و تخزينها
            $this->handleGivenDiscountNotifications($givenDiscountBond, 'update');

            DB::commit();
            return $this->apiResponse($givenDiscountBond, MessageConstants::UPDATE_SUCCESS, 200);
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
        $givenDiscountBond = GivenDiscountBond::find($id);

        if (!$givenDiscountBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $givenDiscountBond->delete(); // حذف الطلب

        // إرسال الإشعارات و تخزينها
        $this->handleGivenDiscountNotifications($givenDiscountBond, 'archive');

        if ($givenDiscountBond) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب بنجاح
        }
    }

    /**
     * عرض الطلبات المحذوفة
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedGivenDiscountBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCurrency = $request->input('currency');
        $searchCustomer = $request->input('customer');
        $branchId = $request->input('branch_id');

        $query = GivenDiscountBond::with([

            'currency',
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
        if ($searchCode || $searchDate || $searchCurrency || $searchCustomer || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
                if (!empty($searchCustomer)) {
                    $q->whereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%');
                    });
                }
            });
        }
        $givenDiscountBonds = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($givenDiscountBonds, MessageConstants::INDEX_SUCCESS, 200); // إرجاع استجابة نجاح بعد عرض الطلبات المحذوفة
    }

    /**
     * استعادة الطلب المحذوف
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $givenDiscountBond = GivenDiscountBond::onlyTrashed()->find($id);

        if (!$givenDiscountBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $givenDiscountBond->restore(); // استعادة الطلب المحذوف

        // إرسال الإشعارات و تخزينها
        $this->handleGivenDiscountNotifications($givenDiscountBond, 'restore');

        return $this->apiResponse($givenDiscountBond, MessageConstants::RESTORE_SUCCESS, 200); // إرجاع استجابة نجاح بعد استعادة الطلب بنجاح
    }

    /**
     * حذف الطلب نهائيًا
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $givenDiscountBond = GivenDiscountBond::withTrashed()->find($id);

        if (!$givenDiscountBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $givenDiscountBond->exchanges()->delete();


        $givenDiscountBond->forceDelete(); // حذف الطلب نهائيًا

        // إرسال الإشعارات و تخزينها
        $this->handleGivenDiscountNotifications($givenDiscountBond, 'delete');

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب نهائيًا
    }

    /**
     * يقوم هذا الدالة بتوليد وتنزيل ملف PDF لتفاصيل الطلب.
     * 
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function downloadPdf($id)
    {
        // استرجاع الطلب 
        $givenDiscountBond = GivenDiscountBond::with([
            'currency',
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
        ])->find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$givenDiscountBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/given-discounts/details/' . $givenDiscountBond->id);

        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);
        $data = [
            'givenDiscountBond' => $givenDiscountBond,
            'qrCode' => $qrCode,

        ];


        $html = view('pdf.givenDiscountBond', $data)->render();
        $pdf = $this->pdf($html, 'given_Discount_Bond');
        return $pdf;
    }
    public function viewCustomers(Request $request)
    {
        $customers = $this->getCustomers($request);
        return $this->apiResponse($customers, MessageConstants::INDEX_SUCCESS, 200);
    }
}
