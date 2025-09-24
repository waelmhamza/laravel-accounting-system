<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\MoneyTransfersReportExport;
use App\Exports\Reports\PersonalExpensesReportExport;
use App\Exports\Reports\TrialBalanceReportExport;
use App\Http\Controllers\Controller;
use App\Models\Box;
use App\Models\Category;
use App\Models\Currency;
use App\Models\DifferenceBond;
use App\Models\FirstTermInvoice;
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

class TrialBalanceReportController extends Controller
{
    use ApiResponseTrait, resourceDataTrait,ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Trial Balance Report', ['only' => ['report', 'reportPdf', 'reportExcel']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'data_currency_id' => 'nullable|exists:currencies,id',
            'category_id' => 'nullable|exists:categories,id',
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

    /**
     * دالة لإنشاء تقرير شامل للمدين والدائن بناءً على معايير الاستعلام.
     *
     * @param \Illuminate\Http\Request $request طلب المستخدم مع معايير التقرير
     * @return \Illuminate\Http\JsonResponse استجابة API تحتوي على بيانات التقرير الشاملة
     */
    public function report(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $totalDebtor = 0; // إجمالي المدين
        $totalLender = 0; // إجمالي الدائن
        $debtor = [];
        $lender = [];


        //// الزبائن ////
        $request['customers_currency_id'] = $request->data_currency_id;
        $customersController = new CustomersReportController();
        $customersController = $customersController->totalCustomers($request);
        $customers = $customersController->getOriginalContent();
        if ($customers['data']['total_balance'] > 0) {
            $totalDebtor += $customers['data']['total_balance'];
            $debtor['customers'] = $customers['data'];
        } else {
            $customers['data']['total_balance'] *= -1;
            $totalLender += $customers['data']['total_balance'];
            $lender['customers'] = $customers['data'];
        }

        //// الموردين ////
        $request['suppliers_currency_id'] = $request->data_currency_id;
        $suppliersController = new SuppliersReportsController();
        $suppliersController = $suppliersController->totalSuppliers($request);
        $suppliers = $suppliersController->getOriginalContent();
        if ($suppliers['data']['total_balance'] > 0) {
            $totalDebtor += $suppliers['data']['total_balance'];
            $debtor['suppliers'] = $suppliers['data'];
        } else {
            $suppliers['data']['total_balance'] *= -1;
            $totalLender += $suppliers['data']['total_balance'];
            $lender['suppliers'] = $suppliers['data'];
        }
        
        
        //// الصناديق ////
        $boxesQuery = Box::get();
        $boxes = [];
        $boxesBalances = 0;
        foreach($boxesQuery as $box)
        {
            $boxController = new BoxReportController();
            $request['box_id'] = $box->id;
            $boxController = $boxController->total($request);
            $boxControllerData = $boxController->getOriginalContent();
            $convertedBoxBalance = $this->convertBoxBalance($box->currency_id, $boxControllerData['data']['balance'], $request->input('report_currency_id'));
            $boxes[] = [
                'box_id' => $box->id,
                'box' => $box->name,
                'balance' => $convertedBoxBalance,
            ];
            $boxesBalances += $convertedBoxBalance; 
        }
        $boxes['boxes_balance'] = $boxesBalances;
        if($boxes['boxes_balance']>0){
            $totalDebtor += $boxes['boxes_balance'];
            $debtor['boxes'] = $boxes;
        }else{
            $boxes['boxes_balance'] *= -1;
            $totalLender += $boxes['boxes_balance'];
            $lender['boxes'] = $boxes;
        }

        unset($request['supplier_id'], $request['customer_id'], $request['box_id']);

        $request['invoices_currency_id'] = $request->data_currency_id;
        //يحسب اجمالي المشتريات
        $purchaseController = new PurchaseInvoiceReportController();
        $ans = $purchaseController->totalPurchaseInvoice($request);
        $purchaseControllerOriginal = $ans->getOriginalContent();
        $purchaseInvoices = $purchaseControllerOriginal['data'];
        $totalDebtor += $purchaseInvoices['totalNetPrice'];

        //يحسب اجمالي مرتجع المشتريات
        $returnpurchaseController = new ReturnPurchaseInvoiceReportController();
        $ans = $returnpurchaseController->totalReturnPurchaseInvoice($request);
        $returnPurchaseControllerOriginal = $ans->getOriginalContent();
        $returnPurchaseInvoice = $returnPurchaseControllerOriginal['data'];
        $totalLender += $returnPurchaseInvoice['totalNetPrice'];
        
        //يحسب اجمالي المبيعات
        $saleController = new SaleInvoiceReportController();
        $ans = $saleController->totalSaleInvoice($request);
        $saleControllerOriginal = $ans->getOriginalContent();
        $saleInvoices = $saleControllerOriginal['data'];
        $totalLender += $saleInvoices['totalNetPrice'];


        //يحسب اجمالي مرتجع المبيعات
        $returnsaleController = new ReturnSaleInvoiceReportController();
        $ans = $returnsaleController->totalReturnSaleInvoice($request);
        $returnSaleControllerOriginal = $ans->getOriginalContent();
        $returnSaleInvoices = $returnSaleControllerOriginal['data'];
        $totalDebtor += $returnSaleInvoices['totalNetPrice'];

        ////بضاعة اول مدة
        $firstTermQuery = FirstTermInvoice::with([
            'currency' => function ($q) {
                $q->select('id', 'name');
            }
        ]);

        if (!empty($request->input('data_currency_id'))) {
            $firstTermQuery->where('currency_id', $request->input('data_currency_id'));
        }
        $firstTermsQuery = $firstTermQuery->orderBy('date', 'ASC')->select('id', 'code', 'date', 'currency_id', 'total_net_price')->get();
        $firstTermsTotal = 0;
        $firstTermInvoices = [];
        foreach ($firstTermsQuery as $invoice) {
            $invoiceTotal = $this->convertInvoiceCurrency($invoice, 'FirstTermInvoice', $request->input('report_currency_id'));
            $firstTermsTotal += $invoiceTotal;
            $firstTermInvoices[] = $invoice;
        }
        $firstTermInvoices['first_term_invoices_balance'] = $firstTermsTotal;
        $totalDebtor += $firstTermInvoices['first_term_invoices_balance'];

        //// مسحوبات شخصية ////
        $users = User::whereHas('personalExpensesBond')->get();
        $personalExpensesTotal = 0;
        $personalExpensesBonds = [];
        foreach($users as $user)
        {
            $request['person_id'] = $user->id;
            $personalExpensesController = new PersonalExpensesReportController();
            $personalExpensesController = $personalExpensesController->PersonalExpensesReport($request);
            $personalExpensesData = $personalExpensesController->getOriginalContent();
            $userBonds = $personalExpensesData['data']['PersonalExpensesBonds'];
            foreach($userBonds as $bond){
                $personalExpensesBonds[] = $bond;
                $personalExpensesTotal += $bond['amount'];
            }
        }
        $personalExpensesBonds['personal_expenses_balance'] = $personalExpensesTotal;
        $totalDebtor += $personalExpensesBonds['personal_expenses_balance'];


        //// سندات فرق حساب ////
        $differenceBondsQuery = DifferenceBond::query();
        if(!empty($request->data_currency_id)){
            $differenceBondsQuery->where('currency_id', $request->data_currency_id);
        }
        $differenceBonds = $differenceBondsQuery->get();
        $bondAmounts = 0;
        foreach ($differenceBonds as $Bond) {
            $bondAmounts += $this->convertBondCurrency($Bond, 'DifferenceBond', $request->report_currency_id);
        }
        if ($bondAmounts > 0) {
            $totalLender += $bondAmounts;
            $lender['difference_bonds'] = $bondAmounts;
        } else {
            $bondAmounts *= -1;
            $totalDebtor += $bondAmounts;
            $debtor['difference_bonds'] = $bondAmounts;
        }

        //// حسومات ممنوحة ////
        $request['sales_type'] = 2;
        $givenDiscountBonds = new SalesReportController();
        $givenDiscountBonds = $givenDiscountBonds->total($request);
        $givenDiscountBonds = $givenDiscountBonds->getOriginalContent();
        $totalDebtor += $givenDiscountBonds['data']['totalAmount'];

        //// حسومات مكتسبة ////
        $request['sales_type'] = 1;
        $gainDiscountBonds = new SalesReportController();
        $gainDiscountBonds = $gainDiscountBonds->total($request);
        $gainDiscountBonds = $gainDiscountBonds->getOriginalContent();
        $totalLender += $gainDiscountBonds['data']['totalAmount'];


        //// مصاريف مختلفة ////
        $ExpensesReport = new ExpensesReportController();
        $ExpensesReport = $ExpensesReport->expensesReport($request);
        $ExpensesReportData = $ExpensesReport->getOriginalContent();
        $totalDebtor += $ExpensesReportData['data']['totalAmount'];

        //// مصفوفة المدين ////
        $debtor += [
            'purchase_invoices' => $purchaseInvoices,
            'return_sale_invoices' => $returnSaleInvoices,
            'first_term_invoices' => $firstTermInvoices,
            'personal_expenses' => $personalExpensesBonds,
            'given_discounts' => $givenDiscountBonds['data'],
            'expenses' => $ExpensesReportData['data'],
            'total' => $totalDebtor
        ];

        //// مصفوفة الدائن ////
        $lender += [
            'return_purchase_invoices' => $returnPurchaseInvoice,
            'sale_invoices' => $saleInvoices,
            'gain_discounts' => $gainDiscountBonds['data'],
            'total' => $totalLender
        ];



        $data = [
            'debtor' => $debtor,
            'lender' => $lender,
            'difference' => $totalDebtor - $totalLender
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


        $response = $this->report($request);
        $content = $response->getOriginalContent();

        // تنسيق البيانات للإعداد للإرجاع
        return [
            'report_currency' => Currency::find($request->input('report_currency_id'))->name,
            'data_currency' => Currency::find($request->input('data_currency_id'))->name ?? null,
            'category' => Category::find($request->input('category_id'))->name ?? null,
            'price_type' => PriceType::find($request->input('price_type_id'))->name,
            'data' => $content['data']
        ];
    }

    public function reportPdf(Request $request)
    {
        $data = $this->getReportData($request);


        $html = view('pdf.reports.TrialBalanceReport', $data)->render();
        $pdf = $this->pdf($html, 'trial_balance_report_');
        return $pdf;
    }


    public function reportExcel(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $data = $this->getReportData($request);
        return Excel::download(new TrialBalanceReportExport($data), 'trial_balance_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
