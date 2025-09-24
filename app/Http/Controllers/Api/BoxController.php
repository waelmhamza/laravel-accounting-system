<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\Box;
use App\Models\Currency;
use App\Models\MoneyTransfersCompany;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class BoxController extends Controller
{
    use ApiResponseTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Boxes View Boxes', ['only' => ['index']]);
        $this->middleware('permission:Boxes View Box By ID', ['only' => ['show']]);
        $this->middleware('permission:Boxes Add Box', ['only' => ['store']]);
        $this->middleware('permission:Boxes Edit Box', ['only' => ['update']]);
        $this->middleware('permission:Boxes Add Box|Boxes Edit Box', ['only' => ['resourceData']]);
        $this->middleware('permission:Boxes Delete Box', ['only' => ['delete']]);
    }

    /**
     * عرض قائمة الصناديق.
     * 
     * يتم استدعاء هذه الدالة عند زيارة صفحة عرض قائمة الصناديق في التطبيق.
     * 
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {

        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $boxesQuery = Box::with([
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'bank' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'moneyTransfersCompany' => function ($query) {
                $query->select('id', 'name');
            },

        ]);

        if ($request->query('branch_id')) {
            $boxesQuery->where('branch_id', $request->query('branch_id'));
        }
        
        $boxes = $boxesQuery->paginate(50);

        return $this->apiResponse($boxes, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * استرداد بيانات الموارد الضرورية لإنشاء صندوق جديد.
     * 
     * هذه الدالة تقوم بجلب بيانات العملات لعرضها في الواجهة كبيانات مورد. 
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $currencies = Currency::get();
        $banks = Bank::get();
        $moneyTransfersCompanies= MoneyTransfersCompany::get();
        $data = [
            'currencies' => $currencies,
            'banks' => $banks,
            'moneyTransfersCompanies' => $moneyTransfersCompanies
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * يقوم هذا الكود بتخزين معلومات صندوق جديد في قاعدة البيانات.
     * يتم التحقق من صحة البيانات المرسلة، مثل اسم الصندوق والعملة المرتبطة به وما إلى ذلك.
     * في حالة وجود بيانات غير صحيحة، يتم إرجاع استجابة خطأ.
     * يتم إضافة معرف المستخدم الذي قام بإنشاء الصندوق.
     * يتم التحقق مما إذا كان الصندوق الجديد سيتم تعيينه كافتراضي للعملة المحددة.
     * إذا كان الصندوق الجديد هو الافتراضي، يتم تحديث أي صندوق آخر كان معينًا كافتراضياً لنفس العملة ليتم تعيينه كغير افتراضي.
     * في النهاية، يتم إنشاء الصندوق الجديد في قاعدة البيانات وإرجاع استجابة ناجحة إذا تم ذلك بنجاح.
     *
     * @param \Illuminate\Http\Request $request البيانات المرسلة في الطلب
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على البيانات المخزنة أو رسالة الخطأ
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:boxes',
            'currency_id' => 'required|exists:currencies,id',
            'bank_id' => 'nullable|exists:banks,id',
            'money_transfers_company_id' => 'nullable|exists:money_transfers_companies,id',
            'default_for_currency' => 'boolean',
            'branch_id' => 'required|exists:branches,id',
        ]);

        $validator->after(function ($validator) use ($request) {
            if (!empty($request->bank_id) && !empty($request->money_transfers_company_id)) {
                $validator->errors()->add('bank_id', 'لا يجب تعبئة حقل البنك و الحوالة بنفس الوقت .');
                $validator->errors()->add('money_transfers_company_id', 'لا يجب تعبئة حقل البنك و الحوالة بنفس الوقت .');
            }
        });

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $request['created_by'] = auth()->user()->id;

        if ($request->input('default_for_currency')) {
            $currency_id = $request->input('currency_id');

            $existingDefaultBox = Box::where('currency_id', $currency_id)
                ->where('default_for_currency', true)
                ->first();

            if ($existingDefaultBox) {
                $existingDefaultBox->default_for_currency = false;
                $existingDefaultBox->save();
            }
        }
        
        $box = Box::create($request->all());

        if (!$box) {
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        }

        return $this->apiResponse($box, MessageConstants::STORE_SUCCESS, 201);
    }

    /**
     * الدالة show تستخدم لعرض تفاصيل صندوق محدد بواسطة معرفه.
     *
     * @param int $id معرف الصندوق الذي يجب عرض تفاصيله
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على بيانات الصندوق أو رسالة الخطأ إن لم يتم العثور على الصندوق
     */
    public function show($id)
    {
        $box = Box::with([
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'bank' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'moneyTransfersCompany' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ])->find($id);

        if (!$box) {
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        }

        return $this->apiResponse($box, MessageConstants::SHOW_SUCCESS, 200);
    }


    /**
     * تحديث معلومات صندوق موجود في قاعدة البيانات.
     * يتم التحقق من صحة البيانات المرسلة، مثل اسم الصندوق والعملة المرتبطة به وما إلى ذلك.
     * في حالة وجود بيانات غير صحيحة، يتم إرجاع استجابة خطأ.
     * يتم تحديث تاريخ التعديل للصندوق.
     * يتم التحقق مما إذا كان الصندوق الجديد سيتم تعيينه كافتراضي للعملة المحددة.
     * إذا كان الصندوق الجديد هو الافتراضي، يتم تحديث أي صندوق آخر كان معينًا كافتراضياً لنفس العملة ليتم تعيينه كغير افتراضي.
     * في النهاية، يتم إرجاع استجابة بالبيانات المحدثة أو رسالة الخطأ.
     *
     * @param \Illuminate\Http\Request $request البيانات المرسلة في الطلب
     * @param int $id معرف الصندوق المراد تحديثه
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على البيانات المحدثة أو رسالة الخطأ
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('boxes')->ignore($id),
            ],
            'currency_id' => 'required|exists:currencies,id',
            'bank_id' => 'nullable|exists:banks,id',
            'money_transfers_company_id' => 'nullable|exists:money_transfers_companies,id',
            'default_for_currency' => 'boolean',
            'branch_id' => 'required|exists:branches,id',
        ]);


        $validator->after(function ($validator) use ($request) {
            if (!empty($request->bank_id) && !empty($request->money_transfers_company_id)) {
                $validator->errors()->add('bank_id', 'لا يجب تعبئة حقل البنك و الحوالة بنفس الوقت .');
                $validator->errors()->add('money_transfers_company_id', 'لا يجب تعبئة حقل البنك و الحوالة بنفس الوقت .');
            }
        });

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $box = Box::find($id);

        if (!$box) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $updateHistory = $box->update_history ?? [];

        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];

        $box->update_history = $updateHistory;

        if ($request->input('default_for_currency')) {
            $currency_id = $request->input('currency_id');

            $existingDefaultBox = Box::where('currency_id', $currency_id)
                ->where('default_for_currency', true)
                ->where('id', '!=', $id) // Exclude the current box being updated
                ->first();

            if ($existingDefaultBox) {
                $existingDefaultBox->default_for_currency = false;
                $existingDefaultBox->save();
            }
        }

        $box->update($request->all());

        if (!$box) {
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        }

        return $this->apiResponse($box, MessageConstants::UPDATE_SUCCESS, 200);
    }

    /**
     * حذف صندوق موجود في قاعدة البيانات.
     *
     * @param int $id معرف الصندوق المراد حذفه
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على رسالة النجاح أو رسالة الخطأ
     */
    public function delete($id)
    {
        $box = Box::find($id);

        if (!$box) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        if ($box->default_for_currency == true) {
            return $this->apiResponse(null, 'Cannot delete the default box for the currency.', 400);
        }
        try {
            $box->delete();

            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        } catch (\Illuminate\Database\QueryException $e) {
            // Check for integrity constraint violation (foreign key constraint)
            if ($e->getCode() == '23000') {
                return $this->apiResponse(null, 'لا يمكن حذف هذا الصندوق لأنه تمت الإشارة إليه بواسطة سجلات أخرى.', 400);
            }
            // Handle other query exceptions
            return $this->apiResponse(null, 'حدث خطأ في قاعدة البيانات.', 400);
        } catch (\Exception $e) {
            // Handle general exceptions
            return $this->apiResponse(null, 'حدث خطأ غير متوقع.', 400);
        }
    }
}
