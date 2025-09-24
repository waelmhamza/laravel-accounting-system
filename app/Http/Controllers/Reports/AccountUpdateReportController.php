<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\AccountUpdateReportExport;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ReportTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PDF;
use Maatwebsite\Excel\Facades\Excel;


class AccountUpdateReportController extends Controller
{
    use ApiResponseTrait, ReportTrait ,ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Total Account Update Report', ['only' => ['resourceData', 'requestValidator', 'total', 'getReportData', 'excelReportAccountUpdate', 'pdfReportAccountUpdate']]);
    }

    public function resourceData()
    {
        $currencies = Currency::get();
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
            'exchanges' => $exchanges,
        ];

        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'currency_id' => 'nullable|exists:currencies,id',
            'percent' => 'required',
        ]);
    }

    /**
     * حساب إجمالي الرصيد المحدث للعملاء بناءً على نسبة معينة.
     *
     * @param  \Illuminate\Http\Request  $request  طلب HTTP يحتوي على البيانات المدخلة من المستخدم.
     * @return \Illuminate\Http\JsonResponse  استجابة JSON تحتوي على بيانات العملاء بعد التحديث أو أخطاء التحقق.
     */
    public function total(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->input('branch_id');

        // تحقق من صحة البيانات المدخلة
        $validator = $this->requestValidator($request);

        // إذا فشل التحقق، أعد الاستجابة مع الأخطاء وكود الحالة 400
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على معرّف العملة والنسبة من البيانات المدخلة
        $searchCurrency = $request->input('currency_id');
        $percent = $request->input('percent');

        // إنشاء استعلام للحصول على العملاء مع علاقة العملة
        $query = Customer::with(['currency', 'branch:id,name']);

        // إضافة شرط العملة إذا تم تحديدها
        if (!empty($searchCurrency)) {
            $query->where('currency_id', $searchCurrency);
        }
        if (!empty($branchId)) {
            $query->where('branch_id', $branchId);
        }

        // تنفيذ الاستعلام وجلب بيانات العملاء
        $customers = $query->get(['id', 'code', 'name', 'currency_id', 'branch_id']);

        // تحديث الرصيد لكل عميل بناءً على النسبة المدخلة
        foreach ($customers as $customer) {
            // إعداد البيانات المطلوبة لحساب الرصيد
            $request['report_currency_id'] = $customer->currency_id;
            $request['customer_id'] = $customer->id;

            // حساب الرصيد الحالي للعميل
            $customer['balanceBefore'] = $this->customerBalance($request)['customer_balance'];

            // حساب الرصيد الجديد بعد تطبيق النسبة
            $customer['balanceNew'] = $customer['balanceBefore'] * $percent;

            // حساب الفرق بين الرصيد الجديد والرصيد القديم
            $customer['balance_difference'] = $customer['balanceNew'] - $customer['balanceBefore'];
        }

        // إعادة الاستجابة ببيانات العملاء المحدثة مع رسالة نجاح وكود الحالة 200
        return $this->apiResponse($customers, MessageConstants::INDEX_SUCCESS, 200);
    }


    public function getReportData(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $response = $this->total($request);
        $content = $response->getOriginalContent();

  
        $data = [
            'currency' => Currency::find($request->currency_id)->name ?? null,
            'productPriceBefore' => $request->productPriceBefore,
            'productPriceNow' => $request->productPriceNow,
            'percent' => $request->percent,
            'customers' => $content['data'],
        ];
        return $data;
    }

    public function pdfReportAccountUpdate(Request $request)
    {
        $data = $this->getReportData($request);


        $html = view('pdf.reports.AccountUpdateReport', $data)->render();
        $pdf = $this->pdf($html, 'AccountUpdateReport');
        return $pdf;
    }

    public function excelReportAccountUpdate(Request $request)
    {

        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $data = $this->getReportData($request);


        return Excel::download(new AccountUpdateReportExport($data), 'Customer_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
