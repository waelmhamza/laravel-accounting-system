<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Partner;
use App\Rules\UniqueName;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class PartnersController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
                
        $this->middleware('permission:Partners View Partners', ['only' => ['index']]);
        $this->middleware('permission:Partners View Partner By ID', ['only' => ['show']]);
        $this->middleware('permission:Partners Add Partner', ['only' => ['store']]);
        $this->middleware('permission:Partners Edit Partner', ['only' => ['update']]);
        $this->middleware('permission:Partners Edit Partner|Partners Add Partner', ['only' => ['resourceData']]);
        $this->middleware('permission:Partners Archive Partner', ['only' => ['delete']]);
        $this->middleware('permission:Partners View Archived Partners', ['only' => ['trashedPartners']]);
        $this->middleware('permission:Partners Restore Partner', ['only' => ['restore']]);
        $this->middleware('permission:Partners Delete Partner', ['only' => ['forceDelete']]);
    }
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $searchName = $request->input('name');
        $searchCode = $request->input('code');
        $searchCategory = $request->input('category');
        $searchCurrency = $request->input('currency');

        $query = Partner::with([
            'category' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',

            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        $query->where(function ($q) use ($searchName, $searchCode, $searchCategory, $searchCurrency,) {

            if (!empty($searchName)) {
                $q->where('name', 'like', '%' . $searchName . '%');
            }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }

            if (!empty($searchCategory)) {
                $categories = Category::where('name', 'like', '%' . $searchCategory . '%')->get();
                foreach ($categories as $category) {
                    $childCategories = $category->allChildren()->pluck('name')->toArray();
                    $childCategories[] = $searchCategory;
                    $q->whereHas('category', function ($query) use ($childCategories) {
                        $query->whereIn('name', $childCategories);
                    });
                }
            }
            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%');
                });
            }
        });

        $partners = $query->paginate(50);

        return $this->apiResponse($partners, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * يقوم هذا الدالة بإرجاع بيانات ثابتة لاستخدامها في صفحة الإضافة أو التعديل.
     * تتضمن البيانات كل من الفئات، العملات، والوحدات.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $categories = Category::with([
            'currency' => function ($query) {
                $query->select('id', 'name');
            }
        ])->get();
        $currencies = Currency::get();

        $data = [
            'categories' => $categories,
            'currencies' => $currencies,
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
            'name' => [
                'required',
                'max:255',
                new UniqueName
            ],
            'percent_discount' => 'required|numeric',
            'category_id' => 'required|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        DB::beginTransaction();
        try {
            $request['created_by'] = auth()->user()->id;
            $partner = Partner::create($request->all());
            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات الفاتورة الجديدة
            return $this->apiResponse($partner, MessageConstants::STORE_SUCCESS, 201);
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
        $partner = Partner::with([
            'category' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ])->find($id);
        if ($partner) {
            return $this->apiResponse($partner, MessageConstants::SHOW_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request,  $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'max:255',
                new UniqueName(null, null, $id)
            ],
            'date' => 'required|date',
            'percent_discount' => 'required|numeric',
            'category_id' => 'required|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $partner = Partner::find($id);

        if (!$partner) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();
        try {
            $updateHistory = $partner->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $partner->update_history = $updateHistory;

            $partner->update($request->all());

            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات الفاتورة الجديدة
            return $this->apiResponse($partner, MessageConstants::UPDATE_SUCCESS, 201);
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
        $partner = Partner::find($id);

        if (!$partner) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $partner->delete();

        if ($partner) {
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
    public function trashedPartners(Request $request)
    {
        $searchName = $request->input('name');
        $searchCode = $request->input('code');
        $searchCategory = $request->input('category');
        $searchCurrency = $request->input('currency');

        $query = Partner::with([
            'category' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',

            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        $query->where(function ($q) use ($searchName, $searchCode, $searchCategory, $searchCurrency,) {

            if (!empty($searchName)) {
                $q->where('name', 'like', '%' . $searchName . '%');
            }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }

            if (!empty($searchCategory)) {
                $categories = Category::where('name', 'like', '%' . $searchCategory . '%')->get();
                foreach ($categories as $category) {
                    $childCategories = $category->allChildren()->pluck('name')->toArray();
                    $childCategories[] = $searchCategory;
                    $q->whereHas('category', function ($query) use ($childCategories) {
                        $query->whereIn('name', $childCategories);
                    });
                }
            }
            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%');
                });
            }
        });

        $partners = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($partners, MessageConstants::INDEX_SUCCESS, 200);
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
        $partner = Partner::withTrashed()->find($id);

        if (!$partner) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $partner->restore();

        return $this->apiResponse($partner, MessageConstants::RESTORE_SUCCESS, 200);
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
        $partner = Partner::withTrashed()->find($id);

        if (!$partner) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $partner->forceDelete();

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }
}
