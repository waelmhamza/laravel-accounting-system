<?php

namespace App\Http\Controllers\Reports;


use App\Constants\MessageConstants;
use App\Exports\Reports\TotalSupplierReportExport;
use App\Exports\Reports\TotalSuppliersReportExport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Currency;
use App\Models\GainDiscountBond;
use App\Models\OpeningBalanceBond;
use App\Models\PayBond;
use App\Models\PurchaseInvoice;
use App\Models\ReceiptBond;
use App\Models\ReturnPurchaseInvoice;
use App\Models\Supplier;
use App\Models\SupplierMatching;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ReportTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use PDF;

class SuppliersReportsController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, ReportTrait, ServicesTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Reports Total Supplier Report', ['only' => ['totalSupplier', 'revolvedBalance', 'bondFilter', 'withMtching', 'pdfTotalSupplier', 'excelTotalSupplier', 'getReportData']]);
        $this->middleware('permission:Reports Total Suppliers Report', ['only' => ['totalSuppliers', 'pdfTotalSuppliers', 'excelTotalSuppliers', 'getSuppliersReportData']]);
        $this->middleware('permission:Reports Total Suppliers Report|Reports Total Supplier Report', ['only' => ['resourceData', 'viewSuppliers']]);
    }

    public function resourceData()
    {
        $currencies = Currency::all();
        $categories = Category::all();

        $data = [
            'currencies' => $currencies,
            'categories' => $categories,

        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    public function viewSuppliers(Request $request)
    {
        $suppliers = $this->getSuppliers($request);
        return $this->apiResponse($suppliers, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function requestValidator(Request $request)
    {
        return Validator::make($request->all(), [
            'supplier_id' => 'required|exists:suppliers,id',
            'report_currency_id' => 'required|exists:currencies,id',
            'data_currency_id' => 'nullable|exists:currencies,id',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
            'category_id' => [
                "nullable",
                "exists:categories,id",
                function ($attribute, $value, $fail) use ($request) {
                    if ($value && !empty($request['matching']) || !empty($request['bond_type'])) {
                        $fail('يجب ارسال معرف الصنف بدون مطابقة أو نوع سند');
                    }
                }
            ],
            'matching' => [
                "nullable",
                "in:0,1",
                function ($attribute, $value, $fail) use ($request) {
                    if ($value && !empty($request['category_id']) || !empty($request['bond_type'])) {
                        $fail('يجب ارسال مع مطابقة بدون معرف صنف أو نوع سند');
                    }
                }
            ],
            'bond_type' => [
                "nullable",
                "in:1,2,3",
                function ($attribute, $value, $fail) use ($request) {
                    if ($value && !empty($request['category_id']) || !empty($request['matching'])) {
                        $fail('يجب ارسال نوع سند بدون معرف صنف أو مطابقة');
                    }
                }
            ],
            'money_in_words' => 'nullable|string|max:255',
        ]);
    }

    /**
     * دالة لإعداد تقرير الموردين بناءً على مدخلات المستخدم
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function totalSupplier(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استقبال البيانات بناءً على نوع السند
        if ($request->input('bond_type')) {
            $data = $this->bondFilter($request->input('bond_type'), $request);
        } else {
            $data = $this->supplierBalance($request);

            if ($request->input('matching') == 1) {
                $latestSupplierMatching = $this->withMtching($request);
                if ($latestSupplierMatching) {
                    $matchingDate = $latestSupplierMatching->date;
                    $matchingCreatedAt = $latestSupplierMatching->created_at;

                    // تصفية العناصر بحيث يتم إرجاع المطابقة أولاً ثم كل شيء يأتي بعدها
                    $data['data'] = array_filter($data['data'], function ($item) use ($matchingDate, $matchingCreatedAt) {
                        if (strtotime($item['date']) > strtotime($matchingDate)) {
                            return true;
                        } elseif (strtotime($item['date']) == strtotime($matchingDate) && strtotime($item['created_at']) > strtotime($matchingCreatedAt)) {
                            return true;
                        }
                        return false;
                    });

                    // ترتيب العناصر حسب التاريخ والوقت
                    usort($data['data'], function ($a, $b) {
                        if (isset($a['created_at']) && isset($b['created_at'])) {
                            if ($a['date'] == $b['date']) {
                                return strtotime($a['created_at']) - strtotime($b['created_at']);
                            }
                        }
                        return strtotime($a['date']) - strtotime($b['date']);
                    });
                }

                // إدخال بيانات المطابقة الأخيرة كأول عنصر في المصفوفة
                $latestSupplierMatchingData = [];
                if ($latestSupplierMatching) {
                    $latestSupplierMatchingData = [
                        'id' => $latestSupplierMatching->id,
                        'code' => $latestSupplierMatching->code,
                        'date' => $latestSupplierMatching->date,
                        'balance' => $latestSupplierMatching->balance,
                        'name' => $latestSupplierMatching->name,
                        'statement' => $latestSupplierMatching->statement,
                        'debtor' => 0,
                        'lender' => 0,
                    ];
                    array_unshift($data['data'], $latestSupplierMatchingData);
                }
            } elseif (!empty($request->input('from_date'))) {
                $revolvedBalance = $this->revolvedBalance($request->input('from_date'), $request->input('supplier_id'), $request->input('report_currency_id'), $request->input('category_id'));
                array_unshift($data['data'], $revolvedBalance);
            }
        }

        // ترتيب العناصر حسب التاريخ
        usort($data['data'], function ($a, $b) {
            return strtotime($a['date']) - strtotime($b['date']);
        });

        $previousBalance = 0;
        $totalDebtor = 0;
        $totalLender = 0;

        // حساب الرصيد السابق والمدين والدائن لكل عنصر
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

        // إعداد البيانات النهائية للاستجابة
        $data = [
            'data' => $data['data'],
            'totalDebtor' => $totalDebtor,
            'totalLender' => $totalLender,
            'totalBalance' => $totalBalance,
        ];

        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * دالة لحساب الرصيد المدور بناءً على تاريخ البداية ومعرف المورد ومعرف العملة ومعرف الفئة.
     *
     * @param string $fromDate تاريخ البداية
     * @param int $supplierId معرف المورد
     * @param int $reportCurrencyId معرف العملة للتقرير
     * @param int|null $categoryId معرف الفئة (اختياري)
     * @return array معلومات الرصيد المدور
     */
    public function revolvedBalance($fromDate, $supplierId, $reportCurrencyId, $categoryId)
    {
        // إعداد الاستعلامات للحصول على بيانات سندات القبض والسداد، والفواتير، والرصيد الافتتاحي، وخصم الربح
        $query3 = ReceiptBond::with(['currency'])->where('supplier_id', $supplierId);
        $query4 = PayBond::with(['currency'])->where('supplier_id', $supplierId);
        $query5 = OpeningBalanceBond::with(['currency'])->where('supplier_id', $supplierId);
        $query6 = GainDiscountBond::with(['currency'])->where('supplier_id', $supplierId);
        $query8 = PurchaseInvoice::with(['currency'])->where('supplier_id', $supplierId)->where('status', '2');
        $query9 = ReturnPurchaseInvoice::with(['currency'])->where('supplier_id', $supplierId)->where('status', '2');

        // تطبيق فلتر على الفواتير وسندات المصروف بناءً على فئات المنتجات إذا تم تحديد فئة
        if (!empty($categoryId)) {
            $category = Category::find($categoryId);
            $childCategories = $category->allChildren()->pluck('id')->toArray();
            $childCategories[] = $categoryId;

            $query8->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });

            $query9->whereHas('products', function ($subQuery) use ($childCategories) {
                $subQuery->whereIn('category_id', $childCategories);
            });
        }

        // العثور على أقدم تاريخ من جميع الاستعلامات
        $dates = array_filter([
            $query3->pluck('date')->min(),
            $query4->pluck('date')->min(),
            $query5->pluck('created_at')->min(),
            $query6->pluck('date')->min(),
            $query8->pluck('date')->min(),
            $query9->pluck('date')->min(),
        ]);

        $oldestDate = !empty($dates) ? min($dates) : null;

        // حساب تاريخ اليوم السابق لتاريخ البداية
        $fromMinusOneDay = Carbon::parse($fromDate)->subDay();

        // تطبيق الفلترة للتواريخ
        $query3->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query4->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $fromDate = date('Y-m-d', strtotime($oldestDate));
        $toDate = date('Y-m-d', strtotime($fromMinusOneDay));
        $query5->whereBetween(DB::raw('DATE(created_at)'), [$fromDate, $toDate]);
        $query6->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query8->whereBetween('date', [$oldestDate, $fromMinusOneDay]);
        $query9->whereBetween('date', [$oldestDate, $fromMinusOneDay]);

        // جلب البيانات من الاستعلامات
        $purchaseInvoices = $query8->get();
        $returnPurchaseInvoices = $query9->get();
        $receiptBonds = $query3->get();
        $payBonds = $query4->get();
        $openingBalanceBonds = $query5->get();
        $gainDiscountBonds = $query6->get();

        // حساب القيم الداخلة والخارجة
        $in = 0;
        $out = 0;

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
                $out += $this->convertBondCurrency($Bond, 'OpeningBalanceBond', $reportCurrencyId);
            }
        }

        foreach ($gainDiscountBonds as $Bond) {
            $in += $this->convertBondCurrency($Bond, 'GainDiscountBond', $reportCurrencyId);
        }

        // إعداد البيانات النهائية للرصيد المدور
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
     * دالة لتصفية السندات بناءً على نوع السند وبيانات الطلب.
     *
     * @param int $bondType نوع السند (1: سند دفع، 2: سند قبض، 3: سند حسم مكتسب)
     * @param Request $request بيانات الطلب
     * @return array بيانات السندات المصفاة
     */
    public function bondFilter($bondType, $request)
    {
        // الحصول على البيانات من الطلب
        $reportCurrencyId = $request->input('report_currency_id');
        $dataCurrencyId = $request->input('data_currency_id');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date') ?: date('Y-m-d', strtotime(now()));
        $supplierId = $request->input('supplier_id');

        // تحديد الاستعلام بناءً على نوع السند
        if ($bondType == 1) {
            $query = PayBond::with(['currency'])->where('supplier_id', $supplierId);
        } elseif ($bondType == 2) {
            $query = ReceiptBond::with(['currency'])->where('supplier_id', $supplierId);
        } elseif ($bondType == 3) {
            $query = GainDiscountBond::with(['currency'])->where('supplier_id', $supplierId);
        }

        // تطبيق معايير البحث على الاستعلام
        if (!empty($fromDate) && !empty($toDate)) {
            $query->whereBetween('date', [$fromDate, $toDate]);
        }

        if (!empty($dataCurrencyId)) {
            $query->where('currency_id', $dataCurrencyId);
        }

        // جلب البيانات بناءً على الاستعلام
        $bonds = $query->get(['id', 'code', 'amount', 'date', 'currency_id']);

        $in = 0;
        $out = 0;

        foreach ($bonds as $bond) {
            // معالجة السند بناءً على نوعه
            if ($bondType == 1) {
                $bond['name'] = 'سند دفع';
                $bond['lender'] = 0;
                $bond['debtor'] = $this->convertBondCurrency($bond, 'PayBond', $reportCurrencyId);
                $bond['statement'] = 'سند دفع';
                $bond['exchanges'] = $bond->exchanges()->with('currency:id,name')->get(['id', 'currency_id', 'exchange']);
                unset($bond['amount']);
                $in += $bond['debtor'];
            } elseif ($bondType == 2) {
                $bond['name'] = 'سند قبض';
                $bond['debtor'] = 0;
                $bond['lender'] = $this->convertBondCurrency($bond, 'ReceiptBond', $reportCurrencyId);
                $bond['statement'] = 'سند قبض';
                $bond['exchanges'] = $bond->exchanges()->with('currency:id,name')->get(['id', 'currency_id', 'exchange']);
                unset($bond['amount']);
                $out += $bond['lender'];
            } elseif ($bondType == 3) {
                $bond['name'] = 'سند حسم مكتسب';
                $bond['lender'] = 0;
                $bond['debtor'] = $this->convertBondCurrency($bond, 'GainDiscountBond', $reportCurrencyId);
                $bond['statement'] = 'سند حسم مكتسب';
                $bond['exchanges'] = $bond->exchanges()->with('currency:id,name')->get(['id', 'currency_id', 'exchange']);
                unset($bond['amount']);
                $in += $bond['debtor'];
            }
        }

        $bonds = $bonds->toArray();
        $balance = $in - $out;

        // إعداد البيانات النهائية
        $data = [
            'supplier_balance' => $balance,
            'data' => $bonds,
        ];

        return $data;
    }

    /**
     * دالة للحصول على أحدث عملية مطابقة لمورّد بناءً على معايير البحث.
     *
     * @param Request $request بيانات الطلب التي تحتوي على معايير البحث
     * @return mixed أحدث عملية مطابقة للمورّد أو null إذا لم توجد
     */
    public function withMtching(Request $request)
    {
        // الحصول على التواريخ من الطلب
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date') ?: date('Y-m-d', strtotime(now()));

        // بناء الاستعلام لجلب بيانات المطابقة
        $query = SupplierMatching::with([
            'supplier' => function ($query) {
                $query->select('id', 'name', 'code', 'currency_id');
            },
        ])->where('supplier_id', $request->input('supplier_id'));

        // تطبيق معايير التاريخ إذا كانت موجودة
        if (!empty($fromDate) && !empty($toDate)) {
            $query->whereBetween('date', [$fromDate, $toDate]);
        }

        // جلب أحدث عملية مطابقة بناءً على التاريخ
        $latestSupplierMatching = $query->select('id', 'date', 'code', 'supplier_id', 'supplier_balance', 'created_at')
            ->latest('date')
            ->first();

        // إذا وجدت عملية مطابقة، قم بتنسيق البيانات
        if ($latestSupplierMatching) {
            $latestSupplierMatching['balance'] = $latestSupplierMatching->supplier_balance;
            $latestSupplierMatching['total_net_price'] = $latestSupplierMatching->supplier_balance;
            $latestSupplierMatching['currency_id'] = $latestSupplierMatching->supplier->currency_id;
            $latestSupplierMatching->name = 'مطابقة';
            $latestSupplierMatching->statement = null;

            // تحويل العملة للرصيد
            $latestSupplierMatching->balance = $this->convertInvoiceCurrency(
                $latestSupplierMatching,
                'SupplierMatching',
                $request->input('report_currency_id')
            );

            // إزالة الحقول غير الضرورية
            unset($latestSupplierMatching->supplier_balance);
            unset($latestSupplierMatching->total_net_price);
        }

        return $latestSupplierMatching;
    }

    public function getReportData(Request $request)
    {
        $validator = $this->requestValidator($request);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $response = $this->totalSupplier($request);
        $content = $response->getOriginalContent();

        // استقبال البيانات المرسلة في الطلب، مثل رمز البحث، التاريخ، الحالة، اسم الزبون واسم المستودع
        $reportCurrency = Currency::find($request->input('report_currency_id'))->name;
        $dataCurrency = Currency::find($request->input('data_currency_id'))->name ?? null;
        $category = Category::find($request->input('category_id'))->name ?? null;
        $supplier = Supplier::find($request->input('supplier_id'))->name ?? null;
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $bonds = $request->input('bond_type');
        $matching = $request->input('matching');

        $data = [
            'reportCurrency' => $reportCurrency,
            'dataCurrency' => $dataCurrency,
            'category' => $category,
            'supplier' => $supplier,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'bonds' => $bonds,
            'matching' => $matching,
            'data' => $content,
        ];
        return $data;
    }

    public function pdfTotalSupplier(Request $request)
    {
        $data = $this->getReportData($request);
        $data['moneyInWords'] = $request->input('money_in_words');
        // توليد ملف PDF باستخدام العرض المحدد والبيانات المحددة

        $html = view('pdf.reports.supplierReport', $data)->render();
        $pdf = $this->pdf($html, 'supplier_report_');
        return $pdf;
    }

    public function excelTotalSupplier(Request $request)
    {
        $data = $this->getReportData($request);
        if (!$data['data']['data']) {
            return $this->apiResponse(null, 'لا يوجد بيانات للتصدير', 400);
        }

        return Excel::download(new TotalSupplierReportExport($data), 'supplier_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * دالة للحصول على إجمالي أرصدة الموردين وتصفية الموردين بناءً على الرصيد.
     *
     * @param Request $request بيانات الطلب التي تحتوي على معايير البحث
     * @return \Illuminate\Http\JsonResponse استجابة API تحتوي على بيانات الموردين وإجمالي الأرصدة
     */
    public function totalSuppliers(Request $request)
    {
        // التحقق من صحة البيانات المدخلة في الطلب
        $validator = Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'suppliers_currency_id' => 'nullable|exists:currencies,id',
            'category_id' => 'nullable|exists:categories,id',
            'money_in_words' => 'nullable|string|max:255'
        ]);

        // إذا كانت البيانات غير صحيحة، إرجاع استجابة بالخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        $branchId = $request->input('branch_id');

        // بناء استعلام للحصول على الموردين
        $suppliersQuery = Supplier::query();

        // تصفية الموردين بناءً على العملة إذا كانت محددة
        if (!empty($request->input('suppliers_currency_id'))) {
            $suppliersQuery->where('currency_id', $request->input('suppliers_currency_id'));
        }

        if (!empty($branchId)) {
            $suppliersQuery->where('branch_id', $branchId);
        }


        // الحصول على قائمة الموردين
        $suppliers = $suppliersQuery->get(['id', 'code', 'name', 'category_id', 'currency_id']);

        $totalBalance = 0;
        $filteredSuppliers = [];

        // حساب الرصيد لكل مورد وتصفية الموردين بناءً على الرصيد
        foreach ($suppliers as $supplier) {
            $request['supplier_id'] = $supplier->id;

            // الحصول على بيانات الرصيد للمورد
            $balanceData = $this->supplierBalance($request);

            $supplier['balance'] = $balanceData['supplier_balance'];
            $totalBalance += $supplier['balance'];

            // إضافة المورد إلى القائمة المفلترة إذا كان الرصيد غير صفر
            if ($supplier['balance'] != 0) {
                $filteredSuppliers[] = $supplier;
            }
        }

        // إعداد البيانات للاستجابة
        $data = [
            'suppliers' => $filteredSuppliers,
            'total_balance' => $totalBalance
        ];

        // إرجاع الاستجابة مع بيانات الموردين وإجمالي الأرصدة
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function getSuppliersReportData(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'report_currency_id' => 'required|exists:currencies,id',
            'suppliers_currency_id' => 'nullable|exists:currencies,id',
            'category_id' => 'nullable|exists:categories,id',
            'money_in_words' => 'nullable|string|max:255'
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $response = $this->totalSuppliers($request);
        $content = $response->getOriginalContent();

        $reportCurrency = Currency::find($request->input('report_currency_id'))->name;
        $suppliersCurrency = Currency::find($request->input('suppliers_currency_id'))->name ?? null;
        $category = Category::find($request->input('category_id'))->name ?? null;

        $data = [
            'reportCurrency' => $reportCurrency,
            'suppliersCurrency' => $suppliersCurrency,
            'category' => $category,
            'data' => $content,
        ];
        return $data;
    }

    public function pdfTotalSuppliers(Request $request) 
    {
        $data = $this->getSuppliersReportData($request);
        $data['moneyInWords'] = $request->input('money_in_words');
        $html = view('pdf.reports.suppliersReport', $data)->render();
        $pdf = $this->pdf($html, 'suppliers_report_');
        return $pdf;
    }

    public function excelTotalSuppliers(Request $request)
    {
        $data = $this->getSuppliersReportData($request);

        return Excel::download(new TotalSuppliersReportExport($data), 'suppliers_report_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }
}
