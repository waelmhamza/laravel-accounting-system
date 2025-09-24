<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\InOutStorehouseReportExport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\InOutStorehouse;
use App\Models\Product;
use App\Models\Storehouse;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Validator;
use PDF;

use function PHPUnit\Framework\isNull;

class InOutStorehouseReportController extends Controller
{
    use ApiResponseTrait, resourceDataTrait ,ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports InOutStorehouse Report', ['only' => ['resourceData', 'requestValidator', 'total', 'getReportData', 'pdfInOutStorehouse', 'excelInOutStorehouse']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'type' => 'required|in:1,2',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
            'category_id' => 'nullable|exists:categories,id',
            'product_id' => 'nullable|exists:products,id',
        ]);
    }

    public function resourceData()
    {
        $categories = Category::get();

        $data = [
            'categories' => $categories,
        ];

        // إرجاع الاستجابة بالبيانات المجمعة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    public function viewProducts(Request $request)
    {
        $products = $this->getProducts($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * جلب بيانات المستودعات بناءً على الفلاتر المحددة.
     *
     * هذا التابع يقوم بجمع بيانات المستودعات بناءً على الفلاتر المحددة في الطلب، مثل التاريخ والتصنيف والمنتج.
     *
     * @param  Illuminate\Http\Request  $request  البيانات المرسلة مع الطلب.
     * @return mixed  بيانات المستودعات المطابقة للفلاتر، وكذلك حالة الاستجابة.
     */
    public function total(Request $request)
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

        $searchCategory = $request->input('category_id');
        $searchProduct = $request->input('product_id');
        $searchFromDate = $request->input('from_date');
        $searchToDate = $request->input('to_date');

        if ($request->input('type') == 1) {
            $query = InOutStorehouse::with(['supplier' => function ($query) {
                $query->select('id', 'name');
            }])->where('type', $request->type);
        } elseif ($request->input('type') == 2) {
            $query = InOutStorehouse::with([
                'customer' => function ($query) {
                    $query->select('id', 'name');
                },

            ])->where('type', $request->type);
        }

        if (!empty($searchFromDate) && !empty($searchToDate)) {
            $query->whereBetween('date', [$searchFromDate, $searchToDate]);
        }

        if (!empty($searchCategory)) {
            // الحصول على فئات الأطفال  
            $category = Category::find($searchCategory);
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            $childCategories[] = $searchCategory;
            // تطبيق فلتر على الفواتير بناءً على فئات المنتجات
            $query->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });
        }
        if (!empty($searchProduct)) {
            $query->WhereHas('products', function ($q) use ($searchProduct) {
                $q->where('product_id', $searchProduct);
            });
        }

        if (!empty($branchId)) {
            $query->where('branch_id', $branchId);
        }

        $inOutStorehouse = $query->get(['id', 'date', 'customer_id', 'supplier_id', 'type', 'code']);

        return $this->apiResponse($inOutStorehouse, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getReportData($request)
    {
        // تحقق من صحة البيانات المُدخلة باستخدام الفحص الذي تم تنفيذه بواسطة الدالة requestValidator
        $validator = $this->requestValidator($request);

        // في حالة فشل الفحص، قم بإرجاع استجابة خطأ وأي أخطاء تم العثور عليها
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $searchCategory = $request->input('category_id');
        $searchProduct = $request->input('product_id');
        $type = ($request->input('type') == 1) ? 'إدخال المستودع' : 'إخراج المستودع';
        $response = $this->total($request);
        $content = $response->getOriginalContent();

        // تنسيق البيانات للإعداد للإرجاع
        return  $data = [
            'category' => Category::find($searchCategory)->name ?? null, // اسم التصنيف المحدد
            'product' => Product::find($searchProduct)->name ?? null, // اسم المنتج المحدد
            'fromDate' => $request->input('from_date'),
            'toDate' => $request->input('to_date'),
            'type' => $type,
            'data' => $content['data'],

        ];
    }

    public function pdfInOutStorehouse(Request $request)
    {
        $data = $this->getReportData($request);

        $html = view('pdf.reports.InOutStorehouseTotal', $data)->render();
        $pdf = $this->pdf($html, 'in_out_storehouse_report_');
        return $pdf;
    }


    public function excelInOutStorehouse(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $data = $this->getReportData($request);
        return Excel::download(new InOutStorehouseReportExport($data), 'in_out_storehouse_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
