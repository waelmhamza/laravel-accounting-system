<?php

namespace App\Http\Controllers\Api;

use App\Constants\InvoiceStatusConstants;
use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Mail\OfferPriceMail;
use App\Models\Category;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\Guide;
use App\Models\OfferPrice;
use App\Models\OfferPriceProduct;
use App\Models\pdfForm;
use App\Models\PdfFormA6;
use App\Models\PriceType;
use App\Models\Product;
use App\Models\ProductsGroup;
use App\Models\Storehouse;
use App\Models\Unit;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\NotificationsTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use PDF;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class OfferPriceController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, InvoicesTrait, NotificationsTrait,ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Offer Prices View Offer Prices', ['only' => ['index']]);
        $this->middleware('permission:Offer Prices View Offer Price By ID', ['only' => ['show']]);
        $this->middleware('permission:Offer Prices Add Offer Price', ['only' => ['store']]);
        $this->middleware('permission:Offer Prices Edit Offer Price', ['only' => ['update']]);
        $this->middleware('permission:Offer Prices Edit Offer Price|Offer Prices Add Offer Price', ['only' => ['resourceData', 'viewCustomers', 'viewProducts']]);
        $this->middleware('permission:Offer Prices Archive Offer Price', ['only' => ['delete']]);
        $this->middleware('permission:Offer Prices View Archived Offer Prices', ['only' => ['trashedOfferPrices']]);
        $this->middleware('permission:Offer Prices Restore Offer Price', ['only' => ['restore']]);
        $this->middleware('permission:Offer Prices Delete Offer Price', ['only' => ['forceDelete']]);
        $this->middleware('permission:Offer Prices PDF Offer Price', ['only' => ['downloadPDF']]);
        $this->middleware('permission:Offer Prices Email Offer Price', ['only' => ['email']]);
    }

    /**
     * استرجاع قائمة الأسعار المقترحة بناءً على معايير البحث المحددة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }


        // استرجاع معايير البحث من الطلب
        $searchCode = $request->input('code');
        $searchStatus = $request->input('status');
        $searchDate = $request->input('date');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');


        // بناء الاستعلام مع التفاصيل المرتبطة
        $query = OfferPrice::with([
            'convertedToSale',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'productsGroups',
            'priceType',
            'currency',
            'products',
            'convertedFrom',
        ]);

        // إضافة شروط البحث إذا كانت معايير البحث محددة
        if ($searchCode || $searchStatus || $searchDate  || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchStatus)) {
                    $q->where('status', 'like', '%' . $searchStatus . '%');
                }
                if (!empty($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }

                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        // استرجاع الأسعار المقترحة بتقسيمها لصفحات
        $offerPrices = $query->paginate(50);

        // إرجاع البيانات بنجاح
        return $this->apiResponse($offerPrices, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * استرجاع بيانات الموردين وأنواع الأسعار والعملات والمنتجات.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $priceTypes = PriceType::get();
        $currencies = Currency::get();
        $categories = Category::get();
        $productsGroups = ProductsGroup::with([
            'products' => function ($query) {
                $query->with([
                    'category' => function ($q) {
                        $q->select('id', 'name');
                    },
                    'currency',
                    'unit',
                    'price',
                ]);
            }
            ])->get();
        $guides = Guide::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
        ])->get();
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

        // تجميع البيانات في مصفوفة
        $data = [
            'priceTypes' => $priceTypes,
            'currencies' => $currencies,
            'categories' => $categories,
            'exchanges' => $exchanges,
            'products_groups' => $productsGroups,
            'guides' => $guides,
        ];

        // إرجاع البيانات بنجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * حفظ الطلب الجديد في قاعدة البيانات.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'delivery_term' => 'required',
            'delivery_place' => 'required',
            'percent_discount' => 'nullable',
            'const_discount' => 'nullable',
            'total_net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'total_net_price_name' => 'required|string|max:255',
            'status' => 'required|in:1,2',
            'validity' => 'required',
            'bakrat' => 'nullable',
            'note' => 'nullable',
            'price_type_id' => 'required|exists:price_types,id',
            'currency_id' => 'required|exists:currencies,id',
            'products_groups_ids' => 'nullable|array',
            'products_groups_ids.*' => 'required|exists:products_groups,id',
            'customer_name' => 'required|string|max:255',
            'exchanges' => 'required|array',
            'exchanges.*.currency_id' => [
                'required',
                'exists:currencies,id',
                function ($attribute, $value, $fail) {
                    $defaultCurrency = Currency::where('id', $value)->where('is_default', true)->first();
                    if ($defaultCurrency) {
                        $fail('لا يمكن إضافة إيصال لعملة افتراضية!');
                        return;
                    }
                }
            ],
            'exchanges.*.exchange' => 'required|numeric',
            'products' => 'required|array',
            'products.*.products_group_id' => 'nullable|exists:products_groups,id',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'products.*.percent_discount' => 'nullable|numeric',
            'products.*.net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.note' => 'nullable|string|max:255',
            'convertible_type' => 'nullable|string|in:ProjectOrder',
            'convertible_id' => 'required_if:convertible_type,ProjectOrder|int',
            'branch_id' => 'required|exists:branches,id',

        ]);

        if ($validator->fails()) {
            // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();
        try {
            $products = $request->input('products');

            // التحقق من صحة مجموع السعر الصافي
            // if (!$this->validateTotalNetPrice($products,$request['percent_discount'], $request['const_discount'], $request['total_net_price'])) {
            //     // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
            //     return $this->apiResponse(null, 'حدث خطأ في حساب مجموع صافي القلم !', 400);
            // }

            // تحديد حالة الطلب (نقدي أو آجل)
            $request['status'] = ($request->input('status') == 1) ? InvoiceStatusConstants::CASH_STATUS : InvoiceStatusConstants::LOAN_STATUS;

            // تعيين المستخدم الذي أنشأ الطلب
            $request['created_by'] = auth()->user()->id;

            // إنشاء الطلب
            $offerPrice = OfferPrice::create($request->all());

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $offerPrice->id, 'OfferPrice');

            // حفظ بيانات المنتجات المرتبطة بالطلب
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'offer_price_id' => $offerPrice->id,
                    'products_group_id' => $product['products_group_id'] ?? null,
                    'product_id' => $product['product_id'],
                    'price' => $product['price'],
                    'quantity' => $product['quantity'],
                    'percent_discount' => $product['percent_discount'],
                    'net_price' => $product['net_price'],
                    'note' => $product['note'],
                ];
            }
            OfferPriceProduct::insert($productsData);

            $productsGroups = $request->input('products_groups_ids', []);
            if (!empty($productsGroups)) {
                $offerPrice->productsGroups()->sync($productsGroups);
            }

            // معالجة سجل النموذج المحول إلى فاتورة الشراء
            $convertedItemValidation = $this->handleConvertedItemToOffer($offerPrice, $request->input('convertible_type'), $request->input('convertible_id'));
            if ($convertedItemValidation === 'model_does_not_exist') {
                return $this->apiResponse(null, 'العنصر الذي يتم تحويله غير موجود!', 403);
            } elseif ($convertedItemValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ عرض السعر يجب ان يكون بعد او مساوي لتاريخ العنصر المحولة منه!', 403);
            } elseif ($convertedItemValidation === 'already_converted') {
                return $this->apiResponse(null, 'العنصر الذي يتم تحويله محول بالفعل!', 403);
            }

            // إرسال الإشعارات و تخزينها
            if (empty($request->input('convertible_type'))){
                $this->handleOfferPriceNotifications($offerPrice, 'store');
            }
            
            DB::commit();
            // إرجاع استجابة نجاح بعد إنشاء الطلب بنجاح
            return $this->apiResponse($offerPrice, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * عرض تفاصيل الطلب المحدد
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $offerPrice = OfferPrice::with([

            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'productsGroups' => function ($query) {
                $query->with('products');
            },
            'convertedToSale',
            'priceType',
            'currency',
            'exchanges',
            'convertedFrom',
            'convertedFrom.convertible.createdBy',
        ])->find($id);

        if (!$offerPrice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        // الحصول على سلسلة تحويلات عرض السعر إن وجدت
        $conversionChain = $this->getConversionChain($offerPrice);
        $offerPrice['conversion_chain'] = $conversionChain;

        $exchanges = $offerPrice->exchanges;

        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['invoicesable_type']);
            unset($exchange['invoicesable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        $products = $offerPrice->products()
        ->select('products.id', 'products.name', 'products.unit_id')
        ->with(['unit:id,name','category:id,name', 'price', 'currency:id,name,is_default'])
        ->paginate(50);

        // عرض كل منتج مع كميته المتبقية في كل مستودع
        $storehouses = Storehouse::all();
        foreach ($products as $pro) {
            $qtyData = [];

            foreach ($storehouses as $storehouse) {
                $remainQty = $this->validateProductQty($pro->id, $storehouse->id);
                $remainQty = $remainQty['remainQty'];
                $qtyData[] = [
                    'storehouse_id' => $storehouse->id,
                    'remainQty' => $remainQty,
                ];
            }

            $pro['storehouses_quantities'] = $qtyData;
        }

        $offerPrice['products'] = $products;

        return $this->apiResponse($offerPrice, MessageConstants::SHOW_SUCCESS, 200); // إرجاع بيانات الطلب بنجاح
    }

    /**
     * تحديث الطلب المحدد في قاعدة البيانات.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'delivery_term' => 'required',
            'delivery_place' => 'required',
            'percent_discount' => 'nullable',
            'const_discount' => 'nullable',
            'total_net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'total_net_price_name' => 'required|string|max:255',
            'status' => 'required|in:1,2',
            'validity' => 'required',
            'bakrat' => 'nullable',
            'note' => 'nullable',
            'price_type_id' => 'required|exists:price_types,id',
            'currency_id' => 'required|exists:currencies,id',
            'customer_name' => 'required|string|max:255',
            'products_groups_ids' => 'nullable|array',
            'products_groups_ids.*' => 'required|exists:products_groups,id',
            'exchanges' => 'required|array',
            'exchanges.*.currency_id' => [
                'required',
                'exists:currencies,id',
                function ($attribute, $value, $fail) {
                    $defaultCurrency = Currency::where('id', $value)->where('is_default', true)->first();
                    if ($defaultCurrency) {
                        $fail('لا يمكن إضافة إيصال لعملة افتراضية!');
                        return;
                    }
                }
            ],
            'exchanges.*.exchange' => 'required|numeric',
            'products' => 'required|array',
            'products.*.products_group_id' => 'nullable|exists:products_groups,id',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'products.*.percent_discount' => 'nullable',
            'products.*.net_price' => 'required|numeric|between:0.001,99999999999999.999',
            'products.*.note' => 'nullable|string|max:255',
            'branch_id' => 'required|exists:branches,id',
        ]);

        if ($validator->fails()) {
            // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // العثور على الطلب المحدد
        $offerPrice = OfferPrice::find($id);
        if (!$offerPrice) {
            // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        if ($offerPrice->converted_to_sale == true) {
            return $this->apiResponse(null, 'لا يمكن التعديل على هذا العرض لأنه قد تم تحويله لفاتورة مبيع', 403);
        }

        DB::beginTransaction();
        try {
            // التحقق من صحة مجموع السعر الصافي
            $products = $request->input('products');
            // if (!$this->validateTotalNetPrice($products, $request->percent_discount, $request->const_discount, $request->total_net_price)) {
            //     // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
            //     return $this->apiResponse(null, 'حدث خطأ في حساب مجموع صافي قلم الفاتورة!', 400);
            // }

            // تحديث سجل التاريخ
            $updateHistory = $offerPrice->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];
            $offerPrice->update_history = $updateHistory;

            if (isset($request['percent_discount'])) {
                $offerPrice->percent_discount = null;
            } elseif (isset($request['const_discount'])) {
                $offerPrice->const_discount = null;
            }


            // تحديث بيانات الطلب
            $offerPrice->update($request->all());


 

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $offerPrice->id, 'OfferPrice');


            // حذف المنتجات القديمة المرتبطة بالطلب
            $offerPrice->products()->detach();

            // إضافة المنتجات الجديدة المرتبطة بالطلب
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'offer_price_id' => $offerPrice->id,
                    'products_group_id' => $product['products_group_id'] ?? null,
                    'product_id' => $product['product_id'],
                    'price' => $product['price'],
                    'quantity' => $product['quantity'],
                    'percent_discount' => $product['percent_discount'],
                    'net_price' => $product['net_price'],
                    'note' => $product['note'],
                ];
            }
            OfferPriceProduct::insert($productsData);
            
            $offerPrice->productsGroups()->detach();
            $productsGroups = $request->input('products_groups_ids', []);
            if (!empty($productsGroups)) {
                $offerPrice->productsGroups()->sync($productsGroups);
            }

            if ($offerPrice) {
            // إرسال الإشعارات و تخزينها
                $this->handleOfferPriceNotifications($offerPrice, 'update');
                DB::commit();
                // إرجاع استجابة نجاح بعد تحديث الطلب بنجاح
                return $this->apiResponse($offerPrice, MessageConstants::UPDATE_SUCCESS, 200);
            }

            // إرجاع استجابة خطأ في حالة عدم تحديث الطلب
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * حذف الطلب.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $offerPrice = OfferPrice::find($id);

        // التحقق مما إذا كان الطلب موجوداً قبل حذفه
        if (!$offerPrice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة عدم العثور في حالة عدم وجود الطلب
        }

        // حذف الطلب
        $offerPrice->delete();
        // إرسال الإشعارات و تخزينها
        $this->handleOfferPriceNotifications($offerPrice, 'archive');


        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب بنجاح
    }


    /**
     * عرض الطلبات المحذوفة
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedOfferPrices(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }


        // استرجاع معايير البحث من الطلب
        $searchCode = $request->input('code');
        $searchStatus = $request->input('status');
        $searchDate = $request->input('date');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        // بناء الاستعلام مع التفاصيل المرتبطة
        $query = OfferPrice::with([
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'priceType',
            'currency',
            'products',
        ]);

        // إضافة شروط البحث إذا كانت معايير البحث محددة
        if ($searchCode || $searchStatus || $searchDate  || $searchCurrency || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchStatus)) {
                    $q->where('status', 'like', '%' . $searchStatus . '%');
                }
                if (!empty($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }

                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        // استرجاع الأسعار المقترحة بتقسيمها لصفحات
        $offerPrices = $query->onlyTrashed()->paginate(50); // جلب الطلبات المحذوفة مع بيانات العميل والمورد والمنتجات المرتبطة بها

        return $this->apiResponse($offerPrices, MessageConstants::INDEX_SUCCESS, 200); // إرجاع استجابة نجاح بعد عرض الطلبات المحذوفة
    }

    /**
     * استعادة الطلب المحذوف
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $offerPrice = OfferPrice::withTrashed()->find($id);

        if (!$offerPrice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $offerPrice->restore(); // استعادة الطلب المحذوف

        // إرسال الإشعارات و تخزينها
        $this->handleOfferPriceNotifications($offerPrice, 'restore');

        return $this->apiResponse($offerPrice, MessageConstants::RESTORE_SUCCESS, 200); // إرجاع استجابة نجاح بعد استعادة الطلب بنجاح
    }

    /**
     * حذف الطلب نهائيًا
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $offerPrice = OfferPrice::withTrashed()->find($id);

        if (!$offerPrice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $offerPrice->forceDelete(); // حذف الطلب نهائيًا

        // حذف  أسعار العملات الطلب
        $offerPrice->exchanges()->delete();
        
        // إرسال الإشعارات و تخزينها
        $this->handleOfferPriceNotifications($offerPrice, 'delete');
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب نهائيًا
    }

    /**
     * يقوم هذا الدالة بتوليد وتنزيل ملف PDF لتفاصيل الطلب.
     * 
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function downloadPDF($id)
    {
        $offerPrice = OfferPrice::find($id);
        if (!$offerPrice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/offerPrices/details/' . $offerPrice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);
        $unitCounts = $offerPrice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = \App\Models\Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });
        

        ///
        $PdfForms = PdfForm::where('type', 'OfferPrice')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'OfferPrice')
        ->where('status', 1)
        ->where(function ($query) {
            $query->where('name', 'title')
                ->orWhere('name', 'code');
        })
        ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where('name', 'title')->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where('name', 'title')->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $offerPrice->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] == 'title' || $pdfFor['name'] == 'code') {
                        $pdfFor['index'] = null;
                    }

                    $filteredPdfForms[] = $pdfFor;

                }

                // إضافة العنصر الجديد إلى المصفوفة
                $filteredPdfForms[] = [
                    'value' => $sumCodeTitle,
                    'index' => $titleIndex[0],  // استخدام أول قيمة من الـ index
                    'name' => 'sumCodeTitle'
                ];

                // تحديث المصفوفة الأصلية بعد تعديلها
                $PdfForms = $filteredPdfForms;
            }
        }

        // التحقق إذا كانت هناك أي تقاطع بين ال index لـ title و code

        $company = CompanySetting::first();
        // تجهيز البيانات لعرض PDF
        $data = [
            'offerPrice' => $offerPrice,
            'unitCounts' => $unitCounts,
            'qrCode' => $qrCode,            
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];
        // return $data;


        $html = view('pdf.offerPrice', $data)->render();
        $pdf = $this->pdf($html, 'offerPrice');
        return $pdf;
    }

    public function email(Request $request, $id)
    {
        // تحديد قواعد التحقق من صحة المدخلات
        $validator = Validator::make($request->all(), [
            'recipients' => 'required|array',
            'recipients.*' => 'email',
        ]);

        // التحقق من نجاح أو فشل التحقق السابق
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $offerPrice = OfferPrice::find($id);
        if (!$offerPrice) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/offerPrices/details/' . $offerPrice->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);
        $unitCounts = $offerPrice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = \App\Models\Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });


        ///
        $PdfForms = PdfForm::where('type', 'OfferPrice')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'OfferPrice')
        ->where('status', 1)
        ->where(function ($query) {
            $query->where('name', 'title')
            ->orWhere('name', 'code');
        })
            ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where('name', 'title')->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where('name', 'title')->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $offerPrice->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] == 'title' || $pdfFor['name'] == 'code') {
                        $pdfFor['index'] = null;
                    }

                    $filteredPdfForms[] = $pdfFor;
                }

                // إضافة العنصر الجديد إلى المصفوفة
                $filteredPdfForms[] = [
                    'value' => $sumCodeTitle,
                    'index' => $titleIndex[0],  // استخدام أول قيمة من الـ index
                    'name' => 'sumCodeTitle'
                ];

                // تحديث المصفوفة الأصلية بعد تعديلها
                $PdfForms = $filteredPdfForms;
            }
        }

        // التحقق إذا كانت هناك أي تقاطع بين ال index لـ title و code

        $company = CompanySetting::first();
        // تجهيز البيانات لعرض PDF
        $data = [
            'offerPrice' => $offerPrice,
            'unitCounts' => $unitCounts,
            'qrCode' => $qrCode,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];

        // الحصول على عناوين البريد الإلكتروني للمستلمين من الطلب
        $recipientEmails = $request->input('recipients');

        foreach ($recipientEmails as $recipientEmail) {
            try {
                $user = auth()->user(); // Get the authenticated user
                $smtpUsername = $user->email;
                $smtpPassword = Crypt::decryptString($user->mailing_password);
                // إنشاء قالب الإيميل لفاتورة البيع الذي سيتم تمرير البيانات السابقة له 
                $mailable = new OfferPriceMail($data,
                    $smtpUsername,
                    $smtpPassword,
                    $user->email,
                    $user->name
                );
                // إرسال البريد الإلكتروني للمستلم
                Mail::to($recipientEmail)->queue($mailable);
            } catch (Exception $ex) {
                // إذا حدث خطأ أثناء إرسال البريد الإلكتروني، يتم إرجاع رسالة خطأ
                $message = $ex->getMessage();
                return $this->apiResponse(null, $message, 500);
            }
        }

        return $this->apiResponse(null, 'تم إرسال عرض السعر بنجاح.', 200);
    }

    // __________ هذا التابع من أجل جلب المواد أثناء إنشاء عرض سعر مع إمكانية الفلترة. __________

    public function viewProducts(Request $request)
    {
        $products = $this->getproducts($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تحميل ملف PDF بصيغة A6 لعرض تفاصيل عرض السعر.
     *
     * @param int $id معرف عرض السعر.
     * @return \Illuminate\Http\Response استجابة تحتوي على ملف PDF.
     */
    public function downloadPdfA6($id)
    {
        // البحث عن عرض السعر باستخدام المعرف المحدد
        $offerPrice = OfferPrice::find($id);

        // التحقق مما إذا كان عرض السعر موجودًا
        if (!$offerPrice) {
            // إرجاع استجابة بالخطأ "غير موجود" (404)
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء رمز كيو آر يحتوي على رابط تفاصيل عرض السعر
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/offerPrices/details/' . $offerPrice->id);

        // إزالة العلامة XML من رمز كيو آر
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $offerPrice->products->groupBy('unit_id')->map(function ($products, $unitId) {
            // البحث عن اسم الوحدة بناءً على معرف الوحدة
            $unitName = \App\Models\Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });


        ///
        $PdfForms = PdfFormA6::where('type', 'OfferPrice')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfFormA6::where('type', 'OfferPrice')
        ->where('status', 1)
        ->where(function ($query) {
            $query->where('name', 'title')
            ->orWhere('name', 'code');
        })
            ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where('name', 'title')->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where('name', 'title')->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $offerPrice->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] == 'title' || $pdfFor['name'] == 'code') {
                        $pdfFor['index'] = null;
                    }

                    $filteredPdfForms[] = $pdfFor;
                }

                // إضافة العنصر الجديد إلى المصفوفة
                $filteredPdfForms[] = [
                    'value' => $sumCodeTitle,
                    'index' => $titleIndex[0],  // استخدام أول قيمة من الـ index
                    'name' => 'sumCodeTitle'
                ];

                // تحديث المصفوفة الأصلية بعد تعديلها
                $PdfForms = $filteredPdfForms;
            }
        }

        // التحقق إذا كانت هناك أي تقاطع بين ال index لـ title و code

        $company = CompanySetting::first();

        // تجهيز البيانات لعرض PDF
        $data = [
            'offerPrice' => $offerPrice,
            'unitCounts' => $unitCounts,
            'qrCode' => $qrCode,
            'selectedFields' => $PdfForms,
            'company' => $company,
        ];

        // عرض قالب PDF بصيغة A6 باستخدام البيانات المُعدة
        $html = view('pdf.A6_size.offerPrice', $data)->render();
        $pdf = $this->pdfA6($html, 'offerPrice');

        // إرجاع ملف PDF
        return $pdf;
    }

}
