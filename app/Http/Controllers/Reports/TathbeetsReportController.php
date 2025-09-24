<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\TathbeetDetailedReportExport;
use App\Exports\Reports\TathbeetsReportExport;
use App\Exports\Reports\totalTathbeetByIDExport;
use App\Http\Controllers\Controller;
use App\Models\BondsExchange;
use App\Models\Category;
use App\Models\Currency;
use App\Models\InvoicesExchange;
use App\Models\PayBond;
use App\Models\PurchaseInvoice;
use App\Models\Tathbeet;
use App\Traits\ApiResponseTrait;
use App\Traits\ReportTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use PDF;


class TathbeetsReportController extends Controller
{
    use ApiResponseTrait, ReportTrait, resourceDataTrait ,ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Total Tathbeets Report', ['only' => ['totalTathbeets', 'resourceData']]);
        $this->middleware('permission:Reports Detailed Tathbeet Report', ['only' => ['detailedTathbeet', 'getDetailedReportData', 'excelDetailedTathbeet', 'pdfDetailedTathbeet']]);
        $this->middleware('permission:Reports Total Tathbeet Report By Id', ['only' => ['totalTathbeetByID', 'getTotalTathbeetReportDataByID', 'excelTotalTathbeetByID', 'pdfTotalTathbeetByID']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'tathbeets_currency_id' => 'nullable|exists:currencies,id',
            'category_id' => 'nullable|exists:categories,id',
            'type' => 'nullable|in:1,2',
        ]);
    }

    public function resourceData()
    {

        $categories = Category::get();
        $currencies = Currency::get();


        $data = [

            'categories' => $categories,
            'currencies' => $currencies,

        ];

        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * حساب إجمالي التثبيتات بناءً على المعايير المحددة وإرجاعها كاستجابة JSON.
     *
     * @param Request $request الطلب الوارد.
     * @return JsonResponse استجابة JSON تحتوي على بيانات التثبيتات والمجموعات الإجمالية.
     */

    public function totalTathbeets(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استرجاع بيانات البحث من الطلب
        $searchTathbeetsCurrency = $request->input('tathbeets_currency_id');
        $searchReportsCurrency = $request->input('report_currency_id');
        $searchCategory = $request->input('category_id');
        $searchType = $request->input('type');
        // بناء استعلام لاسترجاع التثبيتات مع العلاقات ذات الصلة
        $query = Tathbeet::with([
            'currency'
        ]);

        if (!empty($searchTathbeetsCurrency)) {
            $query->where('currency_id', $searchTathbeetsCurrency);
        }
        if (!empty($searchCategory)) {
            $category = Category::find($searchCategory);
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            $childCategories[] = $searchCategory;
            $query->whereHas('category', function ($query) use ($childCategories) {
                $query->whereIn('id', $childCategories);
            });
        }

        if (!empty($searchType)) {
            $query->where('type', $searchType);
        }

        $tathbeets = $query->orderBy('date', 'ASC')->get([
            'id', 'number', 'date', 'quantity', 'value', 'discount'
        ]);
        // حساب المجموعات الإجمالية
        $sumTotalPurchase = 0;
        $sumTotalPayBond = 0;
        $sumAmountToBePaid = 0;
        $sumBalance = 0;
        foreach ($tathbeets as $tathbeet) {
            // حساب إجمالي الفواتير الشرائية لكل تثبيت
            $totalPurchase = 0;
            $totalPayBond = 0;
            $ans = $this->convertInvoiceCurrency($tathbeet, 'Tathbeet', $searchReportsCurrency);
            $purchaseInvoices = $tathbeet->purchaseInvoices;
            $payBonds = $tathbeet->payBonds;

            // حساب إجمالي الفواتير الشرائية لكل تثبيت
            foreach ($purchaseInvoices as $purchaseInvoice) {
                $ans = $this->convertInvoiceCurrency($purchaseInvoice, 'PurchaseInvoice', $searchReportsCurrency);
                $totalPurchase += $ans;
            }
            // حساب إجمالي السندات الدفع لكل تثبيت
            foreach ($payBonds as $payBond) {
                $ans = $this->convertBondCurrency($payBond, 'PayBond', $searchReportsCurrency);
                $totalPayBond += $ans;
            }

            // تنظيم البيانات الناتجة لكل تثبيت
            unset($tathbeet['purchaseInvoices']);
            unset($tathbeet['payBonds']);
            $tathbeet['totalpurchaseInvoices'] = $totalPurchase;
            $tathbeet['totalPayBonds'] = $totalPayBond;
            $tathbeet['amountToBePaid'] = $tathbeet->value - $tathbeet->totalPayBonds;
            $tathbeet['balance'] = $tathbeet->value - $tathbeet->totalpurchaseInvoices;

            // حساب المجموعات الإجمالية
            $sumTotalPurchase += $tathbeet->totalpurchaseInvoices;
            $sumTotalPayBond += $tathbeet->totalPayBonds;
            $sumAmountToBePaid += $tathbeet->amountToBePaid;
            $sumBalance += $tathbeet->balance;
        }

        // تنظيم البيانات الناتجة وإرجاعها كاستجابة JSON
        $data = [
            'tathbeets' => $tathbeets,
            'sumTotalPurchase' => $sumTotalPurchase,
            'sumTotalPayBond' => $sumTotalPayBond,
            'sumAmountToBePaid' => $sumAmountToBePaid,
            'sumBalance' => $sumBalance,
        ];



        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getReportData(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $response = $this->totalTathbeets($request);
        $content = $response->getOriginalContent();

        $data = [
            'tathbeetsCurrency' => Currency::find($request->tathbeets_currency_id)->name ?? null,
            'reportCurrency' => Currency::find($request->report_currency_id)->name ?? null,
            'category' => Category::find($request->category_id)->name ?? null,
            'tathbeets' => $content['data']['tathbeets'],

            'sumTotalPurchase' => $content['data']['sumTotalPurchase'],
            'sumTotalPayBond' => $content['data']['sumTotalPayBond'],
            'sumAmountToBePaid' => $content['data']['sumAmountToBePaid'],
            'sumBalance' => $content['data']['sumBalance'],
        ];
        return $data;
    }

    public function pdfTotalReportathbeets(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $data = $this->getReportData($request);
        // return $data;


        $html = view('pdf.reports.tathbeetsReport', $data)->render();
        $pdf = $this->pdf($html, 'tathbeets_report_');
        return $pdf;
    }

    public function excelTotalReportathbeets(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $data = $this->getReportData($request);
        return Excel::download(new TathbeetsReportExport($data), 'tathbeets_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }


    /**
     * استرجاع التفاصيل المفصلة لتثبيت مع الفواتير الشرائية والسندات الدفع، وتحويل الأسعار إلى العملة الافتراضية إذا لزم الأمر، وإرجاع البيانات كاستجابة JSON.
     *
     * @param int $id معرف التثبيت.
     * @return JsonResponse استجابة JSON تحتوي على تفاصيل التثبيت والفواتير الشرائية والسندات الدفع.
     */
    public function detailedTathbeet($id)
    {
        // استرجاع التثبيت مع العلاقات المرتبطة به
        $tathbeet = Tathbeet::with(['currency:id,name', 'unit:id,name'])->find($id);

        if (!$tathbeet) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        // استرجاع الفواتير الشرائية المرتبطة بالتثبيت
        $purchaseInvoices = PurchaseInvoice::where('tathbeet_id', $tathbeet->id)->get(['id', 'code', 'date', 'total_net_price', 'currency_id']);
   
        // استرجاع السندات الدفع المرتبطة بالتثبيت
        $payBonds = PayBond::where('tathbeet_id', $tathbeet->id)->get(['id', 'code', 'date', 'amount', 'currency_id']);
        // استرجاع معرف العملة الافتراضية
        $defaultCurrencyId = Currency::where('is_default', 1)->value('id');
        // تحويل الأسعار إلى العملة الافتراضية إذا لزم الأمر
        foreach ($purchaseInvoices as $invoice) {
                $products = $invoice->products()
                ->select('products.id', 'products.name', 'products.unit_id')
                ->with(['unit:id,name', 'category:id,name'])
                ->paginate(50);
            $invoice['products'] = $products;

            $invoice['type'] = 'purchaseInvoice';

            // إذا كانت عملة الفاتورة مختلفة عن عملة التثبيت
            if ($tathbeet->currency_id != $invoice->currency_id) {
                if ($tathbeet->currency_id == $defaultCurrencyId) {

                    $ex = InvoicesExchange::where('invoicesable_id', $invoice->id)
                        ->where('currency_id', $invoice->currency_id)
                        ->where('invoicesable_type', 'PurchaseInvoice')
                        ->value('exchange');

                    $invoice->total_net_price *= $ex;
                } elseif ($invoice->currency_id == $defaultCurrencyId) {
                    // تحويل السعر وفقًا لنسبة الصرف
                    $ex = InvoicesExchange::where('invoicesable_id', $tathbeet->id)
                        ->where('currency_id', $tathbeet->currency_id)
                        ->where('invoicesable_type', 'Tathbeet')
                        ->value('exchange');

                    $invoice->total_net_price /= $ex;
                } else {
                    // تحويل السعر وفقًا لنسبة الصرف لكل من التثبيت والفاتورة
                    $invoiceEx = InvoicesExchange::where('invoicesable_id', $invoice->id)
                        ->where('currency_id', $invoice->currency_id)
                        ->where('invoicesable_type', 'PurchaseInvoice')
                        ->value('exchange');
                    $tathbeetEx = InvoicesExchange::where('invoicesable_id', $tathbeet->id)
                        ->where('currency_id', $tathbeet->currency_id)
                        ->where('invoicesable_type', 'Tathbeet')
                        ->value('exchange');
                    $invoice->total_net_price = ($invoice->total_net_price * $invoiceEx) / $tathbeetEx;
                }
            }

            $invoice['lender'] = $invoice->total_net_price;
            $invoice['debtor'] = 0;
            $invoice['balance'] = 0;
        }

        foreach ($payBonds as $bond) {
            $bond['type'] = 'payBond';
            if ($tathbeet->currency_id != $bond->currency_id) {
                if ($tathbeet->currency_id == $defaultCurrencyId) {
                    $ex = BondsExchange::where('bondsable_id', $bond->id)
                        ->where('currency_id', $bond->currency_id)
                        ->where('bondsable_type', 'PayBond')
                        ->value('exchange');

                    $bond->amount *= $ex;
                } elseif ($bond->currency_id == $defaultCurrencyId) {
                    $ex = InvoicesExchange::where('invoicesable_id', $tathbeet->id)
                        ->where('currency_id', $tathbeet->currency_id)
                        ->where('invoicesable_type', 'Tathbeet')
                        ->value('exchange');

                    $bond->amount /= $ex;
                } else {
                    $bondEx = BondsExchange::where('bondsable_id', $bond->id)
                        ->where('currency_id', $bond->currency_id)
                        ->where('bondsable_type', 'PayBond')
                        ->value('exchange');
                    $tathbeetEx = InvoicesExchange::where('invoicesable_id', $tathbeet->id)
                        ->where('currency_id', $tathbeet->currency_id)
                        ->where('invoicesable_type', 'Tathbeet')
                        ->value('exchange');

                    $bond->amount = ($bond->amount * $bondEx) / $tathbeetEx;
                }
            }
            $bond['lender'] = 0;
            $bond['debtor'] = $bond->amount;
            $bond['balance'] = 0;
        }
        $arrMerge = array_merge(
            $payBonds->toArray(),
            $purchaseInvoices->toArray(),
        );

        usort($arrMerge, function ($a, $b) {
            return strtotime($a['date']) - strtotime($b['date']);
        });

        // return  $arrMerge;
        $totalDebtor = 0;
        $totalLender = 0;
        $totalBalance = 0;
        $runningBalance = 0;
        foreach ($arrMerge as &$invoice) {
            $invoice['balance'] = $runningBalance + $invoice['lender'] - $invoice['debtor'];
            $runningBalance = $invoice['balance'];

            $totalDebtor += $invoice['debtor'];
            $totalLender += $invoice['lender'];
            $totalBalance += $invoice['balance'];
        }

        $data = [
            'tathbeet' => $tathbeet,
            'data' => $arrMerge,
            'totalDebtor'=> $totalDebtor,
            'totalLender' => $totalLender,
            'totalBalance' => $totalBalance,
        ];

        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getDetailedReportData($id)
    {

        $response = $this->detailedTathbeet($id);
        $content = $response->getOriginalContent();
        // dd($content);

        // $tathbeet = Tathbeet::find($id);
        $tathbeet = $content['data']['tathbeet'];
        $data = $content['data']['data'];
        $totalDebtor = $content['data']['totalDebtor'];
        $totalLender = $content['data']['totalLender'];
        $totalBalance = $content['data']['totalBalance'];

        $data = [
            'tathbeet' => $tathbeet,
            'data' => $data,
            'totalDebtor' => $totalDebtor,
            'totalLender' => $totalLender,
            'totalBalance' => $totalBalance,
        ];

        return $data;
    }

    public function excelDetailedTathbeet($id)
    {
        $data = $this->getDetailedReportData($id);
        return Excel::download(new TathbeetDetailedReportExport($data), 'tathbeet_detailed_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    public function pdfDetailedTathbeet($id)
    {

        $data = $this->getDetailedReportData($id);
        // return $data;

        $html = view('pdf.reports.tathbeetDetailedReport', $data)->render();
        $pdf = $this->pdf($html, 'tathbeet_detailed_report_');
        return $pdf;
    }


    /**
     * إجمالي التثبيت بناءً على معرف التثبيت المُحدد، بما في ذلك مجموع الفواتير الشرائية والسندات الدفع، مع تحويل الأسعار إلى العملة الافتراضية إذا لزم الأمر، وإرجاع البيانات كاستجابة JSON.
     *
     * @param int $id معرف التثبيت.
     * @return JsonResponse استجابة JSON تحتوي على تفاصيل إجمالي التثبيت والفواتير الشرائية والسندات الدفع.
     */
    public function totalTathbeetByID($id)
    {
        // استرجاع التثبيت مع العلاقات المرتبطة به
        $tathbeet = Tathbeet::with(['currency:id,name', 'unit:id,name'])
            ->find($id);
        $defaultCurrencyId = Currency::where('is_default', 1)->value('id');

        if (!$tathbeet) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        // تحديد المتغيرات لحساب إجمالي الفواتير الشرائية والسندات الدفع
        $totalPurchase = 0;
        $totalPayBond = 0;
        $totalQuantity = 0;

        // استرجاع الفواتير الشرائية والسندات الدفع المرتبطة بالتثبيت
        $purchaseInvoices = $tathbeet->purchaseInvoices;


        $payBonds = $tathbeet->payBonds;

        // حساب مجموع الفواتير الشرائية بالعملة الافتراضية
        foreach ($purchaseInvoices as $purchaseInvoice) {
            if ($tathbeet->currency_id != $purchaseInvoice->currency_id) {
                if ($tathbeet->currency_id == $defaultCurrencyId) {

                    $ex = InvoicesExchange::where('invoicesable_id', $purchaseInvoice->id)
                        ->where('currency_id', $purchaseInvoice->currency_id)
                        ->where('invoicesable_type', 'PurchaseInvoice')
                        ->value('exchange');

                    $totalPurchase += ($purchaseInvoice->total_net_price * $ex);
                } elseif ($purchaseInvoice->currency_id == $purchaseInvoice->id) {
                    $ex = InvoicesExchange::where('invoicesable_id', $tathbeet->id)
                        ->where('currency_id', $tathbeet->currency_id)
                        ->where('invoicesable_type', 'Tathbeet')
                        ->value('exchange');
                    $totalPurchase += ($purchaseInvoice->total_net_price / $ex);
                } else {
                    $invoiceEx = InvoicesExchange::where('invoicesable_id', $purchaseInvoice->id)
                        ->where('currency_id', $purchaseInvoice->currency_id)
                        ->where('invoicesable_type', 'PurchaseInvoice')
                        ->value('exchange');
                    $tathbeetEx = InvoicesExchange::where('invoicesable_id', $tathbeet->id)
                        ->where('currency_id', $tathbeet->currency_id)
                        ->where('invoicesable_type', 'Tathbeet')
                        ->value('exchange');
                    $totalPurchase += (($purchaseInvoice->total_net_price * $invoiceEx) / $tathbeetEx);
                }
            }else{
                $totalPurchase += $purchaseInvoice->total_net_price;
            }

            foreach ($purchaseInvoice->products as $product) {
                $totalQuantity += $product->pivot->quantity;
            }
        }
        foreach ($payBonds as $payBond) {

            if ($tathbeet->currency_id != $payBond->currency_id) {
                if ($tathbeet->currency_id == $defaultCurrencyId) {
                    $ex = BondsExchange::where('bondsable_id', $payBond->id)
                        ->where('currency_id', $payBond->currency_id)
                        ->where('bondsable_type', 'PayBond')
                        ->value('exchange');

                    $totalPayBond += ($payBond->amount *= $ex);
                } elseif ($payBond->currency_id == $defaultCurrencyId) {
                    $ex = InvoicesExchange::where('invoicesable_id', $tathbeet->id)
                        ->where('currency_id', $tathbeet->currency_id)
                        ->where('invoicesable_type', 'Tathbeet')
                        ->value('exchange');

                    $totalPayBond += ($payBond->amount /= $ex);
                } else {
                    $bondEx = BondsExchange::where('bondsable_id', $payBond->id)
                        ->where('currency_id', $payBond->currency_id)
                        ->where('bondsable_type', 'PayBond')
                        ->value('exchange');
                    $tathbeetEx = InvoicesExchange::where('invoicesable_id', $tathbeet->id)
                        ->where('currency_id', $tathbeet->currency_id)
                        ->where('invoicesable_type', 'Tathbeet')
                        ->value('exchange');

                    $totalPayBond += ($payBond->amount * $bondEx) / $tathbeetEx;
                }
            }else{
                $totalPayBond += $payBond->amount ;

            }
        }

        unset($tathbeet['purchaseInvoices']);
        unset($tathbeet['payBonds']);

        $tathbeet['totalpurchaseInvoices'] = $totalPurchase;
        $tathbeet['totalPayBonds'] = $totalPayBond;
        $tathbeet['totalQuantity'] = $totalQuantity;
        $tathbeet['amountToBePaid'] = $tathbeet->value - $tathbeet->totalPayBonds;
        $tathbeet['restTathbeet'] = $tathbeet->value - $tathbeet->totalpurchaseInvoices;

        return $this->apiResponse($tathbeet, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * دالة لاسترجاع بيانات تقرير التثبيت بناءً على معرّف التقرير.
     *
     * @param int $id معرّف التقرير المطلوب استرجاع بياناته
     * @return \Illuminate\Http\JsonResponse استجابة API تحتوي على بيانات التقرير أو رسالة خطأ إذا لم يتم العثور على البيانات
     */
    public function getTotalTathbeetReportDataByID($id)
    {
        // استدعاء دالة للحصول على بيانات تقرير التثبيت بناءً على المعرّف
        $response = $this->totalTathbeetByID($id);

        // الحصول على المحتوى الأصلي من الاستجابة
        $content = $response->getOriginalContent();

        // تحضير البيانات للإستجابة
        $data = [
            'tathbeet' => $content['data'],
        ];

        // التحقق من وجود البيانات
        if (empty($data['tathbeet'])) {
            // إذا لم يتم العثور على البيانات، إرجاع استجابة بالخطأ
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إرجاع البيانات في حالة العثور عليها
        return $data;
    }


    public function pdfTotalTathbeetByID($id)
    {
        $data = $this->getTotalTathbeetReportDataByID($id);


        if ($data['tathbeet'] == null) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $html = view('pdf.reports.totalTathbeetByIdReport', $data)->render();
        $pdf = $this->pdf($html, 'tathbeet_report_');
        return $pdf;
    }

    public function excelTotalTathbeetByID($id)
    {
        $data = $this->getTotalTathbeetReportDataByID($id);

        if ($data['tathbeet'] == null) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        return Excel::download(new totalTathbeetByIDExport($data), 'tathbeet_report' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
