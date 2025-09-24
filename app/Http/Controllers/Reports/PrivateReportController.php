<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\PrivateReportExport;
use App\Http\Controllers\Controller;
use App\Models\Box;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\FirstTermBond;
use App\Models\PriceType;
use App\Models\Supplier;
use App\Models\Tathbeet;
use App\Traits\ApiResponseTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Validator;
use PDF;

class PrivateReportController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Private Report', ['only' => ['report', 'reportPdf', 'reportExcel']]);
    }

    public function resourceData()
    {
        $currencies = Currency::get();
        $categories = Category::get();
        $priceTypes = PriceType::get();

        $data = [
            'currencies' => $currencies,
            'categories' => $categories,
            'priceTypes' => $priceTypes,

        ];

        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * عرض تقرير شامل بناءً على معايير البحث.
     *
     * تقوم هذه الطريقة بعرض تقرير شامل بناءً على معايير البحث المحددة في الطلب، مثل معرف الفئة، معرف العملة، ونوع السعر.
     * يتم أيضًا حساب مختلف القيم مثل رأس المال الأولي، الدخل الشهري، التثبيتات، الفواتير المشتراة، السندات المدفوعة، وغيرها.
     *
     * @param \Illuminate\Http\Request $request بيانات الطلب التي تحتوي على معايير البحث مثل معرف الفئة، معرف العملة، ونوع السعر.
     * @return \Illuminate\Http\Response استجابة تحتوي على التقرير الشامل أو رسالة خطأ إذا فشل التحقق.
     */
    public function report(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'category_id' => 'nullable|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
            'price_type_id' => 'required|exists:price_types,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $exchangesCurrenciesIDs = Currency::where('is_default', false)->pluck('id')->toArray();
        $lastExchanges = [];
        foreach ($exchangesCurrenciesIDs as $id) {
            $exchange = Exchange::where('currency_id', $id)->select('value')->latest()->first();
            if ($exchange) {
                $lastExchanges[] =
                    [
                        "currency_id" => $id,
                        "currency_name" => Currency::find($id)->name,
                        "average_exchange" => $exchange->value,
                    ];
            }
        }

        $firstTermBondsQuery = FirstTermBond::where('currency_id', $request->input('currency_id'));
        $tathbeetsQuery = Tathbeet::where('currency_id', $request->input('currency_id'));
        if (!empty($request->input('category_id'))) {
            $category = Category::find($request->input('category_id'));
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            $childCategories[] = $category->id;
            $firstTermBondsQuery->whereIn('category_id', $childCategories);
            $tathbeetsQuery->whereIn('category_id', $childCategories);
        }
        ///// First Term Capital /////
        $firstTermBonds = $firstTermBondsQuery->with('exchanges')->get();
        $firstTermCapitalValue = 0;
        $firstTermBondsExchangeTotals = [];
        $firstTermBondsExchangeCounts = [];
        foreach ($firstTermBonds as $bond) {
            $firstTermCapitalValue += $bond->capital;
            foreach ($bond->exchanges as $exchange) {
                if (in_array($exchange->currency_id, $exchangesCurrenciesIDs)) {
                    if (!isset($firstTermBondsExchangeTotals[$exchange->currency_id])) {
                        $firstTermBondsExchangeTotals[$exchange->currency_id] = 0;
                        $firstTermBondsExchangeCounts[$exchange->currency_id] = 0;
                    }
                    $firstTermBondsExchangeTotals[$exchange->currency_id] += $exchange->exchange;
                    $firstTermBondsExchangeCounts[$exchange->currency_id]++;
                }
            }
        }
        $firstTermBondsExchanges = [];
        foreach ($firstTermBondsExchangeTotals as $currency_id => $total) {
            $average = $total / $firstTermBondsExchangeCounts[$currency_id];
            $firstTermBondsExchanges[] = [
                'currency_id' => $currency_id,
                'average_exchange' => $average
            ];
        }
        $firstTermCapitalArr = [
            'value' => $firstTermCapitalValue,
            'exchanges' => $firstTermBondsExchanges
        ];


        ///// Monthly Income Result(ProfitLossReport) /////
        $request['report_currency_id'] = $request->input('currency_id');
        $request['invoices_currency_id'] = $request->input('currency_id');
        $ProfitLossController = new ProfitAndLossReportController();
        $ans = $ProfitLossController->ProfitAndLossReport($request);
        $profitLossContent = $ans->getOriginalContent();
        $profitLosstotal = $profitLossContent['data']['total'];


        $monthlyIncomeResultArr = [
            'value' => $profitLosstotal,
            'exchanges' => $lastExchanges
        ];

        ///// Tathbeets /////
        $tathbeets = $tathbeetsQuery->with('exchanges')->get();
        $tathbeetsValue = 0;
        $tathbeetsExchangeTotals = [];
        $tathbeetsExchangeCounts = [];

        $purchaseInvoicesValue = 0;
        $purchaseInvoicesExchangeTotals = [];
        $purchaseInvoicesExchangeCounts = [];

        $payBondsValue = 0;
        $payBondsExchangeTotals = [];
        $payBondsExchangeCounts = [];
        foreach ($tathbeets as $tathbeet) {
            $tathbeetsValue += $tathbeet->value;
            foreach ($tathbeet->exchanges as $exchange) {
                if (in_array($exchange->currency_id, $exchangesCurrenciesIDs)) {
                    if (!isset($tathbeetsExchangeTotals[$exchange->currency_id])) {
                        $tathbeetsExchangeTotals[$exchange->currency_id] = 0;
                        $tathbeetsExchangeCounts[$exchange->currency_id] = 0;
                    }
                    $tathbeetsExchangeTotals[$exchange->currency_id] += $exchange->exchange;
                    $tathbeetsExchangeCounts[$exchange->currency_id]++;
                }
            }


            $purchaseInvoices = $tathbeet->purchaseInvoices;
            foreach ($purchaseInvoices as $purchaseInvoice) {
                $purchaseInvoice->total_net_price = $this->convertInvoiceCurrency($purchaseInvoice, 'PurchaseInvoice', $tathbeet->currency_id);
                $purchaseInvoicesValue += $purchaseInvoice->total_net_price;
                foreach ($purchaseInvoice->exchanges as $exchange) {
                    if (in_array($exchange->currency_id, $exchangesCurrenciesIDs)) {
                        if (!isset($purchaseInvoicesExchangeTotals[$exchange->currency_id])) {
                            $purchaseInvoicesExchangeTotals[$exchange->currency_id] = 0;
                            $purchaseInvoicesExchangeCounts[$exchange->currency_id] = 0;
                        }
                        $purchaseInvoicesExchangeTotals[$exchange->currency_id] += $exchange->exchange;
                        $purchaseInvoicesExchangeCounts[$exchange->currency_id]++;
                    }
                }
            }

            $payBonds = $tathbeet->payBonds;
            foreach ($payBonds as $payBond) {
                $payBond->amount = $this->convertBondCurrency($payBond, 'PayBond', $tathbeet->currency_id);
                $payBondsValue += $payBond->amount;
                foreach ($payBond->exchanges as $exchange) {
                    if (in_array($exchange->currency_id, $exchangesCurrenciesIDs)) {
                        if (!isset($payBondsExchangeTotals[$exchange->currency_id])) {
                            $payBondsExchangeTotals[$exchange->currency_id] = 0;
                            $payBondsExchangeCounts[$exchange->currency_id] = 0;
                        }
                        $payBondsExchangeTotals[$exchange->currency_id] += $exchange->exchange;
                        $payBondsExchangeCounts[$exchange->currency_id]++;
                    }
                }
            }
        }

        $tathbeetsExchanges = [];
        foreach ($tathbeetsExchangeTotals as $currency_id => $total) {
            $average = $total / $tathbeetsExchangeCounts[$currency_id];
            $tathbeetsExchanges[] = [
                'currency_id' => $currency_id,
                'average_exchange' => $average
            ];
        }
        $tathbeetsArr = [
            'value' => $tathbeetsValue,
            'exchanges' => $tathbeetsExchanges
        ];

        $purchaseInvoicesExchanges = [];
        foreach ($purchaseInvoicesExchangeTotals as $currency_id => $total) {
            $average = $total / $purchaseInvoicesExchangeCounts[$currency_id];
            $purchaseInvoicesExchanges[] = [
                'currency_id' => $currency_id,
                'average_exchange' => $average
            ];
        }
        $purchaseArr = [
            'value' => $purchaseInvoicesValue,
            'exchanges' => $purchaseInvoicesExchanges
        ];

        $payBondsExchanges = [];
        foreach ($payBondsExchangeTotals as $currency_id => $total) {
            $average = $total / $payBondsExchangeCounts[$currency_id];
            $payBondsExchanges[] = [
                'currency_id' => $currency_id,
                'average_exchange' => $average
            ];
        }
        $payBondsArr = [
            'value' => $payBondsValue,
            'exchanges' => $payBondsExchanges
        ];

        unset($request['data_currency_id'], $request['invoices_currency_id']);
        $consignmentStockCustomersIDs = Customer::where('account_edit', true)
        ->where('currency_id', $request->input('currency_id'))->pluck('id')->toArray();
        $consignmentStockCustomersValue = 0;
        foreach ($consignmentStockCustomersIDs as $id) {
            $request['customer_id'] = $id;
            $balanceData = $this->customerBalance($request);

            $consignmentStockCustomersValue = $balanceData['customer_balance'];
        }
        $consignmentStockCustomersArr = [
            'value' => $consignmentStockCustomersValue,
            'exchanges' => $lastExchanges
        ];

        $withoutConsignmentCustomersIDs = Customer::where('account_edit', false)
        ->where('currency_id', $request->input('currency_id'))->pluck('id')->toArray();
        $withoutConsignmentCustomersValue = 0;
        foreach ($withoutConsignmentCustomersIDs as $id) {
            $request['customer_id'] = $id;
            $balanceData = $this->customerBalance($request);

            $withoutConsignmentCustomersValue = $balanceData['customer_balance'];
        }
        $withoutConsignmentCustomersArr = [
            'value' => $withoutConsignmentCustomersValue,
            'exchanges' => $lastExchanges
        ];

        $lastTermProductsArr = [
            'value' => $profitLossContent['data']['lender']['totalLastTerm'],
            'exchanges' => $lastExchanges
        ];

        unset($request['customer_id']);
        $suppliersIDs = Supplier::where('currency_id', $request->input('currency_id'))->pluck('id')->toArray();
        $suppliersValue = 0;
        foreach ($suppliersIDs as $id) {
            $request['supplier_id'] = $id;
            $balanceData = $this->supplierBalance($request);

            $suppliersValue = $balanceData['supplier_balance'];
        }
        $suppliersArr = [
            'value' => $suppliersValue,
            'exchanges' => $lastExchanges
        ];


        $boxesIDs = Box::where('currency_id', $request->input('currency_id'))->pluck('id')->toArray();
        $boxesValue = 0;
        foreach($boxesIDs as $id){
            $request['box_id'] = $id;
            $boxData = $this->boxBalance($request);
            $boxesValue += $boxData['balance'];
        }
        $boxesArr = [
            'value' => $boxesValue,
            'exchanges' => $lastExchanges
        ];

        // إعداد البيانات النهائية للاستجابة
        $data = [
            'exchanges' => $lastExchanges,
            'first_term_capital' => $firstTermCapitalArr,
            'monthly_income_result' => $monthlyIncomeResultArr,
            'tathbeets' => $tathbeetsArr,
            'payBonds' => $payBondsArr,
            'purchaseInvoices' => $purchaseArr,
            'consignment_stock_customers_balances' => $consignmentStockCustomersArr,
            'without_consignment_customers_balances' => $withoutConsignmentCustomersArr,
            'last_term' => $lastTermProductsArr,
            'suppliers_balances' => $suppliersArr,
            'boxes_balances' => $boxesArr,
        ];

        // إرجاع الاستجابة النهائية
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function pdfExcelValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'filter' => 'required|array',
            'filter.*.currency_id' => 'required|exists:currencies,id',
            'filter.*.category_id' => 'nullable|exists:categories,id',
            'filter.*.price_type_id' => 'required|exists:price_types,id',
            'filter.*.exchanges_currency_id' => 'required|exists:currencies,id',

            'table' => 'required|array',

            'table.*.first_term_capital' => 'required|array',
            'table.*.first_term_capital.value' => 'required|numeric',
            'table.*.first_term_capital.exchange' => 'required|numeric',
            'table.*.first_term_capital.final_value' => 'required|numeric',

            'table.*.monthly_income_result' => 'required|array',
            'table.*.monthly_income_result.value' => 'required|numeric',
            'table.*.monthly_income_result.exchange' => 'required|numeric',
            'table.*.monthly_income_result.final_value' => 'required|numeric',

            'table.*.current_capital' => 'required|array',
            'table.*.current_capital.value' => 'required|numeric',
            'table.*.current_capital.exchange' => 'required|numeric',
            'table.*.current_capital.final_value' => 'required|numeric',

            'table.*.tathbeets' => 'required|array',
            'table.*.tathbeets.value' => 'required|numeric',
            'table.*.tathbeets.exchange' => 'required|numeric',
            'table.*.tathbeets.final_value' => 'required|numeric',

            'table.*.pay_bonds' => 'required|array',
            'table.*.pay_bonds.value' => 'required|numeric',
            'table.*.pay_bonds.exchange' => 'required|numeric',
            'table.*.pay_bonds.final_value' => 'required|numeric',

            'table.*.purchase_invoices' => 'required|array',
            'table.*.purchase_invoices.value' => 'required|numeric',
            'table.*.purchase_invoices.exchange' => 'required|numeric',
            'table.*.purchase_invoices.final_value' => 'required|numeric',

            'table.*.real_paid_balance' => 'required|array',
            'table.*.real_paid_balance.value' => 'required|numeric',
            'table.*.real_paid_balance.exchange' => 'required|numeric',
            'table.*.real_paid_balance.final_value' => 'required|numeric',

            'table.*.consignment_stock_customers_balances' => 'required|array',
            'table.*.consignment_stock_customers_balances.value' => 'required|numeric',
            'table.*.consignment_stock_customers_balances.exchange' => 'required|numeric',
            'table.*.consignment_stock_customers_balances.final_value' => 'required|numeric',

            'table.*.without_consignment_customers_balances' => 'required|array',
            'table.*.without_consignment_customers_balances.value' => 'required|numeric',
            'table.*.without_consignment_customers_balances.exchange' => 'required|numeric',
            'table.*.without_consignment_customers_balances.final_value' => 'required|numeric',

            'table.*.last_term' => 'required|array',
            'table.*.last_term.value' => 'required|numeric',
            'table.*.last_term.exchange' => 'required|numeric',
            'table.*.last_term.final_value' => 'required|numeric',

            'table.*.suppliers_balances' => 'required|array',
            'table.*.suppliers_balances.value' => 'required|numeric',
            'table.*.suppliers_balances.exchange' => 'required|numeric',
            'table.*.suppliers_balances.final_value' => 'required|numeric',

            'table.*.boxes_balances' => 'required|array',
            'table.*.boxes_balances.value' => 'required|numeric',
            'table.*.boxes_balances.exchange' => 'required|numeric',
            'table.*.boxes_balances.final_value' => 'required|numeric',

            'total' => 'required|numeric',
            'difference' => 'required|numeric',
        ]);
    }

    public function pdfExcelData(Request $request)
    {
        $data = [
            'filter' => [
                'currency' => Currency::find($request['filter'][0]['currency_id'])->name,
                'category' => Category::find($request['filter'][0]['category_id'])->name ?? null,
                'price_type' => PriceType::find($request['filter'][0]['price_type_id'])->name,
                'exchanges_currency' => Currency::find($request['filter'][0]['exchanges_currency_id'])->name,
            ],

            'table' => [
                'first_term_capital' => [
                    'value' => $request['table'][0]['first_term_capital']['value'],
                    'exchange' => $request['table'][0]['first_term_capital']['exchange'],
                    'final_value' => $request['table'][0]['first_term_capital']['final_value'],
                ],
                'monthly_income_result' => [
                    'value' => $request['table'][0]['monthly_income_result']['value'],
                    'exchange' => $request['table'][0]['monthly_income_result']['exchange'],
                    'final_value' => $request['table'][0]['monthly_income_result']['final_value'],
                ],
                'current_capital' => [
                    'value' => $request['table'][0]['current_capital']['value'],
                    'exchange' => $request['table'][0]['current_capital']['exchange'],
                    'final_value' => $request['table'][0]['current_capital']['final_value'],
                ],
                'tathbeets' => [
                    'value' => $request['table'][0]['tathbeets']['value'],
                    'exchange' => $request['table'][0]['tathbeets']['exchange'],
                    'final_value' => $request['table'][0]['tathbeets']['final_value'],
                ],
                'pay_bonds' => [
                    'value' => $request['table'][0]['pay_bonds']['value'],
                    'exchange' => $request['table'][0]['pay_bonds']['exchange'],
                    'final_value' => $request['table'][0]['pay_bonds']['final_value'],
                ],
                'purchase_invoices' => [
                    'value' => $request['table'][0]['purchase_invoices']['value'],
                    'exchange' => $request['table'][0]['purchase_invoices']['exchange'],
                    'final_value' => $request['table'][0]['purchase_invoices']['final_value'],
                ],
                'real_paid_balance' => [
                    'value' => $request['table'][0]['real_paid_balance']['value'],
                    'exchange' => $request['table'][0]['real_paid_balance']['exchange'],
                    'final_value' => $request['table'][0]['real_paid_balance']['final_value'],
                ],
                'consignment_stock_customers_balances' => [
                    'value' => $request['table'][0]['consignment_stock_customers_balances']['value'],
                    'exchange' => $request['table'][0]['consignment_stock_customers_balances']['exchange'],
                    'final_value' => $request['table'][0]['consignment_stock_customers_balances']['final_value'],
                ],
                'without_consignment_customers_balances' => [
                    'value' => $request['table'][0]['without_consignment_customers_balances']['value'],
                    'exchange' => $request['table'][0]['without_consignment_customers_balances']['exchange'],
                    'final_value' => $request['table'][0]['without_consignment_customers_balances']['final_value'],
                ],
                'last_term' => [
                    'value' => $request['table'][0]['last_term']['value'],
                    'exchange' => $request['table'][0]['last_term']['exchange'],
                    'final_value' => $request['table'][0]['last_term']['final_value'],
                ],
                'suppliers_balances' => [
                    'value' => $request['table'][0]['suppliers_balances']['value'],
                    'exchange' => $request['table'][0]['suppliers_balances']['exchange'],
                    'final_value' => $request['table'][0]['suppliers_balances']['final_value'],
                ],
                'boxes_balances' => [
                    'value' => $request['table'][0]['boxes_balances']['value'],
                    'exchange' => $request['table'][0]['boxes_balances']['exchange'],
                    'final_value' => $request['table'][0]['boxes_balances']['final_value'],
                ],
            ],
            'total' => $request['total'],
            'difference' => $request['difference']
        ];
        return $data;
    }
    public function reportExcel(Request $request)
    {
        $validator = $this->pdfExcelValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $data = $this->pdfExcelData($request);

        return Excel::download(new PrivateReportExport($data), 'private_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    public function reportPdf(Request $request)
    {
        $validator = $this->pdfExcelValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $data = $this->pdfExcelData($request);
        $html = view('pdf.reports.PrivateReport', $data)->render();
        $pdf = $this->pdf($html, 'private_report');
        return $pdf;
    }


}
