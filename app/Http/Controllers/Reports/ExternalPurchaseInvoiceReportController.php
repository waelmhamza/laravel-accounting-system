<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\ExternalPurchaseInvoiceReportExport;
use App\Http\Controllers\Controller;
use App\Models\PurchaseInvoice;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ReportTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;


class ExternalPurchaseInvoiceReportController extends Controller
{
    use ApiResponseTrait, ReportTrait, ServicesTrait, InvoicesTrait;


    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        $this->middleware('permission:Reports External Purchase Invoice Report', ['only' => ['getPurchaseInvoices', 'finishedPurchaseInvoicesById']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
            'is_finished' => 'required|boolean'

        ]);
    }

    public function getPurchaseInvoices(Request $request)
    {

        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->input('branch_id');

        $validator = $this->requestValidator($request);

        // في حالة فشل الفحص، قم بإرجاع استجابة خطأ وأي أخطاء تم العثور عليها
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $searchIsFinished = $request->input('is_finished');
        $searchFromDate = $request->input('from_date');
        $searchToDate = !empty($request->input('to_date')) ? $request->input('to_date') : date('Y-m-d', strtotime(now()));


        $query = PurchaseInvoice::with([
            // استرداد تفاصيل المورد
            'supplier' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            // استعلام لجلب بيانات الزبون واختيار الحقول المطلوبة فقط
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            // استرداد تفاصيل التثبيت
            'tathbeet' => function ($query) {
                $query->select('id', 'number', 'type', 'date', 'quantity', 'value', 'discount', 'category_id')->with('category:id,code,name');
            },
            // استرداد تفاصيل المستخدم الذي أنشأ الفاتورة
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            // استرداد الملفات المرفقة
            'files',
            // استرداد تفاصيل الصندوق
            'box',
            // استرداد تفاصيل نوع السعر
            'priceType',
            // استرداد تفاصيل المستودع
            'storehouse',
            // استرداد تفاصيل العملة
            'currency',
            // استرداد فاتورة المبيع في حال كانت فاتورة الشراء قد تحولت لها

        ])->where('type', 2);


        if (!empty($searchFromDate) && !empty($searchToDate)) {
            $query->whereBetween('date', [$searchFromDate, $searchToDate]);
        }

        if ($searchIsFinished != null) {
            $query->where('is_finished', $searchIsFinished);
            // return $searchIsFinished;

        }
        if (!empty($branchId)) {
            $query->where('branch_id', $branchId);
        }
        // return $searchIsFinished;
        $PurchaseInvoices = $query->paginate(50);

        foreach ($PurchaseInvoices as $PurchaseInvoice) {
            if ($PurchaseInvoice->expensesBonds) {
                $totalAmaount = 0;
                $expensesBonds = $PurchaseInvoice->expensesBonds;
                foreach ($expensesBonds as  $bond) {
                    $bond->amount = $this->convertBondCurrency($bond, 'ExpensesBond', $PurchaseInvoice->currency_id);
                    $totalAmaount += $bond->amount;
                    $bond->currency;
                    $bond->statement;
                    $bond->box;
                    $bond->category;
                }
                $PurchaseInvoice->expenses_bonds = $expensesBonds;
                $PurchaseInvoice->totalAmaount = $totalAmaount;
            }
        }
        $data = [
            'purchaseInvoices' => $PurchaseInvoices,

        ];

        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function finishedPurchaseInvoicesById($id)
    {
        // البحث عن الفاتورة المرتبطة بالمعرف المحدد
        $purchaseInvoice = PurchaseInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        if ($purchaseInvoice->type == 2) {
            $purchaseInvoice->update(['is_finished' => true]);
            return $this->apiResponse(null, MessageConstants::UPDATE_SUCCESS, 200);
        } elseif ($purchaseInvoice->is_finished == true)
            return $this->apiResponse(null, 'الفاتورة منتهية من قبل', 400);

        return $this->apiResponse(null, 'الفاتورة ليست خارجية ', 400);
    }

    public function reportPdf($id)
    {

        $purchaseInvoice = PurchaseInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        if ($purchaseInvoice->expensesBonds) {
            $totalAmaount = 0;
            $expensesBonds = $purchaseInvoice->expensesBonds;
            foreach ($expensesBonds as  $bond) {
                $bond->amount = $this->convertBondCurrency($bond, 'ExpensesBond', $purchaseInvoice->currency_id);
                $totalAmaount += $bond->amount;
                $bond->currency;
                $bond->statement;
                $bond->box;
                $bond->category;
            }
        }
        // return $expensesBonds;
        $html = view('pdf.reports.ExternalPurchaseInvoiceReport', ['expensesBonds' => $expensesBonds, 'totalAmaount' => $totalAmaount, 'purchaseInvoice' => $purchaseInvoice])->render();
        $pdf = $this->pdf($html, "External Purchase Invoice '$purchaseInvoice->code ' Report");
        return $pdf;
    }

    public function reportExcel($id)
    {

        $purchaseInvoice = PurchaseInvoice::find($id);

        // إذا لم يتم العثور على الفاتورة، يتم إرجاع رسالة خطأ
        if (!$purchaseInvoice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        if ($purchaseInvoice->expensesBonds) {
            $totalAmaount = 0;
            $expensesBonds = $purchaseInvoice->expensesBonds;
            foreach ($expensesBonds as  $bond) {
                $bond->amount = $this->convertBondCurrency($bond, 'ExpensesBond', $purchaseInvoice->currency_id);
                $totalAmaount += $bond->amount;
                $bond->currency;
                $bond->statement;
                $bond->box;
                $bond->category;
            }
        }
        $data = ['expensesBonds' => $expensesBonds, 'totalAmaount' => $totalAmaount, 'purchaseInvoice' => $purchaseInvoice];
        // return $expensesBonds;
        return Excel::download(new ExternalPurchaseInvoiceReportExport($data), 'External Purchase Invoice Report' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
