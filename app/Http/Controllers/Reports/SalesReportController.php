<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\SalesReportExport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\GainDiscountBond;
use App\Models\GivenDiscountBond;
use App\Models\Supplier;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use PDF;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;

class SalesReportController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Total Sales Report', ['only' => ['resourceData', 'requestValidator', 'total', 'getReportData', 'excelReportSales', 'pdfReportSales']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'data_currency_id' => 'nullable|exists:currencies,id',
            'sales_type' => 'required|in:1,2',
            'customer_id' => [
                'nullable', 'exists:customers,id',
                function ($attribute, $value, $fail) use ($request) {

                    if ($request->sales_type == 1) {
                        $fail('يختار الزبون فقط عندما يكون نوع الحسم ممنوح ');
                    }
                }
            ],
            'supplier_id' => [
                'nullable', 'exists:suppliers,id',
                function ($attribute, $value, $fail) use ($request) {

                    if ($value && $request->sales_type == 2) {
                        $fail('يختار المورد فقط عندما يكون نوع الحسم مكتسب ');
                    }
                }
            ],
        ]);
    }

    public function resourceData()
    {
        $currencies = Currency::get();
        $data = [
            'currencies' => $currencies,
        ];

        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    public function viewCustomersAndSuppliers(Request $request)
    {
        $data = $this->getCustomersAndSuppliers($request);
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * حساب إجمالي المبيعات لعميل أو مورد معين.
     *
     * هذا التابع يقوم بحساب إجمالي المبيعات لعميل أو مورد معين بناءً على البيانات المرسلة مع الطلب.
     * يتم التحقق من صحة البيانات باستخدام محدد الصحة الموجود في التطبيق.
     * يتم استخدام نوع المبيعات (مكتسبة أو ممنوحة) لتحديد العمود المناسب في قاعدة البيانات.
     * تُحسب العملية الكلية لكل صندوق مكتسبة أو ممنوحة وتُضاف إلى إجمالي المبيعات.
     * يتم تحديد الاسم لكل صندوق بناءً على نوع المبيعات.
     * يتم إرجاع بيانات المبيعات وإجمالي المبيعات مع حالة الاستجابة.
     *
     * @param  Illuminate\Http\Request  $request  البيانات المرسلة مع الطلب.
     * @return mixed  بيانات المبيعات وإجمالي المبيعات، وكذلك حالة الاستجابة.
     */
    public function total(Request $request)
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

        $reportCurrencyId = $request->input('report_currency_id');
        $dataCurrencyId = $request->input('data_currency_id');
        $customerId = $request->input('customer_id');
        $supplierId = $request->input('supplier_id');
        $typeSales = $request->input('sales_type');

        if ($typeSales == 1) {
            $query = GainDiscountBond::with([
                'supplier' => function ($query) {
                    $query->select('id', 'name');
                },
                'currency',
            ]);
        } elseif ($typeSales == 2) {
            $query = GivenDiscountBond::with([
                'customer' => function ($query) {
                    $query->select('id', 'name');
                },
                'currency',
            ]);
        }

        if (!empty($dataCurrencyId)) {
            $query->where('currency_id', $dataCurrencyId);
        }

        if (!empty($customerId) && $typeSales == 2) {
            $query->where('customer_id', $customerId);
        }

        if (!empty($supplierId) && $typeSales == 1) {
            $query->where('supplier_id', $supplierId);
        }

        if (!empty($branchId)) {
            $query->where('branch_id', $branchId);
        }


        $sales = $query->orderBy('date', 'asc')->get();
        $total = 0;

        foreach ($sales as $salesBons) {
            if ($typeSales == 1) {
                $totalBonds = $this->convertBondCurrency($salesBons, 'GainDiscountBond', $reportCurrencyId);
                $salesBons['name'] = 'سند مكتسب';
            } elseif ($typeSales == 2) {
                $totalBonds = $this->convertBondCurrency($salesBons, 'GivenDiscountBond', $reportCurrencyId);
                $salesBons['name'] = 'سند ممنوح';
            }
            $salesBons->amount = $totalBonds;
            $total += $totalBonds;
        }

        $data = [
            'sales' => $sales,
            'totalAmount' => $total,
        ];

        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getReportData(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $response = $this->total($request);
        $content = $response->getOriginalContent();

        // استقبال البيانات المرسلة في الطلب، مثل رمز البحث، التاريخ، الحالة، اسم الزبون واسم المستودع
        $reportCurrency = Currency::find($request->input('report_currency_id'))->name;
        $dataCurrency = Currency::find($request->input('data_currency_id'))->name ?? null;


        $data = [
            'reportCurrency' => $reportCurrency,
            'dataCurrency' => $dataCurrency,
            'typeSales' => $request->input('sales_type'),
            'supplier' => Supplier::find($request->input('supplier_id'))->name ?? null,
            'customer' => Customer::find($request->input('customer_id'))->name ?? null,
            'sales' => $content['data']['sales'],
        ];
        return $data;
    }

    public function excelReportSales(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $data = $this->getReportData($request);
        return Excel::download(new SalesReportExport($data), 'sales_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    public function pdfReportSales(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $data = $this->getReportData($request);
        // return $data;

        $html = view('pdf.reports.salesTotal', $data)->render();
        $pdf = $this->pdf($html, 'sales_report_');
        return $pdf;
    }
}
