<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\ReportTradeExport;
use App\Http\Controllers\Api\ReturnPurchaseInvoiceController;
use App\Http\Controllers\Api\ReturnSaleInvoiceController;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Http\Controllers\Reports\SaleInvoiceReportController;
use App\Http\Controllers\Reports\PurchaseInvoiceReportController;
use App\Models\Category;
use App\Models\Currency;
use App\Models\DifferenceBond;
use App\Models\Exchange;
use App\Models\FirstTermInvoice;

use App\Models\PriceType;
use App\Models\Product;
use App\Models\ReturnSaleInvoice;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ReportTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Support\Facades\Validator;
use PDF;
use Maatwebsite\Excel\Facades\Excel;


class TradeController extends Controller
{
    use ApiResponseTrait, ReportTrait, resourceDataTrait, InvoicesTrait ,ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Total Trade Report', ['only' => ['resourceData', 'requestValidator', 'totalTrade', 'getReportData', 'pdfReportTrade', 'excelReportTrade']]);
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
        $PriceTypes = PriceType::get();

        $data = [
            'currencies' => $currencies,
            'categories' => $categories,
            'PriceTypes' => $PriceTypes,

        ];

        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * تقرير  المتاجرة.
     *
     * هذا التابع يقوم استنادًا إلى البيانات المرسلة مع الطلب.
     * يتم التحقق من صحة البيانات باستخدام محدد الصحة الموجود في التطبيق.
     * يتم استخدام معرف العملة للبيانات والتقارير لتحديد العملة المطلوبة.
     * يتم استرجاع بيانات الفواتير والمنتجات وحساب إجمالي الفواتير لكل فئة (مدين ودائن).
     * تحسب فروقات الأسعار بناءً على الفرق بين سعر الفواتير وسعر الأسعار.
     * يتم حساب إجمالي المدين والدائن وإجمالي الفواتير وإجمالي الفواتير بناءً على البيانات المسترجعة.
     * يتم إرجاع البيانات مع حالة الاستجابة.
     *
     * @param  Illuminate\Http\Request  $request  البيانات المرسلة مع الطلب.
     * @return mixed  بيانات الفواتير والمنتجات وإجمالي المدين والدائن وإجمالي الفواتير وحالة الاستجابة.
     */
    public function totalTrade(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->input('branch_id');

        // التحقق من صحة البيانات المدخلة
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        // استرجاع بيانات البحث من الطلب
        $searchDataCurrency = $request->input('data_currency_id');
        $reportsCurrency = $request->input('report_currency_id');
        $searchCategory = $request->input('category_id');
        $searchPriceType = $request->input('price_type_id');


        //بضاعة اول مدة
        $query1 = FirstTermInvoice::with([
            'currency',
            'branch',
        ]);

        if (!empty($searchDataCurrency)) {
            $query1->where('currency_id', $searchDataCurrency);
        }
        if (!empty($searchCategory)) {
            $category = Category::find($searchCategory);
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            $childCategories[] = $searchCategory;

            // تطبيق فلتر على الفواتير بناءً على فئات المنتجات
            $query1->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });
        }
        if (!empty($branchId)) {
            $query1->where('branch_id', $branchId);
        }

        $firstTermInvoices = $query1->orderBy('date', 'ASC')->get();
        $totalNetPriceFirstTermInvoices = 0;
        foreach ($firstTermInvoices as $firstTermInvoice) {
            if (!empty($searchCategory)) {

                // تصفية المنتجات بناءً على فئات الأطفال
                $filteredProducts = $firstTermInvoice->products->filter(function ($product) use ($childCategories) {
                    return in_array($product->category_id, $childCategories);
                });

                // مجموع صافي الأسعار للمنتجات المفلترة
                $filteredTotalNetPrice = $filteredProducts->sum(function ($product) {
                    return $product->pivot->net_price;
                });

                // تطبيق الخصم بالنسبة المئوية إذا كان موجودًا
                if (isset($firstTermInvoice->percent_discount) && $firstTermInvoice->percent_discount != 0) {
                    $discountMultiplier = (100 + $firstTermInvoice->percent_discount) / 100;
                    $filteredTotalNetPrice *= $discountMultiplier;
                }

                // تحديث صافي السعر الإجمالي للفاتورة بعد التصفية
                $firstTermInvoice->total_net_price = $filteredTotalNetPrice;
            }
            $ans = $this->convertInvoiceCurrency($firstTermInvoice, 'FirstTermInvoice', $reportsCurrency);
            $totalNetPriceFirstTermInvoices += $ans;
        }

        // بناء الاستعلام لاسترجاع المنتجات مع الأسعار المرتبطة بها
        $query2 = Product::with([
            'price',

        ]);
        if (!empty($searchCategory)) {
            $category = Category::find($searchCategory);
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            $childCategories[] = $searchCategory;
            $query2->whereIn('category_id', $childCategories);
        }
        if (!empty($searchDataCurrency)) {
            $query2->where('currency_id', $searchDataCurrency);
        }
        // استرجاع المنتجات بناءً على شروط البحث
        $products = $query2->get(['id', 'name', 'category_id', 'currency_id']);
        $modifiedProducts = [];
        foreach ($products as $product) {
            // التحقق من الكمية المتبقية للمنتج بشكل عام
            $product['rest'] = $this->validateProductQty($product->id);
            $product['rest'] = $product['rest']['remainQty'];
            // إضافة المنتجات التي لها كمية غير صفر إلى البيانات المعدلة
            if ($product['rest'] != 0) {
                $modifiedProducts[] = $product;
                // الحصول على معرف العملة الافتراضية
            }
        }
        $totalLastTerm = 0;
        //
        foreach ($modifiedProducts as $modifiedProduct) {
            $modifiedProduct['price'] = $this->convertLastTermCurrency($modifiedProduct, $searchPriceType, $reportsCurrency);
            $modifiedProduct['total'] = $modifiedProduct['price'] * $modifiedProduct['rest']; 
            $totalLastTerm += $modifiedProduct['price'];
        }

        //لحساب اجمالي المبيعات
        $saleController = new SaleInvoiceReportController();
        $ans = $saleController->totalSaleInvoice($request);
        $saleControllerOriginal = $ans->getOriginalContent();
        $totalSaleInvoices = $saleControllerOriginal['data']['totalNetPrice'];
        //لحساب اجمالي المشتريات
        $purchaseController = new PurchaseInvoiceReportController();
        $ans = $purchaseController->totalPurchaseInvoice($request);
        $purchaseControllerOriginal = $ans->getOriginalContent();
        $totalPurchaseInvoices = $purchaseControllerOriginal['data']['totalNetPrice'];
        //لحساب اجمالي مرتجع المبيعات
        $returnsaleController = new ReturnSaleInvoiceReportController();
        $ans = $returnsaleController->totalReturnSaleInvoice($request);
        $returnSaleControllerOriginal = $ans->getOriginalContent();
        $totalreturnSaleInvoices = $returnSaleControllerOriginal['data']['totalNetPrice'];
        //لحساب اجمالي مرتجع المشتريات
        $returnpurchaseController = new ReturnPurchaseInvoiceReportController();
        $ans = $returnpurchaseController->totalReturnPurchaseInvoice($request);
        $returnPurchaseControllerOriginal = $ans->getOriginalContent();
        $totalReturnPurchaseInvoices = $returnPurchaseControllerOriginal['data']['totalNetPrice'];

        //لحساب مجموع سند فرق حساب
        $differenceBondsQuery = DifferenceBond::query();
        if(!empty($searchDataCurrency)){
            $differenceBondsQuery->where('currency_id', $searchDataCurrency);
        }
        $differenceBonds = $differenceBondsQuery->get();
        $differenceSum = 0;
        foreach ($differenceBonds as $bond) {
            $differenceSum += $this->convertBondCurrency($bond, 'DifferenceBond', $reportsCurrency);
        }

        if ($differenceSum > 0) {
            //إجمالي المدين
            $totalDebtor = $totalNetPriceFirstTermInvoices + $totalPurchaseInvoices + $totalreturnSaleInvoices + $differenceSum;
            //إجمالي الدائن
            $totalLender = $totalLastTerm + $totalSaleInvoices + $totalReturnPurchaseInvoices;

            $debtor = [
                'totalDifferenceBonds' => $differenceSum,
                'totalFirstTermInvoices' => $totalNetPriceFirstTermInvoices,
                'totalPurchaseInvoices' => $totalPurchaseInvoices,
                'totalreturnSaleInvoices' => $totalreturnSaleInvoices,
            ];

            $lender = [
                'totalLastTerm' => $totalLastTerm,
                'totalSaleInvoices' => $totalSaleInvoices,
                'totalReturnPurchaseInvoices' => $totalReturnPurchaseInvoices,
            ];
        } else {
            $differenceSum *= -1;
            //إجمالي الدائن
            $totalLender = $totalLastTerm + $totalSaleInvoices + $totalReturnPurchaseInvoices +  $differenceSum;
            //إجمالي المدين
            $totalDebtor = $totalNetPriceFirstTermInvoices + $totalPurchaseInvoices + $totalreturnSaleInvoices;

            $debtor = [
                'totalFirstTermInvoices' => $totalNetPriceFirstTermInvoices,
                'totalPurchaseInvoices' => $totalPurchaseInvoices,
                'totalreturnSaleInvoices' => $totalreturnSaleInvoices,
            ];

            $lender = [
                'totalDifferenceBonds' => $differenceSum,
                'totalLastTerm' => $totalLastTerm,
                'totalSaleInvoices' => $totalSaleInvoices,
                'totalReturnPurchaseInvoices' => $totalReturnPurchaseInvoices,
            ];
        }


        $data = [
            'debtor' => $debtor,
            'lender' => $lender,
            'totalDebtor' => $totalDebtor,
            'totalLender' => $totalLender,
            'total' => $totalLender - $totalDebtor,
            'last_term_products' => $modifiedProducts
        ];
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getReportData(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $response = $this->totalTrade($request);
        $content = $response->getOriginalContent();

        $data = [
            'dataCurrency' => Currency::find($request->data_currency_id)->name ?? null,
            'reportCurrency' => Currency::find($request->report_currency_id)->name ?? null,
            'category' => Category::find($request->category_id)->name ?? null,
            'priceType'=> PriceType::find($request->price_type_id)->name ?? null,
            'debtor' => $content['data']['debtor'],
            'lender' => $content['data']['lender'],
            'totalDebtor' => $content['data']['totalDebtor'],
            'totalLender' => $content['data']['totalLender'],
            'total' => $content['data']['total'],
        ];
        return $data;
    }

    public function pdfReportTrade(Request $request)
    {
        $data = $this->getReportData($request);
        // return $data;
        // توليد ملف PDF باستخدام العرض المحدد والبيانات المحددة
        // $pdf = PDF::loadView('pdf.Reports.tradeReport', $data);

        // // توليد اسم الملف المناسب للتنزيل
        // $filename = 'trade_report_' . now()->format('Y-m-d_H-i-s') . '.pdf';

        // // تنزيل الملف PDF
        // return $pdf->download($filename);

        $html = view('pdf.reports.tradeReport', $data)->render();
        $pdf = $this->pdf($html, 'trade_report_');
        return $pdf;
    }

    public function excelReportTrade(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $data = $this->getReportData($request);
        // return $data;

        return Excel::download(new ReportTradeExport($data), 'trade_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
