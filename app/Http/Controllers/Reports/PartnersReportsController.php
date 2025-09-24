<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\MoneyTransfersReportExport;
use App\Exports\Reports\PartnersProfitAndLossReportExport;
use App\Exports\Reports\PartnersTradeBalanceReportExport;
use App\Exports\Reports\PartnersTrialBalanceReportExport;
use App\Exports\Reports\PersonalExpensesReportExport;
use App\Exports\Reports\TrialBalanceReportExport;
use App\Http\Controllers\Controller;
use App\Models\Box;
use App\Models\Category;
use App\Models\Currency;
use App\Models\FirstTermInvoice;
use App\Models\Partner;
use App\Models\PersonalExpensesBond;
use App\Models\PriceType;
use App\Models\SaleInvoice;
use App\Models\User;
use App\Models\UserMoneyTransferBond;
use App\Traits\ApiResponseTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Validator;
use PDF;

use App\Http\Controllers\Reports\TradeController;
use App\Models\PartnersExpensesBond;

class PartnersReportsController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Partners Trial Balance Report', ['only' => ['trialBalanceReport', 'getTrialBalanceReportData', 'trialBalanceReportPdf', 'trialBalanceReportExcel']]);
        $this->middleware('permission:Reports Partners Trade Report', ['only' => ['tradeBalanceReport', 'getTradeBalanceReportData', 'tradeBalanceReportPdf', 'tradeBalanceReportExcel']]);
        $this->middleware('permission:Reports Partners Profit And Loss Report', ['only' => ['profitAndLossReport', 'getprofitAndLossReportData', 'profitAndLossReportPdf', 'profitAndLossReportExcel']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'data_currency_id' => 'nullable|exists:currencies,id',
            'category_id' => 'required|exists:categories,id',
            'price_type_id' => 'required|exists:price_types,id',
        ]);
    }

    public function resourceData()
    {
        $currencies = Currency::get();
        $categories = Category::get();
        $priceTypes = PriceType::get();
        $data = [
            'currencies' => $currencies,
            'categories' => $categories,
            'priceTypes' => $priceTypes
        ];
        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    ////////// ميزانية الشركاء //////////

    /**
     * الحصول على تقرير ميزان المراجعة وحساب حصة كل شريك.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function trialBalanceReport(Request $request)
    {
        // تحقق من صحة الطلب
        $validator = $this->requestValidator($request);

        // إذا فشل التحقق من صحة الطلب، قم بإرجاع الاستجابة بالخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استدعاء تقرير ميزان المراجعة
        $trialBalanceReportController = new TrialBalanceReportController();
        $ans = $trialBalanceReportController->report($request);
        $originalData = $ans->getOriginalContent();
        $trialBalance = $originalData['data'];

        // الحصول على الفئة المطلوبة وفئاتها الفرعية
        $category = Category::find($request->input('category_id'));
        $childCategoriesIDs = $category->allChildren()->pluck('id')->toArray();
        $childCategoriesIDs[] = $request->input('category_id');

        // الحصول على الشركاء الذين ينتمون إلى الفئات المطلوبة
        $partners = Partner::whereIn('category_id', $childCategoriesIDs)->get();

        // حساب حصة كل شريك بناءً على الفرق في ميزان المراجعة ونسبة الشراكة الخاصة به مع مسحوباته و كم تبقى له
        foreach ($partners as $partner) {
            $partner->share = $trialBalance['difference'] * ($partner->percent_discount / 100);
            
            $partnerBonds = PartnersExpensesBond::where('partner_id', $partner->id)->get();

            $partner->expenses = 0;
            foreach ($partnerBonds as $bond) {
                $partner->expenses += $this->convertBondCurrency($bond, 'PartnersExpensesBond', $request['report_currency_id']);
            }
            $partner->available_expenses_amount = $partner->share - $partner->expenses;
        }

        // إعداد البيانات للاستجابة
        $data = [
            'debtor' => $trialBalance['debtor'], // المدين
            'lender' => $trialBalance['lender'], // الدائن
            'difference' => $trialBalance['difference'], // الفرق
            'partners' => $partners // الشركاء
        ];

        // إرجاع الاستجابة النهائية مع البيانات
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * الحصول على بيانات تقرير ميزان المراجعة.
     *
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function getTrialBalanceReportData(Request $request)
    {
        // الحصول على تقرير ميزان المراجعة
        $response = $this->trialBalanceReport($request);
        $content = $response->getOriginalContent();

        // تجهيز وإعداد بيانات التقرير للعرض
        return [
            'report_currency' => Currency::find($request->input('report_currency_id'))->name, // العملة المستخدمة في التقرير
            'data_currency' => Currency::find($request->input('data_currency_id'))->name ?? null, // العملة المستخدمة في البيانات
            'category' => Category::find($request->input('category_id'))->name ?? null, // الفئة المحددة
            'price_type' => PriceType::find($request->input('price_type_id'))->name, // نوع السعر
            'data' => $content['data'] // بيانات ميزان المراجعة
        ];
    }

    /**
     * توليد تقرير ميزان المراجعة بصيغة PDF.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response|\Illuminate\Contracts\View\View
     */
    public function trialBalanceReportPdf(Request $request)
    {
        // التحقق من صحة الطلب
        $validator = $this->requestValidator($request);

        // إذا فشل التحقق من صحة الطلب، قم بإرجاع الاستجابة بالخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على بيانات التقرير
        $data = $this->getTrialBalanceReportData($request);

        // إنشاء صفحة HTML لتوليد ملف PDF
        $html = view('pdf.reports.partnersTrialBalanceReport', $data)->render();
        $pdf = $this->pdf($html, 'partners_trial_balance_report_');
        return $pdf;
    }

    /**
     * توليد تقرير ميزان المراجعة بصيغة Excel.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function trialBalanceReportExcel(Request $request)
    {
        // التحقق من صحة الطلب
        $validator = $this->requestValidator($request);

        // إذا فشل التحقق من صحة الطلب، قم بإرجاع الاستجابة بالخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على بيانات التقرير
        $data = $this->getTrialBalanceReportData($request);

        // تنزيل ملف Excel لتقرير ميزان المراجعة
        return Excel::download(new PartnersTrialBalanceReportExport($data), 'partners_trial_balance_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }


    ////////// متاجرة الشركاء //////////
    /**
     * الحصول على تقرير المتاجرة وحساب حصة كل شريك.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function tradeBalanceReport(Request $request)
    {
        // تحقق من صحة الطلب
        $validator = $this->requestValidator($request);

        // إذا فشل التحقق من صحة الطلب، قم بإرجاع الاستجابة بالخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على الفئة المطلوبة وفئاتها الفرعية
        $category = Category::find($request->input('category_id'));
        $childCategoriesIDs = $category->allChildren()->pluck('id')->toArray();
        $childCategoriesIDs[] = $request->input('category_id');

        // الحصول على الشركاء الذين ينتمون إلى الفئات المطلوبة
        $partners = Partner::whereIn('category_id', $childCategoriesIDs)->get();

        // استدعاء تقرير التجارة
        $TradeController = new TradeController();
        $ans = $TradeController->totalTrade($request);
        $TradeControllerOriginal = $ans->getOriginalContent();
        $totalTrade = $TradeControllerOriginal['data'];

        // حساب حصة كل شريك بناءً على إجمالي التجارة ونسبة الشراكة الخاصة به
        foreach ($partners as $partner) {
            $partner['share'] = ($partner->percent_discount / 100) * $totalTrade['total'];

            $partnerBonds = PartnersExpensesBond::where('partner_id', $partner->id)->get();

            $partner->expenses = 0;
            foreach ($partnerBonds as $bond) {
                $partner->expenses += $this->convertBondCurrency($bond, 'PartnersExpensesBond', $request['report_currency_id']);
            }
            $partner->available_expenses_amount = $partner->share - $partner->expenses;
        }

        // إعداد البيانات للاستجابة
        $data = [
            'debtor' => $totalTrade['debtor'], // المدين
            'lender' => $totalTrade['lender'], // الدائن
            'totalDebtor' => $totalTrade['totalDebtor'], // إجمالي المدين
            'totalLender' => $totalTrade['totalLender'], // إجمالي الدائن
            'total' => $totalTrade['total'], // الإجمالي
            'last_term_products' => $totalTrade['last_term_products'], // منتجات الفترة الأخيرة
            'partners' => $partners // الشركاء
        ];

        // إرجاع الاستجابة النهائية مع البيانات
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * الحصول على بيانات تقرير المتاجرة.
     *
     * @param \Illuminate\Http\Request $request
     * @return array|\Illuminate\Http\JsonResponse
     */
    public function getTradeBalanceReportData($request)
    {
        // تحقق من صحة الطلب
        $validator = $this->requestValidator($request);

        // إذا فشل التحقق من صحة الطلب، قم بإرجاع الاستجابة بالخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على تقرير المتاجرة
        $response = $this->tradeBalanceReport($request);
        $content = $response->getOriginalContent();

        // تجهيز وإعداد بيانات التقرير للعرض
        return [
            'reportCurrency' => Currency::find($request->input('report_currency_id'))->name, // العملة المستخدمة في التقرير
            'dataCurrency' => Currency::find($request->input('data_currency_id'))->name ?? null, // العملة المستخدمة في البيانات
            'category' => Category::find($request->input('category_id'))->name ?? null, // الفئة المحددة
            'priceType' => PriceType::find($request->input('price_type_id'))->name, // نوع السعر
            'debtor' => $content['data']['debtor'], // المدين
            'lender' => $content['data']['lender'], // الدائن
            'totalDebtor' => $content['data']['totalDebtor'], // إجمالي المدين
            'totalLender' => $content['data']['totalLender'], // إجمالي الدائن
            'total' => $content['data']['total'], // الإجمالي
            'last_term_products' => $content['data']['last_term_products'], // منتجات الفترة الأخيرة
            'partners' => $content['data']['partners'], // الشركاء
        ];
    }

    /**
     * توليد تقرير المتاجرة بصيغة PDF.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response|\Illuminate\Contracts\View\View
     */
    public function tradeBalanceReportPdf(Request $request)
    {
        // التحقق من صحة الطلب
        $validator = $this->requestValidator($request);

        // إذا فشل التحقق من صحة الطلب، قم بإرجاع الاستجابة بالخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على بيانات التقرير
        $data = $this->getTradeBalanceReportData($request);

        // إنشاء صفحة HTML لتوليد ملف PDF
        $html = view('pdf.reports.partnersTradeBalanceReport', $data)->render();
        $pdf = $this->pdf($html, 'partners_Trade_Balance_Report');
        return $pdf;
    }

    /**
     * توليد تقرير المتاجرة بصيغة Excel.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function tradeBalanceReportExcel(Request $request)
    {
        // التحقق من صحة الطلب
        $validator = $this->requestValidator($request);

        // إذا فشل التحقق من صحة الطلب، قم بإرجاع الاستجابة بالخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على بيانات التقرير
        $data = $this->getTradeBalanceReportData($request);

        // تنزيل ملف Excel لتقرير المتاجرة
        return Excel::download(new PartnersTradeBalanceReportExport($data), 'partners_Trade_Balance_Report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    ////////// أرباح و خسائر الشركاء //////////
    /**
     * الحصول على تقرير الأرباح و الخسائر وحساب حصة كل شريك.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function profitAndLossReport(Request $request)
    {
        // تحقق من صحة الطلب
        $validator = $this->requestValidator($request);

        // إذا فشل التحقق من صحة الطلب، قم بإرجاع الاستجابة بالخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $request['invoices_currency_id'] = $request->data_currency_id;
        unset($request['data_currency_id']);

        // استدعاء تقرير الأرباح و الخسائر
        $profitAndLossReportController = new ProfitAndLossReportController();
        $ans = $profitAndLossReportController->ProfitAndLossReport($request);
        $originalData = $ans->getOriginalContent();
        $profitAndLoss = $originalData['data'];

        // الحصول على الفئة المطلوبة وفئاتها الفرعية
        $category = Category::find($request->input('category_id'));
        $childCategoriesIDs = $category->allChildren()->pluck('id')->toArray();
        $childCategoriesIDs[] = $request->input('category_id');

        // الحصول على الشركاء الذين ينتمون إلى الفئات المطلوبة
        $partners = Partner::whereIn('category_id', $childCategoriesIDs)->get();

        // حساب حصة كل شريك بناءً على إجمالي الأرباح و الخسائر ونسبة الشراكة الخاصة به مع مسحوباته و كم تبقى له
        foreach ($partners as $partner) {
            $partner->share = $profitAndLoss['total'] * ($partner->percent_discount / 100);

            $partnerBonds = PartnersExpensesBond::where('partner_id', $partner->id)->get();

            $partner->expenses = 0;
            foreach ($partnerBonds as $bond) {
                $partner->expenses += $this->convertBondCurrency($bond, 'PartnersExpensesBond', $request['report_currency_id']);
            }
            $partner->available_expenses_amount = $partner->share - $partner->expenses;
        }

        // إعداد البيانات للاستجابة
        $data = [
            'debtor' => $profitAndLoss['debtor'], // المدين
            'lender' => $profitAndLoss['lender'], // الدائن
            'totalDebtor' => $profitAndLoss['totalDebtor'], // إجمالي المدين
            'totalLender' => $profitAndLoss['totalLender'], // إجمالي الدائن
            'total' => $profitAndLoss['total'], // الإجمالي
            'partners' => $partners // الشركاء
        ];

        // إرجاع الاستجابة النهائية مع البيانات
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * الحصول على بيانات تقرير الأرباح و الخسائر.
     *
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function getprofitAndLossReportData(Request $request)
    {
        // الحصول على تقرير الأرباح و الخسائر
        $response = $this->profitAndLossReport($request);
        $content = $response->getOriginalContent();

        // تجهيز وإعداد بيانات التقرير للعرض
        return [
            'report_currency' => Currency::find($request->input('report_currency_id'))->name, // العملة المستخدمة في التقرير
            'data_currency' => Currency::find($request->input('data_currency_id'))->name ?? null, // العملة المستخدمة في البيانات
            'category' => Category::find($request->input('category_id'))->name ?? null, // الفئة المحددة
            'price_type' => PriceType::find($request->input('price_type_id'))->name, // نوع السعر
            'data' => $content['data'] // بيانات الأرباح و الخسائر
        ];
    }

    /**
     * توليد تقرير الأرباح و الخسائر بصيغة PDF.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response|\Illuminate\Contracts\View\View
     */
    public function profitAndLossReportPdf(Request $request)
    {
        // التحقق من صحة الطلب
        $validator = $this->requestValidator($request);

        // إذا فشل التحقق من صحة الطلب، قم بإرجاع الاستجابة بالخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على بيانات التقرير
        $data = $this->getprofitAndLossReportData($request);

        // إنشاء صفحة HTML لتوليد ملف PDF
        $html = view('pdf.reports.partnersProfitAndLossReport', $data)->render();
        $pdf = $this->pdf($html, 'partners_profit_and_loss_report_');
        return $pdf;
    }

    /**
     * توليد تقرير الأرباح و الخسائر بصيغة Excel.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function profitAndLossReportExcel(Request $request)
    {
        // التحقق من صحة الطلب
        $validator = $this->requestValidator($request);

        // إذا فشل التحقق من صحة الطلب، قم بإرجاع الاستجابة بالخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على بيانات التقرير
        $data = $this->getprofitAndLossReportData($request);

        // تنزيل ملف Excel لتقرير الأرباح والخسائر
        return Excel::download(new PartnersProfitAndLossReportExport($data), 'partners_profit_and_loss_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}

