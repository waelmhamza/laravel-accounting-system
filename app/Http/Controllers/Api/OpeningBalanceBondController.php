<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Box;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\OpeningBalanceBond;
use App\Models\Supplier;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpeningBalanceBondController extends Controller
{
    use ApiResponseTrait, InvoicesTrait, resourceDataTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Opening Balance Bonds Management', ['only' => ['index', 'resourceData', 'processBonds', 'show', 'viewCustomersAndSuppliers']]);

    }

    /**
     * عرض قائمة سندات الرصيد الافتتاحي مع إمكانية البحث.
     * 
     * @param Request $request الطلب الوارد.
     * @return mixed استجابة API تحتوي على قائمة سندات الرصيد الافتتاحي المطابقة لمعايير البحث.
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->input('branch_id');
        $openingBalanceBonds = OpeningBalanceBond::when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->with([
            'customer:id,code,name',
            'supplier:id,code,name',
            'currency:id,name',
            'branch:id,name',
            'exchanges',
        ])->get();

        $openingBalanceBonds->each(function ($bond) {
            $bond->exchanges->each(function ($exchange) {
                $currency = Currency::find($exchange->currency_id);
                $exchange->currency_name = $currency->name;
                unset($exchange->id, $exchange->bondsable_type, $exchange->bondsable_id, $exchange->created_at, $exchange->updated_at);
            });
        });

        return $this->apiResponse($openingBalanceBonds, MessageConstants::INDEX_SUCCESS, 200);
    }



    /**
     * جلب بيانات الموردين، والعملاء، والصناديق، والعملات مع أحدث قيم الصرف.
     * 
     * @return mixed استجابة API تحتوي على بيانات الموردين، والعملاء، والصناديق، والعملات.
     */
    public function resourceData()
    {
        $currencies = Currency::get();

        // إعداد قائمة لتخزين أحدث قيم الصرف لكل عملة
        $exchanges = [];
        foreach ($currencies as $currency) {
            // البحث عن أحدث قيمة صرف للعملة
            $exchange = Exchange::where('currency_id', $currency->id)->select('value')->latest()->first();

            // إذا وجدت قيمة صرف، قم بإضافتها إلى القائمة
            if ($exchange) {
                $exchanges[] = [
                    "exchange" => $exchange->value,
                    "currency_name" => $currency->name,
                    "currency_id" => $currency->id,
                ];
            }
        }

        // تجميع البيانات في مصفوفة
        $data = [
            'currencies' => $currencies,
            'exchanges' => $exchanges,
        ];

        // إرجاع الاستجابة بالبيانات ورسالة النجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }



    /**
     * معالجة سندات الرصيد الافتتاحي بناءً على العمليات المدخلة.
     *
     * @param \Illuminate\Http\Request $request طلب يحتوي على بيانات العمليات.
     * @return \Illuminate\Http\Response استجابة تحتوي على حالة التنفيذ.
     */
    public function processBonds(Request $request)
    {
        DB::beginTransaction(); // بدء معاملة قاعدة البيانات

        try {
            // معالجة كل عملية في الطلب
            foreach ($request->objects as $object) {
                // التحقق من صحة البيانات المدخلة لكل عملية
                $validator = Validator::make($object, [
                    'type' => 'required|in:add,edit,delete',
                    'id' => 'sometimes|required|exists:opening_balance_bonds,id',
                    'debtor' => [
                        'required_without:lender',
                        function ($attribute, $value, $fail) use ($object) {
                            // التحقق من عدم إرسال كلا من المدين والدائن
                            if (isset($object['debtor']) && isset($object['lender'])) {
                                $fail('يرجى إما إرسال قيمة المدين أو الدائن، وليس كلاهما.');
                                return;
                            }
                        },
                    ],
                    'lender' => [
                        'required_without:debtor',
                    ],
                    'currency_id' => 'required|exists:currencies,id',
                    'branch_id' => 'required|exists:branches,id',
                    'customer_id' => [
                        'required_without:supplier_id',
                        function ($attribute, $value, $fail) use ($object) {
                            // التحقق من عدم إرسال كلا من الزبون والمورد
                            if (isset($object['customer_id']) && isset($object['supplier_id'])) {
                                $fail('يرجى إما إرسال الزبون أو المورد، وليس كلاهما.');
                                return;
                            }
                        },
                        'exists:customers,id',
                    ],
                    'supplier_id' => [
                        'required_without:customer_id',
                        'exists:suppliers,id',
                    ],
                    'exchanges' => 'required|array',
                    'exchanges.*.currency_id' => [
                        'required',
                        'exists:currencies,id',
                        function ($attribute, $value, $fail) {
                            // التحقق من عدم إضافة  أسعار العملات لعملات افتراضية
                            $defaultCurrency = Currency::where('id', $value)->where('is_default', true)->first();
                            if ($defaultCurrency) {
                                $fail('لا يمكن إضافة إيصال لعملة افتراضية!');
                                return;
                            }
                        }
                    ],
                    'exchanges.*.exchange' => 'required|numeric',
                ]);

                // في حالة وجود أخطاء في التحقق من البيانات
                if ($validator->fails()) {
                    return $this->apiResponse(null, $validator->errors(), 400);
                }

                // معالجة حسب نوع العملية: إضافة، تعديل، حذف
                if ($object['type'] === 'add') {
                    $object['created_by'] = auth()->user()->id;
                    $bond = OpeningBalanceBond::create($object);

                    foreach ($object['exchanges'] as $exchange) {
                        $bond->exchanges()->create([
                            'currency_id' => $exchange['currency_id'],
                            'exchange' => $exchange['exchange'],
                        ]);
                    }

                    // التحقق من رصيد الزبون إذا كان المدين
                    if ($bond->customer_id && $bond->debtor) {
                        $this->handleCustomerMaxBalanceNotifications($bond->customer_id);
                    }
                } elseif ($object['type'] === 'edit') {
                    $bond = OpeningBalanceBond::find($object['id']);
                    $updateHistory = $bond->update_history ?? [];

                    // تسجيل تاريخ التحديث
                    $updateHistory[] = [
                        'user_id' => auth()->user()->id,
                        'timestamp' => now()->toDateTimeString()
                    ];

                    $bond->update_history = $updateHistory;

                    // تعديل البيانات وفقًا للمدين أو الدائن
                    if (isset($object['debtor'])) {
                        $bond->lender = null;
                    } else {
                        $bond->debtor = null;
                    }

                    // إزالة العلاقة مع الزبون أو المورد
                    if (isset($object['customer_id'])) {
                        $bond->supplier()->dissociate();
                    } else {
                        $bond->customer()->dissociate();
                    }

                    $bond->update($object);
                    $bond->exchanges()->delete();

                    // إضافة بيانات الصرف الجديدة
                    foreach ($object['exchanges'] as $exchange) {
                        $bond->exchanges()->create([
                            'currency_id' => $exchange['currency_id'],
                            'exchange' => $exchange['exchange'],
                        ]);
                    }

                    // التحقق من رصيد الزبون إذا كان المدين
                    if ($bond->customer_id && $bond->debtor) {
                        $this->handleCustomerMaxBalanceNotifications($bond->customer_id);
                    }
                } elseif ($object['type'] === 'delete') {
                    $bond = OpeningBalanceBond::findOrFail($object['id']);
                    $bond->exchanges()->delete();
                    $bond->delete();
                }
            }

            DB::commit(); // تأكيد المعاملة

            // إرجاع استجابة بنجاح
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (\Exception $e) {
            DB::rollBack(); // التراجع عن المعاملة في حالة الخطأ

            // إرجاع استجابة بالخطأ
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }



    public function show($id)
    {
        // البحث عن سند الرصيد الابتدائي باستخدام معرفه مع استرجاع تفاصيله وتفاصيل العميل/المورد والصندوق والعملة والمستخدم المنشئ
        $openingBalanceBond = OpeningBalanceBond::with([
            'customer' => function ($query) {
                $query->with('branch:id,name');
            },
            'supplier' => function ($query) {
                $query->with('branch:id,name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'currency' => function ($query) {
                $query->select('currencies.id', 'currencies.name');
            },
            'exchanges',
            'createdBy' => function ($query) {
                $query->select('users.id', 'users.first_name', 'users.last_name');
            }
        ])->find($id);

        // التحقق مما إذا كان سند الرصيد الابتدائي موجودًا
        if ($openingBalanceBond) {
            // استرجاع تفاصيل عمليات الصرف المرتبطة بسند الرصيد الابتدائي وإضافة اسم العملة
            $exchanges = $openingBalanceBond->exchanges;
            foreach ($exchanges as $exchange) {
                $currency = Currency::select('name')->find($exchange->currency_id);
                $exchange['currency_name'] = $currency->name;
                unset($exchange['id']);
                unset($exchange['bondsable_type']);
                unset($exchange['bondsable_id']);
                unset($exchange['created_at']);
                unset($exchange['updated_at']);
            }

            // إرجاع استجابة ناجحة مع تفاصيل سند الرصيد الابتدائي وعمليات الصرف المرتبطة به
            return $this->apiResponse($openingBalanceBond, MessageConstants::SHOW_SUCCESS, 200);
        }

        // إذا لم يتم العثور على سند الرصيد الابتدائي، إرجاع استجابة برسالة الخطأ
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    // __________ هذان التابعان من أجل جلب الزبائن و المواد أثناء إنشاء عرض سعر مع إمكانية الفلترة. __________
    public function viewCustomersAndSuppliers(Request $request)
    {
        $data = $this->getCustomersAndSuppliers($request);
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }
}
