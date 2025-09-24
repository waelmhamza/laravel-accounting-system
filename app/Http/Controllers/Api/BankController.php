<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;


class BankController extends Controller
{

    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Banks View Banks', ['only' => ['index']]);
        $this->middleware('permission:Banks Add Bank', ['only' => ['store']]);
        $this->middleware('permission:Banks View Bank By ID', ['only' => ['show']]);
        $this->middleware('permission:Banks Edit Bank', ['only' => ['update']]);
        $this->middleware('permission:Banks Delete Bank', ['only' => ['delete']]);
    }


    /**
     * جلب قائمة البنوك مع معلومات المستخدم الذي أنشأ كل بنك
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        // جلب قائمة البنوك مع معلومات المستخدم الذي أنشأ كل بنك
        $banks = Bank::with([
            'createdBy' => function ($query) {
                // تحديد الحقول المراد جلبها من المستخدم
                $query->select('id', 'first_name', 'last_name');
            }
        ])->paginate(50); // تحديد عدد النتائج لكل صفحة

        // إرجاع النتيجة باستخدام apiResponse
        return $this->apiResponse($banks, MessageConstants::INDEX_SUCCESS, 200);
    }




    /**
     * إنشاء سجل جديد في جدول البنوك
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:banks|max:255',
            'account_number' => 'required|string|unique:banks|max:255',
            'account_owner' => 'required|string|max:255',
        ]);

        // إذا فشلت عملية التحقق، إرجاع رد خطأ مع الرسائل المناسبة
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // بدء معاملة قاعدة البيانات
        DB::beginTransaction();
        try {
            // إضافة معرف المستخدم الذي أنشأ السجل إلى البيانات المرسلة
            $request['created_by'] = auth()->user()->id;

            // إنشاء سجل جديد في جدول البنوك باستخدام البيانات المرسلة
            $Bank = Bank::create($request->all());

            // تأكيد المعاملة
            DB::commit();

            // إرجاع الرد الناجح مع البيانات الجديدة
            return $this->apiResponse($Bank, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            // في حالة حدوث خطأ، التراجع عن المعاملة
            DB::rollBack();

            // إرجاع رد خطأ مع رسالة الخطأ
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }



    /**
     * عرض تفاصيل سجل بنك معين
     *
     * @param string $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(string $id)
    {
        // البحث عن البنك باستخدام المعرف وجلب البيانات مع بيانات المستخدم الذي أنشأ السجل
        $Bank = Bank::with([
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ])->find($id);

        // إذا تم العثور على البنك، إرجاع رد ناجح مع بيانات البنك
        if ($Bank) {
            return $this->apiResponse($Bank, MessageConstants::SHOW_SUCCESS, 200);
        }

        // إذا لم يتم العثور على البنك، إرجاع رد خطأ
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * تحديث تفاصيل بنك معين
     *
     * @param \Illuminate\Http\Request $request
     * @param string $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, string $id)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'string',
                Rule::unique('banks')->ignore($id),
                'max:255'
            ],
            'account_number' => [
                'required',
                'string',
                Rule::unique('banks')->ignore($id),
                'max:255'
            ],
            'account_owner' => 'required|string|max:255',
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        DB::beginTransaction();
        try {
            // البحث عن البنك باستخدام المعرف
            $Bank = Bank::find($id);

            // إذا لم يتم العثور على البنك، إرجاع رد خطأ
            if (!$Bank) {
                return $this->apiResponse(null, 'Bank not found', 404);
            }

            // تحديث تاريخ التعديلات
            $updateHistory = $Bank->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $Bank->update_history = $updateHistory;

            // تحديث بيانات البنك
            $Bank->update($request->all());

            DB::commit();

            return $this->apiResponse($Bank, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * حذف بنك معين
     *
     * @param string $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete(string $id)
    {
        $Bank = Bank::find($id);

        if (!$Bank) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        try {
            $Bank->delete();
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        } catch (\Illuminate\Database\QueryException $e) {
            // Check for integrity constraint violation (foreign key constraint)
            if ($e->getCode() == '23000') {
                return $this->apiResponse(null, 'لا يمكن حذف هذا البنك لأنه تمت الإشارة إليه بواسطة سجلات أخرى.', 400);
            }
            // Handle other query exceptions
            return $this->apiResponse(null, 'حدث خطأ في قاعدة البيانات.', 400);
        } catch (\Exception $e) {
            // Handle general exceptions
            return $this->apiResponse(null, 'حدث خطأ غير متوقع.', 400);
        }
    }
}
