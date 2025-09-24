<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\City;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\FirstTermBond;
use App\Models\SaleInvoice;
use App\Models\SaleInvoiceProduct;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class StatsController extends Controller
{

    use ApiResponseTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Stats Most Sold Products Stats', ['only' => ['mostSoldProducts', 'resourceData']]);
        $this->middleware('permission:Stats Top Customers Stats', ['only' => ['topCustomers']]);
        $this->middleware('permission:Stats Top Cities Stats', ['only' => ['topCities']]);
        $this->middleware('permission:Stats Capital Recycling Stats', ['only' => ['capitalRecycling']]);
    }

    public function resourceData()
    {
        $categories = Category::get();
        $currencies = Currency::get();
        $data = [
            'categories' => $categories,
            'currencies' => $currencies
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * عرض المنتجات الأكثر مبيعاً مرتبة حسب الكمية المباعة.
     *
     * يعتمد هذا على الفئة المرسلة وتاريخ البداية والنهاية (إذا تم تحديدها).
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function mostSoldProducts(Request $request)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'category_id' => 'required|exists:categories,id',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
        ]);

        // إذا فشل التحقق من الصحة، يتم إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استخراج القيم من الطلب
        $categoryId = $request->input('category_id');
        $fromDate = $request->input('from_date');
        $toDate = !empty($request->input('to_date')) ? $request->input('to_date') : date('Y-m-d', strtotime(now()));

        // بناء الاستعلام الأساسي للحصول على المنتجات الأكثر مبيعاً
        $query = SaleInvoiceProduct::whereHas('product', function ($productQuery) use ($categoryId) {
            $productQuery->when($categoryId != null, function ($subQuery) use ($categoryId) {
                $category = Category::find($categoryId);
                $childCategories = $category->allChildren()->pluck('id')->toArray();
                $childCategories[] = $categoryId;
                $subQuery->whereIn('category_id', $childCategories);
            });
        });

        // تطبيق التصفية حسب تاريخ البيع إذا كانت محددة
        if (!empty($fromDate)) {
            $query->whereHas('saleInvoice', function ($invoiceQuery) use ($fromDate, $toDate) {
                $invoiceQuery->whereBetween('date', [$fromDate, $toDate]);
            });
        }

        // اختيار المنتج ومعرفة مجموع الكميات المباعة وترتيبها تنازلياً
        $query->selectRaw('product_id, SUM(quantity) as total_sale_quantity')
        ->groupBy('product_id')
        ->orderBy('total_sale_quantity', 'desc');

        // الحصول على النتائج مع المنتجات المرتبطة
        $results = $query->with('product')->get();

        // تشكيل الاستجابة المطلوبة
        $response = $results->map(function ($item) {
            return [
                'id' => $item->product->id,
                'name' => $item->product->name,
                'total_sale_quantity' => $item->total_sale_quantity,
                'unit' => $item->product->unit->name
            ];
        });

        // إرجاع الاستجابة النهائية
        return $this->apiResponse($response, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * عرض العملاء الأعلى شراءً بناءً على الفئة المحددة، والعملة، وتواريخ البداية والنهاية (إذا تم تحديدها).
     * يعتمد رصيد العميل على مجموع صافي أسعار فواتير البيع الخاصة به.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function topCustomers(Request $request)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'category_id' => 'nullable|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
        ]);

        // إذا فشل التحقق من الصحة، يتم إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استخراج القيم من الطلب
        $categoryId = $request->input('category_id');
        $currencyId = $request->input('currency_id');
        $fromDate = $request->input('from_date');
        $toDate = !empty($request->input('to_date')) ? $request->input('to_date') : date('Y-m-d', strtotime(now()));

        // الحصول على العملاء الذين لديهم فواتير بيع وتطابق العملة المحددة
        $customers = Customer::where('currency_id', $currencyId)->whereHas('saleInvoices', function ($query) use ($fromDate, $toDate, $categoryId) {
            // تطبيق التصفية حسب تاريخ البيع إذا كانت محددة
            if ($fromDate) {
                $query->whereBetween('date', [$fromDate, $toDate]);
            }

            // تطبيق التصفية حسب الفئة إذا كانت محددة
            if ($categoryId) {
                $category = Category::find($categoryId);
                $childCategories = $category->allChildren()->pluck('id')->toArray();
                $childCategories[] = $categoryId;

                $query->whereHas('products', function ($subQuery) use ($childCategories) {
                    $subQuery->whereIn('category_id', $childCategories);
                });
            }
        })->get();

        $customersArr = [];
        foreach ($customers as $customer) {
            // الحصول على فواتير البيع الخاصة بكل عميل
            $salesQuery = $customer->saleInvoices();

            // تطبيق التصفية حسب تاريخ البيع إذا كانت محددة
            if ($fromDate) {
                $salesQuery->whereBetween('date', [$fromDate, $toDate]);
            }

            // تطبيق التصفية حسب الفئة إذا كانت محددة
            if ($categoryId) {
                $category = Category::find($categoryId);
                $childCategories = $category->allChildren()->pluck('id')->toArray();
                $childCategories[] = $categoryId;

                $salesQuery->whereHas('products', function ($subQuery) use ($childCategories) {
                    $subQuery->whereIn('category_id', $childCategories);
                });
            }

            $saleInvoices = $salesQuery->get();

            // حساب رصيد العميل بناءً على فواتير البيع
            $balance = $saleInvoices->sum(function ($invoice) use ($categoryId, $customer) {
                if ($categoryId) {
                    $category = Category::find($categoryId);
                    $childCategories = $category->allChildren()->pluck('id')->toArray();
                    $childCategories[] = $categoryId;

                    // تصفية المنتجات بناءً على الفئة المحددة وفئات الأطفال
                    $filteredProducts = $invoice->products->filter(function ($product) use ($childCategories) {
                        return in_array($product->category_id, $childCategories);
                    });

                    // مجموع صافي الأسعار للمنتجات المفلترة
                    $filteredTotalNetPrice = $filteredProducts->sum(function ($product) {
                        return $product->pivot->net_price;
                    });

                    // تطبيق الخصم بالنسبة المئوية إذا كان موجودًا
                    if (isset($invoice->percent_discount) && $invoice->percent_discount != 0) {
                        $discountMultiplier = (100 + $invoice->percent_discount) / 100;
                        $filteredTotalNetPrice *= $discountMultiplier;
                    }

                    // تحديث صافي السعر الإجمالي للفاتورة بعد التصفية
                    $invoice->total_net_price = $filteredTotalNetPrice;
                }

                // تحويل العملة وحساب الرصيد
                return $this->convertInvoiceCurrency($invoice, 'SaleInvoice', $customer->currency_id);
            });

            // إضافة بيانات العميل إلى المصفوفة
            $customersArr[] = [
                'id' => $customer->id,
                'name' => $customer->name,
                'balance' => $balance,
            ];
        }

        // ترتيب العملاء حسب الرصيد تنازلياً
        usort($customersArr, function ($a, $b) {
            return $b['balance'] <=> $a['balance'];
        });

        // إرجاع الاستجابة النهائية
        return $this->apiResponse($customersArr, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * عرض المدن الأعلى شراءً بناءً على الفئة المحددة، وتواريخ البداية والنهاية (إذا تم تحديدها).
     * يعتمد رصيد المدينة على مجموع أرصدة عملائها.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function topCities(Request $request)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'category_id' => 'nullable|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
        ]);

        // إذا فشل التحقق من الصحة، يتم إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استخراج القيم من الطلب
        $categoryId = $request->input('category_id');
        $currencyId = $request->input('currency_id');
        $fromDate = $request->input('from_date');
        $toDate = !empty($request->input('to_date')) ? $request->input('to_date') : date('Y-m-d', strtotime(now()));

        // الحصول على المدن التي لديها عملاء بفواتير بيع تتطابق مع الفلاتر المحددة
        $cities = City::whereHas('customers', function ($customersQuery) use ($fromDate, $toDate, $categoryId) {
            $customersQuery->whereHas('saleInvoices', function ($salesQuery) use ($fromDate, $toDate, $categoryId) {
                if ($fromDate) {
                    $salesQuery->whereBetween('date', [$fromDate, $toDate]);
                }
                if ($categoryId) {
                    $category = Category::find($categoryId);
                    $childCategories = $category->allChildren()->pluck('id')->toArray();
                    $childCategories[] = $categoryId;

                    $salesQuery->whereHas('products', function ($productsQuery) use ($childCategories) {
                        $productsQuery->whereIn('category_id', $childCategories);
                    });
                }
            });
        })->get();

        // مصفوفة لتخزين البيانات النهائية للمدن
        $citiesArr = [];

        // حساب الرصيد لكل مدينة بناءً على أرصدة عملائها
        foreach ($cities as $city) {
            $city->balance = 0;
            foreach ($city->customers as $customer) {
                // الحصول على فواتير البيع الخاصة بكل عميل
                $salesQuery = $customer->saleInvoices();

                // تطبيق التصفية حسب تاريخ البيع إذا كانت محددة
                if ($fromDate) {
                    $salesQuery->whereBetween('date', [$fromDate, $toDate]);
                }

                // تطبيق التصفية حسب الفئة إذا كانت محددة
                if ($categoryId) {
                    $category = Category::find($categoryId);
                    $childCategories = $category->allChildren()->pluck('id')->toArray();
                    $childCategories[] = $categoryId;

                    $salesQuery->whereHas('products', function ($subQuery) use ($childCategories) {
                        $subQuery->whereIn('category_id', $childCategories);
                    });
                }

                $saleInvoices = $salesQuery->get();

                // حساب رصيد العميل بناءً على فواتير البيع
                $balance = $saleInvoices->sum(function ($invoice) use ($categoryId, $currencyId) {
                    if ($categoryId) {
                        $category = Category::find($categoryId);
                        $childCategories = $category->allChildren()->pluck('id')->toArray();
                        $childCategories[] = $categoryId;

                        // تصفية المنتجات بناءً على الفئة المحددة وفئات الأطفال
                        $filteredProducts = $invoice->products->filter(function ($product) use ($childCategories) {
                            return in_array($product->category_id, $childCategories);
                        });

                        // مجموع صافي الأسعار للمنتجات المفلترة
                        $filteredTotalNetPrice = $filteredProducts->sum(function ($product) {
                            return $product->pivot->net_price;
                        });

                        // تطبيق الخصم بالنسبة المئوية إذا كان موجودًا
                        if (isset($invoice->percent_discount) && $invoice->percent_discount != 0) {
                            $discountMultiplier = (100 + $invoice->percent_discount) / 100;
                            $filteredTotalNetPrice *= $discountMultiplier;
                        }

                        // تحديث صافي السعر الإجمالي للفاتورة بعد التصفية
                        $invoice->total_net_price = $filteredTotalNetPrice;
                    }

                    // تحويل العملة وحساب الرصيد
                    return $this->convertInvoiceCurrency($invoice, 'SaleInvoice', $currencyId);
                });
                $city->balance += $balance;
            }

            // إضافة بيانات المدينة إلى المصفوفة
            $citiesArr[] = [
                'id' => $city->id,
                'name' => $city->name,
                'balance' => $city->balance,
            ];
        }

        // ترتيب المدن حسب الرصيد تنازلياً
        usort($citiesArr, function ($a, $b) {
            return $b['balance'] <=> $a['balance'];
        });

        // إرجاع الاستجابة النهائية
        return $this->apiResponse($citiesArr, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * حساب إعادة تدوير رأس المال بناءً على فئة محددة.
     * يعتمد على مجموع مبيعات الفئة وسندات المدة الأولى المتعلقة بها.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function capitalRecycling(Request $request)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'category_id' => 'required|exists:categories,id',
        ]);

        // إذا فشل التحقق من الصحة، يتم إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استخراج معرف الفئة من الطلب
        $categoryId = $request->input('category_id');

        // العثور على الفئة بناءً على المعرف
        $category = Category::find($categoryId);

        // الحصول على معرفات الفئات الفرعية
        $childCategories = $category->allChildren()->pluck('id')->toArray();
        $childCategories[] = $categoryId;

        // الحصول على معرف عملة الفئة
        $categoryCurrencyId = $category->currency_id;

        // الحصول على فواتير البيع التي تحتوي على منتجات تنتمي إلى الفئات المحددة
        $saleInvoices = SaleInvoice::whereHas('products', function ($query) use ($childCategories) {
            $query->whereIn('category_id', $childCategories);
        })->get();

        // حساب مجموع المبيعات بعد تصفية المنتجات وتحويل العملة
        $salesSum = $saleInvoices->sum(function ($invoice) use ($childCategories, $categoryCurrencyId) {
            // تصفية المنتجات بناءً على الفئات المحددة
            $filteredProducts = $invoice->products->filter(function ($product) use ($childCategories) {
                return in_array($product->category_id, $childCategories);
            });

            // حساب مجموع صافي الأسعار للمنتجات المفلترة
            $filteredTotalNetPrice = $filteredProducts->sum(function ($product) {
                return $product->pivot->net_price;
            });

            // تطبيق الخصم بالنسبة المئوية إذا كان موجودًا
            if (isset($invoice->percent_discount) && $invoice->percent_discount != 0) {
                $discountMultiplier = (100 + $invoice->percent_discount) / 100;
                $filteredTotalNetPrice *= $discountMultiplier;
            }

            // تحديث صافي السعر الإجمالي للفاتورة بعد التصفية
            $invoice->total_net_price = $filteredTotalNetPrice;

            // تحويل العملة وإرجاع المجموع
            return $this->convertInvoiceCurrency($invoice, 'SaleInvoice', $categoryCurrencyId);
        });

        // الحصول على سندات المدة الأولى المتعلقة بالفئات المحددة
        $firstTermBonds = FirstTermBond::whereIn('category_id', $childCategories)->get();

        // حساب مجموع سندات المدة الأولى بعد تحويل العملة
        $bondsSum = $firstTermBonds->sum(function ($bond) use ($categoryCurrencyId) {
            return $this->convertBondCurrency($bond, 'FirstTermBond', $categoryCurrencyId);
        });

        // إعداد البيانات النهائية للاستجابة
        $data = [
            'sales_sum' => $salesSum,
            'first_term_bonds_sum' => $bondsSum,
            'capital_recycling' => $bondsSum != 0 ? $salesSum / $bondsSum : 0
        ];

        // إرجاع الاستجابة النهائية
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }



}