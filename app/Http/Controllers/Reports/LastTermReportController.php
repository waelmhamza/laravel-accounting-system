<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\LastTermReportExport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\PriceType;
use App\Models\Product;
use App\Models\Storehouse;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ReportTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use PDF;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Validator;

class LastTermReportController extends Controller
{
    use ApiResponseTrait, ReportTrait, resourceDataTrait, InvoicesTrait, ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Reports Total Last Term Report', ['only' => ['resourceData', 'viewSuppliers', 'viewProducts', 'totalPurchaseInvoice', 'pdfReportPurchaseInvoice', 'excelReportPurchaseInvoice']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [

            'category_id' => 'nullable|exists:categories,id',
            'storehouse_id' => 'nullable|exists:storehouses,id',
            'product_id' => 'nullable|exists:products,id',
        ]);
    }

    public function resourceData()
    {
        $categories = Category::all();
        $storehouses = Storehouse::all();

        $pricesTypes = PriceType::get();
        $currencies = Currency::all();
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

        // تنظيم البيانات في مصفوفة
        $data = [
            'currencies' => $currencies,
            'categories' => $categories,
            'storehouses' => $storehouses,
            'exchanges' => $exchanges,
            'pricesTypes' => $pricesTypes,

        ];

        // إرجاع البيانات كاستجابة API مع رسالة نجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    public function viewProducts(Request $request)
    {
        $products = $this->getProducts($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * إجمالي آخر فترة بناءً على معايير البحث المُحددة، بما في ذلك البحث بمستودع محدد، منتج محدد، أو فئة محددة. يُعيد البيانات المعدلة التي تحتوي على البيانات الخاصة بالمنتجات التي لها كمية مختلفة عن الصفر. ويتضمن ذلك التحقق من الكمية المتبقية لكل منتج وإعادة تشكيل البيانات بشكل مناسب للإرجاع كاستجابة JSON.
     *
     * @param Request $request طلب HTTP يحتوي على معايير البحث.
     * @return JsonResponse استجابة JSON تحتوي على البيانات المعدلة للمنتجات التي لها كمية غير صفر.
     */
    public function totalLastTerm(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = $this->requestValidator($request);
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استرجاع معايير البحث من الطلب
        $searchStorhouse = $request->input('storehouse_id');
        $searchProduct = $request->input('product_id');
        $searchCategory = $request->input('category_id');


        // بناء الاستعلام لاسترجاع المنتجات مع الأسعار المرتبطة بها
        $query = Product::with([
            'price',
            'currency:id,name,is_default'

        ]);

        if (!empty($searchProduct)) {
            $query->where('id', $searchProduct);
        }

        if (!empty($searchCategory)) {
            $category = Category::find($searchCategory);
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            $childCategories[] = $searchCategory;
            $query->whereIn('category_id', $childCategories);
        }
        // استرجاع المنتجات بناءً على شروط البحث
        $products = $query->get(['id', 'name', 'category_id', 'currency_id']);

        $modifiedProducts = [];
        foreach ($products as $product) {

            if (!empty($searchStorhouse)) {
                // التحقق من الكمية المتبقية للمنتج في المستودع المحدد
                $product['rest'] = $this->validateProductQty($product->id, $searchStorhouse);
                $product['rest'] = $product['rest']['remainQty'];
            } else {
                // التحقق من الكمية المتبقية للمنتج بشكل عام
                $product['rest'] = $this->validateProductQty($product->id);
                $product['rest'] = $product['rest']['remainQty'];
            }

            // إضافة المنتجات التي لها كمية غير صفر إلى البيانات المعدلة
            if ($product['rest'] != 0) {
                $modifiedProducts[] = $product;
            }
        }

        return $this->apiResponse($modifiedProducts, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getReportData($request)
    {
        // تحقق من صحة البيانات المُدخلة باستخدام الفحص الذي تم تنفيذه بواسطة الدالة requestValidator
        $validator = $this->requestValidator($request);

        // في حالة فشل الفحص، قم بإرجاع استجابة خطأ وأي أخطاء تم العثور عليها
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استخراج البيانات المدخلة من الطلب
        $pricesTyp = $request->input('price_type_id');
        $currency = $request->input('currency_id');
        $product = $request->input('Product_id');
        $exchange = $request->input('exchange');
        $products = $request->input('products');
        $total = $request->input('total');
        $totalName = $request->input('totalName');
        $category = $request->input('category_id');
        $storehouse = $request->input('storehouse_id');

        // تنسيق البيانات للإعداد للإرجاع
        return $data = [
            'category' => Category::find($category)->name ?? null, // اسم التصنيف المحدد
            'currency' => Currency::find($currency)->name ?? null, // اسم العملة المحددة
            'storehouse' => Storehouse::find($storehouse)->name ?? null, // اسم المستودع المحدد
            'pricesTyp' => PriceType::find($pricesTyp)->name ?? null, // نوع الأسعار المحدد
            'product' => Product::find($product)->name ?? null, // اسم المنتج المحدد
            'exchange' => $exchange, // سعر الصرف
            'products' => $products, // المنتجات
            'total' => $total, // المجموع الكلي
            'totalName' => $totalName, // اسم المجموع الكلي
        ];
    }



    public function pdfReportLastTerm(Request $request)
    {
        $data = $this->getReportData($request);
        $html = view('pdf.reports.lastTermTotal', $data)->render();
        $pdf = $this->pdf($html, 'report_total_last_term_');
        return $pdf;
    }

    public function excelReportLastTerm(Request $request)
    {
        $excelValidator = Validator::make($request->all(), [
            'products' => 'required|array',
            'products.*.name' => 'required|string|max:255',
            'products.*.rest' => 'required|numeric',
            'products.*.price' => 'required|numeric',
            'products.*.totalNetPrice' => 'required|numeric',
        ]);

        if ($excelValidator->fails()) {
            return $this->apiResponse(null, $excelValidator->errors(), 400);
        }
        $data = $this->getReportData($request);
        return Excel::download(new LastTermReportExport($data), 'report_total_last_term_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
