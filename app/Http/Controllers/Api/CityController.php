<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;


class CityController extends Controller
{

    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Cities View Cities', ['only' => ['index']]);
        $this->middleware('permission:Cities Add City', ['only' => ['store']]);
        $this->middleware('permission:Cities View City By ID', ['only' => ['show']]);
        $this->middleware('permission:Cities Edit City', ['only' => ['update']]);
        $this->middleware('permission:Cities Delete City', ['only' => ['delete']]);
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $cities = City::with([
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ])->paginate(50);

        return $this->apiResponse($cities, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:cities|max:255',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();
        try {

            $request['created_by'] = auth()->user()->id;

            $city = City::create($request->all());

            DB::commit();

            return $this->apiResponse($city, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $city = City::with([
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'customers' => function ($query) {
                $query->select('id', 'name');
            }
        ])->find($id);

        if (!$city) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        return $this->apiResponse($city, MessageConstants::SHOW_SUCCESS, 200);
        
    }



    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'string',
                Rule::unique('cities')->ignore($id),
                'max:255'
            ]
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();
        try {
            $city = City::find($id);

            if (!$city) {
                return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
            }

            $updateHistory = $city->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $city->update_history = $updateHistory;


            $city->update($request->all());
            DB::commit();

            return $this->apiResponse($city, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function delete(string $id)
    {
        $city = City::find($id);

        if (!$city) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        try {
            $city->delete();
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        } catch (\Illuminate\Database\QueryException $e) {
            // Check for integrity constraint violation (foreign key constraint)
            if ($e->getCode() == '23000') {
                return $this->apiResponse(null, 'لا يمكن حذف هذه المدينة لأنه قد تمت الإشارة إليها بواسطة سجلات أخرى.', 400);
            }
            // Handle other query exceptions
            return $this->apiResponse(null, 'حدث خطأ في قاعدة البيانات.', 400);
        } catch (\Exception $e) {
            // Handle general exceptions
            return $this->apiResponse(null, 'حدث خطأ غير متوقع.', 400);
        }
    }
}
