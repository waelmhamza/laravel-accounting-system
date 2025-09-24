<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;


class UnitController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Units View units', ['only' => ['index']]);
        $this->middleware('permission:Units View Unit By ID', ['only' => ['show']]);
        $this->middleware('permission:Units Add Unit', ['only' => ['store']]);
        $this->middleware('permission:Units Edit Unit', ['only' => ['update']]);
        $this->middleware('permission:Units Delete Unit', ['only' => ['delete']]);
    }

    /**
     * تقوم هذه الدالة بعرض قائمة الوحدات.
     * يتم استرجاع الوحدات مع تقسيمها إلى صفحات بمعدل عرض 10 وحدات لكل صفحة.
     * في حالة نجاح الاستعلام، يتم إرجاع رسالة النجاح المناسبة مع بيانات الوحدات.
     * في حالة عدم نجاح الاستعلام، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        $units = Unit::paginate(10);

        return $this->apiResponse($units, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بإنشاء وحدة جديدة بناءً على البيانات المدخلة.
     * يتم التحقق من صحة البيانات المدخلة وتطبيق القواعد المحددة.
     * في حالة عدم نجاح العملية، يتم إرجاع رسالة الخطأ المناسبة.
     * في حالة نجاح العملية، يتم إرجاع بيانات الوحدة المنشأة مع رسالة النجاح المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|unique:units|max:255',

        ]);

        if ($validator->fails()) {

            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $request['created_by'] = auth()->user()->id;
        $unit = Unit::create($request->all());

        return $this->apiResponse($unit, MessageConstants::STORE_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بعرض بيانات وحدة معينة بناءً على معرفها.
     * يتم التحقق من وجود الوحدة بناءً على المعرف المقدم.
     * في حالة وجود الوحدة، يتم إرجاع بياناتها مع رسالة النجاح المناسبة.
     * في حالة عدم وجود الوحدة، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $unit = Unit::find($id);

        if (!$unit) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        return $this->apiResponse($unit, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بتحديث بيانات وحدة معينة بناءً على البيانات المدخلة.
     * يتم التحقق من صحة البيانات المدخلة وتطبيق القواعد المحددة.
     * في حالة عدم نجاح العملية، يتم إرجاع رسالة الخطأ المناسبة.
     * في حالة نجاح العملية، يتم إرجاع بيانات الوحدة المحدثة مع رسالة النجاح المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('units')->ignore($id),
                'max:255',
            ],
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $unit = Unit::find($id);

        if (!$unit) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $unit->update($request->all());

        if ($unit) {
            return $this->apiResponse($unit, MessageConstants::UPDATE_SUCCESS, 200);
        }
    }

    /**
     * تقوم هذه الدالة بحذف وحدة معينة بناءً على المعرف المقدم.
     * يتم التحقق من وجود الوحدة بناءً على المعرف المقدم.
     * في حالة وجود الوحدة، يتم حذفها وإرجاع رسالة النجاح المناسبة.
     * في حالة عدم وجود الوحدة، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $unit = Unit::find($id);

        if (!$unit) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        try {
        // If no products are associated, delete the unit
        $unit->delete();
        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
                } catch (\Illuminate\Database\QueryException $e) {
            // Check for integrity constraint violation (foreign key constraint)
            if ($e->getCode() == '23000') {
                return $this->apiResponse(null, 'الواحدة مرتبطة بمنتجات ولا يمكن حذفها.', 400);
            }
            // Handle other query exceptions
            return $this->apiResponse(null, 'حدث خطأ في قاعدة البيانات.', 400);
        } catch (\Exception $e) {
            // Handle general exceptions
            return $this->apiResponse(null, 'حدث خطأ غير متوقع.', 400);
        }
    }

}
