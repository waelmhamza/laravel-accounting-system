<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\ExpensesBondsReportExport;
use App\Http\Controllers\Controller;
use App\Models\Box;
use App\Models\Category;
use App\Models\Currency;
use App\Models\ExpensesBond;
use App\Models\Statement;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Validator;
use PDF;

class ExpensesReportController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Expenses Report', ['only' =>
        ['resourceData', 'requestValidator', 'expensesReport', 'getReportData', 'pdfexpensesReport', 'excelExpensesReport']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'data_currency_id' => 'nullable|exists:currencies,id',
            'box_id' => 'nullable|exists:boxes,id',
            'category_id' => 'nullable|exists:categories,id',
            'statement_id' => 'nullable|exists:statements,id',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
            'money_in_words' => 'nullable|string|max:255'
        ]);
    }

    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->query('branch_id');

        $currencies = Currency::get();
        $boxes = Box::with(['currency','bank'])
        ->when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })
        ->get();
        $categories = Category::get();
        $statements = Statement::get();

        $data = [
            'currencies' => $currencies,
            'boxes' => $boxes,
            'statements' => $statements,
            'categories' => $categories,
        ];
        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * عرض تقرير المصاريف بناءً على معايير البحث.
     *
     * تقوم هذه الطريقة بعرض تقرير للمصاريف بناءً على معايير البحث المحددة في الطلب، مثل العملة، الفئة، البيان، الصندوق، والتاريخ.
     * يتم أيضًا تحويل المبلغ إلى عملة التقرير إذا كانت مختلفة عن عملة البيانات.
     *
     * @param \Illuminate\Http\Request $request بيانات الطلب التي تحتوي على معايير البحث مثل معرف العملة، معرف الفئة، معرف البيان، معرف الصندوق، والتاريخ.
     * @return \Illuminate\Http\Response استجابة تحتوي على تقرير المصاريف أو رسالة خطأ إذا فشل التحقق.
     */
    public function expensesReport(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->input('branch_id');

        // التحقق من صحة البيانات الواردة
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استخراج معايير البحث من الطلب
        $searchDataCurrency = $request->input('data_currency_id');
        $searchReportsCurrency = $request->input('report_currency_id');
        $searchCategory = $request->input('category_id');
        $searchStatement = $request->input('statement_id');
        $searchBox = $request->input('box_id');
        $searchFromDate = $request->input('from_date');
        $searchToDate = $request->input('to_date');

        // إنشاء استعلام للمصاريف باستخدام العلاقات المرتبطة
        $query = ExpensesBond::with([
            'box',
            'currency',
            'branch',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'statement',
        ]);

        // إضافة شروط البحث إلى الاستعلام
        if (!empty($searchStatement)) {
            $query->where('statement_id', $searchStatement);
        }

        if (!empty($searchCategory)) {
            $query->where('category_id', $searchCategory);
        }

        if (!empty($searchBox)) {
            $query->where('box_id', $searchBox);
        }

        if (!empty($searchFromDate) && !empty($searchToDate)) {
            $query->whereBetween('date', [$searchFromDate, $searchToDate]);
        }

        if (!empty($searchDataCurrency)) {
            $query->where('currency_id', $searchDataCurrency);
        }

        if (!empty($branchId)) {
            $query->where('branch_id', $branchId);
        }

        // استرجاع السندات المصاريف وترتيبها حسب التاريخ
        $expensesBonds = $query->orderBy('date', 'ASC')->get(['id', 'date', 'code', 'currency_id', 'category_id', 'amount', 'box_id', 'statement_id']);
        $totalAmount = 0;

        // تحويل المبالغ إلى عملة التقرير وحساب المجموع الكلي
        foreach ($expensesBonds as $bond) {
            $bond['name'] = 'سند مصروف';
            $ans = $this->convertBondCurrency($bond, 'ExpensesBond', $searchReportsCurrency);
            $bond->amount = $ans;
            $totalAmount += $ans;
        }

        // إعداد البيانات للإرجاع
        $data = [
            'expensesBonds' => $expensesBonds,
            'totalAmount' => $totalAmount,
        ];

        // إرجاع استجابة تحتوي على تقرير المصاريف
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }


    public function getReportData($request)
    {
        // تحقق من صحة البيانات المُدخلة باستخدام الفحص الذي تم تنفيذه بواسطة الدالة requestValidator
        $validator = $this->requestValidator($request);

        // في حالة فشل الفحص، قم بإرجاع استجابة خطأ وأي أخطاء تم العثور عليها
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $searchDataCurrency = $request->input('data_currency_id');
        $searchReportsCurrency = $request->input('report_currency_id');
        $searchCategory = $request->input('category_id');
        $searchStatement = $request->input('statement_id');
        $searchBox = $request->input('box_id');


        $response = $this->expensesReport($request);
        $content = $response->getOriginalContent();

        if ($content['data'] == null) {
            return  $data = [];
        }

        // تنسيق البيانات للإعداد للإرجاع
        return  $data = [
            'dataCurrency' => Currency::find($searchDataCurrency)->name ?? null,
            'reportCurrency' => Currency::find($searchReportsCurrency)->name,
            'box' => Box::find($searchBox)->name ?? null,
            'category' => Category::find($searchCategory)->name ?? null,
            'statement' => Statement::find($searchStatement)->name ?? null,
            'fromDate' => $request->input('from_date'),
            'toDate' => $request->input('to_date'),
            'expensesBonds' => $content['data']['expensesBonds'],
            'totalAmount' => $content['data']['totalAmount'],
        ];
    }

    public function pdfexpensesReport(Request $request)
    {
        $data = $this->getReportData($request);

        if (!$data) {
            return $this->apiResponse(null, 'لا يوجد بيانات! تحقق من الفلترة او من البيانات', 400);
        }
        $data['moneyInWords'] = $request->input('money_in_words');
        $html = view('pdf.reports.expensesBondsReport', $data)->render();
        $pdf = $this->pdf($html, 'expenses_report_');
        return $pdf;
    }

    public function excelExpensesReport(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $data = $this->getReportData($request);

        if (!$data) {
            return $this->apiResponse(null, 'لا يوجد بيانات! تحقق من الفلترة او من البيانات', 400);
        }
        return Excel::download(new ExpensesBondsReportExport($data), 'expenses_bonds_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
    
}
