<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Storehouse;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class StorehouseController extends Controller
{
    use ApiResponseTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Storehouses View Storehouses', ['only' => ['index']]);
        $this->middleware('permission:Storehouses View Storehouse By ID', ['only' => ['show']]);
        $this->middleware('permission:Storehouses Add Storehouse', ['only' => ['store']]);
        $this->middleware('permission:Storehouses Edit Storehouse', ['only' => ['update']]);
        $this->middleware('permission:Storehouses Archive Storehouse', ['only' => ['delete']]);
        $this->middleware('permission:Storehouses View Archived Storehouses', ['only' => ['trashedStorehouses']]);
        $this->middleware('permission:Storehouses Restore Storehouse', ['only' => ['restore']]);
        $this->middleware('permission:Storehouses Delete Storehouse', ['only' => ['forceDelete']]);
    }

    /**
     * الدالة index تقوم بجلب قائمة من المخازن من قاعدة البيانات وعرضها بشكل مجزأ.
     * تسترجع كل 10 مخازن في كل صفحة.
     * تقوم أيضًا بجلب معلومات المستخدم الذي أنشأ كل مخزن.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $storehousesQuery = Storehouse::with([
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            }
        ]);

        if ($request->query('branch_id')) {
            $storehousesQuery->where('branch_id', $request->query('branch_id'));
        }
        
        $storehouses = $storehousesQuery->paginate(50);

        return $this->apiResponse($storehouses, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * الدالة store تقوم بإنشاء مخزن جديد باستخدام البيانات المقدمة في الطلب.
     * تقوم بالتحقق من صحة البيانات المدخلة بواسطة المستخدم.
     * تقوم بإضافة معرف المستخدم الذي قام بإنشاء المخزن.
     * تقوم بإنشاء المخزن الجديد وحفظه في قاعدة البيانات.
     * في حال نجاح العملية، تعيد استجابة JSON تحتوي على المخزن المنشأ مع رمز الاستجابة 201.
     * في حال فشل العملية، تعيد استجابة JSON تحتوي على رسالة الخطأ ورمز الاستجابة 404.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:storehouses|max:255',
            'is_default' => 'boolean',
            'branch_id' => 'required|exists:branches,id',

        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $request['created_by'] = auth()->user()->id;

        if ($request->is_default) {
            Storehouse::where('is_default', true)->update(['is_default' => false]);
        }

        $storehouse = Storehouse::create($request->all());

        if ($storehouse) {
            return $this->apiResponse($storehouse, MessageConstants::STORE_SUCCESS, 201);
        }
        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 404);
    }


    /**
     * الدالة show تقوم بعرض مخزن معين باستخدام المعرف المقدم كمدخل.
     * تقوم بجلب معلومات المخزن المطلوب بالإضافة إلى معلومات المستخدم الذي قام بإنشاء المخزن.
     * في حالة وجود المخزن، تعيد استجابة JSON تحتوي على معلومات المخزن المطلوب مع رمز الاستجابة 200.
     * في حالة عدم وجود المخزن، تعيد استجابة JSON تحتوي على رسالة الخطأ ورمز الاستجابة 404.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $storehouse = Storehouse::with([
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ])->find($id);

        if ($storehouse) {
            return $this->apiResponse($storehouse, MessageConstants::SHOW_SUCCESS, 200);
        }

        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }


    /**
     * تحديث معلومات المخزن المحدد.
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'string',
                Rule::unique('storehouses')->ignore($id),
                'max:255'
            ],
            'is_default' => 'boolean',
            'branch_id' => 'required|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $storehouse = Storehouse::find($id);

        $updateHistory = $storehouse->update_history ?? [];

        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];

        $storehouse->update_history = $updateHistory;

        if ($request->is_default) {
            Storehouse::where('is_default', true)->update(['is_default' => false]);
        }

        $storehouse->update($request->all());

        if ($storehouse) {
            return $this->apiResponse($storehouse, MessageConstants::UPDATE_SUCCESS, 200);
        }

        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
    }


    /**
     * حذف المخزن المحدد.
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $storehouse = Storehouse::find($id);

        if (!$storehouse) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        try {
            $storehouse->delete();
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        } catch (\Illuminate\Database\QueryException $e) {
            // Check for integrity constraint violation (foreign key constraint)
            if ($e->getCode() == '23000') {
                return $this->apiResponse(null, 'لا يمكن حذف هذا المخزن لأنه تمت الإشارة إليه بواسطة سجلات أخرى.', 400);
            }
            // Handle other query exceptions
            return $this->apiResponse(null, 'حدث خطأ في قاعدة البيانات.', 400);
        } catch (\Exception $e) {
            // Handle general exceptions
            return $this->apiResponse(null, 'حدث خطأ غير متوقع.', 400);
        }
    }




}
