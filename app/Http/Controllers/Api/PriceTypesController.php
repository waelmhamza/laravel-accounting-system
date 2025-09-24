<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Price;
use App\Models\PriceType;
use App\Models\Product;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;


class PriceTypesController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Price Types View Price Types', ['only' => ['index']]);
        $this->middleware('permission:Price Types View Price Type By ID', ['only' => ['show']]);
        $this->middleware('permission:Price Types Add Price Type', ['only' => ['store']]);
        $this->middleware('permission:Price Types Edit Price Type', ['only' => ['update']]);
        $this->middleware('permission:Price Types Delete Price Type', ['only' => ['delete']]);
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
        $PriceTypes = PriceType::where('name', '!=', 'آخر شراء')
        ->where('name', '!=', 'آخر مبيع')
        ->where('name', '!=', 'متوسط سعر الشراء')
        ->where('name', '!=', 'تكلفة')->
        paginate(10);


        return $this->apiResponse($PriceTypes, MessageConstants::INDEX_SUCCESS, 200);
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
            'name' => 'required|unique:price_types|max:255',

        ]);

        if ($validator->fails()) {

            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $request['created_by'] = auth()->user()->id;

        $PriceType = PriceType::create($request->all());

        return $this->apiResponse($PriceType, MessageConstants::STORE_SUCCESS, 200);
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
        $PriceType = PriceType::find($id);

        if (!$PriceType) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        return $this->apiResponse($PriceType, MessageConstants::SHOW_SUCCESS, 200);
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
                Rule::unique('price_types')->ignore($id),
                'max:255',
            ],
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $PriceType = PriceType::find($id);

        if (!$PriceType) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        if (in_array($PriceType->name, ['آخر شراء', 'آخر مبيع', 'متوسط سعر الشراء', 'تكلفة'])) {

            return $this->apiResponse(null, 'لايمكن تعديل اسم هذا النوع', 400);
        }

        $PriceType->update($request->all());

        if ($PriceType) {
            return $this->apiResponse($PriceType, MessageConstants::UPDATE_SUCCESS, 200);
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
        $PriceType = PriceType::find($id);

        if (!$PriceType) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        if (in_array($PriceType->name, ['آخر شراء', 'آخر مبيع', 'متوسط سعر الشراء', 'تكلفة'])) {

            return $this->apiResponse(null, 'لايمكن حذف هذا النوع', 400);
        }
        $PriceType->delete();
        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }
}
