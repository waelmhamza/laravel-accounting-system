<?php

namespace App\Http\Controllers\Reports;

use App\Constants\MessageConstants;
use App\Exports\Reports\TotalCustomerReportExport;
use App\Exports\Reports\TotalCustomersReportExport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerMatching;
use App\Models\DifferenceBond;
use App\Models\GivenDiscountBond;
use App\Models\InternalOrder;
use App\Models\OpeningBalanceBond;
use App\Models\PayBond;
use App\Models\PurchaseInvoice;
use App\Models\ReceiptBond;
use App\Models\ReturnPurchaseInvoice;
use App\Models\ReturnSaleInvoice;
use App\Models\SaleInvoice;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ReportTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use League\CommonMark\Node\Block\Document;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use PDF;
use Maatwebsite\Excel\Facades\Excel;


class CustomersReportController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, ReportTrait ,ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Reports Total Customer Report', ['only' => ['totalCustomer', 'raseedModawar', 'bondFilter', 'withMtching', 'pdfTotalCustomer', 'excelTotalCustomer', 'getReportData']]);
        $this->middleware('permission:Reports Total Customers Report', ['only' => ['totalCustomers', 'pdfTotalCustomers', 'excelTotalCustomers', 'getCustomersReportData']]);
        $this->middleware('permission:Reports Total Customers Report|Reports Total Customer Report', ['only' => ['resourceData', 'viewCustomers']]);
    }

    public function resourceData()
    {
        $currencies = Currency::all();
        $categories = Category::all();

        // تنظيم البيانات في مصفوفة
        $data = [
            'currencies' => $currencies,
            'categories' => $categories,

        ];

        // إرجاع البيانات كاستجابة API مع رسالة نجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }
    public function viewCustomers(Request $request)
    {
        $customers = $this->getCustomers($request);
        return $this->apiResponse($customers, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'customer_id' => 'required|exists:customers,id',
            'report_currency_id' => 'required|exists:currencies,id',
            'data_currency_id' => 'nullable|exists:currencies,id',
            'category_id' => 'nullable|exists:categories,id',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
            'matching' => 'nullable|in:0,1',
            'bond_type' => [
                'nullable', 'in:1,2,3,4',
                function ($attribute, $value, $fail) use ($request) {
                    if (!empty($request['bond_type']) && (!empty($request['category_id'] || !empty($request['matching'])))) {
                        $fail('لا يجب أرسال تصنيف أو مطابقة اذا تم اختيار سند! .');
                    }
                }
            ],
            'detailed' => 'nullable|boolean',
            'money_in_words' => 'nullable|string|max:255',
        ]);
    }

    /**
     * حساب الترصيد الكلي للعميل بناءً على الطلبات المحددة.
     *
     * @param  Request  $request  الطلب الوارد.
     * @return \Illuminate\Http\JsonResponse  استجابة JSON تتضمن البيانات المطلوبة أو الأخطاء.
     */
    public function totalCustomer(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

            // إذا كان نوع السند محددًا في الطلب، يتم استدعاء دالة bondFilter
        if ($request->input('bond_type')) {
            $data = $this->bondFilter($request->input('bond_type'), $request);
        } else {
            $data = $this->customerBalance($request);
              // التحقق من وجود المطابقة
            if ($request->input('matching') == 1) {
                $latestCustomerMatching = $this->withMtching($request);
                if ($latestCustomerMatching) {
                    $matchingDate = $latestCustomerMatching->date;
                    $matchingCreatedAt = $latestCustomerMatching->created_at;
                    // filtering items so that it returns the matching at first then everything comes after it
                    $data['data'] = array_filter($data['data'], function ($item) use ($matchingDate, $matchingCreatedAt) {
                        if (strtotime($item['date']) > strtotime($matchingDate)) {
                            return true;
                        } elseif (strtotime($item['date']) == strtotime($matchingDate) && strtotime($item['created_at']) > strtotime($matchingCreatedAt)) {
                            return true;
                        }
                        return false;
                    });
                       // ترتيب البيانات حسب التاريخ والوقت
                    usort($data['data'], function ($a, $b) {
                        // التحقق من وجود المفتاح created_at قبل استخدامه
                        if (isset($a['created_at']) && isset($b['created_at'])) {
                            if ($a['date'] == $b['date']) {
                                return strtotime($a['created_at']) - strtotime($b['created_at']);
                            }
                        }
                        // إذا لم يكن المفتاح موجودًا في أحد العناصر، يمكنك استخدام تاريخ العنصر للفرز
                        return strtotime($a['date']) - strtotime($b['date']);
                    });
                }

                $latestSupplierMatchingData = [];
                if ($latestCustomerMatching) {
                    $latestSupplierMatchingData = [
                        'id' => $latestCustomerMatching->id,
                        'code' => $latestCustomerMatching->code,
                        'date' => $latestCustomerMatching->date,
                        'balance' => $latestCustomerMatching->balance,
                        'name' => $latestCustomerMatching->name,
                        'statement' => $latestCustomerMatching->statement,
                        'debtor' => 0,
                        'lender' => 0,
                    ];
                    array_unshift($data['data'], $latestSupplierMatchingData); // إدخال المطابقة للمصفوفة كأول عنصر
                }
            } elseif (!empty($request->input('from_date'))) {
                $revolvedBalance = $this->revolvedBalance($request->input('from_date'), $request->input('customer_id'), $request->input('report_currency_id'), $request->input('category_id'));
                array_unshift($data['data'], $revolvedBalance); // إدخال الرصيد المدور للمصفوفة كأول عنصر
            }
        }

        usort($data['data'], function ($a, $b) {
            return strtotime($a['date']) - strtotime($b['date']);
        });

        $previousBalance = 0;
        $totalDebtor = 0;
        $totalLender = 0;
        foreach ($data['data'] as &$item) {
            if ($item['name'] === 'مطابقة') {
                $previousBalance = $item['balance'];
                $totalDebtor += $previousBalance;
            } elseif ($item['name'] === 'رصيد مدور') {
                $previousBalance = $item['balance'];
            } else {
                $item['balance'] = $previousBalance + $item['debtor'] - $item['lender'];
                $previousBalance = $item['balance'];
                $totalDebtor += $item['debtor'];
                $totalLender += $item['lender'];
            }
        }

        unset($item);

        $totalBalance = $totalDebtor - $totalLender;

        $data = [
            'data' => $data['data'],
            'totalDebtor' => $totalDebtor,
            'totalLender' => $totalLender,
            'totalBalance' => $totalBalance,
        ];

        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * حساب الرصيد المدور للعميل بناءً على البيانات المتاحة قبل تاريخ محدد.
     *
     * @param  string|null  $fromDate  التاريخ الذي يتم الحساب حتى اليوم السابق له.
     * @param  int  $customerId  معرف العميل.
     * @param  int  $reportCurrencyId  معرف العملة المطلوبة للتقرير.
     * @param  int  $categoryId  معرّف التصنيف(اختياري).
     * @return array  البيانات المحسوبة للرصد المدور.
     */
    public function revolvedBalance($fromDate = null, $customerId, $reportCurrencyId, $categoryId)
    {
        $query1 = SaleInvoice::with(['currency'])->where('customer_id', $customerId)->where('status', '2');
        $query2 = ReturnSaleInvoice::with(['currency'])->where('customer_id', $customerId)->where('status', '2');
        $query3 = ReceiptBond::with(['currency'])->where('customer_id', $customerId);
        $query4 = PayBond::with(['currency'])->where('customer_id', $customerId);
        $query5 = OpeningBalanceBond::with(['currency'])->where('customer_id', $customerId);
        $query6 = GivenDiscountBond::with(['currency'])->where('customer_id', $customerId);
        $query7 = DifferenceBond::with(['currency'])->where('customer_id', $customerId);
        $query8 = PurchaseInvoice::with(['currency'])->where('customer_id', $customerId)->where('status', '2');
        $query9 = ReturnPurchaseInvoice::with(['currency'])->where('customer_id', $customerId)->where('status', '2');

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

            $query8->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });

            $query9->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });
        }

        $dates = array_filter([
            $query1->pluck('date')->min(),
            $query2->pluck('date')->min(),
            $query3->pluck('date')->min(),
            $query4->pluck('date')->min(),
            $query5->pluck('created_at')->min(),
            $query6->pluck('date')->min(),
            $query7->pluck('date')->min(),
            $query8->pluck('date')->min(),
            $query9->pluck('date')->min(),
        ]);

        $oldestDate = !empty($dates) ? min($dates) : null;


        $fromMinusOneDay = Carbon::parse($fromDate)->subDay();

        $query1->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query2->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query3->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query4->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        //////////////////////////////
        $fromDate = date('Y-m-d', strtotime($oldestDate));
        $toDate = date('Y-m-d', strtotime($fromMinusOneDay));
        $query5->whereBetween(DB::raw('DATE(created_at)'), [$fromDate, $toDate]);
        //////////////////////////////
        $query6->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query7->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query8->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query9->whereBetween('date', [$oldestDate, $fromMinusOneDay]);


        $saleInvoices = $query1->get();
        $returnSaleInvoices = $query2->get();
        $purchaseInvoices = $query8->get();
        $returnPurchaseInvoices = $query9->get();
        $receiptBonds = $query3->get();
        $payBonds = $query4->get();
        $openingBalanceBonds = $query5->get();
        $givenDiscountBonds = $query6->get();
        $differenceBonds = $query7->get();

        $in = 0;
        $out = 0;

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
            $in += $this->convertInvoiceCurrency($Invoice, 'SaleInvoice', $reportCurrencyId);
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
            $out += $this->convertInvoiceCurrency($Invoice, 'ReturnSaleInvoice', $reportCurrencyId);
        }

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
            $out += $this->convertInvoiceCurrency($Invoice, 'PurchaseInvoice', $reportCurrencyId);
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
            $in += $this->convertInvoiceCurrency($Invoice, 'ReturnPurchaseInvoice', $reportCurrencyId);
        }

        foreach ($receiptBonds as $Bond) {
            $out += $this->convertBondCurrency($Bond, 'ReceiptBond', $reportCurrencyId);
        }

        foreach ($payBonds as $Bond) {
            $in += $this->convertBondCurrency($Bond, 'PayBond', $reportCurrencyId);
        }
        foreach ($openingBalanceBonds as $Bond) {

            if ($Bond->debtor) {
                $in += $this->convertBondCurrency($Bond, 'OpeningBalanceBond', $reportCurrencyId);
            } else {
                $out = $this->convertBondCurrency($Bond, 'OpeningBalanceBond', $reportCurrencyId);
            }
        }
        foreach ($givenDiscountBonds as $Bond) {
            $out = $this->convertBondCurrency($Bond, 'GivenDiscountBond', $reportCurrencyId);
        }
        foreach ($differenceBonds as $Bond) {

            $in += $this->convertBondCurrency($Bond, 'DifferenceBond', $reportCurrencyId);
        }
        return [
            'date' => null,
            'code' => null,
            'name' => 'رصيد مدور',
            'statement' => null,
            'balance' => $in - $out,
            'debtor' => 0,
            'lender' => 0
        ];
    }

    /**
     * تصفية السندات بناءً على نوع السند.
     *
     * @param  int  $bondType  نوع السند (1: دفع، 2: قبض، 3: حسم ممنوح، 4: فرق حساب).
     * @param  Illuminate\Http\Request  $request  البيانات المرسلة مع الطلب.
     * @return array  البيانات المصفاة للسندات بالإضافة إلى حساب الرصيد للعميل.
     */
    public function bondFilter($bondType, $request)
    {
        $reportCurrencyId = $request->input('report_currency_id');
        $dataCurrencyId = $request->input('data_currency_id');
        $fromDate = $request->input('from_date');
        if (!empty($request->input('to_date'))) {
            $toDate = $request->input('to_date');
        } else {
            $toDate = date('Y-m-d', strtotime(now()));
        }
        $customerId = $request->input('customer_id');

        if ($bondType == 1) {
            $query = PayBond::with(['currency'])->where('customer_id', $customerId);
        } elseif ($bondType == 2) {
            $query = ReceiptBond::with(['currency'])->where('customer_id', $customerId);
        } elseif ($bondType == 3) {
            $query = GivenDiscountBond::with(['currency'])->where('customer_id', $customerId);
        } elseif ($bondType == 4) {
            $query = DifferenceBond::with(['currency'])->where('customer_id', $customerId);
        }

        // تطبيق معايير البحث على الاستعلام
        if (!empty($fromDate) && !empty($toDate)) {
            $query->whereBetween('date', [$fromDate, $toDate]);
        }

        if (!empty($dataCurrencyId)) {
            $query->where('currency_id', $dataCurrencyId);
        }
        if ($bondType == 4) {
            $bonds = $query->get(['id', 'code', 'balance_difference', 'date', 'currency_id']);
        } else {
            $bonds = $query->get(['id', 'code', 'amount', 'date', 'currency_id']);
        }

        $in = 0;
        $out = 0;

        foreach ($bonds as $bond) {
            if ($bondType == 1) {
                $bond['name'] = 'سند دفع';
                $bond['lender'] = 0;
                $bond['debtor'] = $this->convertBondCurrency($bond, 'PayBond', $reportCurrencyId);
                $bond['statement'] = 'سند دفع';
                $bond['exchanges'] =  $bond->exchanges()->with('currency:id,name')->get(['id', 'currency_id', 'exchange']);
                unset($bond['amount']);
                $in += $bond['debtor'];
            } elseif ($bondType == 2) {
                $bond['name'] = 'سند قبض';
                $bond['debtor'] = 0;
                $bond['lender'] = $this->convertBondCurrency($bond, 'ReceiptBond', $reportCurrencyId);
                $bond['statement'] = 'سند قبض';
                $bond['exchanges'] =  $bond->exchanges()->with('currency:id,name')->get(['id', 'currency_id', 'exchange']);
                unset($bond['amount']);
                $out += $bond['lender'];
            } elseif ($bondType == 3) {
                $bond['name'] = 'سند حسم ممنوح';
                $bond['debtor'] = 0;
                $bond['lender'] = $this->convertBondCurrency($bond, 'GivenDiscountBond', $reportCurrencyId);
                $bond['statement'] = 'سند حسم ممنوح';
                $bond['exchanges'] =  $bond->exchanges()->with('currency:id,name')->get(['id', 'currency_id', 'exchange']);
                unset($bond['amount']);
                $out += $bond['lender'];
            } elseif ($bondType == 4) {
                $bond['name'] = 'سند فرق حساب';
                $bond['lender'] = 0;
                $bond['debtor'] = $this->convertBondCurrency($bond, 'DifferenceBond', $reportCurrencyId);
                $bond['statement'] = 'سند فرق حساب';
                $bond['exchanges'] =  $bond->exchanges()->with('currency:id,name')->get(['id', 'currency_id', 'exchange']);
                unset($bond['balance_difference']);
                $in += $bond['debtor'];
            }
        }
        $bonds = $bonds->toArray();
        $balance = $in - $out;
        $data = [
            'customer_balance' => $balance,
            'data' => $bonds,
        ];
        return $data;
    }

    /**
     * جلب أحدث مطابقة للعميل.
     *
     * @param  Illuminate\Http\Request  $request  البيانات المرسلة مع الطلب.
     * @return mixed  بيانات أحدث مطابقة للعميل إذا وُجِدت، وإلا فـ null.
     */
    public function withMtching(Request $request)
    {
        $fromDate = $request->input('from_date');
        if (!empty($request->input('to_date'))) {
            $toDate = $request->input('to_date');
        } else {
            $toDate = date('Y-m-d', strtotime(now()));
        }
        $query = CustomerMatching::with([
            'customer' => function ($query) {
                $query->select('id', 'name', 'code', 'currency_id');
            },
        ])->where('customer_id', $request->input('customer_id'));

        if (!empty($fromDate) && !empty($toDate)) {
            $query->whereBetween('date', [$fromDate, $toDate]);
        }

        $latestCustomerMatching = $query->select('id', 'date', 'code', 'customer_id', 'customer_balance', 'created_at')
            ->latest('date')
            ->first();

        if ($latestCustomerMatching) {
            $latestCustomerMatching['balance'] = $latestCustomerMatching->customer_balance;
            $latestCustomerMatching['total_net_price'] = $latestCustomerMatching->customer_balance;
            $latestCustomerMatching['currency_id'] = $latestCustomerMatching->customer->currency_id;
            $latestCustomerMatching->name = 'مطابقة';
            $latestCustomerMatching->statement = null;

            $latestCustomerMatching->balance = $this->convertInvoiceCurrency(
                $latestCustomerMatching,
                'CustomerMatching',
                $request->input('report_currency_id')
            );
            unset($latestCustomerMatching->customer_balance);
            unset($latestCustomerMatching->total_net_price);
        }
        return $latestCustomerMatching;
    }

    public function getReportData(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $response = $this->totalCustomer($request);
        $content = $response->getOriginalContent();

        // استقبال البيانات المرسلة في الطلب، مثل رمز البحث، التاريخ، الحالة، اسم الزبون واسم المستودع
        $reportCurrency = Currency::find($request->input('report_currency_id'))->name;
        $dataCurrency = Currency::find($request->input('data_currency_id'))->name ?? null;
        $category = Category::find($request->input('category_id'))->name ?? null;
        $customer = Customer::find($request->input('customer_id'))->name ?? null;
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $payBonds = $request->input('bond_type');
        $matching = $request->input('matching');

        $data = [
            'reportCurrency' => $reportCurrency,
            'dataCurrency' => $dataCurrency,
            'category' => $category,
            'customer' => $customer,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'payBonds' => $payBonds,
            'matching' => $matching,
            'data' => $content,
        ];
        return $data;
    }

    public function pdfTotalCustomer(Request $request)
    {
        $data = $this->getReportData($request);
        $data['detailed'] = $request->input('detailed', false);
        $data['moneyInWords'] = $request->input('money_in_words');

        $html = view('pdf.reports.CustomerReport', $data)->render();
        $pdf = $this->pdf($html, 'Customer_report_');
        return $pdf;
    }

    public function excelTotalCustomer(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $data = $this->getReportData($request);

        return Excel::download(new TotalCustomerReportExport($data), 'Customer_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * استعلام عن العملاء وحساب الرصيد الإجمالي لهم.
     *
     * هذا التابع يستخدم لجلب بيانات العملاء وحساب الرصيد الإجمالي لهم، بناءً على العملة وفئة العميل.
     *
     * @param  Illuminate\Http\Request  $request  البيانات المرسلة مع الطلب.
     * @return mixed  بيانات العملاء مع الرصيد الإجمالي لهم، وكذلك حالة الاستجابة.
     */
    public function totalCustomers(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->input('branch_id');

        $validator = Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'customers_currency_id' => 'nullable|exists:currencies,id',
            'category_id' => 'nullable|exists:categories,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $customersQuery = Customer::query();
        if (!empty($request->input('customers_currency_id'))) {
            $customersQuery->where('currency_id', $request->input('customers_currency_id'));
        }
        if (!empty($branchId)) {
            $customersQuery->where('branch_id', $branchId);
        }
        $customers = $customersQuery->get(['id', 'code', 'name', 'category_id', 'currency_id']);

        $totalBalance = 0;
        $filterCustomers = [];
        foreach ($customers as $customer) {
            $request['customer_id'] = $customer->id;
            $balanceData = $this->customerBalance($request);
            // dd($balanceData);

            $customer['balance'] = $balanceData['customer_balance'];
            $totalBalance += $customer['balance'];

            if ($customer->balance != 0) {
                $filterCustomers[] = $customer;
            }
        }
        $data = [
            'customers' => $filterCustomers,
            'total_balance' => $totalBalance
        ];
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getCustomersReportData(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'customers_currency_id' => 'nullable|exists:currencies,id',
            'category_id' => 'nullable|exists:categories,id',
            'money_in_words' => 'nullable|string|max:255'
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $response = $this->totalCustomers($request);
        $content = $response->getOriginalContent();

        $reportCurrency = Currency::find($request->input('report_currency_id'))->name;
        $customersCurrency = Currency::find($request->input('customers_currency_id'))->name ?? null;
        $category = Category::find($request->input('category_id'))->name ?? null;

        $data = [
            'reportCurrency' => $reportCurrency,
            'customersCurrency' => $customersCurrency,
            'category' => $category,
            'data' => $content,
        ];
        return $data;
    }

    public function pdfTotalCustomers(Request $request)
    {
        $data = $this->getCustomersReportData($request);
        $data['moneyInWords'] = $request->input('money_in_words');

        $html = view('pdf.reports.CustomersReport', $data)->render();
        $pdf = $this->pdf($html, 'Customers_report_');
        return $pdf;
    }

    public function excelTotalCustomers(Request $request)
    {
        $data = $this->getCustomersReportData($request);

        return Excel::download(new TotalCustomersReportExport($data), 'Customers_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
