<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\BoxesReportExport;
use App\Http\Controllers\Controller;
use App\Models\BankMoneyTransferBond;
use App\Models\Box;
use App\Models\BoxBalanceBond;
use App\Models\Category;
use App\Models\ExpensesBond;
use App\Models\MoneyTransfer;
use App\Models\MoneyTransferBond;
use App\Models\PartnerPayBond;
use App\Models\PartnersExpensesBond;
use App\Models\PayBond;
use App\Models\PersonalExpensesBond;
use App\Models\PurchaseInvoice;
use App\Models\ReceiptBond;
use App\Models\ReturnPurchaseInvoice;
use App\Models\ReturnSaleInvoice;
use App\Models\SaleInvoice;
use App\Models\User;
use App\Models\UserMoneyTransferBond;
use App\Traits\ApiResponseTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
use PDF;
use Maatwebsite\Excel\Facades\Excel;



class BoxReportController extends Controller
{
    use ApiResponseTrait, resourceDataTrait ,ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Total Box Report', ['only' => ['resourceData', 'requestValidator', 'total', 'getReportData', 'excelBoxReport', 'pdfBoxReport']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'box_id' => 'required|exists:boxes,id',
            'category_id' => 'nullable|exists:categories,id',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
            'money_in_words' => 'nullable|string|max:255'
        ]);
    }

    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->query('branch_id');

        $boxes = Box::with(['currency','bank'])
        ->when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })
        ->get();
        $categories = Category::get();
        $data = [
            'boxes' => $boxes,
            'categories' => $categories,
        ];
        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * حساب التقرير الإجمالي لصندوق معين بين تواريخ محددة.
     *
     * @param  \Illuminate\Http\Request  $request  طلب HTTP يحتوي على البيانات المدخلة من المستخدم.
     * @return \Illuminate\Http\JsonResponse  استجابة JSON تحتوي على بيانات التقرير الإجمالي أو أخطاء التحقق.
     */
    public function total(Request $request)
    {
        // تحقق من صحة البيانات المدخلة
        $validator = $this->requestValidator($request);

        // إذا فشل التحقق، أعد الاستجابة مع الأخطاء وكود الحالة 400
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على معرّف الصندوق والتاريخ من البيانات المدخلة
        $boxId = $request->input('box_id');
        $categoryId = $request->input('category_id');
        $fromDate = $request->input('from_date');

        // استدعاء دالة للحصول على بيانات التقرير للصندوق
        $reportData = $this->boxBalance($request);

        // استدعاء دالة للحصول على الرصيد المتداول من تاريخ محدد للصندوق
        $revolvedBalance = $this->revolvedBalance($fromDate, $boxId, $categoryId);

        // ترتيب بيانات التقرير حسب التاريخ
        usort($reportData['data'], function ($a, $b) {
            return strtotime($a['date']) - strtotime($b['date']);
        });

        // حساب الرصيد الجاري لكل إدخال في التقرير
        $runningBalance = $revolvedBalance['balance'];
        foreach ($reportData['data'] as &$entry) {
            $entry['balance'] = $runningBalance + $entry['receipts'] - $entry['payments'];
            $runningBalance = $entry['balance'];
        }
        unset($entry); // للتأكد من إزالة الرابط مع آخر عنصر

        // دمج بيانات الرصيد المتداول مع بيانات التقرير
        $mergedData = array_merge([$revolvedBalance], $reportData['data']);

        // إعداد البيانات النهائية للإعادة
        $data = [
            'data' => $mergedData,
            'balance' => $reportData['balance'],
        ];

        // إعادة الاستجابة ببيانات التقرير المدمجة مع رسالة نجاح وكود الحالة 200
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * حساب الرصيد المدور السابق لصندوق معين حتى تاريخ محدد.
     *
     * @param  string  $fromDate  تاريخ بدء الحساب.
     * @param  int  $boxId  معرّف الصندوق.
     * @param  int  $categoryId  معرّف التصنيف(اختياري).
     * @return array  مصفوفة تحتوي على تفاصيل الرصيد المدور السابق.
     */
    
    public function revolvedBalance($fromDate, $boxId, $categoryId)
    {

        if ($fromDate == null) {
            return [
                'code'=>'',
                'date' => '-',
                'name' => 'revolvedBalance',
                'statement' => 'رصيد مدور سابق',
                'payments' => 0,
                'receipts' => 0,
                'exchanges' => 0,
                'balance' => 0,
            ];
        }

        $query1 = PurchaseInvoice::with(['box', 'currency'])->where('box_id', $boxId);
        $query2 = ReturnPurchaseInvoice::with(['box', 'currency'])->where('box_id', $boxId);
        $query3 = SaleInvoice::with(['box', 'currency'])->where('box_id', $boxId);
        $query4 = ReturnSaleInvoice::with(['box', 'currency'])->where('box_id', $boxId);
        $query5 = ReceiptBond::with(['box', 'currency'])->where('box_id', $boxId);
        $query6 = PayBond::with(['box', 'currency'])->where('box_id', $boxId);
        $query7 = MoneyTransferBond::with(['externalBox', 'incomingBox'])
            ->where(function ($query) use ($boxId) {
                $query->where('box_id_external', $boxId)
                    ->orWhere('box_id_incoming', $boxId);
            });
        $query8 = ExpensesBond::with(['box', 'currency'])->where('box_id', $boxId);
        $query9 = PersonalExpensesBond::with(['box', 'currency'])->where('box_id', $boxId);
        $query10 = UserMoneyTransferBond::with(['box'])->where('box_id', $boxId);
        $query11 = BoxBalanceBond::with(['box', 'currency'])->where('box_id', $boxId);
        $query12 = BankMoneyTransferBond::with(['fromBox', 'toBox'])
        ->where(function ($query) use ($boxId) {
            $query->where('from_box_id', $boxId)
            ->orWhere('to_box_id', $boxId);
        });
        $query13 = PartnersExpensesBond::with(['box', 'currency'])->where('box_id', $boxId);
        $query14 = PartnerPayBond::with(['box', 'currency'])->where('box_id', $boxId);

        if (!empty($categoryId)) {

            $category = Category::find($categoryId);
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            $childCategories[] = $categoryId;
            // تطبيق فلتر على الفواتير و سند المصروف بناءً على فئات المنتجات

            $query1->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });

            $query2->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });

            $query3->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });

            $query4->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });

            $query8->whereIn('category_id', $childCategories);
        }

        $dates = array_filter([
            $query1->pluck('date')->min(),
            $query2->pluck('date')->min(),
            $query3->pluck('date')->min(),
            $query4->pluck('date')->min(),
            $query5->pluck('date')->min(),
            $query6->pluck('date')->min(),
            $query7->pluck('date')->min(),
            $query8->pluck('date')->min(),
            $query9->pluck('date')->min(),
            $query10->pluck('date')->min(),
            $query11->pluck('date')->min(),
            $query12->pluck('date')->min(),
            $query13->pluck('date')->min(),
            $query14->pluck('date')->min(),
        ]);


        $oldestDate = !empty($dates) ? min($dates) : null;
        $fromMinusOneDay = Carbon::parse($fromDate)->subDay();

        $query1->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query2->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query3->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query4->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query5->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query6->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query7->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query8->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query9->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query10->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query11->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query12->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query13->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query14->whereBetween('date', [$oldestDate, $fromMinusOneDay]);


        $purchaseInvoices = $query1->get(['id', 'date', 'code', 'box_id', 'currency_id', 'total_net_price']);
        $returnPurchaseInvoices = $query2->get(['id', 'date', 'code', 'box_id', 'currency_id', 'total_net_price']);
        $saleInvoices = $query3->get(['id', 'code', 'date', 'box_id', 'currency_id', 'total_net_price']);
        $returnSaleInvoices = $query4->get(['id', 'date', 'code', 'box_id', 'currency_id', 'total_net_price']);

        $receiptBonds = $query5->get(['id', 'date', 'code', 'box_id', 'currency_id', 'amount']);

        $payBonds = $query6->get(['id', 'date', 'code', 'box_id', 'currency_id', 'amount']);

        $moneyTransferBonds = $query7->get([
            'id', 'date', 'code', 'box_id_external', 'currency_id_external',
            'external_amount', 'box_id_incoming', 'incoming_amount', 'currency_id_incoming'
        ]);
        $expensesBonds = $query8->get(['id', 'date', 'code', 'box_id', 'currency_id', 'amount']);
        $personalExpensesBonds = $query9->get(['id', 'date', 'code', 'box_id', 'currency_id', 'amount']);
        $userMoneyTransferBonds = $query10->get(['id', 'date', 'code', 'box_id', 'amount', 'sale_invoice_id']);
        $boxBalanceBonds = $query11->get(['id', 'code', 'date', 'box_id', 'currency_id', 'amount']);
        $bankMoneyTransferBonds = $query12->with([
            'fromBox' => function ($q) {
                $q->with('currency:id,name')->select('id', 'name', 'currency_id');
            }
        ])->get(['id', 'code', 'date', 'from_box_id', 'to_box_id', 'amount']);
        $partnersExpensesBonds = $query13->get(['id', 'date', 'code', 'box_id', 'currency_id', 'amount']);
        $partnerPayBonds = $query14->get(['id', 'date', 'code', 'box_id', 'currency_id', 'amount']);

        $in = 0;
        $out = 0;

        foreach ($purchaseInvoices as $Invoice) {
            if (!empty($categoryId)) {

                // تصفية المنتجات بناءً على فئات الأطفال
                $filteredProducts = $Invoice->products->filter(function ($product) use ($childCategories) {
                    return in_array($product->category_id, $childCategories);
                });

                // مجموع صافي الأسعار للمنتجات المفلترة
                $filteredTotalNetPrice = $filteredProducts->sum(function ($product) {
                    return $product->pivot->net_price;
                });

                // تطبيق الخصم بالنسبة المئوية إذا كان موجودًا
                if (isset($Invoice->percent_discount) && $Invoice->percent_discount != 0) {
                    $discountMultiplier = (100 + $Invoice->percent_discount) / 100;
                    $filteredTotalNetPrice *= $discountMultiplier;
                }

                // تحديث صافي السعر الإجمالي للفاتورة بعد التصفية
                $Invoice->total_net_price = $filteredTotalNetPrice;
            }
            $out += $Invoice->total_net_price;
        }
        foreach ($returnPurchaseInvoices as $Invoice) {
            if (!empty($categoryId)) {

                // تصفية المنتجات بناءً على فئات الأطفال
                $filteredProducts = $Invoice->products->filter(function ($product) use ($childCategories) {
                    return in_array($product->category_id, $childCategories);
                });

                // مجموع صافي الأسعار للمنتجات المفلترة
                $filteredTotalNetPrice = $filteredProducts->sum(function ($product) {
                    return $product->pivot->net_price;
                });

                // تطبيق الخصم بالنسبة المئوية إذا كان موجودًا
                if (isset($Invoice->percent_discount) && $Invoice->percent_discount != 0) {
                    $discountMultiplier = (100 + $Invoice->percent_discount) / 100;
                    $filteredTotalNetPrice *= $discountMultiplier;
                }

                // تحديث صافي السعر الإجمالي للفاتورة بعد التصفية
                $Invoice->total_net_price = $filteredTotalNetPrice;
            }
            $in += $Invoice->total_net_price;
        }
        
        foreach ($saleInvoices as $Invoice) {
            if (!empty($categoryId)) {

                // تصفية المنتجات بناءً على فئات الأطفال
                $filteredProducts = $Invoice->products->filter(function ($product) use ($childCategories) {
                    return in_array($product->category_id, $childCategories);
                });

                // مجموع صافي الأسعار للمنتجات المفلترة
                $filteredTotalNetPrice = $filteredProducts->sum(function ($product) {
                    return $product->pivot->net_price;
                });

                // تطبيق الخصم بالنسبة المئوية إذا كان موجودًا
                if (isset($Invoice->percent_discount) && $Invoice->percent_discount != 0) {
                    $discountMultiplier = (100 + $Invoice->percent_discount) / 100;
                    $filteredTotalNetPrice *= $discountMultiplier;
                }

                // تحديث صافي السعر الإجمالي للفاتورة بعد التصفية
                $Invoice->total_net_price = $filteredTotalNetPrice;
            }
            $in += $Invoice->total_net_price;
            
            if ($Invoice->moneyTransferBonds) {
                foreach ($Invoice->moneyTransferBonds as $bond) {
                    $out += $bond->amount;
                }
            }
        }
        
        foreach ($returnSaleInvoices as $Invoice) {
            if (!empty($categoryId)) {

                // تصفية المنتجات بناءً على فئات الأطفال
                $filteredProducts = $Invoice->products->filter(function ($product) use ($childCategories) {
                    return in_array($product->category_id, $childCategories);
                });

                // مجموع صافي الأسعار للمنتجات المفلترة
                $filteredTotalNetPrice = $filteredProducts->sum(function ($product) {
                    return $product->pivot->net_price;
                });

                // تطبيق الخصم بالنسبة المئوية إذا كان موجودًا
                if (isset($Invoice->percent_discount) && $Invoice->percent_discount != 0) {
                    $discountMultiplier = (100 + $Invoice->percent_discount) / 100;
                    $filteredTotalNetPrice *= $discountMultiplier;
                }

                // تحديث صافي السعر الإجمالي للفاتورة بعد التصفية
                $Invoice->total_net_price = $filteredTotalNetPrice;
            }
            $out += $Invoice->total_net_price;
        }

        foreach ($receiptBonds as $Bond) {
            $in += $Bond->amount;
        }

        foreach ($payBonds as $Bond) {
            $out += $Bond->amount;
        }

        foreach ($moneyTransferBonds as $Bond) {
            if ($Bond->box_id_external == $boxId) {
                $out += $Bond->external_amount;
            } else {
                $in += $Bond->incoming_amount;
            }
        }

        foreach ($expensesBonds as $Bond) {
            $out += $Bond->amount;
        }

        foreach ($personalExpensesBonds as $Bond) {
            $out += $Bond->amount;
        }

        foreach ($userMoneyTransferBonds as $Bond) {
            $in += $Bond->amount;
        }

        foreach ($boxBalanceBonds as $Bond) {
            $in += $Bond->amount;
        }

        foreach ($bankMoneyTransferBonds as $Bond) {
            if ($Bond->from_box_id == $boxId) {
                $out += $Bond->amount;
            } else {
                $in += $Bond->amount;
            }
        }

        foreach ($partnersExpensesBonds as $Bond) {
            $out += $Bond->amount;
        }

        foreach ($partnerPayBonds as $Bond) {
            $in += $Bond->amount;
        }

        $data = [
            'code' => '',
            'date' => '-',
            'name' => 'revolvedBalance',
            'statement' => 'رصيد مدور سابق',
            'payments' => 0,
            'receipts' => 0,
            'exchanges' => 0,
            'balance' => $in - $out,
        ];

        return $data;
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
        $box = Box::find($request->input('box_id'))->name;


        $data = [
            'box' => $box,
            'fromDate' => $request->input('from_date'),
            'toDate' => $request->input('to_date'),
            'data' => $content['data'],
        ];
        return $data;
    }


    public function excelBoxReport(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $data = $this->getReportData($request);
        return Excel::download(new BoxesReportExport($data), 'Box_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    public function pdfBoxReport(Request $request)
    {
        $data = $this->getReportData($request);
        $data['moneyInWords'] = $request->input('money_in_words');
        $html = view('pdf.reports.BoxReporTotal', $data)->render();
        $pdf = $this->pdf($html, 'box_report_');
        return $pdf;
    }
}
