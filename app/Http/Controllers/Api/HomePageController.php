<?php

namespace App\Http\Controllers\Api;

use App\Constants\InvoiceStatusConstants;
use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\BoxReportController;
use App\Http\Controllers\Reports\CustomersReportController;
use App\Models\Box;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\SaleInvoice;
use App\Models\StockExchange;
use App\Models\User;
use App\Models\UserMoneyTransferBond;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ReportTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class HomePageController extends Controller
{
    use ApiResponseTrait, ReportTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Home Page Get Sales', ['only' => ['getSales']]);
        $this->middleware('permission:Home Page Get Exchanges And Stock Exchange', ['only' => ['getExchangesAndStockExchange']]);
        $this->middleware('permission:Home Page Get Customer Balance', ['only' => ['getCustomerBalance']]);
        $this->middleware('permission:Home Page Get Boxes Balance', ['only' => ['getBoxesBalance']]);
        $this->middleware('permission:Home Page Get Money Transfers', ['only' => ['getMoneyTransfers']]);
    }

    /**
     * جلب الفواتير بناءً على الفترة الزمنية وحالة الفاتورة
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getSales(Request $request)
    {
        // التحقق من صحة المدخلات
        $validator = Validator::make($request->all(), [
            'date' => 'required|in:today,last_month,last_year', // التحقق من أن المدخلات التاريخية صحيحة
            'status' => 'required|in:loan,cash_transfer_bank,all', // التحقق من أن حالة الفاتورة صحيحة
        ]);

        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $total = 0; // إجمالي المبيعات
        $categories = Category::where('category_id', null)->get(['id', 'name']); // جلب الفئات الرئيسية
        $categoriesArray = []; // مصفوفة لتخزين الفئات والمبيعات الخاصة بها

        // تحديد الفترات الزمنية
        [$startDate, $endDate] = $this->getDateRange($request->date);

        // تحديد الفواتير بناءً على حالة الفاتورة
        $statuses = $this->getStatuses($request->status);

        foreach ($categories as $category) {
            // جلب جميع الفئات الفرعية
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            array_push($childCategories, $category->id); // إضافة معرف التصنيف الرئيسي إلى قائمة التصنيفات الفرعية

            // تهيئة مصفوفة الفئة
            $categoriesArray[$category->id] = [
                'name' => $category->name,
                'sales' => 0,
            ];

            // جلب الفواتير بناءً على الفترة الزمنية المحددة وحالة الفاتورة
            $saleInvoices = SaleInvoice::whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories); // جلب الفواتير التي تحتوي على منتجات من الفئات الفرعية والفئة الرئيسية
            })->whereIn('status', $statuses)
                ->whereBetween('date', [$startDate, $endDate]) // جلب الفواتير بين التواريخ المحددة
                ->get();

            foreach ($saleInvoices as $saleInvoice) {
                // تصفية المنتجات التي تنتمي إلى الفئات الفرعية والفئة الرئيسية
                $filteredProducts = $saleInvoice->products->filter(function ($product) use ($childCategories) {
                    return in_array($product->category_id, $childCategories);
                });

                // حساب مجموع صافي الأسعار للمنتجات المفلترة
                $filteredTotalNetPrice = $filteredProducts->sum(function ($product) {
                    return $product->pivot->net_price;
                });

                // تطبيق الخصم بالنسبة المئوية إذا كان موجودًا
                if (isset($saleInvoice->percent_discount) && $saleInvoice->percent_discount != 0) {
                    $discountMultiplier = (100 + $saleInvoice->percent_discount) / 100;
                    $filteredTotalNetPrice *= $discountMultiplier; // تحديث السعر بعد تطبيق الخصم
                }

                // تحديث صافي السعر الإجمالي للفاتورة بعد التصفية
                $saleInvoice->total_net_price = $filteredTotalNetPrice;

                // تحويل سعر الفاتورة الصافي إلى عملة مختلفة إذا لزم الأمر.
                $convertedTotal = $this->convertInvoiceCurrency($saleInvoice, 'SaleInvoice', Currency::where('is_default', 1)->first()->id);

                // تحديث صافي السعر الإجمالي للتصنيف
                $categoriesArray[$category->id]['sales'] += $convertedTotal;
                $total += $convertedTotal; // تحديث إجمالي المبيعات
            }
        }

        // ترتيب التصنيفات بناءً على صافي السعر الإجمالي من الأعلى إلى الأقل
        usort($categoriesArray, function ($a, $b) {
            return $b['sales'] <=> $a['sales'];
        });

        // بناء البيانات للاستجابة
        $data = [
            'categories' => array_values($categoriesArray), // إعادة تعيين المفاتيح الرقمية للمصفوفة
            'total' => $total,
        ];

        // إرجاع الاستجابة JSON
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تحديد الفترات الزمنية بناءً على قيمة التاريخ المدخل
     *
     * @param string $date
     * @return array
     */
    private function getDateRange($date)
    {
        $today = Carbon::today();
        if ($date == 'today') {
            $startDate = $today; // بدء الفترة الزمنية اليوم
        } elseif ($date == 'last_month') {
            $startDate = $today->copy()->subMonth(); // بدء الفترة الزمنية قبل شهر من اليوم
        } elseif ($date == 'last_year') {
            $startDate = $today->copy()->subYear(); // بدء الفترة الزمنية قبل سنة من اليوم
        }
        $endDate = $today; // نهاية الفترة الزمنية اليوم

        return [$startDate, $endDate];
    }

    /**
     * تحديد حالات الفواتير بناءً على الحالة المدخلة
     *
     * @param string $status
     * @return array
     */
    private function getStatuses($status)
    {
        if ($status == 'loan') {
            return [InvoiceStatusConstants::LOAN_STATUS]; // إذا كانت الحالة قرض، جلب الفواتير ذات حالة القرض
        } elseif ($status == 'cash_transfer_bank') {
            return [
                InvoiceStatusConstants::CASH_STATUS, // جلب الفواتير النقدية
                InvoiceStatusConstants::TRANSFER_STATUS, // جلب الفواتير ذات حالة التحويل
                InvoiceStatusConstants::BANK_STATUS // جلب الفواتير البنكية
            ];
        } else {
            return [
                InvoiceStatusConstants::CASH_STATUS, // جلب جميع الفواتير ذات الحالات المختلفة
                InvoiceStatusConstants::LOAN_STATUS,
                InvoiceStatusConstants::TRANSFER_STATUS,
                InvoiceStatusConstants::BANK_STATUS
            ];
        }
    }




    /**
     * جلب أحدث قيم صرف العملات وأحدث قيمة لمؤشر البورصة.
     *
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على بيانات صرف العملات ومؤشر البورصة.
     */
    public function getExchangesAndStockExchange()
    {
        // جلب أحدث قيمة لمؤشر البورصة
        $lastStockExchange = StockExchange::select('value')->latest()->first();

        // جلب جميع العملات
        $currencies = Currency::get();

        // مصفوفة لتخزين بيانات صرف العملات
        $exchanges = [];

        // جلب أحدث قيمة صرف لكل عملة
        foreach ($currencies as $currency) {
            $exchange = Exchange::where('currency_id', $currency->id)->select('value')->latest()->first();
            if ($exchange) {
                $exchanges[] = [
                    "exchange" => $exchange->value,
                    "currency_name" => $currency->name,
                    "currency_id" => $currency->id,
                ];
            }
        }

        // إعداد البيانات للاستجابة
        $data = [
            'lastStockExchange' => $lastStockExchange,
            'exchanges' => $exchanges,
            'defaultCurrency' => Currency::where('is_default', 1)->first(),
        ];

        // إرجاع الاستجابة كـ JSON
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * جلب رصيد العميل مع تحويل العملة الافتراضية.
     *
     * @param \Illuminate\Http\Request $request طلب يحتوي على معرف العملة الخاصة بالعميل.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على بيانات رصيد العميل.
     */
    public function getCustomerBalance(Request $request)
    {
        // $searchCurrencyId = $request->input('report_currency_id');
        // تعيين معرف عملة العميل في الطلب
        $request['customers_currency_id'] = $request->customers_currency_id;

        // تعيين معرف العملة الافتراضية في التقرير
        $request['report_currency_id'] = $request->customers_currency_id;

        // إنشاء مثيل لـ CustomersReportController
        $customersController = new CustomersReportController();

        // استدعاء الدالة totalCustomers لجلب بيانات العملاء
        $customersController = $customersController->totalCustomers($request);

        // الحصول على محتوى الاستجابة الأصلية
        $customers = $customersController->getOriginalContent();

        // إرجاع البيانات كاستجابة JSON
        return $this->apiResponse($customers['data'], MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * جلب أرصدة الصناديق وتحويلها إلى العملة الافتراضية.
     *
     * @param \Illuminate\Http\Request $request طلب يحتوي على البيانات اللازمة.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على أرصدة الصناديق.
     */
    public function getBoxesBalance(Request $request)
    {
        $searchCurrencyId = $request->input('report_currency_id');

        //// الصناديق ////
        $boxesQuery = Box::where('currency_id', $searchCurrencyId)->with([
            'currency' => function ($query) {
                $query->select('id', 'name');
            }

        ])->get(); // جلب جميع الصناديق من قاعدة البيانات
        $boxes = []; // مصفوفة لتخزين بيانات الصناديق
        $boxesBalances = 0; // متغير لتجميع أرصدة الصناديق
        // حلقة لتكرار جميع الصناديق
        foreach ($boxesQuery as $box) {
            $boxController = new BoxReportController(); // إنشاء مثيل جديد لـ BoxReportController
            $request['box_id'] = $box->id; // تعيين معرف الصندوق في الطلب
            $boxController = $boxController->total($request); // جلب البيانات الإجمالية للصندوق
            $boxControllerData = $boxController->getOriginalContent(); // الحصول على محتوى الاستجابة الأصلية
            
            // إضافة بيانات الصندوق إلى المصفوفة
            $boxes[] = [
                'box_id' => $box->id,
                'box' => $box->name,
                'balance' => $boxControllerData['data']['balance'],
            ];

            // تجميع أرصدة الصناديق
            $boxesBalances += $boxControllerData['data']['balance'];
        }

        // إضافة الرصيد الإجمالي للصناديق إلى المصفوفة
        $data=[
            'boxes'=> $boxes,
            'boxes_balance'=> $boxesBalances,   
        ];

        // إرجاع البيانات كاستجابة JSON
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * جلب تحويلات الأموال من الفواتير
     *
     * @return array تحتوي على معلومات الفواتير ومجموع المبالغ المتبقية
     */
    public function getMoneyTransfers()
    {
        // الحصول على جميع الفواتير التي تحتوي على تحويلات نقدية (moneyTransfers)
        $saleInvoices = SaleInvoice::with(['box', 'customer', 'moneyTransfers.user', 'moneyTransferBonds'])
            ->whereHas('moneyTransfers')
            ->get();

        $moneyTransfers = []; // مصفوفة لتخزين بيانات الحوالات
        $total = 0; // متغير لتجميع المبالغ المتبقية

        // تكرار جميع الفواتير التي تحتوي على تحويلات نقدية
        foreach ($saleInvoices as $inv) {
            // تكرار جميع التحويلات النقدية في الفاتورة
            foreach ($inv->moneyTransfers as $transfer) {
                $user = $transfer->user; // جلب المستخدم المرتبط بالتحويل

                // حساب مجموع المبالغ في السندات النقدية للمستخدم
                $docsAmount = $inv->moneyTransferBonds
                    ->where('user_id', $transfer->user_id)
                    ->sum('amount');

                // تحديث مبلغ الحوالة بعد خصم المبالغ الموجودة في السندات النقدية
                $remainingAmount = $transfer->amount - $docsAmount;

                // إذا كان المبلغ المتبقي أكبر من صفر، يتم إضافته إلى الإجمالي وتخزين المعلومات
                if ($remainingAmount > 0) {
                    $total += $remainingAmount;

                    $info = [
                        'sale_invoice_date' => $inv->date, // تاريخ الفاتورة
                        'currency_name' => $inv->currency->name, // عملة الفاتورة 
                        'sale_invoice_id' => $inv->id, // معرف الفاتورة
                        'sale_invoice_code' => $inv->code, // رمز الفاتورة
                        'sale_invoice_customer' => $inv->customer->name, // اسم العميل
                        'sale_invoice_box' => $inv->box->name, // اسم الصندوق
                        'sale_invoice_user' => $user->first_name . ' ' . $user->last_name, // اسم المستخدم
                        'remain_amount' => $remainingAmount, // المبلغ المتبقي
                        'total_transfer_amount' => $transfer->amount,  //القيمة الواجب دفعها 
                        'paid_amount' => $docsAmount, //  القيمة المفوعة
                    ];

                    // إضافة المعلومات إلى مصفوفة الحوالات
                    $moneyTransfers['information'][] = $info;
                }
            }
        }

        // إضافة المجموع الإجمالي للمبالغ المتبقية إلى مصفوفة الحوالات
        $moneyTransfers['total'] = $total;

        // إرجاع مصفوفة الحوالات
        return $this->apiResponse($moneyTransfers, MessageConstants::INDEX_SUCCESS, 200);
    }

}
