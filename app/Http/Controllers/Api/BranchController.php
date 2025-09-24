<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\City;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;


class BranchController extends Controller
{

    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Branches View Branches', ['only' => ['index']]);
        $this->middleware('permission:Branches Add Branch', ['only' => ['store']]);
        $this->middleware('permission:Branches Edit Branch', ['only' => ['update']]);
        $this->middleware('permission:Branches Add Branch|Branches Edit Branch', ['only' => ['resourceData']]);
        $this->middleware('permission:Branches Delete Branch', ['only' => ['delete']]);
    }


    public function index()
    {
        $branches = Branch::with('city:id,name')->get(); 

        return $this->apiResponse($branches, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function resourceData()
    {
        $cities = City::get();

        $data = [
            'cities' => $cities,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:branches|max:255',
            'city_id' => 'required|exists:cities,id',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        DB::beginTransaction();
        try {
            $request['created_by'] = auth()->user()->id;

            $branch = Branch::create($request->all());

            DB::commit();

            return $this->apiResponse($branch, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    public function update(Request $request, string $id)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'string',
                Rule::unique('branches')->ignore($id),
                'max:255'
            ],
            'city_id' => 'required|exists:cities,id',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',

        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        DB::beginTransaction();
        try {
            $branch = Branch::find($id);

            if (!$branch) {
                return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
            }

            $updateHistory = $branch->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $branch->update_history = $updateHistory;

            // تحديث بيانات البنك
            $branch->update($request->all());

            DB::commit();

            return $this->apiResponse($branch, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    public function delete(string $id)
    {
        $branch = Branch::find($id);

        if (!$branch) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        try {
            $branch->delete();
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        } catch (\Illuminate\Database\QueryException $e) {
            // Check for integrity constraint violation (foreign key constraint)
            if ($e->getCode() == '23000') {
                return $this->apiResponse(null, 'لا يمكن حذف هذا الفرع لأنه تمت الإشارة إليه بواسطة سجلات أخرى.', 400);
            }
            // Handle other query exceptions
            return $this->apiResponse(null, 'حدث خطأ في قاعدة البيانات.', 400);
        } catch (\Exception $e) {
            // Handle general exceptions
            return $this->apiResponse(null, 'حدث خطأ غير متوقع.', 400);
        }
    }
}
