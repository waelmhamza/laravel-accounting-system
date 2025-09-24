<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\PersonalExpensesReportExport;
use App\Http\Controllers\Controller;
use App\Models\Box;
use App\Models\Currency;
use App\Models\PersonalExpensesBond;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Validator;
use PDF;

class PersonalExpensesReportController extends Controller
{
    use ApiResponseTrait, resourceDataTrait ,ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Personal Expenses Report', ['only' =>
        ['resourceData', 'requestValidator', 'PersonalExpensesReport', 'getReportData', 'pdfPersonalExpensesReport', 'excelPersonalExpensesReport']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'data_currency_id' => 'nullable|exists:currencies,id',
            'box_id' => 'nullable|exists:boxes,id',
            'person_id' => 'required|exists:users,id',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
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
        $users = User::when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get();
        $data = [
            'currencies' => $currencies,
            'boxes' => $boxes,
            'users' => $users,
        ];
        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * إنشاء تقرير عن المصاريف الشخصية بناءً على الفلاتر المحددة.
     *
     * يستخدم هذا التابع لإنشاء تقرير يتضمن المصاريف الشخصية بناءً على الفلاتر المحددة في الطلب، مثل العملة والشخص والصندوق والتواريخ.
     *
     * @param  Illuminate\Http\Request  $request  البيانات المرسلة مع الطلب.
     * @return mixed  بيانات التقرير عن المصاريف الشخصية، وكذلك حالة الاستجابة.
     */
    public function PersonalExpensesReport(Request $request)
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
        $searchPerson = $request->input('person_id');
        $searchBox = $request->input('box_id');
        $searchFromDate = $request->input('from_date');
        $searchToDate = $request->input('to_date');

        $query = PersonalExpensesBond::with([
            'box' => function ($query) {
                $query->select('id', 'name');
            },
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'person' => function ($query) {
                $query->select(
                    'id',
                    'first_name',
                    'last_name',
                );
            },
        ]);

        if (!empty($searchDataCurrency)) {
            $query->where('currency_id', $searchDataCurrency);
        }

        if (!empty($searchPerson)) {
            $query->where('person_id', $searchPerson);
        }

        if (!empty($searchBox)) {
            $query->where('box_id', $searchBox);
        }

        if (!empty($branchId)) {
            $query->where('branch_id', $branchId);
        }

        if (!empty($searchFromDate) && !empty($searchToDate)) {
            $query->whereBetween('date', [$searchFromDate, $searchToDate]);
        }

        $PersonalExpensesBonds = $query->orderBy('date', 'ASC')->get(['id', 'date', 'code', 'currency_id', 'person_id', 'amount', 'box_id']);
        $totalAmount = 0;
        // return $PersonalExpensesBonds;
        foreach ($PersonalExpensesBonds as $bond) {
            $bond['name'] = 'سند مسحوبات شخصية';
            $ans = $this->convertBondCurrency($bond, 'PersonalExpensesBond', $searchReportsCurrency);
            $bond->amount = $ans;

            $totalAmount += $ans;
        }

        $data = [
            'PersonalExpensesBonds' => $PersonalExpensesBonds,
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
        $searchPerson = $request->input('person_id');
        $searchBox = $request->input('box_id');

        $response = $this->PersonalExpensesReport($request);
        $content = $response->getOriginalContent();

        // تنسيق البيانات للإعداد للإرجاع
        return  $data = [
            'PersonFirstName' => user::find($searchPerson)->first_name ?? null, // اسم التصنيف المحدد
            'PersonLastName' => user::find($searchPerson)->last_name ?? null, // اسم التصنيف المحدد
            'dataCurrency' => Currency::find($searchDataCurrency)->name ?? null,
            'reportCurrency' => Currency::find($searchReportsCurrency)->name,
            'box' => Box::find($searchBox)->name ?? null,
            'fromDate' => $request->input('from_date'),
            'toDate' => $request->input('to_date'),
            'PersonalExpensesBonds' => $content['data']['PersonalExpensesBonds'],
            'totalAmount' => $content['data']['totalAmount'],
        ];
    }

    public function pdfPersonalExpensesReport(Request $request)
    {
        $data = $this->getReportData($request);
        // return $data;
        // $pdf = PDF::loadView('pdf.reports.personalExpensesReport', $data);

        // $filename = 'personal_expenses_report_' . now()->format('Y-m-d_H-i-s') . '.pdf';

        // return $pdf->stream($filename);

        $html = view('pdf.reports.personalExpensesReport', $data)->render();
        $pdf = $this->pdf($html, 'personal_expenses_report_');
        return $pdf;
    }


    public function excelPersonalExpensesReport(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $data = $this->getReportData($request);
        return Excel::download(new PersonalExpensesReportExport($data), 'personal_expenses_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
