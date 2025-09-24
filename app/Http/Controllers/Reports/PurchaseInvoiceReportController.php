<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\PurchaseInvoicesReportExport;
use App\Http\Controllers\Controller;
use App\Models\Box;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\Storehouse;
use App\Models\Supplier;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ReportTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use PDF;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Validator;

use function PHPUnit\Framework\isNull;

class PurchaseInvoiceReportController extends Controller
{
    use ApiResponseTrait, ReportTrait, resourceDataTrait ,ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Total Purchase Invoice Report', ['only' => ['resourceData', 'viewCustomersAndSuppliers', 'viewProducts', 'totalPurchaseInvoice', 'pdfReportPurchaseInvoice', 'excelReportPurchaseInvoice']]);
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
            'supplier_id' => 'nullable|exists:suppliers,id',
            'customer_id' => 'nullable|exists:customers,id',
            'storehouse_id' => 'nullable|exists:storehouses,id',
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

        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    public function viewProducts(Request $request)
    {
        $products = $this->getProducts($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function viewCustomersAndSuppliers(Request $request)
    {
        $data = $this->getCustomersAndSuppliers($request);
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * حساب إجمالي الفواتير الشرائية بناءً على المعايير المحددة وإرجاعها كاستجابة JSON.
     *
     * @param Request $request الطلب الوارد.
     * @return JsonResponse استجابة JSON تحتوي على بيانات الفواتير الشرائية وإجمالي السعر الصافي.
     */
    public function totalPurchaseInvoice(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->input('branch_id');

        // التحقق من صحة البيانات المدخلة
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            // إرجاع الرد في حالة فشل التحقق من الصحة
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استرجاع بيانات البحث من الطلب
        $searchInvocesCurrency = $request->input('invoices_currency_id');
        $searchReportsCurrency = $request->input('report_currency_id');
        $searchCategory = $request->input('category_id');
        $searchFromDate = $request->input('from_date');
        $searchToDate = $request->input('to_date');
        $searchSupplier = $request->input('supplier_id');
        $searchCustomer = $request->input('customer_id');
        $searchStorhouse = $request->input('storehouse_id');
        $searchProduct = $request->input('product_id');
        $searchStatus = $request->input('status');

        // بناء استعلام لاسترجاع فواتير الشراء مع العلاقات ذات الصلة
        $query = PurchaseInvoice::with([
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',
            'storehouse'
        ]);

        // تطبيق معايير البحث على الاستعلام
        if (!empty($searchInvocesCurrency)) {
            $query->where('currency_id', $searchInvocesCurrency);
        }

        if (!empty($searchFromDate) && !empty($searchToDate)) {
            $query->whereBetween('date', [$searchFromDate, $searchToDate]);
        }

        if (!empty($searchCategory)) {
            $category = Category::find($searchCategory);
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            $childCategories[] = $searchCategory;

            // تطبيق فلتر على الفواتير بناءً على فئات المنتجات
            $query->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });
        }

        if (!empty($searchSupplier)) {
            $query->WhereHas('supplier', function ($q) use ($searchSupplier) {
                $q->where('id', $searchSupplier);
            });
        }

        if (!empty($searchCustomer)) {
            $query->WhereHas('customer', function ($q) use ($searchCustomer) {
                $q->where('id', $searchCustomer);
            });
        }

        if (!empty($searchStorhouse)) {
            $query->WhereHas('storehouse', function ($q) use ($searchStorhouse) {
                $q->where('id', $searchStorhouse);
            });
        }

        if (!empty($searchProduct)) {
            $query->WhereHas('products', function ($q) use ($searchProduct) {
                $q->where('product_id', $searchProduct);
            });
        }

        if (!empty($searchStatus)) {
            $query->where('status', $searchStatus);
        }

        if (!empty($branchId)) {
            $query->where('branch_id', $branchId);
        }

        // استرجاع الفواتير وترتيبها حسب التاريخ تصاعدياً
        $PurchaseInvoices = $query->orderBy('date', 'ASC')->get();
        $totalNetPrice = 0;

        // معالجة كل فاتورة على حدة
        foreach ($PurchaseInvoices as $Invoice) {
            if(!empty($searchCategory)){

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
            // تحويل عملة الفاتورة إلى عملة التقرير المحددة
            $ans = $this->convertInvoiceCurrency($Invoice, 'PurchaseInvoice', $searchReportsCurrency);
            $Invoice->total_net_price = $ans;

            // جمع صافي الأسعار لكل الفواتير
            $totalNetPrice += $ans;
        }

        // تنظيم البيانات الناتجة وإرجاعها كاستجابة JSON
        $data = [
            'PurchaseInvoices' => $PurchaseInvoices,
            'totalNetPrice' => $totalNetPrice,
        ];

        // إرجاع الرد بالبيانات الناتجة مع رسالة نجاح
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }


    public function pdfReportPurchaseInvoice(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        // استرجاع بيانات البحث من الطلب
        $searchInvocesCurrency = $request->input('invoices_currency_id');
        $searchReportsCurrency = $request->input('report_currency_id');
        $searchCategory = $request->input('category_id');
        $searchFromDate = $request->input('from_date');
        $searchToDate = $request->input('to_date');
        $searchSupplier = $request->input('supplier_id');
        $searchCustomer = $request->input('customer_id');
        $searchStorhouse = $request->input('storehouse_id');
        $searchProduct = $request->input('product_id');
        $searchStatus = $request->input('status');

        // بناء استعلام لاسترجاع فواتير الشراء مع العلاقات ذات الصلة
        $query = PurchaseInvoice::with([
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',
            'storehouse'
        ]);

        if (!empty($searchInvocesCurrency)) {
            $query->where('currency_id', $searchInvocesCurrency);
        }

        if (!empty($searchFromDate) && !empty($searchToDate)) {
            $query->whereBetween('date', [$searchFromDate, $searchToDate]);
        }

        if (!empty($searchCategory)) {
            $category = Category::find($searchCategory);
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            $childCategories[] = $searchCategory;

            $query->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });
        }

        if (!empty($searchSupplier)) {
            $query->WhereHas('supplier', function ($q) use ($searchSupplier) {
                $q->where('id', $searchSupplier);
            });
        }

        if (!empty($searchCustomer)) {
            $query->WhereHas('customer', function ($q) use ($searchCustomer) {
                $q->where('id', $searchCustomer);
            });
        }

        if (!empty($searchStorhouse)) {
            $query->WhereHas('storehouse', function ($q) use ($searchStorhouse) {
                $q->where('id', $searchStorhouse);
            });
        }

        if (!empty($searchProduct)) {
            $query->WhereHas('products', function ($q) use ($searchProduct) {
                $q->where('product_id', $searchProduct);
            });
        }

        if (!empty($searchStatus)) {
            $query->where('status', $searchStatus);
        }

        $PurchaseInvoices = $query->orderBy('date', 'ASC')->get();
        $totalNetPrice = 0;
        // return $PurchaseInvoices;
        foreach ($PurchaseInvoices as $Invoice) {
            $ans = $this->convertInvoiceCurrency($Invoice, 'PurchaseInvoice', $searchReportsCurrency);
            $Invoice->total_net_price = $ans;

            $totalNetPrice += $ans;
        }

        $data =
            [
                'fromDate' => $searchFromDate,
                'toDate' => $searchToDate,
                'invocesCurrency' => Currency::find($searchInvocesCurrency)->name ?? null,
                'reportCurrency' => Currency::find($searchReportsCurrency)->name,
                'category' => Category::find($searchCategory)->name ?? null,
                'product' => Product::find($searchProduct)->name ?? null,
                'supplier' => Supplier::find($searchSupplier)->name ?? null,
                'customer' => Customer::find($searchCustomer)->name ?? null,
                'storehouse' => Storehouse::find($searchStorhouse)->name ?? null,
                'status' => $searchStatus,
                'PurchaseInvoices' => $PurchaseInvoices,
                'totalNetPrice' => $totalNetPrice,
                'moneyInWords' => $request->input('money_in_words')
            ];
            // return $PurchaseInvoices;
        if ($PurchaseInvoices->count()==0)  {
            return $this->apiResponse(null, 'لا يوجد فواتير شراء! تحقق من الفلترة او من البيانات', 400);
        }

        $html = view('pdf.reports.purchaseInvoicesTotal', $data)->render();
        $pdf = $this->pdf($html, 'report_purchase_invoice_');
        return $pdf;
    }
    
    public function excelReportPurchaseInvoice(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        // استرجاع بيانات البحث من الطلب
        $searchInvocesCurrency = $request->input('invoices_currency_id');
        $searchReportsCurrency = $request->input('report_currency_id');
        $searchCategory = $request->input('category_id');
        $searchFromDate = $request->input('from_date');
        $searchToDate = $request->input('to_date');
        $searchSupplier = $request->input('supplier_id');
        $searchCustomer = $request->input('customer_id');
        $searchStorhouse = $request->input('storehouse_id');
        $searchProduct = $request->input('product_id');
        $searchStatus = $request->input('status');

        // بناء استعلام لاسترجاع فواتير الشراء مع العلاقات ذات الصلة
        $query = PurchaseInvoice::with([
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',
            'storehouse'
        ]);

        if (!empty($searchInvocesCurrency)) {
            $query->where('currency_id', $searchInvocesCurrency);
        }

        if (!empty($searchFromDate) && !empty($searchToDate)) {
            $query->whereBetween('date', [$searchFromDate, $searchToDate]);
        }

        if (!empty($searchCategory)) {
            $category = Category::find($searchCategory);
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            $childCategories[] = $searchCategory;

            $query->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });
        }

        if (!empty($searchSupplier)) {
            $query->WhereHas('supplier', function ($q) use ($searchSupplier) {
                $q->where('id', $searchSupplier);
            });
        }

        if (!empty($searchCustomer)) {
            $query->WhereHas('customer', function ($q) use ($searchCustomer) {
                $q->where('id', $searchCustomer);
            });
        }

        if (!empty($searchStorhouse)) {
            $query->WhereHas('storehouse', function ($q) use ($searchStorhouse) {
                $q->where('id', $searchStorhouse);
            });
        }

        if (!empty($searchProduct)) {
            $query->WhereHas('products', function ($q) use ($searchProduct) {
                $q->where('product_id', $searchProduct);
            });
        }

        if (!empty($searchStatus)) {
            $query->where('status', $searchStatus);
        }

        $PurchaseInvoices = $query->orderBy('date', 'ASC')->get();
        $totalNetPrice = 0;
        foreach ($PurchaseInvoices as $Invoice) {
            $ans = $this->convertInvoiceCurrency($Invoice, 'PurchaseInvoice', $searchReportsCurrency);
            $Invoice->total_net_price = $ans;
            $totalNetPrice += $ans;
        }

        $data =
            [
                'fromDate' => $searchFromDate,
                'toDate' => $searchToDate,
                'invocesCurrency' => Currency::find($searchInvocesCurrency)->name ?? null,
                'reportCurrency' => Currency::find($searchReportsCurrency)->name,
                'category' => Category::find($searchCategory)->name ?? null,
                'product' => Product::find($searchProduct)->name ?? null,
                'supplier' => Supplier::find($searchSupplier)->name ?? null,
                'customer' => Customer::find($searchCustomer)->name ?? null,
                'storehouse' => Storehouse::find($searchStorhouse)->name ?? null,
                'status' => $searchStatus,
                'PurchaseInvoices' => $PurchaseInvoices,
                'totalNetPrice' => $totalNetPrice,
            ];

            // return $data;
        return Excel::download(new PurchaseInvoicesReportExport($data), 'Purchase_invoices_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
