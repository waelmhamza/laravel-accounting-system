<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\MoneyTransfersCompany;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;


class MoneyTransfersCompanyController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Money Transfers Companies View Money Transfers Companies', ['only' => ['index']]);
        $this->middleware('permission:Money Transfers Companies View Money Transfers Company By ID', ['only' => ['show']]);
        $this->middleware('permission:Money Transfers Companies Add Money Transfers Company', ['only' => ['store']]);
        $this->middleware('permission:Money Transfers Companies Edit Money Transfers Company', ['only' => ['update']]);
        $this->middleware('permission:Money Transfers Companies Delete Money Transfers Company', ['only' => ['delete']]);
       
    }

    public function index()
    {
        $companies = MoneyTransfersCompany::paginate(50);
        return $this->apiResponse($companies, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * إنشاء شركة جديدة.
     */
    public function store(Request $request)
    {
        // التحقق من صحة البيانات
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:money_transfers_companies,name|max:255',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        // بدء معاملة قاعدة البيانات
        DB::beginTransaction();
        try {
            // إضافة معرف المستخدم الذي أنشأ السجل إلى البيانات المرسلة
            $request['created_by'] = auth()->user()->id;
            // return $request;
            // إنشاء سجل جديد في جدول البنوك با ستخدام البيانات المرسلة
             MoneyTransfersCompany::create($request->all());

            // تأكيد المعاملة
            DB::commit();

            // إرجاع الرد الناجح مع البيانات الجديدة
            return $this->apiResponse(null, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            // في حالة حدوث خطأ، التراجع عن المعاملة
            DB::rollBack();

            // إرجاع رد خطأ مع رسالة الخطأ
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * عرض شركة محددة.
     */
    public function show(string $id)
    {
        $company = MoneyTransfersCompany::find($id);

        if (!$company) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        return $this->apiResponse($company, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * تحديث بيانات شركة.
     */
    public function update(Request $request, string $id)
    {
        $company = MoneyTransfersCompany::find($id);

        if (!$company) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // التحقق من صحة البيانات
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:money_transfers_companies,name,' . $id . '|max:255',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $updateHistory = $company->update_history ?? [];

        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];

        $company->update_history = $updateHistory;

        // تحديث بيانات الشركة
        $company->update($request->all());

        return $this->apiResponse(null, MessageConstants::UPDATE_SUCCESS, 200);
    }

    /**
     * حذف شركة.
     */
    public function delete(string $id)
    {
        $company = MoneyTransfersCompany::find($id);

        if (!$company) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف الشركة
        $company->delete();

        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }
}
