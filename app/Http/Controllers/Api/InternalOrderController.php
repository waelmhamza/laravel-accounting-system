<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\InternalOrder;
use App\Models\InternalOrderProduct;
use App\Models\pdfForm;
use App\Models\Product;
use App\Models\Storehouse;
use App\Models\Unit;
use App\Traits\ApiResponseTrait;
use App\Traits\NotificationsTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PDF;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class InternalOrderController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, NotificationsTrait, ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Internal Orders View Internal Orders', ['only' => ['index']]);
        $this->middleware('permission:Internal Orders View Internal Order By ID', ['only' => ['show']]);
        $this->middleware('permission:Internal Orders Add Internal Order', ['only' => ['store']]);
        $this->middleware('permission:Internal Orders Edit Internal Order', ['only' => ['update']]);
        $this->middleware('permission:Internal Orders Edit Internal Order|Internal Orders Add Internal Order', ['only' => ['resourceData', 'viewCustomers', 'viewProducts']]);
        $this->middleware('permission:Internal Orders Archive Internal Order', ['only' => ['delete']]);
        $this->middleware('permission:Internal Orders View Archived Internal Orders', ['only' => ['trashedInternalOrders']]);
        $this->middleware('permission:Internal Orders Restore Internal Order', ['only' => ['restore']]);
        $this->middleware('permission:Internal Orders Delete Internal Order', ['only' => ['forceDelete']]);
        $this->middleware('permission:Internal Orders PDF Internal Order', ['only' => ['downloadPDF']]);
    }

    /**
     * استرجاع قائمة طلبات التجهيز الداخلي المقترحة بناءً على معايير البحث المحددة.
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

        $searchCode = $request->input('code'); // استلام رمز البحث
        $searchDate = $request->input('date'); // استلام تاريخ البحث
        $searchCustomer = $request->input('customer'); // استلام اسم العميل للبحث
        $branchId = $request->input('branch_id');

        $query = InternalOrder::with([

            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'convertedToSale',
            'products' => function ($query) {
                $query->orWhereHas('category', function ($q) {
                    $q->select('id', 'code', 'name');
                })->orWhereHas('unit', function ($q) {
                    $q->select('id', 'name');
                });
            },

        ]);

        if (!empty($searchCode) || !empty($searchDate) || !empty($searchCustomer) || !empty($branchId)) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchCustomer, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز الطلب
                }
                if (!empty($searchDate)) {
                    $q->where('name', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الطلب
                }
                if (!empty($searchCustomer)) {
                    $q->whereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%'); // البحث بإسم العميل
                    });
                }
            });
        }
        // استرجاع طلبات التجهيز الداخلي المقترحة بتقسيمها لصفحات
        $internalOrders = $query->paginate(50);

        // إرجاع البيانات بنجاح
        return $this->apiResponse($internalOrders, MessageConstants::INDEX_SUCCESS, 200);
    }


    public function resourceData()
    {
        $categories = Category::get();
        // تنظيم البيانات في مصفوفة
        $data = [
            'categories' => $categories
        ];

        // إرجاع البيانات كاستجابة API مع رسالة نجاح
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
            'delivery_place' => 'nullable',
            'shipping_office' => 'nullable',
            'note' => 'nullable',
            'customer_id' => 'required|exists:customers,id',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'products.*.note' => 'nullable|string|max:255',
            'branch_id' => 'required|exists:branches,id',

        ]);

        if ($validator->fails()) {
            // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();
        try {
            $requestData = $request->all();

            $requestData['created_by'] = auth()->user()->id;
            $InternalOrder = InternalOrder::create($requestData); // إنشاء الطلب في قاعدة البيانات


            if (!$InternalOrder) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400); // إرجاع استجابة خطأ في حالة فشل إنشاء الطلب
            }

            $products = $request->input('products');

            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'internal_order_id' => $InternalOrder->id,
                    'product_id' => $product['product_id'],
                    'quantity' => $product['quantity'],
                    'note' => $product['note'],
                ];
            }
            InternalOrderProduct::insert($productsData);


            $this->handleInternalOrderNotifications($InternalOrder, 'store');
            DB::commit();
            return $this->apiResponse($InternalOrder, MessageConstants::STORE_SUCCESS, 201); // إرجاع استجابة نجاح بعد إنشاء الطلب بنجاح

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
        $internalOrder = InternalOrder::with([

            'customer' => function ($query) {
                $query->select('id', 'name', 'code', 'currency_id', 'price_type_id', 'branch_id')
                    ->with(['currency:id,name', 'branch:id,name', 'priceType']);
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'convertedToSale',
            'preparingLog.user'
        ])->find($id);

        if (!$internalOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $products = $internalOrder->products()
            ->select('products.id', 'products.name', 'products.unit_id')
            ->with(['unit:id,name', 'category:id,name', 'price', 'currency:id,name,is_default'])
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

        $internalOrder['products'] = $products;

        return $this->apiResponse($internalOrder, MessageConstants::SHOW_SUCCESS, 200); // إرجاع بيانات الطلب بنجاح
    }

    /**
     * تحديث بيانات الطلب المحدد
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'delivery_place' => 'nullable',
            'shipping_office' => 'nullable',
            'note' => 'nullable',
            'customer_id' => 'required|exists:customers,id',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'],
            'products.*.note' => 'nullable|string|max:255',
            'branch_id' => 'required|exists:branches,id',

        ]);

        if ($validator->fails()) {
            // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $internalOrder = InternalOrder::find($id);


        if (!$internalOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }
        DB::beginTransaction();
        try {

            if ($internalOrder->prepared == true) {
                return $this->apiResponse(null, 'لا يمكن التعديل على هذا الطلب لأنه قد تم تجهيزه', 403); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
            }
            $updateHistory = $internalOrder->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $internalOrder->update_history = $updateHistory;


            $internalOrder->update($request->all()); // تحديث بيانات الطلب

            // حذف المنتجات القديمة
            $internalOrder->products()->detach();

            // إضافة منتجات جديدة
            $products = $request->input('products');

            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'internal_order_id' => $internalOrder->id,
                    'product_id' => $product['product_id'],
                    'quantity' => $product['quantity'],
                    'note' => $product['note'],
                ];
            }
            InternalOrderProduct::insert($productsData);

            if ($internalOrder) {
                $this->handleInternalOrderNotifications($internalOrder, 'update');
                DB::commit();
                return $this->apiResponse($internalOrder, MessageConstants::UPDATE_SUCCESS, 200); // إرجاع استجابة نجاح بعد تحديث الطلب بنجاح
            }
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400); // إرجاع استجابة خطأ في حالة عدم تحديث الطلب 
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * حذف الطلب المحدد
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $internalOrder = InternalOrder::find($id);

        if (!$internalOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $internalOrder->delete(); // حذف الطلب
        $this->handleInternalOrderNotifications($internalOrder, 'archive');

        if ($internalOrder) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب بنجاح
        }
    }

    /**
     * عرض الطلبات المحذوفة
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedInternalOrders(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code'); // استلام رمز البحث
        $searchDate = $request->input('date'); // استلام تاريخ البحث
        $searchCustomer = $request->input('customer_name'); // استلام اسم العميل للبحث
        $branchId = $request->input('branch_id');

        $query = InternalOrder::with([

            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'products' => function ($query) {
                $query->orWhereHas('category', function ($q) {
                    $q->select('id', 'code', 'name');
                })->orWhereHas('unit', function ($q) {
                    $q->select('id', 'name');
                });
            },

        ]);

        if (!empty($searchCode) || !empty($searchDate) || !empty($searchCustomer) || !empty($branchId)) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchCustomer, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز الطلب
                }
                if (!empty($searchDate)) {
                    $q->where('name', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الطلب
                }
                if (!empty($searchCustomer)) {
                    $q->whereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%'); // البحث بإسم العميل
                    });
                }
            });
        }
        // استرجاع طلبات التجهيز الداخلي المقترحة بتقسيمها لصفحات
        $internalOrders = $query->onlyTrashed()->paginate(50); // جلب الطلبات المحذوفة مع بيانات العميل والمورد والمنتجات المرتبطة بها

        return $this->apiResponse($internalOrders, MessageConstants::INDEX_SUCCESS, 200); // إرجاع استجابة نجاح بعد عرض الطلبات المحذوفة
    }

    /**
     * استعادة الطلب المحذوف
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $internalOrder = InternalOrder::withTrashed()->find($id);

        if (!$internalOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $internalOrder->restore(); // استعادة الطلب المحذوف
        $this->handleInternalOrderNotifications($internalOrder, 'restore');

        return $this->apiResponse($internalOrder, MessageConstants::RESTORE_SUCCESS, 200); // إرجاع استجابة نجاح بعد استعادة الطلب بنجاح
    }

    /**
     * حذف الطلب نهائيًا
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $internalOrder = InternalOrder::withTrashed()->find($id);

        if (!$internalOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }



        $internalOrder->forceDelete(); // حذف الطلب نهائيًا
        $this->handleInternalOrderNotifications($internalOrder, 'delete');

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
        // استرجاع الطلب 
        $internalOrder = InternalOrder::find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$internalOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/internalOrders/details/' . $internalOrder->id);

        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);
        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $internalOrder->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });
        $PdfForms = PdfForm::where('type', 'internal_orders')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'internal_orders')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $internalOrder->code;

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

        //
        $company = CompanySetting::first();



        $data = [
            'internalOrder' => $internalOrder,
            'unitCounts' => $unitCounts,
            'qrCode' => $qrCode,
            'selectedFields' => $PdfForms,
            'company' => $company,


        ];


        // return $data;
        $html = view('pdf.internalOrder', $data)->render();
        $pdf = $this->pdf($html, 'internalOrder');
        return $pdf;
    }




    // __________ هذان التابعان من أجل جلب الزبائن و المواد أثناء إنشاء عرض سعر مع إمكانية الفلترة. __________
    public function viewCustomers(Request $request)
    {
        $customers = $this->getCustomers($request);
        return $this->apiResponse($customers, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function viewProducts(Request $request)
    {
        $products = $this->getproducts($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * توليد وتحميل ملف PDF بحجم A6 لتفاصيل طلب داخلي.
     *
     * @param int $id معرف الطلب الداخلي.
     * @return \Illuminate\Http\Response استجابة تحتوي على ملف PDF المُولد.
     */
    public function downloadPdfA6($id)
    {
        // استرجاع الطلب الداخلي بناءً على المعرف
        $internalOrder = InternalOrder::find($id);

        // التحقق مما إذا كان الطلب الداخلي موجودًا
        if (!$internalOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // توليد رمز QR بناءً على رابط التفاصيل الخاص بالطلب الداخلي
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/internalOrders/details/' . $internalOrder->id);

        // إزالة إعلان XML من ناتج رمز QR
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $internalOrder->products->groupBy('unit_id')->map(function ($products, $unitId) {
            // استرجاع اسم الوحدة بناءً على المعرف
            $unitName = Unit::find($unitId)->name;
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $PdfForms = PdfForm::where('type', 'internal_orders')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'internal_orders')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $internalOrder->code;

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

        //
        $company = CompanySetting::first();

        // إعداد البيانات لتوليد ملف PDF
        $data = [
            'internalOrder' => $internalOrder,
            'unitCounts' => $unitCounts,
            'qrCode' => $qrCode,
            'selectedFields' => $PdfForms,
            'company' => $company,
        ];

        // توليد HTML من قالب العرض
        $html = view('pdf.A6_size.internalOrder', $data)->render();

        // توليد وإرجاع استجابة PDF
        $pdf = $this->pdfA6($html, 'internalOrder');
        return $pdf;
    }
}
