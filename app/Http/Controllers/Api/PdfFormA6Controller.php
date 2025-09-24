<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\PdfFormA6;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PdfFormA6Controller extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:PDF Forms A6 Management', ['only' => ['index', 'update', 'resourceData']]);
    }
    /**
     * Display a listing of the resource.
     */
    /**
     * استرجاع قائمة نماذج PDF بناءً على نوع محدد من الطلب.
     *
     * @param \Illuminate\Http\Request $request كائن الطلب الذي يحتوي على معايير البحث.
     * @return \Illuminate\Http\Response استجابة تحتوي على قائمة نماذج PDF بناءً على نوع البحث، مع رسالة نجاح.
     */
    public function index(Request $request)
    {
        // الحصول على نوع البحث من الطلب
        $searchType = $request->input('type');

        // إنشاء استعلام للحصول على نماذج PDF
        $query = PdfFormA6::query();

        // إضافة شرط البحث إذا كان نوع البحث غير فارغ
        if (!empty($searchType)) {
            $query->where('type', $searchType);
        }

        // تنفيذ الاستعلام واسترجاع نتائج نماذج PDF
        $PdfFormA6s = $query->get();

        // إرجاع الاستجابة مع نتائج نماذج PDF ورسالة نجاح
        return $this->apiResponse($PdfFormA6s, MessageConstants::INDEX_SUCCESS, 200);
    }


    public function resourceData()
    {
        $companySettings = CompanySetting::first();

        return $this->apiResponse($companySettings, MessageConstants::QUERY_EXECUTED, 200); // إرجاع البيانات بنجاح
    }



    /**
     * تحديث حالات وقيم نماذج PDF بناءً على بيانات مدخلة.
     *
     * @param \Illuminate\Http\Request $request كائن الطلب الذي يحتوي على بيانات النماذج المراد تحديثها.
     * @return \Illuminate\Http\Response استجابة تحتوي على رسالة نجاح أو رسالة خطأ بناءً على نتيجة العملية.
     */
    public function update(Request $request)
    {
        // Validate the incoming request data
        $validator = Validator::make($request->all(), [
            'forms' => 'required|array',
            'forms.*.id' => 'nullable|exists:pdf_form_a6,id', // 'id' can be null for creating new forms
            'forms.*.status' => 'required|boolean',
            'forms.*.value' => 'nullable|string|max:255',
            'forms.*.index' => 'nullable|integer',
            'forms.*.is_delete' => 'nullable|boolean',
        ]);

        // Return error response if validation fails
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        DB::beginTransaction();
        try {
            // Get the form data from the request
            $forms = $request->input('forms');

            // Loop through each form and either update or create it
            foreach ($forms as $form) {
                if ($form['is_delete'] && $form['id']) {
                    $PdfFormA6 = PdfFormA6::find($form['id']);
                    $PdfFormA6->delete(); // حذف الطلب

                } else {
                    PdfFormA6::updateOrCreate(
                        ['id' => $form['id']], // Condition for finding the existing form (id can be null)
                        [
                            'type' => $form['type'],
                            'status' => $form['status'],
                            'value' => $form['value'],
                            'index' => $form['index'],
                            'suffix' => $form['suffix'],
                            'name' => $form['name'],
                        ]
                    );
                }
            }

            // Commit the transaction
            DB::commit();

            // Return a success response
            return $this->apiResponse(null, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            // Rollback the transaction if there is an error
            DB::rollBack();

            // Return an error response
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    
}
