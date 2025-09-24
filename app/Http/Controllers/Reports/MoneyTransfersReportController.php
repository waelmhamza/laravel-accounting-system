<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\MoneyTransfersReportExport;
use App\Exports\Reports\PersonalExpensesReportExport;
use App\Http\Controllers\Controller;
use App\Models\Box;
use App\Models\Currency;
use App\Models\PersonalExpensesBond;
use App\Models\SaleInvoice;
use App\Models\User;
use App\Models\UserMoneyTransferBond;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Validator;
use PDF;

class MoneyTransfersReportController extends Controller
{
    use ApiResponseTrait, resourceDataTrait ,ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Money Transfers Report', ['only' => ['report', 'reportPdf', 'reportExcel']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'box_id' => 'nullable|exists:boxes,id',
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

        $data = [
            'boxes' => Box::whereHas('moneyTransfersCompany')
            ->when($branchId, function ($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            })
            ->with('currency:id,name')->get(),
            'users' => User::where('money_transfer', true)
            ->when($branchId, function ($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            })
            ->select('id', 'first_name', 'last_name', 'father_name')->get(),
        ];
        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * دالة لإعداد تقرير تحويلات الأموال
     *
     * هذه الدالة تستقبل طلبًا يحتوي على معرّف الصندوق، فترة زمنية، ومعرّف المستخدم، وتقوم بإعداد تقرير مفصل حول فواتير البيع 
     * التي تمت خلال الفترة المحددة وتتضمن تحويلات مالية بواسطة المستخدم المحدد.
     *
     * @param \Illuminate\Http\Request $request الطلب الوارد الذي يحتوي على معرّف الصندوق، فترة زمنية، ومعرّف المستخدم
     * @return \Illuminate\Http\Response استجابة API تحتوي على بيانات الفواتير المحسوبة أو أخطاء التحقق
     */
    public function report(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->input('branch_id');

        // التحقق من صحة البيانات الواردة في الطلب
        $validator = $this->requestValidator($request);

        // في حالة فشل التحقق، يتم إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على معرّف الصندوق، فترة زمنية، ومعرّف المستخدم من الطلب
        $boxId = $request->input('box_id');
        $fromData = $request->input('from_date');
        $toDate = $request->input('to_date');
        $userId = $request->input('user_id');

        // إعداد استعلام لجلب فواتير البيع التي تمت الموافقة عليها (status = 3)
        $query = SaleInvoice::where('status', 3)
        ->whereHas('moneyTransfers', function ($subQuery) use ($userId) {
            $subQuery->where('user_id', $userId);
        })
            ->with([
                'currency' => function ($subQuery) {
                    $subQuery->select('id', 'name');
                },
                'customer' => function ($subQuery) {
                    $subQuery->select('id', 'name');
                },
                'box' => function ($subQuery) {
                    $subQuery->select('id', 'name');
                },
                'branch' => function ($subQuery) {
                    $subQuery->select('id', 'name');
                },
                'moneyTransfers' => function ($subQuery) use ($userId) {
                    $subQuery->where('user_id', $userId);
                }
            ]);

        // إضافة فلتر معرّف الصندوق إذا كان موجودًا في الطلب
        if (!empty($boxId)) {
            $query->where('box_id', $boxId);
        }
       
        if (!empty($branchId)) {
            $query->where('branch_id', $branchId);
        }

        // إضافة فلتر فترة زمنية إذا كانت موجودة في الطلب
        if (!empty($fromData) && !empty($toDate)) {
            $query->whereBetween('date', [$fromData, $toDate]);
        }

        // تنفيذ الاستعلام وجلب النتائج بترتيب التاريخ (تصاعديًا) وتجزئتها إلى صفحات
        $saleQuery = $query->orderBy('date', 'ASC')->get(['id', 'date', 'code', 'customer_id', 'box_id', 'currency_id', 'branch_id']);

        // مصفوفة لتخزين الفواتير المفلترة
        $saleInvoices = [];

        // معالجة كل فاتورة في النتائج
        foreach ($saleQuery as $invoice) {
            // حساب مجموع مبالغ السندات المحولة بواسطة المستخدم للفاتورة المحددة
            $bondsAmounts = UserMoneyTransferBond::where('user_id', $userId)
                ->where('sale_invoice_id', $invoice->id)
                ->get()
                ->sum('amount');

            // تحديث مبلغ التحويل المالي للفاتورة بطرح مجموع مبالغ السندات
            $invoice['moneyTransfers'][0]['amount'] -= $bondsAmounts;
            $invoice['user'] = User::where('id', $userId)->select('id', 'first_name', 'last_name')->first();

            // إذا كان مبلغ التحويل المالي أكبر من صفر، إضافة الفاتورة إلى المصفوفة
            if ($invoice['moneyTransfers'][0]['amount'] > 0) {
                $saleInvoices[] = $invoice;
            }
        }

        // إرجاع الاستجابة النهائية
        return $this->apiResponse($saleInvoices, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getReportData($request)
    {
        // تحقق من صحة البيانات المُدخلة باستخدام الفحص الذي تم تنفيذه بواسطة الدالة requestValidator
        $validator = $this->requestValidator($request);

        // في حالة فشل الفحص، قم بإرجاع استجابة خطأ وأي أخطاء تم العثور عليها
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $boxId = $request->input('box_id');
        $fromData = $request->input('from_date');
        $toDate = $request->input('to_date');
        $userId = $request->input('user_id');

        $response = $this->report($request);
        $content = $response->getOriginalContent();

        $user = User::find($userId);
        // تنسيق البيانات للإعداد للإرجاع
        return [
            'user' => $user->first_name.' '.$user->last_name,
            'box' => Box::find($boxId)->name ?? null,
            'fromDate' => $fromData,
            'toDate' => $toDate,
            'data' => $content['data']
        ];
    }

    public function reportPdf(Request $request)
    {
        $data = $this->getReportData($request);

        $html = view('pdf.reports.moneyTransfersReport', $data)->render();
        $pdf = $this->pdf($html, 'money_transfers_report_');
        return $pdf;
    }


    public function reportExcel(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $data = $this->getReportData($request);
        return Excel::download(new MoneyTransfersReportExport($data), 'money_transfers_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
