<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\GainDiscountBond;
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


class GainDiscountBondController extends Controller
{
    use ApiResponseTrait,ServicesTrait,
    InvoicesTrait,
        resourceDataTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Gain Discount Bonds View Gain Discount Bonds', ['only' => ['index']]);
        $this->middleware('permission:Gain Discount Bonds View Gain Discount Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:Gain Discount Bonds Add Gain Discount Bond', ['only' => ['store']]);
        $this->middleware('permission:Gain Discount Bonds Edit Gain Discount Bond', ['only' => ['update']]);
        $this->middleware('permission:Gain Discount Bonds Add Gain Discount Bond|Gain Discount Bonds Edit Gain Discount Bond', ['only' => ['resourceData', 'viewSuppliers']]);
        $this->middleware('permission:Gain Discount Bonds Archive Gain Discount Bond', ['only' => ['delete']]);
        $this->middleware('permission:Gain Discount Bonds View Archived Gain Discount Bonds', ['only' => ['trashedReceiptBonds']]);
        $this->middleware('permission:Gain Discount Bonds Restore Gain Discount Bond', ['only' => ['restore']]);
        $this->middleware('permission:Gain Discount Bonds Delete Gain Discount Bond', ['only' => ['forceDelete']]);
        $this->middleware('permission:Gain Discount Bonds PDF Gain Discount Bond', ['only' => ['downloadPdf']]);
    }

    /**
     * استرجاع قائمة سندات حسم مكتسب بناءً على البيانات المقدمة للبحث.
     *
     * @param  \Illuminate\Http\Request  $request الطلب الوارد.
     * @return \Illuminate\Http\JsonResponse الاستجابة بقائمة سندات حسم مكتسب المطابقة.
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
        $searchSupplier = $request->input('supplier');
        $branchId = $request->input('branch_id');


        $query = GainDiscountBond::with([
            'currency',
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);
        if ($searchCode || $searchDate || $searchCurrency || $searchSupplier || $branchId) {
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
                if (!empty ($searchSupplier)) {
                    $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }
            });
        }

        $gainDiscountBonds = $query->paginate(50);

        return $this->apiresponse($gainDiscountBonds, MessageConstants::INDEX_SUCCESS, 200);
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
     * يقوم بتخزين السند الجديدة لعملية حسم مكتسب.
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
            'supplier_id' => 'required|exists:suppliers,id',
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
        $gainDiscountBond = GainDiscountBond::create($request->all());

        // معالجة أسعار الصرف
        $this->handleExchanges($request, $gainDiscountBond->id, 'GainDiscountBond');
            DB::commit();
        return $this->apiResponse($gainDiscountBond, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم بعرض تفاصيل سند حسم مكتسب المحدد.
     *
     * @param  int  $id معرف السند.
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $gainDiscountBond = GainDiscountBond::with([
            'currency',
            'supplier' => function ($query) {
                $query->with('branch:id,name')->select('id', 'name', 'branch_id');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'exchanges'
        ])->find($id);

        if (!$gainDiscountBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchanges = $gainDiscountBond->exchanges;
        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['bondsable_type']);
            unset($exchange['bondsable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        return $this->apiResponse($gainDiscountBond, MessageConstants::SHOW_SUCCESS, 200);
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
            'supplier_id' => 'required|exists:suppliers,id',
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
        $gainDiscountBond = GainDiscountBond::find($id);
        if (!$gainDiscountBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();
        try {
        // تحديث سجل التحديثات للسند
        $updateHistory = $gainDiscountBond->update_history ?? [];
        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];
        $gainDiscountBond->update_history = $updateHistory;
        // تحديث بيانات السند
        $gainDiscountBond->update($request->all());

        // معالجة أسعار الصرف
        $this->handleExchanges($request, $gainDiscountBond->id, 'GainDiscountBond');
            DB::commit();
        return $this->apiResponse($gainDiscountBond, MessageConstants::UPDATE_SUCCESS, 200);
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
        $gainDiscountBond = GainDiscountBond::find($id);

        if (!$gainDiscountBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $gainDiscountBond->delete(); // حذف الطلب

        if ($gainDiscountBond) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب بنجاح
        }
    }

    /**
     * عرض الطلبات المحذوفة
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedgainDiscountBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }


        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCurrency = $request->input('currency');
        $searchSupplier = $request->input('supplier');
        $branchId = $request->input('branch_id');


        $query = GainDiscountBond::with([

            'currency',
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);
        if ($searchCode || $searchDate || $searchCurrency || $searchSupplier || $branchId) {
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
                if (!empty ($searchSupplier)) {
                    $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }
            });
        }
        $gainDiscountBonds = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($gainDiscountBonds, MessageConstants::INDEX_SUCCESS, 200); // إرجاع استجابة نجاح بعد عرض الطلبات المحذوفة
    }

    /**
     * استعادة الطلب المحذوف
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $gainDiscountBond = GainDiscountBond::onlyTrashed()->find($id);

        if (!$gainDiscountBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $gainDiscountBond->restore(); // استعادة الطلب المحذوف

        return $this->apiResponse($gainDiscountBond, MessageConstants::RESTORE_SUCCESS, 200); // إرجاع استجابة نجاح بعد استعادة الطلب بنجاح
    }

    /**
     * حذف الطلب نهائيًا
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $gainDiscountBond = GainDiscountBond::withTrashed()->find($id);

        if (!$gainDiscountBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $gainDiscountBond->exchanges()->delete();


        $gainDiscountBond->forceDelete(); // حذف الطلب نهائيًا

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
        $gainDiscountBond = GainDiscountBond::with([
            'currency',
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
        ])->find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$gainDiscountBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/gain-discounts/details/' . $gainDiscountBond->id);

        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);


        $data = [
            'gainDiscountBond' => $gainDiscountBond,
            'qrCode' => $qrCode,

        ];

        $html = view('pdf.gainDiscountBond', $data)->render();
        $pdf = $this->pdf($html, 'gain_Discount_Bond');
        return $pdf;
    }

    public function viewSuppliers(Request $request)
    {
        $suppliers = $this->getSuppliers($request);
        return $this->apiResponse($suppliers, MessageConstants::INDEX_SUCCESS, 200);
    }
}
