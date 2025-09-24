<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\ProfitAndLossReportExport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Currency;
use App\Models\PriceType;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ReportTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PDF;
use Maatwebsite\Excel\Facades\Excel;
class ProfitAndLossReportController extends Controller
{
    use ApiResponseTrait, ReportTrait, resourceDataTrait, InvoicesTrait ,ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Profit And Loss Report', ['only' => ['resourceData', 'requestValidator', 'ProfitAndLossReport', 'getReportData', 'pdfProfitAndLossReport', 'excelProfitAndLossReport']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'invoices_currency_id' => 'nullable|exists:currencies,id',
            'category_id' => 'nullable|exists:categories,id',
            'price_type_id' => 'required|exists:price_types,id',

        ]);
    }

    public function resourceData()
    {
        $currencies = Currency::get();
        $categories = Category::get();
        $PriceTypes = PriceType::get();

        $data = [
            'currencies' => $currencies,
            'categories' => $categories,
            'PriceTypes' => $PriceTypes,

        ];

        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * إنشاء تقرير الربح والخسارة.
     *
     * هذا التابع يقوم بإنشاء تقرير الربح والخسارة باستخدام البيانات المرسلة مع الطلب.
     * يتم التحقق من صحة البيانات باستخدام محدد الصحة الموجود في التطبيق.
     * يتم استخدام تحكم "TradeController" لحساب إجمالي التجارة والمبيعات والمشتريات.
     * يتم استخدام تحكم "SalesReportController" لحساب إجمالي الحسومات المحصلة والحسومات الممنوحة.
     * يتم استخدام تحكم "ExpensesReportController" لحساب إجمالي المصروفات.
     * يتم حساب إجمالي المدين والدائن والربح/الخسارة الإجمالي.
     *
     * @param  Illuminate\Http\Request  $request  البيانات المرسلة مع الطلب.
     * @return mixed  بيانات تقرير الربح والخسارة، وكذلك حالة الاستجابة.
     */
    public function ProfitAndLossReport(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $request['data_currency_id'] = $request->invoices_currency_id;

        $tradeReport = new TradeController();
        $tradeReport = $tradeReport->totalTrade($request);
        $tradeReport = $tradeReport->getOriginalContent();


        $request['sales_type'] = 1;
        $gainDiscountBonds = new SalesReportController();
        $gainDiscountBonds = $gainDiscountBonds->total($request);
        $gainDiscountBonds = $gainDiscountBonds->getOriginalContent();

        $request['sales_type'] = 2;
        $GivenDiscountBonds = new SalesReportController();
        $GivenDiscountBonds = $GivenDiscountBonds->total($request);
        $GivenDiscountBonds = $GivenDiscountBonds->getOriginalContent();

        $ExpensesReport = new ExpensesReportController();
        $ExpensesReport = $ExpensesReport->expensesReport($request);
        $ExpensesReport = $ExpensesReport->getOriginalContent();
        if ($ExpensesReport['data'] == null) {
            $ExpensesReport['data']['totalAmount'] = 0;
        }

        $tradeReport['data']['debtor']['GivenDiscountBonds'] = $GivenDiscountBonds['data']['totalAmount'];
        $tradeReport['data']['lender']['gainDiscountBonds'] = $gainDiscountBonds['data']['totalAmount'];
        $tradeReport['data']['debtor']['ExpensesReport'] = $ExpensesReport['data']['totalAmount'];

        $totalDebtor = 0;
        $totalLender = 0;
        foreach ($tradeReport['data']['debtor'] as $debtor) {
            $totalDebtor+=$debtor;
        }
        foreach ($tradeReport['data']['lender'] as $lender) {
            $totalLender += $lender;
        }
        $data = [
            'debtor' => $tradeReport['data']['debtor'],
            'lender' => $tradeReport['data']['lender'],
            'totalDebtor' => $totalDebtor,
            'totalLender' => $totalLender,
            'total' => $totalDebtor - $totalLender,

        ];
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getReportData(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $response = $this->ProfitAndLossReport($request);
        $content = $response->getOriginalContent();

        $data = [
            'dataCurrency' => Currency::find($request->invoices_currency_id)->name ?? null,
            'reportCurrency' => Currency::find($request->report_currency_id)->name ?? null,
            'category' => Category::find($request->category_id)->name ?? null,
            'priceType' => PriceType::find($request->price_type_id)->name ?? null,
            'debtor' => $content['data']['debtor'],
            'lender' => $content['data']['lender'],
            'totalDebtor' => $content['data']['totalDebtor'],
            'totalLender' => $content['data']['totalLender'],
            'total' => $content['data']['total'],
        ];
        return $data;
    }

    public function pdfProfitAndLossReport(Request $request)
    {
        $data = $this->getReportData($request);
        // return $data;

        // $pdf = PDF::loadView('pdf.Reports.profitAndLossReport', $data);

        // // توليد اسم الملف المناسب للتنزيل
        // $filename = 'profit_and_loss_report' . now()->format('Y-m-d_H-i-s') . '.pdf';

        // // تنزيل الملف PDF
        // return $pdf->download($filename);

        $html = view('pdf.reports.profitAndLossReport', $data)->render();
        $pdf = $this->pdf($html, 'profit_and_loss_report');
        return $pdf;
    }

    public function excelProfitAndLossReport(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $data = $this->getReportData($request);


        return Excel::download(new ProfitAndLossReportExport($data), 'profit_and_loss_report' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
