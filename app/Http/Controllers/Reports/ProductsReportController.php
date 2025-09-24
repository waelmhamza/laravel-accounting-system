<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Events\Event;
use App\Exports\Reports\OrdersPurchasesDifferencesReportExport;
use App\Exports\Reports\ProductMovementExport;
use App\Exports\Reports\totalStocktakingReportExport;
use App\Http\Controllers\Controller;
use App\Jobs\CheckStocktakingRemindersJob;
use App\Models\Category;
use App\Models\FirstTermInvoiceProduct;
use App\Models\Order;
use App\Models\Product;
use App\Models\PurchaseInvoiceProduct;
use App\Models\ReturnPurchaseInvoiceProduct;
use App\Models\ReturnSaleInvoiceProduct;
use App\Models\SaleInvoiceProduct;
use App\Models\StocktakingReminder;
use App\Models\Storehouse;
use App\Models\StorehouseEqualityProduct;
use App\Models\Unit;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PDF;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;


class ProductsReportController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Product Movement Report', ['only' => ['viewProducts' , 'totalProductMovement', 'excelProductMovement', 'pdfProductMovement']]);
        $this->middleware('permission:Reports Stocktaking Report', ['only' => ['totalStocktakingReport', 'pdfStocktakingReport', 'excelStocktakingReport']]);
        $this->middleware('permission:Stocktaking Reminder Set', ['only' => ['setStocktakingReminder']]);
        $this->middleware('permission:Stocktaking Reminder Get', ['only' => ['getStocktakingReminder']]);
        $this->middleware('permission:Reports Products Differences Report', ['only' => ['ordersPurchasesDifferences', 'excelDifferencesReport', 'pdfDifferencesReport']]);
        $this->middleware('permission:Reports Products Differences Report|Reports Stocktaking Report', ['only' => ['resourceData']]);
    }

    public function viewProducts(Request $request)
    {
        $products = $this->getProducts($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * حساب حركة المنتج الإجمالية.
     *
     * هذا التابع يقوم بحساب حركة المنتج الإجمالية بناءً على معلومات المنتج المقدمة في الطلب.
     * يتم التحقق من صحة معرف المنتج والبحث عن المنتج المطابق لهذا المعرف.
     * يتم استدعاء التابع "ProductMovement" للحصول على تفاصيل حركة المنتج.
     * يتم حساب الرصيد التشغيلي لكل فاتورة وتحديثه بناءً على الإيرادات والمخرجات.
     *
     * @param  Illuminate\Http\Request  $request  البيانات المرسلة مع الطلب.
     * @return mixed  بيانات حركة المنتج الإجمالية، وكذلك حالة الاستجابة.
     */
    public function totalProductMovement(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|exists:products,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $product = Product::find($request->input('product_id'));

        if (!$product) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $invoices = $this->productMovementInvoices($product);
        foreach ($invoices['firstTermInvoices'] as $firstTermInvoice)
            array_unshift($invoices['invoices'], $firstTermInvoice); // إدخال الرصيد المدور للمصفوفة كأول عنصر


        $runningBalance = $invoices['invoices'][0]['balance'] ?? null;
        foreach ($invoices['invoices'] as &$invoice) {
            $invoice['balance'] = $runningBalance + $invoice['entries'] - $invoice['outputs'];
            $runningBalance = $invoice['balance'];
        }
        return $this->apiResponse($invoices['invoices'], MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getReportData(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|exists:products,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $product = Product::find($request->input('product_id'));

        if (!$product) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $response = $this->totalProductMovement($request);
        $content = $response->getOriginalContent();




        $data = [
            'product' => $product,
            'invoices' => $content['data'],
        ];
        return $data;
    }


    public function excelProductMovement(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|exists:products,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $product = Product::find($request->input('product_id'));

        if (!$product) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $data = $this->getReportData($request);
        return Excel::download(new ProductMovementExport($data), 'product_movement_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    public function pdfProductMovement(Request $request)
    {
        $data = $this->getReportData($request);
        // return $data;

        $html = view('pdf.reports.ProductMovementTotal', $data)->render();
        $pdf = $this->pdf($html, 'product_movement_report_');
        return $pdf;
    }




    // تقرير جرد المستودع

    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->query('branch_id');

        $categories = Category::all();
        $storehouses = Storehouse::with('branch:id,name')
        ->when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })
        ->get();
        // تنظيم البيانات في مصفوفة
        $data = [
            'categories' => $categories,
            'storehouses' => $storehouses,
        ];

        // إرجاع البيانات كاستجابة API مع رسالة نجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'category_id' => 'nullable|exists:categories,id',
            'storehouse_id' => 'nullable|exists:storehouses,id',
            'product_id' => 'nullable|exists:products,id',
        ]);
    }

    /**
     * دالة للحصول على مجموعة المنتجات استناداً إلى عدة معايير مثل المستودع، التصنيف، ومعرف المنتج.
     *
     * @param Request $request
     * @return \Illuminate\Support\Collection
     */
    public function getProductsCollection(Request $request)
    {
        $storehouseId = $request->input('storehouse_id');
        $categoryId = $request->input('category_id');
        $productId = $request->input('product_id');

        // منتجات فواتير الشراء
        $purchaseInvoiceProducts = PurchaseInvoiceProduct::whereHas('purchaseInvoice', function ($query) use ($storehouseId) {
            $query->when($storehouseId != null, function ($query) use ($storehouseId) {
                $query->where('storehouse_id', $storehouseId);
            });
        })
            ->whereHas('product', function ($query) use ($categoryId) {
                $query->when($categoryId != null, function ($query) use ($categoryId) {
                    $category = Category::find($categoryId);
                    $childCategories = $category->allChildren()->pluck('id')->toArray();
                    $childCategories[] = $categoryId;
                    $query->whereIn('category_id', $childCategories);
                });
            })
            ->when($productId != null, function ($query) use ($productId) {
                $query->where('id', $productId);
            })
            ->distinct()->pluck('product_id');

        // منتجات فواتير مرتجع الشراء
        $returnPurchaseInvoiceProducts = ReturnPurchaseInvoiceProduct::whereHas('ReturnPurchaseInvoice', function ($query) use ($storehouseId) {
            $query->when($storehouseId != null, function ($query) use ($storehouseId) {
                $query->where('storehouse_id', $storehouseId);
            });
        })
            ->whereHas('product', function ($query) use ($categoryId) {
                $query->when($categoryId != null, function ($query) use ($categoryId) {
                    $category = Category::find($categoryId);
                    $childCategories = $category->allChildren()->pluck('id')->toArray();
                    $childCategories[] = $categoryId;
                    $query->whereIn('category_id', $childCategories);
                });
            })
            ->when($productId != null, function ($query) use ($productId) {
                $query->where('id', $productId);
            })
            ->distinct()->pluck('product_id');

        // منتجات فواتير البيع
        $saleInvoiceProducts = SaleInvoiceProduct::whereHas('saleInvoice', function ($query) use ($storehouseId) {
            $query->when($storehouseId != null, function ($query) use ($storehouseId) {
                $query->where('storehouse_id', $storehouseId);
            });
        })
            ->whereHas('product', function ($query) use ($categoryId) {
                $query->when($categoryId != null, function ($query) use ($categoryId) {
                    $category = Category::find($categoryId);
                    $childCategories = $category->allChildren()->pluck('id')->toArray();
                    $childCategories[] = $categoryId;
                    $query->whereIn('category_id', $childCategories);
                });
            })
            ->when($productId != null, function ($query) use ($productId) {
                $query->where('id', $productId);
            })
            ->distinct()->pluck('product_id');

        // منتجات فواتير مرتجع البيع
        $returnSaleInvoiceProducts = ReturnSaleInvoiceProduct::whereHas('returnSaleInvoice', function ($query) use ($storehouseId) {
            $query->when($storehouseId != null, function ($query) use ($storehouseId) {
                $query->where('storehouse_id', $storehouseId);
            });
        })
            ->whereHas('product', function ($query) use ($categoryId) {
                $query->when($categoryId != null, function ($query) use ($categoryId) {
                    $category = Category::find($categoryId);
                    $childCategories = $category->allChildren()->pluck('id')->toArray();
                    $childCategories[] = $categoryId;
                    $query->whereIn('category_id', $childCategories);
                });
            })
            ->when($productId != null, function ($query) use ($productId) {
                $query->where('id', $productId);
            })
            ->distinct()->pluck('product_id');

        // منتجات فواتير أول المدة
        $firstTermInvoiceProducts = FirstTermInvoiceProduct::whereHas('firstTermInvoice', function ($query) use ($storehouseId) {
            $query->when($storehouseId != null, function ($query) use ($storehouseId) {
                $query->where('storehouse_id', $storehouseId);
            });
        })
            ->whereHas('product', function ($query) use ($categoryId) {
                $query->when($categoryId != null, function ($query) use ($categoryId) {
                    $category = Category::find($categoryId);
                    $childCategories = $category->allChildren()->pluck('id')->toArray();
                    $childCategories[] = $categoryId;
                    $query->whereIn('category_id', $childCategories);
                });
            })
            ->when($productId != null, function ($query) use ($productId) {
                $query->where('id', $productId);
            })
            ->distinct()->pluck('product_id');

        // منتجات تسوية جردية
        $storehouseEqualityProducts = StorehouseEqualityProduct::whereHas('storehouseEquality', function ($query) use ($storehouseId) {
            $query->when($storehouseId != null, function ($query) use ($storehouseId) {
                $query->where('storehouse_id', $storehouseId);
            });
        })
            ->whereHas('product', function ($query) use ($categoryId) {
                $query->when($categoryId != null, function ($query) use ($categoryId) {
                    $category = Category::find($categoryId);
                    $childCategories = $category->allChildren()->pluck('id')->toArray();
                    $childCategories[] = $categoryId;
                    $query->whereIn('category_id', $childCategories);
                });
            })
            ->when($productId != null, function ($query) use ($productId) {
                $query->where('id', $productId);
            })
            ->distinct()->pluck('product_id');

        // تجميع معرفات المنتجات المميزة من جميع الفواتير
        return collect([
            $firstTermInvoiceProducts,
            $storehouseEqualityProducts,
            $saleInvoiceProducts,
            $returnSaleInvoiceProducts,
            $purchaseInvoiceProducts,
            $returnPurchaseInvoiceProducts,
        ])->flatten()->unique();
    }

    /**
     * دالة لإعداد تقرير الجرد الإجمالي بناءً على مدخلات المستخدم
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function totalStocktakingReport(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = $this->requestValidator($request);
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $storehouseId = $request->input('storehouse_id');
        $categoryId = $request->input('category_id');

        // الحصول على معرفات المنتجات استناداً إلى مدخلات المستخدم
        $productIds = $this->getProductsCollection($request);

        if (!$productIds) {
            return $this->apiResponse(null, 'لا يوجد بيانات لعرضها', 400);
        }

        // جلب المنتجات المرتبطة بهذه المعرفات
        $products = Product::whereIn('id', $productIds) ->with(['category' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',
            'unit',
            'price',
            'images',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },

        ])->get();

        // حساب الكمية المتبقية لكل منتج
        $report = $products->map(function ($product) use ($categoryId, $storehouseId, $products) {
            $dataQty = $this->validateProductQty($product->id, $storehouseId, null, null, null, $categoryId);
            return [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'in_quantity' => $dataQty['inQty'],
                'out_quantity' => $dataQty['outQty'],
                'remaining_quantity' => $dataQty['remainQty'],
                'product' => $product


            ];
        });

        return $this->apiResponse($report, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getStocktakingReportData(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $storehouseId = $request->input('storehouse_id');
        $categoryId = $request->input('category_id');
        $productId = $request->input('product_id');

        $response = $this->totalStocktakingReport($request);
        $content = $response->getOriginalContent();
        return  $data = [
            'category' => Category::find($categoryId)->name ?? null, // اسم التصنيف المحدد
            'storehouse' => Storehouse::find($storehouseId)->name ?? null, // اسم المستودع المحدد
            'product' => Product::find($productId)->name ?? null, // اسم المنتج المحدد
            'products' => $content,
        ];
    }

    public function pdfStocktakingReport(Request $request)
    {
        $data = $this->getStocktakingReportData($request);



        $html = view('pdf.reports.totalStocktakingReport', $data)->render();
        $pdf = $this->pdf($html, 'total_stock_taking_report');
        return $pdf;
    }

    public function excelStocktakingReport(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }


        $data = $this->getStocktakingReportData($request);

        return Excel::download(new totalStocktakingReportExport($data), 'total_stock_taking_report' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    public function differencesValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'category_id' => 'nullable|exists:categories,id',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
        ]);
    }

    /**
     * دالة لمقارنة الكميات المطلوبة من المنتجات مع الكميات المستلمة في فواتير الشراء
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ordersPurchasesDifferences(Request $request)
    {

        $validator = $this->differencesValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استخراج معرّف الفئة وتواريخ النطاق الزمني من الطلب
        $categoryId = $request->input('category_id');
        $fromDate = $request->input('from_date');
        $toDate = !empty($request->input('to_date')) ? $request->input('to_date') : date('Y-m-d', strtotime(now()));

        // الحصول على جميع الطلبات مع المنتجات وفواتير الشراء ذات الصلة
        $ordersQuery = Order::with(['products', 'convertedToPurchase.purchaseInvoice.products'])
            ->whereHas('convertedToPurchase');

        if (!empty($fromDate)) {
            $ordersQuery->whereBetween('date', [$fromDate, $toDate]);
        }

        $orders = $ordersQuery->get();

        $data = [];

        foreach ($orders as $order) {
            // الحصول على المنتجات المطلوبة لهذا الطلب
            $orderedProductsQuery = $order->products();

            // إذا كان معرّف الفئة موجودًا، تصفية المنتجات حسب الفئة والأطفال
            if ($categoryId) {
                $category = Category::find($categoryId);
                $childCategories = $category->allChildren()->pluck('id')->toArray();
                $childCategories[] = $categoryId;

                $orderedProductsQuery->whereIn('category_id', $childCategories);
            }

            $orderedProducts = $orderedProductsQuery->get();

            // تجميع كميات كل منتج مطلوب
            $orderedProductQuantities = [];
            foreach ($orderedProducts as $orderedProduct) {
                if (!isset($orderedProductQuantities[$orderedProduct->id])) {
                    $orderedProductQuantities[$orderedProduct->id] = 0;
                }
                $orderedProductQuantities[$orderedProduct->id] += $orderedProduct->pivot->quantity;
            }

            // التحقق من تحويل الطلب إلى فاتورة شراء
            $convertedToPurchase = $order->convertedToPurchase()->first();
            $purchasedProducts = $convertedToPurchase && $convertedToPurchase->purchaseInvoice
                ? $convertedToPurchase->purchaseInvoice->products()->get()
                : collect();

            // تجميع كميات كل منتج مستلم
            $purchasedProductQuantities = [];
            foreach ($purchasedProducts as $purchasedProduct) {
                if (!isset($purchasedProductQuantities[$purchasedProduct->id])) {
                    $purchasedProductQuantities[$purchasedProduct->id] = 0;
                }
                $purchasedProductQuantities[$purchasedProduct->id] += $purchasedProduct->pivot->quantity;
            }

            // مقارنة الكميات المطلوبة والمستلمة
            foreach ($orderedProductQuantities as $productId => $orderedQuantity) {
                $purchasedQuantity = $purchasedProductQuantities[$productId] ?? 0;

                if ($orderedQuantity > $purchasedQuantity) {
                    $product = $orderedProducts->firstWhere('id', $productId);
                    $data[] = [
                        'date' => $order->date,
                        'name' => $product->name,
                        'unit' => $product->unit->name,
                        'ordered_quantity' => $orderedQuantity,
                        'purchased_quantity' => $purchasedQuantity,
                        'difference_quantity' => $orderedQuantity - $purchasedQuantity,
                    ];
                }
            }
        }

        // إرجاع الاستجابة مع المنتجات المتبقية
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }


    /**
     * دالة للحصول على بيانات تقرير الفروقات بين الطلبات وفواتير الشراء
     *
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function getDifferencesReportData(Request $request)
    {
        // استخراج معرّف الفئة وتواريخ النطاق الزمني من الطلب
        $categoryId = $request->input('category_id');
        $fromDate = $request->input('from_date');
        $toDate = !empty($request->input('to_date')) ? $request->input('to_date') : date('Y-m-d', strtotime(now()));

        // استدعاء دالة الفروقات بين الطلبات وفواتير الشراء
        $response = $this->ordersPurchasesDifferences($request);
        $content = $response->getOriginalContent();

        // إرجاع البيانات بتنسيق مصفوفة
        return [
            'category' => Category::find($categoryId)->name ?? null,
            'fromDate' => $fromDate ?? null,
            'toDate' => $toDate ?? null,
            'products' => $content['data'],
        ];
    }

    /**
     * دالة لإنشاء تقرير الفروقات بين الطلبات وفواتير الشراء بتنسيق Excel
     *
     * @param \Illuminate\Http\Request $request
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|\Illuminate\Http\JsonResponse
     */
    public function excelDifferencesReport(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = $this->differencesValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على بيانات التقرير
        $data = $this->getDifferencesReportData($request);

        // إنشاء وتنزيل ملف Excel
        return Excel::download(new OrdersPurchasesDifferencesReportExport($data), 'orders_purchases_differences_report' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * دالة لإنشاء تقرير الفروقات بين الطلبات وفواتير الشراء بتنسيق PDF
     *
     * @param \Illuminate\Http\Request $request
     * @return \Barryvdh\DomPDF\PDF|\Illuminate\Http\JsonResponse
     */
    public function pdfDifferencesReport(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = $this->differencesValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على بيانات التقرير
        $data = $this->getDifferencesReportData($request);

        // إنشاء ملف PDF من العرض
        $html = view('pdf.reports.ordersPurchasesDifferencesReport', $data)->render();
        $pdf = $this->pdf($html, 'orders_purchases_differences_report');

        // إرجاع ملف PDF
        return $pdf;
    }



    /**
     * ضبط تذكير لجرد المستودع بناءً على فترة محددة.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * 
     * هذه الدالة تستقبل طلب يحتوي على فترة الجرد، 
     * ثم تتحقق من صحة المدخلات. في حالة نجاح التحقق،
     * يتم إنشاء أو تحديث تذكير الجرد مع تاريخ التذكير التالي.
     * بعد ذلك، يتم جدولة وظيفة التحقق من التذكير.
     */
    public function setStocktakingReminder(Request $request)
    {
        // التحقق من أن الحقل 'period' موجود وصحيح
        $validator = Validator::make($request->all(), [
            'period' => 'required|integer|min:1',
        ]);

        // إذا فشلت عملية التحقق، يتم إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        try {
            // إنشاء أو تحديث التذكير بفترة الجرد وتاريخ التذكير التالي
            StocktakingReminder::updateOrCreate([], [
                'period' => $request['period'],
                'next_reminder_at' => now()->addDays($request['period']),
            ]);

            // جدولة وظيفة التحقق من التذكير بعد تعيينه
            CheckStocktakingRemindersJob::dispatch();
        } catch (\Exception $e) {
            // في حالة حدوث خطأ، يتم إرجاع رسالة الخطأ
            return $this->apiResponse(null, $e->getMessage(), 500);
        }

        // إرجاع استجابة ناجحة مع رسالة تنفيذ الاستعلام
        return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
    }


    /**
     * استرجاع تفاصيل تذكير جرد المستودع الحالي.
     *
     * @return \Illuminate\Http\JsonResponse
     * 
     * هذه الدالة تسترجع تفاصيل تذكير الجرد الحالي،
     * بما في ذلك فترة الجرد وتاريخ التذكير التالي.
     * إذا لم يكن هناك تذكير موجود، يتم إرجاع استجابة فارغة.
     */
    public function getStocktakingReminder()
    {
        $data = [];

        // الحصول على أول تذكير موجود في قاعدة البيانات
        $reminder = StocktakingReminder::first();

        // إذا تم العثور على تذكير، يتم تخزين بياناته في المتغير
        if ($reminder) {
            $data = [
                'period' => $reminder->period,
                'next_reminder_at' => $reminder->next_reminder_at,
            ];
        }

        // إرجاع البيانات المسترجعة مع رسالة تنفيذ الاستعلام
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }




}
