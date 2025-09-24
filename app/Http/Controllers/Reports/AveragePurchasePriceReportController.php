<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\AveragePurchasePriceReportExport;
use App\Exports\Reports\MoneyTransfersReportExport;
use App\Exports\Reports\PersonalExpensesReportExport;
use App\Exports\Reports\TrialBalanceReportExport;
use App\Http\Controllers\Controller;
use App\Models\Box;
use App\Models\Category;
use App\Models\Currency;
use App\Models\FirstTermInvoice;
use App\Models\FirstTermInvoiceProduct;
use App\Models\PersonalExpensesBond;
use App\Models\PriceType;
use App\Models\Product;
use App\Models\PurchaseInvoiceProduct;
use App\Models\ReturnPurchaseInvoiceProduct;
use App\Models\ReturnSaleInvoiceProduct;
use App\Models\SaleInvoice;
use App\Models\SaleInvoiceProduct;
use App\Models\StorehouseEquality;
use App\Models\StorehouseEqualityProduct;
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

class AveragePurchasePriceReportController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Reports Average Purchase Price Report', ['only' => ['report', 'reportPdf', 'reportExcel', 'viewProducts']]);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'product_id' => 'required|exists:products,id',
        ]);
    }

    public function viewProducts(Request $request)
    {
        $products = $this->getproducts($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * دالة لإعداد تقرير متوسط سعر الشراء
     *
     * هذه الدالة تستقبل طلبًا يحتوي على معرّف المنتج وتقوم بإعداد تقرير مفصل حول الحركات المالية المتعلقة بهذا المنتج
     * بما في ذلك الفواتير المختلفة وتسويات المخازن.
     *
     * @param \Illuminate\Http\Request $request الطلب الوارد الذي يحتوي على معرّف المنتج
     * @return \Illuminate\Http\Response استجابة API تحتوي على البيانات المحسوبة أو أخطاء التحقق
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

        // الحصول على معرّف المنتج من الطلب
        $productId = $request->input('product_id');

        // جلب المنتجات الخاصة برصيد أول المدة
        $firstTermProductsQuery = FirstTermInvoiceProduct::where('product_id', $productId)
        ->whereHas('firstTermInvoice', function ($query) use ($branchId) {
            $query->when($branchId, function ($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            });
        })
            ->with([
                'firstTermInvoice' => function ($query) {
                    $query->select('id', 'date', 'percent_discount', 'code', 'currency_id');
                }
            ])
            ->with([
                'product' => function ($query) {
                    $query->select('id', 'currency_id');
                }
            ])
            ->get();

        // إعداد بيانات المنتجات الخاصة برصيد أول المدة
        foreach ($firstTermProductsQuery as $product) {
            $product->type = 'رصيد أول مدة';
            $product->currency_id = $product->product->currency_id;
            $product->date = $product->firstTermInvoice->date;
            $product->invoice_percent_discount = $product->firstTermInvoice->percent_discount;
            $product->invoice_id = $product->firstTermInvoice->id;
            $product->invoice_code = $product->firstTermInvoice->code;
            $product->invoice_type = 'FirstTermInvoice';
            $product->invoice_currency_id = $product->firstTermInvoice->currency_id;
        }

        // جلب المنتجات الخاصة بفواتير الشراء
        $purchaseInvoiceProductsQuery = PurchaseInvoiceProduct::where('product_id', $productId)
            ->whereHas('purchaseInvoice', function ($query) use ($branchId) {
                $query->when($branchId, function ($query) use ($branchId) {
                    $query->where('branch_id', $branchId);
                });
            })
            ->with([
                'purchaseInvoice' => function ($query) {
                    $query->select('id', 'date', 'percent_discount', 'code', 'currency_id');
                }
            ])
            ->with([
                'product' => function ($query) {
                    $query->select('id', 'currency_id');
                }
            ])
            ->get();

        // إعداد بيانات المنتجات الخاصة بفواتير الشراء
        foreach ($purchaseInvoiceProductsQuery as $product) {
            $product->type = 'شراء';
            $product->currency_id = $product->product->currency_id;
            $product->date = $product->purchaseInvoice->date;
            $product->invoice_percent_discount = $product->purchaseInvoice->percent_discount;
            $product->invoice_id = $product->purchaseInvoice->id;
            $product->invoice_code = $product->purchaseInvoice->code;
            $product->invoice_type = 'PurchaseInvoice';
            $product->invoice_currency_id = $product->purchaseInvoice->currency_id;
        }

        // جلب المنتجات الخاصة بمرتجعات الشراء
        $returnPurchaseInvoiceProductsQuery = ReturnPurchaseInvoiceProduct::where('product_id', $productId)
        ->whereHas('ReturnPurchaseInvoice', function ($query) use ($branchId) {
            $query->when($branchId, function ($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            });
        })
            ->with([
                'ReturnPurchaseInvoice' => function ($query) {
                    $query->select('id', 'date', 'percent_discount', 'code', 'currency_id');
                }
            ])
            ->with([
                'product' => function ($query) {
                    $query->select('id', 'currency_id');
                }
            ])
            ->get();

        // إعداد بيانات المنتجات الخاصة بمرتجعات الشراء
        foreach ($returnPurchaseInvoiceProductsQuery as $product) {
            $product->type = 'مرتجع شراء';
            $product->currency_id = $product->product->currency_id;
            $product->date = $product->ReturnPurchaseInvoice->date;
            $product->invoice_percent_discount = $product->ReturnPurchaseInvoice->percent_discount;
            $product->invoice_id = $product->ReturnPurchaseInvoice->id;
            $product->invoice_code = $product->ReturnPurchaseInvoice->code;
            $product->invoice_type = 'ReturnPurchaseInvoice';
            $product->invoice_currency_id = $product->ReturnPurchaseInvoice->currency_id;
        }

        // جلب المنتجات الخاصة بفواتير المبيعات
        $saleInvoiceProductsQuery = SaleInvoiceProduct::where('product_id', $productId)
        ->whereHas('saleInvoice', function ($query) use ($branchId) {
            $query->when($branchId, function ($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            });
        })
            ->with([
                'saleInvoice' => function ($query) {
                    $query->select('id', 'date', 'percent_discount', 'code', 'currency_id');
                }
            ])
            ->with([
                'product' => function ($query) {
                    $query->select('id', 'currency_id');
                }
            ])
            ->get();

        // إعداد بيانات المنتجات الخاصة بفواتير المبيعات
        foreach ($saleInvoiceProductsQuery as $product) {
            $product->type = 'مبيع';
            $product->currency_id = $product->product->currency_id;
            $product->date = $product->saleInvoice->date;
            $product->invoice_percent_discount = $product->saleInvoice->percent_discount;
            $product->invoice_id = $product->saleInvoice->id;
            $product->invoice_code = $product->saleInvoice->code;
            $product->invoice_type = 'SaleInvoice';
            $product->invoice_currency_id = $product->saleInvoice->currency_id;
        }

        // جلب المنتجات الخاصة بمرتجعات المبيعات
        $returnSaleInvoiceProductsQuery = ReturnSaleInvoiceProduct::where('product_id', $productId)
        ->whereHas('returnSaleInvoice', function ($query) use ($branchId) {
            $query->when($branchId, function ($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            });
        })
            ->with([
                'returnSaleInvoice' => function ($query) {
                    $query->select('id', 'date', 'percent_discount', 'code', 'currency_id');
                }
            ])
            ->with([
                'product' => function ($query) {
                    $query->select('id', 'currency_id');
                }
            ])
            ->get();

        // إعداد بيانات المنتجات الخاصة بمرتجعات المبيعات
        foreach ($returnSaleInvoiceProductsQuery as $product) {
            $product->type = 'مرتجع مبيع';
            $product->currency_id = $product->product->currency_id;
            $product->date = $product->returnSaleInvoice->date;
            $product->invoice_percent_discount = $product->returnSaleInvoice->percent_discount;
            $product->invoice_id = $product->returnSaleInvoice->id;
            $product->invoice_code = $product->returnSaleInvoice->code;
            $product->invoice_type = 'ReturnSaleInvoice';
            $product->invoice_currency_id = $product->returnSaleInvoice->currency_id;
        }

        // جلب المنتجات الخاصة بالتسوية الجردية الموجبة
        $positiveStorehouseEqualityProductsQuery = StorehouseEqualityProduct::where('product_id', $productId)
            ->where('quantity', '>', 0)
            ->whereHas('storehouseEquality', function ($query) use ($branchId) {
                $query->when($branchId, function ($query) use ($branchId) {
                    $query->where('branch_id', $branchId);
                });
            })
            ->with([
                'storehouseEquality' => function ($query) {
                    $query->select('id', 'date', 'percent_discount', 'code', 'currency_id');
                }
            ])
            ->with([
                'product' => function ($query) {
                    $query->select('id', 'currency_id');
                }
            ])
            ->get();

        // إعداد بيانات المنتجات الخاصة بالتسوية الجردية الموجبة
        foreach ($positiveStorehouseEqualityProductsQuery as $product) {
            $product->type = 'تسوية جردية موجبة';
            $product->date = $product->storehouseEquality->date;
            $product->currency_id = $product->product->currency_id;
            $product->invoice_percent_discount = $product->storehouseEquality->percent_discount;
            $product->invoice_id = $product->storehouseEquality->id;
            $product->invoice_code = $product->storehouseEquality->code;
            $product->invoice_currency_id = $product->storehouseEquality->currency_id;
            $product->invoice_type = 'StorehouseEquality';

        }

        // جلب المنتجات الخاصة بالتسوية الجردية السالبة
        $negativeStorehouseEqualityProductsQuery = StorehouseEqualityProduct::where('product_id', $productId)
        ->whereHas('storehouseEquality', function ($query) use ($branchId) {
            $query->when($branchId, function ($query) use ($branchId) {
                $query->where('branch_id', $branchId);
            });
        })
            ->where('quantity', '<', 0)
            ->with([
                'storehouseEquality' => function ($query) {
                    $query->select('id', 'date', 'percent_discount', 'code', 'currency_id');
                }
            ])
            ->with([
                'product' => function ($query) {
                    $query->select('id', 'currency_id');
                }
            ])
            ->get();

        // إعداد بيانات المنتجات الخاصة بالتسوية الجردية السالبة
        foreach ($negativeStorehouseEqualityProductsQuery as $product) {
            $product->type = 'تسوية جردية سالبة';
            $product->date = $product->storehouseEquality->date;
            $product->currency_id = $product->product->currency_id;
            $product->invoice_percent_discount = $product->storehouseEquality->percent_discount;
            $product->invoice_id = $product->storehouseEquality->id;
            $product->invoice_code = $product->storehouseEquality->code;
            $product->invoice_currency_id = $product->storehouseEquality->currency_id;
            $product->quantity *= -1;
        }

        // دمج جميع الاستعلامات في مصفوفة واحدة
        $products = array_merge(
            $purchaseInvoiceProductsQuery->toArray(),
            $returnPurchaseInvoiceProductsQuery->toArray(),
            $saleInvoiceProductsQuery->toArray(),
            $returnSaleInvoiceProductsQuery->toArray(),
            $positiveStorehouseEqualityProductsQuery->toArray(),
            $negativeStorehouseEqualityProductsQuery->toArray(),
        );

        // ترتيب المنتجات حسب التاريخ
        usort($products, function ($a, $b) {
            if ($a['date'] == $b['date']) {
                return strtotime($a['created_at']) - strtotime($b['created_at']);
            }
            return strtotime($a['date']) - strtotime($b['date']);
        });

        // تحويل رصيد أول المدة إلى مصفوفة وترتيبها
        $firstTermProducts = $firstTermProductsQuery->toArray();
        usort($firstTermProducts, function ($a, $b) {
            if ($a['date'] == $b['date']) {
                return strtotime($a['created_at']) - strtotime($b['created_at']);
            }
            return strtotime($a['date']) - strtotime($b['date']);
        });

        // دمج رصيد أول المدة مع المنتجات الأخرى
        $products = array_merge($firstTermProducts, $products);

        // إعداد مصفوفة لبيانات المنتجات النهائية
        $productsArray = [];
        $averageQty = 0;
        $averageTotal = 0;
        $avergaePrice = 0;

        // حساب المتوسطات وتحديث البيانات
        foreach ($products as $product) {
            if ($product['type'] == 'مرتجع شراء' || $product['type'] == 'مبيع' || $product['type'] == 'تسوية جردية سالبة') {
                $product['quantity'] *= -1;
                // $price = $averageTotal / $averageQty;
                $price = $averageQty != 0 ? $averageTotal / $averageQty : 0; // not so sure of it
            } else {
                if ($product['currency_id'] != $product['invoice_currency_id']) {
                    $product['net_price'] = $this->convertProductPrice($product['net_price'], $product['product_id'], $product['invoice_id'], $product['invoice_type']);
                }
                if ($product['invoice_percent_discount']) {
                    $decimal_percent = $product['invoice_percent_discount'] / 100;
                    $price = ($product['net_price'] / $product['quantity']) * (1 + $decimal_percent);
                } else {
                    $price = $product['net_price'] / $product['quantity'];
                }
            }
            $averageQty += $product['quantity'];
            $averageTotal += $product['quantity'] * $price;
            $avergaePrice = $averageQty != 0 ? $averageTotal / $averageQty : 0;
            $productsArray[] = [
                'type' => $product['type'],
                'invoice_id' => $product['invoice_id'],
                'invoice_code' => $product['invoice_code'],
                'quantity' => $product['quantity'],
                'price' => $price,
                'total_price' => $product['quantity'] * $price,
                'average_quantity' => $averageQty,
                'average_price' => $avergaePrice,
                'average_total' => $averageTotal
            ];
        }

        // إعداد البيانات النهائية للاستجابة
        $data = [
            'statements' => $productsArray,
            'average_price' => $avergaePrice,
        ];

        // إرجاع الاستجابة النهائية
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }


    public function getReportData($request)
    {
        // تحقق من صحة البيانات المُدخلة باستخدام الفحص الذي تم تنفيذه بواسطة الدالة requestValidator
        $validator = $this->requestValidator($request);

        // في حالة فشل الفحص، قم بإرجاع استجابة خطأ وأي أخطاء تم العثور عليها
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }


        $response = $this->report($request);
        $content = $response->getOriginalContent();

        // تنسيق البيانات للإعداد للإرجاع
        return [
            'product' => Product::find($request->input('product_id'))->name,
            'data' => $content['data']['statements']
        ];
    }

    public function reportPdf(Request $request)
    {
        $data = $this->getReportData($request);
        $html = view('pdf.reports.AveragePurchasePriceReport', $data)->render();
        $pdf = $this->pdf($html, 'average_purchase_price_report');
        return $pdf;
    }


    public function reportExcel(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $data = $this->getReportData($request);
        return Excel::download(new AveragePurchasePriceReportExport($data), 'average_purchase_price_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
