<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Box;
use App\Models\BoxBalanceBond;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\Guide;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;


class BoxBalanceBondController extends Controller
{
    use ApiResponseTrait , InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Box Balance Bonds View Box Balance Bonds', ['only' => ['index']]);
        $this->middleware('permission:Box Balance Bonds View Box Balance Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:Box Balance Bonds Add Box Balance Bond', ['only' => ['store']]);
        $this->middleware('permission:Box Balance Bonds Edit Box Balance Bond', ['only' => ['update']]);
        $this->middleware('permission:Box Balance Bonds Add Box Balance Bond|Box Balance Bonds Edit Box Balance Bond', ['only' => ['resourceData']]);
        $this->middleware('permission:Box Balance Bonds Archive Box Balance Bond', ['only' => ['delete']]);
        $this->middleware('permission:Box Balance Bonds View Archived Box Balance Bonds', ['only' => ['trashedBoxBalanceBonds']]);
        $this->middleware('permission:Box Balance Bonds Restore Box Balance Bond', ['only' => ['restore']]);
        $this->middleware('permission:Box Balance Bonds Delete Box Balance Bond', ['only' => ['forceDelete']]);
    }

    /**
     * استعراض قائمة سندات رصيد الصندوق مع إمكانية البحث.
     * 
     * @param Request $request الطلب الوارد.
     * @return mixed استجابة API تحتوي على قائمة سندات رصيد الصندوق المطابقة لمعايير البحث.
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استقبال المعايير البحثية من الطلب
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchBox = $request->input('box');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // إعداد الاستعلام لاسترجاع سندات رصيد الصندوق مع البيانات ذات الصلة
        $query = BoxBalanceBond::with([
            'box' => function ($query) {
                $query->select('boxes.id', 'boxes.name');
            },
            'currency' => function ($query) {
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
        if ($searchCode || $searchDate || $searchBox || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchBox, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty ($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty ($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty ($searchBox)) {
                    $q->whereHas('box', function ($query) use ($searchBox) {
                        $query->where('name', 'like', '%' . $searchBox . '%');
                    });
                }
                if (!empty ($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        // استرجاع سندات رصيد الصندوق مع تقسيم النتائج إلى صفحات
        $boxBalanceBonds = $query->paginate(50);

        // إرجاع الاستجابة بالنتائج ورسالة النجاح
        return $this->apiResponse($boxBalanceBonds, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * جلب بيانات الموارد مثل الصناديق والعملات والدلائل وأحدث أسعار الصرف.
     * 
     * @return mixed استجابة API تحتوي على بيانات الموارد.
     */
    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $branchId = $request->query('branch_id');

        $boxes = Box::with(['currency:id,name,is_default,type', 'branch:id,name'])
        ->when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get();

        $currencies = Currency::get();

        $guides = Guide::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
        ])->get();

        // تهيئة مصفوفة لتخزين بيانات آخر أسعار الصرف لكل عملة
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

        // تجميع جميع البيانات في مصفوفة واحدة
        $data = [
            'boxes' => $boxes,
            'currencies' => $currencies,
            'exchanges' => $exchanges,
            'guides' => $guides,
        ];

        // إرجاع الاستجابة بالبيانات ورسالة النجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }


    /**
     * حفظ بيانات سند رصيد الصندوق.
     * 
     * @param Request $request الطلب الوارد.
     * @return mixed استجابة API تحتوي على البيانات المحفوظة أو رسالة الخطأ.
     */
    public function store(Request $request)
    {
        // التحقق من صحة البيانات المرسلة بواسطة المستخدم
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'box_id' => 'required|exists:boxes,id',
            'currency_id' => 'required|exists:currencies,id',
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

        // إذا كان هناك أخطاء في البيانات، فإرجاع استجابة بالأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();

        try {
        // إضافة معرف المستخدم الذي أنشأ السند إلى الطلب
        $request['created_by'] = auth()->user()->id;

        // إنشاء سند رصيد الصندوق باستخدام البيانات المرسلة
        $boxBalanceBond = BoxBalanceBond::create($request->all());
            DB::commit();
        // إذا تم إنشاء السند بنجاح
        if ($boxBalanceBond) {

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $boxBalanceBond->id, 'BoxBalanceBond');
            // إرجاع استجابة بالبيانات المحفوظة ورسالة النجاح
            return $this->apiResponse($boxBalanceBond, MessageConstants::STORE_SUCCESS, 201);
        }

        // إذا فشلت عملية إنشاء السند، فإرجاع رسالة خطأ
        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * عرض بيانات سند رصيد الصندوق.
     * 
     * @param int $id معرف السند.
     * @return mixed استجابة API تحتوي على بيانات السند أو رسالة الخطأ.
     */
    public function show($id)
    {
        // جلب بيانات السند مع الصندوق والعملة والمستخدم الذي أنشأ السند
        $boxBalanceBond = BoxBalanceBond::with([
            'box' => function ($query) {
                $query->with('branch:id,name');
            },
            'currency' => function ($query) {
                $query->select('currencies.id','currencies.name', 'currencies.type');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('users.id', 'users.first_name', 'users.last_name');
            }
        ])->find($id);

        // إذا تم العثور على السند، قم بتحديث بيانات أسعار الصرف
        if ($boxBalanceBond) {
            $exchanges = $boxBalanceBond->exchanges;
            foreach ($exchanges as $exchange) {
                $currency = Currency::select('name')->find($exchange->currency_id);
                $exchange['currency_name'] = $currency->name;
                // إزالة الحقول الغير مطلوبة من البيانات المسترجعة
                unset($exchange['id']);
                unset($exchange['bondsable_type']);
                unset($exchange['bondsable_id']);
                unset($exchange['created_at']);
                unset($exchange['updated_at']);
            }

            // إرجاع بيانات السند مع رسالة النجاح
            return $this->apiResponse($boxBalanceBond, MessageConstants::SHOW_SUCCESS, 200);
        }

        // إذا لم يتم العثور على السند، قم بإرجاع رسالة الخطأ
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }


    /**
     * تحديث بيانات سند رصيد الصندوق وإضافة بيانات أسعار الصرف المرتبطة به.
     * 
     * @param Request $request الطلب الوارد.
     * @param int $id معرف السند.
     * @return mixed استجابة API تحتوي على البيانات المحدثة أو رسالة الخطأ.
     */
    public function update(Request $request, $id)
    {
        // التحقق من صحة البيانات المرسلة بواسطة المستخدم
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'box_id' => 'required|exists:boxes,id',
            'currency_id' => 'required|exists:currencies,id',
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

        // إذا كانت البيانات غير صحيحة، قم بإرجاع رسالة الخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // جلب السند الذي يتم تحديثه
        $boxBalanceBond = BoxBalanceBond::find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رسالة الخطأ
        if (!$boxBalanceBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();

        try {
            // تحديث سجل تاريخ التحديث للسند
            $updateHistory = $boxBalanceBond->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];
            $boxBalanceBond->update_history = $updateHistory;

            // تحديث بيانات السند باستخدام البيانات المرسلة
            $boxBalanceBond->update($request->all());


            // معالجة أسعار الصرف
            $this->handleExchanges($request, $boxBalanceBond->id, 'BoxBalanceBond');
            DB::commit();

            // إرجاع الاستجابة بالبيانات المحدثة ورسالة النجاح
            return $this->apiResponse($boxBalanceBond, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * حذف سند رصيد الصندوق.
     * 
     * @param int $id معرف السند.
     * @return mixed استجابة API تحتوي على رسالة النجاح أو رسالة الخطأ.
     */
    public function delete($id)
    {
        // البحث عن السند بناءً على المعرف المحدد
        $boxBalanceBond = BoxBalanceBond::find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رسالة الخطأ
        if (!$boxBalanceBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف السند
        $boxBalanceBond->delete();

        // إرجاع رسالة النجاح بعد حذف السند
        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }


    /**
     * جلب سندات رصيد الصندوق المحذوفة مع إمكانية البحث.
     * 
     * @param Request $request الطلب الوارد.
     * @return mixed استجابة API تحتوي على قائمة سندات رصيد الصندوق المحذوفة المطابقة لمعايير البحث.
     */
    public function trashedBoxBalanceBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استقبال المعايير البحثية من الطلب
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchBox = $request->input('box');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // إعداد الاستعلام لجلب سندات رصيد الصندوق المحذوفة مع البيانات ذات الصلة
        $query = BoxBalanceBond::with([
            'box' => function ($query) {
                $query->select('boxes.id', 'boxes.name');
            },
            'currency' => function ($query) {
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
        if ($searchCode || $searchDate || $searchBox || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchBox, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty ($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty ($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty ($searchBox)) {
                    $q->whereHas('box', function ($query) use ($searchBox) {
                        $query->where('name', 'like', '%' . $searchBox . '%');
                    });
                }
                if (!empty ($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        // جلب سندات رصيد الصندوق المحذوفة مع تقسيم النتائج إلى صفحات
        $boxBalanceBonds = $query->onlyTrashed()->paginate(50);

        // إرجاع الاستجابة بالنتائج ورسالة النجاح
        return $this->apiResponse($boxBalanceBonds, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * استعادة سند رصيد الصندوق المحذوف.
     * 
     * @param int $id معرف السند المحذوف.
     * @return mixed استجابة API تحتوي على السند المستعاد أو رسالة الخطأ.
     */
    public function restore($id)
    {
        // البحث عن السند المحذوف بناءً على المعرف المحدد
        $boxBalanceBond = BoxBalanceBond::withTrashed()->find($id);

        // إذا لم يتم العثور على السند المحذوف، قم بإرجاع رسالة الخطأ
        if (!$boxBalanceBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // استعادة السند المحذوف
        $boxBalanceBond->restore();

        // إرجاع الاستجابة بالسند المستعاد ورسالة النجاح
        return $this->apiResponse($boxBalanceBond, MessageConstants::RESTORE_SUCCESS, 200);
    }


    /**
     * حذف سند رصيد الصندوق نهائيًا.
     * 
     * @param int $id معرف السند.
     * @return mixed استجابة API تحتوي على رسالة النجاح أو رسالة الخطأ.
     */
    public function forceDelete($id)
    {
        // البحث عن السند بمروره عبر مرحلة الحذف الناعم بناءً على المعرف المحدد
        $boxBalanceBond = BoxBalanceBond::withTrashed()->find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رسالة الخطأ
        if (!$boxBalanceBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف جميع سجلات أسعار الصرف المرتبطة بالسند
        $boxBalanceBond->exchanges()->delete();

        // حذف السند نهائيًا
        $boxBalanceBond->forceDelete();

        // إرجاع رسالة النجاح بعد حذف السند نهائيًا
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

}
