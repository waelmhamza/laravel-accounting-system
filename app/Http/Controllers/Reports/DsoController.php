<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\DsoExport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Customer;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;

class DsoController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, ServicesTrait , InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Reports DSO Report', ['only' => ['resourceData', 'requestValidator', 'total', 'getReportData', 'excelReport', 'pdfReport']]);
    }

    public function resourceData()
    {
        $categories = Category::get();
        $data = [
            'categories' => $categories,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * حساب وإرجاع قائمة العملاء مرتبة حسب عدد أيام المبيعات غير المسددة (DSO) بترتيب تصاعدي.
     * 
     * @param Request $request
     * 
     * @return \Illuminate\Http\JsonResponse إرجاع استجابة JSON تحتوي على قائمة العملاء والبيانات المتعلقة بهم.
     */
    public function total(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->input('branch_id');

        // الحصول على معرف الفئة من الطلب
        $category_id = $request->input('category_id');

        // إنشاء استعلام العملاء
        $customersQuery = Customer::query();

        // التحقق من إدخال معرف الفئة وتصفيه العملاء بناءً عليه
        if (!empty($category_id)) {
            $customersQuery->where('category_id', $category_id);
        }

        if (!empty($branchId)) {
            $customersQuery->where('branch_id', $branchId);
        }

        // جلب قائمة العملاء
        $customers = $customersQuery->get();

        // مصفوفة لتخزين بيانات العملاء
        $customersArr = [];

        // التكرار على العملاء لحساب DSO لكل عميل
        foreach ($customers as $customer) {
            // إعداد الطلب لحساب تقارير العميل
            $request['customer_id'] = $customer->id;
            $request['report_currency_id'] = $customer->currency_id;

            // استدعاء دالة حساب التقارير للعميل
            $CustomersReportController = new CustomersReportController();
            $ans = $CustomersReportController->totalCustomer($request);
            $reportContent = $ans->getOriginalContent();

            // تخزين إجمالي المدين وإجمالي الرصيد
            $customer['total_debtor'] = $reportContent['data']['totalDebtor'];
            $customer['balance'] = $reportContent['data']['totalBalance'];

            // حساب DSO إذا كان الرصيد غير صفر
            if ($customer->balance != 0) {
                $customer['dso'] = $customer['balance'] / $customer['total_debtor'] * 365;
                $customersArr[] = $customer; // إضافة العميل للمصفوفة إذا تم حساب DSO
            }
        }

        // ترتيب العملاء حسب DSO بترتيب تصاعدي
        usort($customersArr, function ($a, $b) {
            return $a['dso'] <=> $b['dso'];
        });

        // إعداد البيانات للإرجاع
        $data = [
            'customers' => $customersArr,
        ];

        // إرجاع الاستجابة بتنسيق JSON
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }


    public function getReportData(Request $request)
    {

        $response = $this->total($request);
        $content = $response->getOriginalContent();

        $category = Category::find($request->input('category_id'))->name ?? null;

        $data = [
            'category' => $category,
            'customers' => $content['data']['customers'],
        ];
        return $data;
    }

    public function excelReport(Request $request)
    {
        $data = $this->getReportData($request);
        return Excel::download(new DsoExport($data), 'dso_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    public function pdfReport(Request $request)
    {
        $data = $this->getReportData($request);

        $html = view('pdf.reports.dso', $data)->render();
        $pdf = $this->pdf($html, 'dso_report_');
        return $pdf;
    }
}
