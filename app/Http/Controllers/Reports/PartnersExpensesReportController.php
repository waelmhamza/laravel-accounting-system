<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\partnersExpensesReportExport;
use App\Http\Controllers\Controller;
use App\Models\Box;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Partner;
use App\Models\PartnersExpensesBond;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Validator;
use PDF;
class PartnersExpensesReportController extends Controller
{
    use ApiResponseTrait, resourceDataTrait ,ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Partners Expenses Report', ['only' =>
        ['resourceData', 'requestValidator', 'partnersExpensesReport', 'getReportData', 'pdfPartnersExpensesReport', 'excelPartnersExpensesReport']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'data_currency_id' => 'nullable|exists:currencies,id',
            'box_id' => 'nullable|exists:boxes,id',
            'category_id' => 'nullable|exists:categories,id',
            'partner_id' => 'nullable|exists:partners,id',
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
        })->get();
        $categories = Category::get();
        $partners = Partner::get();

        $data = [
            'currencies' => $currencies,
            'boxes' => $boxes,
            'partners' => $partners,
            'categories' => $categories,
        ];
        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * إنشاء تقرير عن مصاريف الشركاء بناءً على الفلاتر المحددة.
     *
     * يستخدم هذا التابع لإنشاء تقرير يتضمن مصاريف الشركاء بناءً على الفلاتر المحددة في الطلب، مثل العملة والتصنيف والشريك والصندوق والتواريخ.
     *
     * @param  Illuminate\Http\Request  $request  البيانات المرسلة مع الطلب.
     * @return mixed  بيانات التقرير عن مصاريف الشركاء، وكذلك حالة الاستجابة.
     */
    public function partnersExpensesReport(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->input('branch_id');

        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $searchDataCurrency = $request->input('data_currency_id');
        $searchReportsCurrency = $request->input('report_currency_id');
        $searchCategory = $request->input('category_id');
        $searchPartner = $request->input('partner_id');
        $searchBox = $request->input('box_id');
        $searchFromDate = $request->input('from_date');
        $searchToDate = $request->input('to_date');


        $query = PartnersExpensesBond::with([
            'box',
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'partner',
        ]);

        if (!empty($searchPartner)) {
            $query->where('partner_id', $searchPartner);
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

        $PartnersExpensesBonds = $query->orderBy('date', 'ASC')->get(['id', 'date', 'code', 'currency_id', 'category_id', 'amount', 'box_id', 'partner_id']);
        $totalAmount = 0;
        // return $PartnersExpensesBonds;
        foreach ($PartnersExpensesBonds as $bond) {
            $bond['name'] = 'سند مسحوبات الشركاء';
            $ans = $this->convertBondCurrency($bond, 'PartnersExpensesBond', $searchReportsCurrency);
            $bond->amount = $ans;

            $totalAmount += $ans;
        }

        $data = [
            'PartnersExpenses' => $PartnersExpensesBonds,
            'totalAmount' => $totalAmount,
        ];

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
        $searchPartner = $request->input('partner_id');
        $searchBox = $request->input('box_id');


        $response = $this->partnersExpensesReport($request);
        $content = $response->getOriginalContent();
    //    dd($content);


        // تنسيق البيانات للإعداد للإرجاع
        return  $data = [
            'dataCurrency' => Currency::find($searchDataCurrency)->name ?? null,
            'reportCurrency' => Currency::find($searchReportsCurrency)->name,
            'box' => Box::find($searchBox)->name ?? null,
            'category' => Category::find($searchCategory)->name ?? null,
            'partner' => Partner::find($searchPartner)->name ?? null,
            'fromDate' => $request->input('from_date'),
            'toDate' => $request->input('to_date'),
            'PartnersExpenses' => $content['data']['PartnersExpenses'] ?? null,
            'totalAmount' => $content['data']['totalAmount'] ?? null,
        ];
    }

    public function pdfPartnersExpensesReport(Request $request)
    {
        $data = $this->getReportData($request);
        $data['moneyInWords'] = $request->input('money_in_words');
        $html = view('pdf.reports.partnersExpensesReport', $data)->render();
        $pdf = $this->pdf($html, 'partners_expenses_report_');
        return $pdf;
    }

    public function excelPartnersExpensesReport(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $data = $this->getReportData($request);
        if (!$data) {
            return $this->apiResponse(null, 'لا يوجد بيانات! تحقق من الفلترة او من البيانات', 400);
        }
        return Excel::download(new partnersExpensesReportExport($data), 'partners_expenses_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
