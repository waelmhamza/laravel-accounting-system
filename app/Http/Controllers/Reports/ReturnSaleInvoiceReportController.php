<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\ReturnSaleInvoicesExportReport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ReturnSaleInvoice;
use App\Models\Storehouse;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ReportTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use PDF;


class ReturnSaleInvoiceReportController extends Controller
{
    use ApiResponseTrait, ReportTrait, resourceDataTrait ,ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Total Return Sale Invoice Report', ['only' => ['resourceData', 'viewCustomers', 'viewProducts', 'totalReturnSaleInvoice', 'pdfReportReturnSaleInvoice', 'excelReportReturnSaleInvoice', 'getReportData']]);
    }

    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->query('branch_id');

        $currencies = Currency::get();
        $categories = Category::get();
        $storehouses = Storehouse::when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get();

        $data = [
            'currencies' => $currencies,
            'categories' => $categories,
            'storehouses' => $storehouses,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    public function viewCustomers(Request $request)
    {
        $customers = $this->getCustomers($request);
        return $this->apiResponse($customers, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function viewProducts(Request $request)
    {
        $products = $this->getProducts($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'invoices_currency_id' => 'nullable|exists:currencies,id',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
            'status' => 'nullable|in:1,2',
            'category_id' => 'nullable|exists:categories,id',
            'product_id' => 'nullable|exists:products,id',
            'customer_id' => 'nullable|exists:customers,id',
            'storehouse_id' => 'nullable|exists:storehouses,id',
            'money_in_words' => 'nullable|string|max:255'
        ]);
    }

    /**
     * دالة لإعداد تقرير فواتير مرتجع المبيعات بناءً على مدخلات المستخدم
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function totalReturnSaleInvoice(Request $request)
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

        // استقبال البيانات المرسلة في الطلب
        $reportCurrencyId = $request->input('report_currency_id');
        $invoicesCurrencyId = $request->input('invoices_currency_id');
        $categoryId = $request->input('category_id');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $customerId = $request->input('customer_id');
        $storehouseId = $request->input('storehouse_id');
        $productId = $request->input('product_id');
        $status = $request->input('status');

        // بناء استعلام فواتير مرتجع المبيعات مع العلاقات اللازمة
        $query = ReturnSaleInvoice::query()
            ->with(['customer:id,name', 'storehouse:id,name','branch:id,name', 'currency:id,name']);

        if (!empty($invoicesCurrencyId)) {
            $query->where('currency_id', $invoicesCurrencyId);
        }
        if (!empty($categoryId)) {
            $category = Category::find($categoryId);
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            $childCategories[] = $categoryId;

            // تطبيق فلتر على الفواتير بناءً على فئات المنتجات
            $query->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });
        }
        if (!empty($productId)) {
            $query->whereHas('products', function ($query) use ($productId) {
                $query->where('products.id', $productId);
            });
        }
        if (!empty($fromDate) && !empty($toDate)) {
            $query->whereBetween('date', [$fromDate, $toDate]);
        }
        if (!empty($status)) {
            $query->where('status', $status);
        }
        if (!empty($customerId)) {
            $query->where('customer_id', $customerId);
        }
        if (!empty($storehouseId)) {
            $query->where('storehouse_id', $storehouseId);
        }
        if (!empty($branchId)) {
            $query->where('branch_id', $branchId);
        }


        // جلب الفواتير الناتجة من الاستعلام وترتيبها تصاعدياً حسب التاريخ
        $returnSaleInvoices = $query->orderBy('date', 'asc')->get();

        $total = 0;

        foreach ($returnSaleInvoices as $returnSaleInvoice) {
            if (!empty($categoryId)) {
                // تصفية المنتجات بناءً على فئات الأطفال
                $filteredProducts = $returnSaleInvoice->products->filter(function ($product) use ($childCategories) {
                    return in_array($product->category_id, $childCategories);
                });

                // مجموع صافي الأسعار للمنتجات المفلترة
                $filteredTotalNetPrice = $filteredProducts->sum(function ($product) {
                    return $product->pivot->net_price;
                });

                // تطبيق الخصم بالنسبة المئوية إذا كان موجودًا
                if (isset($returnSaleInvoice->percent_discount) && $returnSaleInvoice->percent_discount != 0) {
                    $discountMultiplier = (100 + $returnSaleInvoice->percent_discount) / 100;
                    $filteredTotalNetPrice *= $discountMultiplier;
                }

                // تحديث صافي السعر الإجمالي للفاتورة بعد التصفية
                $returnSaleInvoice->total_net_price = $filteredTotalNetPrice;
            }
            $invoiceTotal = $this->convertInvoiceCurrency($returnSaleInvoice, 'ReturnSaleInvoice', $reportCurrencyId);
            $returnSaleInvoice->total_net_price = $invoiceTotal;
            $total += $invoiceTotal;
        }

        $data = [
            'returnSaleInvoices' => $returnSaleInvoices,
            'totalNetPrice' => $total,
        ];

        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getReportData(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $filters = [
            'reportCurrency' => Currency::find($request->input('report_currency_id'))->name,
            'invoicesCurrency' => Currency::find($request->input('invoices_currency_id'))->name ?? null,
            'fromDate' => $request->input('from_date'),
            'toDate' => $request->input('to_date'),
            'status' => $request->input('status'),
            'category' => Category::find($request->input('category_id'))->name ?? null,
            'product' => Product::find($request->input('product_id'))->name ?? null,
            'customer' => Customer::find($request->input('customer_id'))->name ?? null,
            'storehouse' => Storehouse::find($request->input('storehouse_id'))->name ?? null,
        ];

        $response = $this->totalReturnSaleInvoice($request);
        $content = $response->getOriginalContent();
        $returnSaleInvoices = $content['data']['returnSaleInvoices'];
        $totalNetPrice = $content['data']['totalNetPrice'];

        $data = [
            'returnSaleInvoices' => $returnSaleInvoices,
            'totalNetPrice' => $totalNetPrice,
            'filters' => $filters
        ];

        return $data;
    }

    public function excelReportReturnSaleInvoice(Request $request)
    {
        $data = $this->getReportData($request);
        return Excel::download(new ReturnSaleInvoicesExportReport($data), 'return_sale_invoices_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    public function pdfReportReturnSaleInvoice(Request $request)
    {
        $data = $this->getReportData($request);
        $data['moneyInWords'] = $request->input('money_in_words');



        $html = view('pdf.reports.returnSaleInvoicesTotal', $data)->render();
        $pdf = $this->pdf($html, 'return_sale_invoices_report_');
        return $pdf;
    }
}