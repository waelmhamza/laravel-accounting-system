<?php

namespace App\Http\Controllers\Api;

use App\Constants\ExpensesBondConstants;
use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\BoxReportController;
use App\Models\Box;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\ExpensesBond;
use App\Models\PurchaseInvoice;
use App\Models\Statement;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PDF;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;

class ExpensesBondController extends Controller
{
    use ApiResponseTrait, InvoicesTrait, ServicesTrait, resourceDataTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Expenses Bonds View Expenses Bonds', ['only' => ['index']]);
        $this->middleware('permission:Expenses Bonds View Expenses Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:Expenses Bonds Add Expenses Bond', ['only' => ['store']]);
        $this->middleware('permission:Expenses Bonds Edit Expenses Bond', ['only' => ['update']]);
        $this->middleware('permission:Expenses Bonds Add Expenses Bond|Expenses Bonds Edit Expenses Bond', ['only' => ['resourceData']]);
        $this->middleware('permission:Expenses Bonds Archive Expenses Bond', ['only' => ['delete']]);
        $this->middleware('permission:Expenses Bonds View Archived Expenses Bonds', ['only' => ['trashedReceiptBonds']]);
        $this->middleware('permission:Expenses Bonds Restore Expenses Bond', ['only' => ['restore']]);
        $this->middleware('permission:Expenses Bonds Delete Expenses Bond', ['only' => ['forceDelete']]);
        $this->middleware('permission:Expenses Bonds PDF Expenses Bond', ['only' => ['downloadPdf']]);
    }

    /**
     * استرجاع قائمة سند المصروفات بناءً على البيانات المقدمة للبحث.
     *
     * @param  \Illuminate\Http\Request  $request الطلب الوارد.
     * @return \Illuminate\Http\JsonResponse الاستجابة بقائمة سند المصروفات المطابقة.
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCurrency = $request->input('currency');
        $searchStatement = $request->input('statement');
        $searchInvoiceCode = $request->input('purchase_invoice_code');
        $branchId = $request->input('branch_id');

        $query = ExpensesBond::with([
            'box',
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'purchaseInvoice' => function ($query) {
                $query->select('id', 'code');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'statement',
        ]);

        $query->where(function ($q) use ($searchCode, $searchDate, $searchCurrency, $searchStatement, $searchInvoiceCode, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%');
            }
            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%');
                });
            }
            if (!empty($searchStatement)) {
                $q->whereHas('statement', function ($query) use ($searchStatement) {
                    $query->where('name', 'like', '%' . $searchStatement . '%');
                });
            }
            if (!empty($searchInvoiceCode)) {
                $q->whereHas('purchaseInvoice', function ($query) use ($searchInvoiceCode) {
                    $query->where('code', 'like', '%' . $searchInvoiceCode . '%');
                });
            }
        });

        $expensesBonds = $query->paginate(50);

        return $this->apiResponse($expensesBonds, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * استرجاع بيانات  
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $branchId = $request->query('branch_id');

        $categories = Category::where('category_id', null)->get();
        $currencies = Currency::get();
        $statements = Statement::get();
        $purchaseInvoices = PurchaseInvoice::where('type', 2)->where('is_finished' , false)
        ->when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get(['id', 'code', 'date']);
        $boxs = $this->getBoxesWithBalances($branchId);

        $exchanges = [];
        foreach ($currencies as $currency) {
            $exchange = Exchange::where('currency_id', $currency->id)->select('value')->latest()->first();
            if ($exchange) {
                $exchanges[] =
                    [
                        "exchange" => $exchange->value,
                        "currency_name" => $currency->name,
                        "currency_id" => $currency->id,
                    ];
            }
        }

        $data = [
            'currencies' => $currencies,
            'categories' => $categories,
            'boxs' => $boxs,
            'exchanges' => $exchanges,
            'statements' => $statements,
            'purchase_invoices' => $purchaseInvoices,
        ]; // تجميع البيانات في مصفوفة

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200); // إرجاع البيانات بنجاح
    }

    /**
     * يقوم بتخزين السند الجديدة لعملية المصروف.
     *
     * @param  \Illuminate\Http\Request  $request البيانات المرسلة في الطلب.
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'required|string|max:255',
            'note' => 'nullable',
            'category_id' => 'nullable|exists:categories,id',
            'purchase_invoice_id' => 'nullable|exists:purchase_invoices,id',
            'currency_id' => 'required|exists:currencies,id',
            'box_id' => 'required|exists:boxes,id',
            'exchanges' => 'required|array',
            'exchanges.*.currency_id' => [
                'required',
                'exists:currencies,id',
                function ($attribute, $value, $fail) {
                    $defaultCurrency = Currency::where('id', $value)->where('is_default', true)->first();
                    if ($defaultCurrency) {
                        $fail('لا يمكن إضافة إيصال لعملة افتراضية!');
                        return;
                    }
                }
            ],
            'exchanges.*.exchange' => 'required|numeric',
            'statement_id' => 'required|exists:statements,id',
            'branch_id' => 'required|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();
        try {

            if ($request->purchase_invoice_id && $request->date < PurchaseInvoice::find($request->purchase_invoice_id)->date)
                return $this->apiResponse(null, 'تاريخ السند يجب ان يكون بعد او مساوي لتاريخ الفاتورة!', 403);


            $request['created_by'] = auth()->user()->id;
            $expensesBond = ExpensesBond::create($request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $expensesBond->id, 'ExpensesBond');

            // إذا كان سند تكاليف فاتورة شراء.. معالجةاسعار التكلفة لكل منتج
            if ($expensesBond->purchase_invoice_id)
                $this->handlePurchaseInvoiceProductsCosts($expensesBond->purchase_invoice_id);

            DB::commit();

            return $this->apiResponse($expensesBond, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم بعرض تفاصيل سند المصروف المحدد.
     *
     * @param  int  $id معرف السند.
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $expensesBond = ExpensesBond::with([
            'box',
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'statement',
            'purchaseInvoice'
        ])->find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$expensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchanges = $expensesBond->exchanges;
        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['bondsable_type']);
            unset($exchange['bondsable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        $boxController = new BoxReportController();
        $request = new Request();

        // إعداد طلب جديد يحتوي على معرف الصندوق
        $request['box_id'] = $expensesBond->box->id;

        // حساب الرصيد للصندوق الحالي
        $boxController = $boxController->total($request);

        // جلب البيانات الأصلية لنتيجة حساب الرصيد
        $boxControllerData = $boxController->getOriginalContent();

        // تعيين الرصيد للصندوق الحالي
        $expensesBond->box['balance'] = $boxControllerData['data']['balance'];

        return $this->apiResponse($expensesBond, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * يقوم بتحديث السند المرتبطة بمعرف محدد.
     *
     * @param  \Illuminate\Http\Request  $request البيانات المرسلة في الطلب.
     * @param  int  $id معرف السند التي تحتاج إلى التحديث.
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'amount' => 'required',
            'amount_name' => 'nullable',
            'note' => 'nullable',
            'category_id' => 'nullable|exists:categories,id',
            'purchase_invoice_id' => 'nullable|exists:purchase_invoices,id',
            'currency_id' => 'required|exists:currencies,id',
            'box_id' => 'required|exists:boxes,id',
            'exchanges' => 'required|array',
            'exchanges.*.currency_id' => [
                'required',
                'exists:currencies,id',
                function ($attribute, $value, $fail) {
                    $defaultCurrency = Currency::where('id', $value)->where('is_default', true)->first();
                    if ($defaultCurrency) {
                        $fail('لا يمكن إضافة إيصال لعملة افتراضية!');
                        return;
                    }
                }
            ],
            'exchanges.*.exchange' => 'required|numeric',
            'statement_id' => 'required|exists:statements,id',
            'branch_id' => 'required|exists:branches,id',

        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $expensesBond = ExpensesBond::find($id);

        // إذا لم يتم العثور على السند، يتم إرجاع رسالة خطأ
        if (!$expensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();
        try {

            if ($request->purchase_invoice_id && $request->date < PurchaseInvoice::find($request->purchase_invoice_id)->date) {
                return $this->apiResponse(null, 'تاريخ السند يجب ان يكون بعد او مساوي لتاريخ الفاتورة!', 403);
            } elseif (!$request->purchase_invoice_id && $expensesBond->purchase_invoice_id) {
                $this->handlePurchaseInvoiceProductsCosts($expensesBond->purchase_invoice_id);
            }

            // تحديث سجل التحديثات للسند
            $updateHistory = $expensesBond->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];
            $expensesBond->update_history = $updateHistory;

            if (!$request->has('category_id')) {
                $expensesBond->category_id = null;
            }

            if (!$request->has('purchase_invoice_id')) {
                $expensesBond->purchase_invoice_id = null;
            }
            
            // تحديث بيانات السند
            $expensesBond->update($request->all());

            $this->handleExchanges($request, $expensesBond->id, 'ExpensesBond');

            // إذا كان سند تكاليف فاتورة شراء.. معالجةاسعار التكلفة لكل منتج
            if ($expensesBond->purchase_invoice_id)
                $this->handlePurchaseInvoiceProductsCosts($expensesBond->purchase_invoice_id);

            DB::commit();

            return $this->apiResponse($expensesBond, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * حذف الطلب المحدد
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $expensesBond = ExpensesBond::find($id);

        if (!$expensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $expensesBond->delete(); // حذف الطلب
        
        // إذا كان سند تكاليف فاتورة شراء.. معالجةاسعار التكلفة لكل منتج
        if ($expensesBond->purchase_invoice_id)
            $this->handlePurchaseInvoiceProductsCosts($expensesBond->purchase_invoice_id);

        if ($expensesBond) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب بنجاح
        }
    }

    /**
     * عرض الطلبات المحذوفة
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedExpensesBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        $query = ExpensesBond::with([
            'box',
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'statement',
        ]);

        if ($searchCode || $searchDate || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }
        $expensesBonds = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($expensesBonds, MessageConstants::INDEX_SUCCESS, 200); // إرجاع استجابة نجاح بعد عرض الطلبات المحذوفة
    }

    /**
     * استعادة الطلب المحذوف
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $expensesBond = ExpensesBond::onlyTrashed()->find($id);

        if (!$expensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $expensesBond->restore(); // استعادة الطلب المحذوف

        // إذا كان سند تكاليف فاتورة شراء.. معالجةاسعار التكلفة لكل منتج
        if ($expensesBond->purchase_invoice_id)
            $this->handlePurchaseInvoiceProductsCosts($expensesBond->purchase_invoice_id);

        return $this->apiResponse($expensesBond, MessageConstants::RESTORE_SUCCESS, 200); // إرجاع استجابة نجاح بعد استعادة الطلب بنجاح
    }

    /**
     * حذف الطلب نهائيًا
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $expensesBond = ExpensesBond::withTrashed()->find($id);

        if (!$expensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $expensesBond->forceDelete(); // حذف الطلب نهائيًا

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب نهائيًا
    }

    /**
     * يقوم هذا الدالة بتوليد وتنزيل ملف PDF لتفاصيل الطلب.
     * 
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function downloadPdf($id)
    {
        // استرجاع الطلب 
        $expensesBond = ExpensesBond::find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$expensesBond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/bonds/expenses/details/' . $expensesBond->id);

        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $data = [
            'expensesBond' => $expensesBond,
            'qrCode' => $qrCode,
        ];

        $html = view('pdf.expensesBond', $data)->render();
        $pdf = $this->pdf($html, 'expenses_Bond');
        return $pdf;
    }
}
