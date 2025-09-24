<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Events\Event;
use App\Exports\CustomersExport;
use App\Exports\OrdersExport;
use App\Http\Controllers\Controller;
use App\Jobs\DeleteFileJob;
use App\Mail\OrderMail;
use App\Models\Category;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Guide;
use App\Models\InOutStorehouse;
use App\Models\NotificationsLog;
use App\Models\Supplier;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\pdfForm;
use App\Models\PdfFormA6;
use App\Models\Product;
use App\Models\Storehouse;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use App\Traits\NotificationsTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use PDF;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class OrderController extends Controller
{
    use ApiResponseTrait, ServicesTrait, resourceDataTrait, NotificationsTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Orders View Orders', ['only' => ['index']]);
        $this->middleware('permission:Orders View Order By ID', ['only' => ['show']]);
        $this->middleware('permission:Orders Add Order', ['only' => ['store']]);
        $this->middleware('permission:Orders Edit Order', ['only' => ['update']]);
        $this->middleware('permission:Orders Edit Order|Orders Add Order', ['only' => ['resourceData', 'viewCustomers', 'viewSuppliers', 'viewProducts']]);
        $this->middleware('permission:Orders Archive Order', ['only' => ['delete']]);
        $this->middleware('permission:Orders View Archived Orders', ['only' => ['trashedOrders']]);
        $this->middleware('permission:Orders Restore Order', ['only' => ['restore']]);
        $this->middleware('permission:Orders Delete Order', ['only' => ['forceDelete']]);
        $this->middleware('permission:Orders Export Order', ['only' => ['export']]);
        $this->middleware('permission:Orders Email Order', ['only' => ['email']]);
        $this->middleware('permission:Orders PDF Order', ['only' => ['downloadPDF']]);
        $this->middleware('permission:Orders WhatsApp Order', ['only' => ['whatsApp']]);
    }

    /**
     * استرجاع قائمة الطلبات بناءً على معايير البحث المحددة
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
        $searchCustomerCode = $request->input('customer_code'); // استلام رمز العميل للبحث
        $searchSupplierCode = $request->input('supplier_code'); // استلام رمز المورد للبحث
        $searchCustomer = $request->input('customer_name'); // استلام اسم العميل للبحث
        $searchSupplier = $request->input('supplier_name'); // استلام اسم المورد للبحث
        $branchId = $request->input('branch_id');

        $query = Order::with([
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'convertedToPurchase.purchaseInvoice.convertedToSale',
            'convertedFrom',
        ]);

        $query->where(function ($q) use ($searchCode, $searchDate, $searchCustomerCode, $searchCustomer, $searchSupplierCode, $searchSupplier, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز الطلب
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الطلب
            }
            if (!empty($searchCustomerCode)) {
                $q->whereHas('customer', function ($query) use ($searchCustomerCode) {
                    $query->where('code', 'like', '%' . $searchCustomerCode . '%'); // البحث برمز العميل
                });
            }
            if (!empty($searchSupplierCode)) {
                $q->whereHas('supplier', function ($query) use ($searchSupplierCode) {
                    $query->where('code', 'like', '%' . $searchSupplierCode . '%'); // البحث برمز المورد
                });
            }
            if (!empty($searchCustomer)) {
                $q->whereHas('customer', function ($query) use ($searchCustomer) {
                    $query->where('name', 'like', '%' . $searchCustomer . '%'); // البحث بإسم العميل
                });
            }
            if (!empty($searchSupplier)) {
                $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                    $query->where('name', 'like', '%' . $searchSupplier . '%'); // البحث بإسم المورد
                });
            }
        });

        $orders = $query->paginate(50); // جلب البيانات مع تقسيمها لصفحات
        foreach($orders as $order){
            $convertedToSale = $order->convertedToPurchase->purchaseInvoice->convertedToSale ?? null;
            $order['converted_to_sale'] = $convertedToSale;
            if ($order->convertedToPurchase) {
                unset($order->convertedToPurchase->purchaseInvoice);
            }
        }

        return $this->apiResponse($orders, MessageConstants::INDEX_SUCCESS, 200); // إرجاع البيانات بنجاح
    }

    /**
     * استرجاع بيانات دليل الأشخاص
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $guides = Guide::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
        ])->get();

        $categories = Category::get();

        $data = [
            'guides' => $guides,
            'categories' => $categories,
        ]; // تجميع البيانات في مصفوفة

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200); // إرجاع البيانات بنجاح
    }

    /**
     * حفظ الطلب الجديد في قاعدة البيانات
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'customer_id' => 'nullable|exists:customers,id',
            'supplier_id' => 'required|exists:suppliers,id',
            'delivery_place' => 'nullable',
            'shipping_office' => 'nullable',
            'note' => 'nullable',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'], // يسمح بالأرقام الصحيحة والأعداد العشرية مع حتى ثلاثة أماكن عشرية
            'products.*.note' => 'nullable|string|max:255',
            'convertible_type' => [
                'nullable',
                'string',
                'in:StorehouseModification',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value && !empty($request->input('customer_id'))) {
                        $fail('لا يمكن ارسال زبون لطلب يتم تحويله من ترميم مستودع');
                        return;
                    }
                }
            ],
            'convertible_id' => 'required_if:convertible_type,StorehouseModification|int',
            'branch_id' => 'required|exists:branches,id',

        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400); // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
        }

        $requestData = $request->all();
        DB::beginTransaction();
        try {
            $requestData['created_by'] = auth()->user()->id;
            $order = Order::create($requestData); // إنشاء الطلب في قاعدة البيانات

            if (!$order) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400); // إرجاع استجابة خطأ في حالة فشل إنشاء الطلب
            }

            $products = $request->input('products');

            foreach ($products as $product) {

                OrderProduct::create([
                    'order_id' => $order->id,
                    'product_id' => $product['product_id'],
                    'quantity' => $product['quantity'],
                    'note' => $product['note'],
                ]); // إنشاء سجلات المنتجات المطلوبة للطلب

            }

            $convertedItemValidation = $this->handleConvertedItemToOrder($order, $request->input('convertible_type'), $request->input('convertible_id'));
            if ($convertedItemValidation === 'model_does_not_exist') {
                return $this->apiResponse(null, 'العنصر الذي يتم تحويله غير موجود!', 403);
            } elseif ($convertedItemValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ الطلب يجب ان يكون بعد او مساوي لتاريخ العنصر المحول منه!', 403);
            } elseif ($convertedItemValidation === 'already_converted') {
                return $this->apiResponse(null, 'العنصر الذي يتم تحويله محول بالفعل!', 403);
            }


            $this->OrderPDF($order->id, 'store');
            $this->handleOrderNotifications($order, 'store');

            if ($order->customer_id) {
                $customer = Customer::find($order->customer_id);
                if ($customer->whatsapp)
                    $this->sendOrderWhatsApp($order->customer_id, $order->id, 'customer');
            }

            if ($order->supplier_id) {

                $supplier = supplier::find($order->supplier_id);
                if ($supplier->whatsapp)
                    $this->sendOrderWhatsApp($order->supplier_id, $order->id, 'supplier');
            }
            DB::commit();
            return $this->apiResponse($order, MessageConstants::STORE_SUCCESS, 201); // إرجاع استجابة نجاح بعد إنشاء الطلب بنجاح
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
        $order = Order::with([
            'customer' => function ($query) {
                $query->select('id', 'name', 'code', 'currency_id', 'price_type_id', 'branch_id')->with(['currency:id,name,is_default,type', 'priceType', 'branch:id,name']);
            },
            'supplier' => function ($query) {
                $query->select('id', 'name', 'code', 'currency_id', 'branch_id')->with(['currency:id,name,is_default,type', 'branch:id,name']);
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'convertedToPurchase.purchaseInvoice.convertedToSale',
            'convertedToInStorehouse',
            'checkingLog.user',
            'convertedFrom.convertible.createdBy',
            'delivery.deliveredBy',
        ])->find($id); // جلب بيانات الطلب مع بيانات العميل والمورد والمنتجات المرتبطة به

        if (!$order) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        // الحصول على التحويل إللى فاتورة مبيع إن وجدت
        $convertedToSale = $order->convertedToPurchase->purchaseInvoice->convertedToSale ?? null;
        $order['converted_to_sale'] = $convertedToSale;
        if ($order->convertedToPurchase) {
            unset($order->convertedToPurchase->purchaseInvoice);
        }

        // الحصول على سلسلة تحويلات الطلب إن وجدت
        $conversionChain = $this->getConversionChain($order);
        $order['conversion_chain'] = $conversionChain;

        $products = $order->products()
            ->select('products.id', 'products.name', 'products.unit_id', 'products.category_id')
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
        $order['products'] = $products;


        return $this->apiResponse($order, MessageConstants::SHOW_SUCCESS, 200); // إرجاع بيانات الطلب بنجاح
    }

    /**
     * تحديث بيانات الطلب المحدد
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'customer_id' => 'nullable|exists:customers,id',
            'supplier_id' => 'required|exists:suppliers,id',
            'delivery_place' => 'nullable',
            'shipping_office' => 'nullable',
            'note' => 'nullable',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'], // يسمح بالأرقام الصحيحة والأعداد العشرية مع حتى ثلاثة أماكن عشرية
            'products.*.note' => 'nullable|string|max:255',
            'branch_id' => 'required|exists:branches,id',


        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400); // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
        }

        $order = Order::find($id);

        if (!$order) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }
        DB::beginTransaction();
        try {

            if ($order->checked == true) {
                return $this->apiResponse(null, 'لا يمكن التعديل على هذا الطلب لأنه قد تم تدقيقه', 403); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
            }

            if (empty($request->customer_id) && $order->customer_id) {
                $order->customer()->dissociate();
            }

            $updateHistory = $order->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $order->update_history = $updateHistory;

    


            $order->update($request->all()); // تحديث بيانات الطلب

            // حذف المنتجات القديمة
            $order->products()->detach();

            // إضافة منتجات جديدة
            $products = $request->input('products');

            foreach ($products as $product) {

                OrderProduct::create([
                    'order_id' => $order->id,
                    'product_id' => $product['product_id'],
                    'quantity' => $product['quantity'],
                    'note' => $product['note'],
                ]);
            }
            if ($order) {
                // حفظ ملف بي دي إف خاص بالطلب في النظام
                $this->OrderPDF($order->id, 'update');

                // معالجة الإشعارات
                $this->handleOrderNotifications($order, 'update');
                DB::commit();
                return $this->apiResponse($order, MessageConstants::UPDATE_SUCCESS, 200); // إرجاع استجابة نجاح بعد تحديث الطلب بنجاح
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
        $order = Order::find($id);

        if (!$order) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }


        $order->delete(); // حذف الطلب

        // معالجة الإشعارات
        $this->handleOrderNotifications($order, 'archive');

        if ($order) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب بنجاح
        }
    }

    /**
     * عرض الطلبات المحذوفة
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedOrders(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code'); // استلام رمز البحث
        $searchDate = $request->input('date'); // استلام تاريخ البحث
        $searchCustomerCode = $request->input('customer_code'); // استلام رمز العميل للبحث
        $searchSupplierCode = $request->input('supplier_code'); // استلام رمز المورد للبحث
        $searchCustomer = $request->input('customer_name'); // استلام اسم العميل للبحث
        $searchSupplier = $request->input('supplier_name'); // استلام اسم المورد للبحث
        $branchId = $request->input('branch_id');

        $query = Order::with([
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        $query->where(function ($q) use ($searchCode, $searchDate, $searchCustomerCode, $searchCustomer, $searchSupplierCode, $searchSupplier, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز الطلب
            }
            if (!empty($searchDate)) {
                $q->where('name', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الطلب
            }
            if (!empty($searchCustomerCode)) {
                $q->whereHas('customer', function ($query) use ($searchCustomerCode) {
                    $query->where('code', 'like', '%' . $searchCustomerCode . '%'); // البحث برمز العميل
                });
            }
            if (!empty($searchSupplierCode)) {
                $q->whereHas('supplier', function ($query) use ($searchSupplierCode) {
                    $query->where('code', 'like', '%' . $searchSupplierCode . '%'); // البحث برمز المورد
                });
            }
            if (!empty($searchCustomer)) {
                $q->whereHas('customer', function ($query) use ($searchCustomer) {
                    $query->where('name', 'like', '%' . $searchCustomer . '%'); // البحث بإسم العميل
                });
            }
            if (!empty($searchSupplier)) {
                $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                    $query->where('name', 'like', '%' . $searchSupplier . '%'); // البحث بإسم المورد
                });
            }
        });

        $orders = $query->onlyTrashed()->paginate(50);  // جلب الطلبات المحذوفة مع بيانات العميل والمورد والمنتجات المرتبطة بها

        return $this->apiResponse($orders, MessageConstants::INDEX_SUCCESS, 200); // إرجاع استجابة نجاح بعد عرض الطلبات المحذوفة
    }

    /**
     * استعادة الطلب المحذوف
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $order = Order::withTrashed()->find($id);

        if (!$order) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $order->restore(); // استعادة الطلب المحذوف

        // معالجة الإشعارات
        $this->handleOrderNotifications($order, 'restore');

        return $this->apiResponse($order, MessageConstants::RESTORE_SUCCESS, 200); // إرجاع استجابة نجاح بعد استعادة الطلب بنجاح
    }

    /**
     * حذف الطلب نهائيًا
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $order = Order::withTrashed()->find($id);

        if (!$order) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        // حذف ملف بي دي إف الخاص بالطلب من النظام
        $this->OrderPDF($order->id, 'forceDelete');

        // معالجة الإشعارات
        $this->handleOrderNotifications($order, 'delete');



        $order->forceDelete(); // حذف الطلب نهائيًا

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب نهائيًا
    }

    /**
     * تصدير بيانات الطلب إلى ملف Excel
     * @param int $id
     * @return \Illuminate\Http\Response|\Illuminate\Contracts\Routing\ResponseFactory
     */
    public function export($id)
    {
        $order = Order::with('products')->find($id);

        if (!$order) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        return Excel::download(new OrdersExport($order), 'order_number_' . $order->code . '_' . now()->format('Y-m-d_H-i-s') . '.xlsx'); // تنزيل ملف Excel لبيانات الطلب
    }

    /**
     * يقوم هذا الدالة بإرسال بريد إلكتروني يحتوي على تفاصيل الطلب إلى قائمة المستلمين.
     * 
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function email(Request $request, $id)
    {
        // التحقق من صحة البريد الإلكتروني للمستلمين
        $validator = Validator::make($request->all(), [
            'recipients' => 'required|array',
            'recipients.*' => 'email',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400); // إرجاع استجابة خطأ في حالة عدم صحة البريد الإلكتروني المدخل
        }

        $recipientEmails = $request->input('recipients');

        // استرجاع الطلب مع العلاقات المتصلة
        $order = Order::with([
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'products'
        ])->find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$order) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $order->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = \App\Models\Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز الاستجابة السريعة (QR code)
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/orders/details/' . $order->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfForm::where('type', 'Order')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'Order')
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
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $order->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] != 'title' && $pdfFor['name'] != 'code') {
                        $filteredPdfForms[] = $pdfFor;
                    }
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

        $data = [
            'order' => $order,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];

        // التحقق مما إذا كانت البيانات موجودة
        if (!$data) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        // إرسال بريد إلكتروني لكل مستلم
        foreach ($recipientEmails as $recipientEmail) {
            try {
                $user = auth()->user(); // Get the authenticated user
                $smtpUsername = $user->email;
                $smtpPassword = Crypt::decryptString($user->mailing_password);
                $mailable = new OrderMail($data, $smtpUsername, $smtpPassword, $user->email, $user->name);
                Mail::to($recipientEmail)->queue($mailable); // إرسال البريد الإلكتروني
            } catch (\Exception $ex) {
                $message = $ex->getMessage();
                return $this->apiResponse(null, $message, 500); // إرجاع استجابة خطأ في حالة حدوث خطأ أثناء الإرسال
            }
        }

        // إرجاع استجابة نجاح بعد إرسال البريد الإلكتروني بنجاح
        return $this->apiResponse(null, 'تم إرسال الطلب بنجاح', 200);
    }

    /**
     * يقوم هذا الدالة بتوليد وتنزيل ملف PDF لتفاصيل الطلب.
     * 
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function downloadPDF($id)
    {
        // استرجاع الطلب مع العلاقات المتصلة
        $order = Order::with([
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'products'
        ])->find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$order) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $order->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = \App\Models\Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز الاستجابة السريعة (QR code)
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/orders/details/' . $order->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfForm::where('type', 'Order')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'Order')
        ->where('status', 1)
        ->where(function ($query) {
            $query->where('name', 'title')
                ->orWhere('name', 'code');
        })
            ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where('name', 'title')->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where('name',
            'title'
        )->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $order->code;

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
        // return $order;
        $data = [
            'order' => $order,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];

        // return $data;

        $html = view('pdf.order', $data)->render();
        $pdf = $this->pdf($html, 'order');
        return $pdf;
    }

    // __________ هذه التوابع من أجل جلب الزبائن و الموردين و المواد أثناء إنشاء طلب توريد مواد مع إمكانية الفلترة. __________
    public function viewSuppliers(Request $request)
    {
        $suppliers = $this->getSuppliers($request);
        return $this->apiResponse($suppliers, MessageConstants::INDEX_SUCCESS, 200);
    }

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
     * تنزيل ملف PDF بحجم A6 للطلب المحدد.
     *
     * @param int $id معرف الطلب الذي سيتم تنزيله.
     * @return \Illuminate\Http\Response استجابة تحتوي على ملف PDF للطلب.
     */
    public function downloadPdfA6($id)
    {
        // استرجاع الطلب مع العلاقات المتصلة به
        $order = Order::with([
            'customer' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'products'
        ])->find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$order) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $order->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = \App\Models\Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز الاستجابة السريعة (QR code) لربط الطلب
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/orders/details/' . $order->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfFormA6::where('type', 'Order')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfFormA6::where('type', 'Order')
        ->where('status', 1)
        ->where(function ($query) {
            $query->where('name', 'title')
                ->orWhere('name', 'code');
        })
        ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where('name', 'title')->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where(
            'name',
            'title'
        )->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $order->code;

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

        // إعداد البيانات لعرض PDF
        $data = [
            'order' => $order,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,
        ];

        // عرض البيانات كـ HTML ثم تحويلها إلى PDF
        $html = view('pdf.A6_size.order', $data)->render();
        $pdf = $this->pdfA6($html, 'order');

        // إرجاع ملف PDF كاستجابة
        return $pdf;
    }


    /**
     * إرسال تفاصيل الطلب عبر واتساب إلى المستلمين المحددين.
     *
     * @param \Illuminate\Http\Request $request كائن الطلب يحتوي على بيانات المستلمين.
     * @param int $id معرف الطلب الذي سيتم إرساله.
     * @return \Illuminate\Http\Response استجابة تفيد بنجاح أو فشل إرسال الرسالة عبر واتساب.
     */
    public function whatsApp(Request $request, $id)
    {
        // الحصول على عناوين واتساب للمستلمين من الطلب
        $recipientsWhatsApp = $request->input('recipients');

        // البحث عن الطلب بالمعرف المحدد
        $order = Order::find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$order) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $order->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = \App\Models\Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إنشاء رمز الاستجابة السريعة (QR code)
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/orders/details/' . $order->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $PdfForms = PdfForm::where('type', 'Order')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'Order')
            ->where('status', 1)
            ->where(function ($query) {
                $query->where('name', 'title')
                ->orWhere('name', 'code');
            })
            ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where('name', 'title')->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where(
            'name',
            'title'
        )->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()
        ) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $order->code;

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
        // return $order;
        $data = [
            'order' => $order,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];

        // return $data;

        $html = view('pdf.order', $data)->render();
        $pdf = $this->pdfForWhatsapp($html, 'order');

        // إرسال تفاصيل الطلب عبر واتساب
        return $this->sendWhatsApp($order, $recipientsWhatsApp, 'طلب توريد مواد' . "  "  . $order->code,$pdf);
    }

    public function sendOrderWhatsApp($receiver_id, $order_id, $type)
    {

        if ($type == "customer") {
            $receiver = customer::find($receiver_id);
        } elseif ($type == "supplier") {
            $receiver = Supplier::find($receiver_id);
        }

        $order = Order::find($order_id);
        $unitCounts = $order->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = \App\Models\Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });


        // الحصول على إعدادات PDF الخاصة بالنموذج
        $pdfForm = PdfForm::where('type', 'Order')->where('status', 1)->get(['name', 'value', 'index'])->toArray();

        // الحصول على اسم الشركة من الإعدادات
        $companyName = CompanySetting::first()->name;

        // إعداد البيانات لعرض PDF
        $data = [
            'order' => $order,
            'unitCounts' => $unitCounts,
            'selectedFields' => $pdfForm,
            'companyName' => $companyName,
        ];


        // تحويل التقرير إلى HTML
        $html = view('pdf.WhatsApp.sendOrder', $data)->render();
        $x = new WhatsAppController;
        // تحويل HTML إلى PDF وحفظه في المجلد المؤقت
        $pdf = $x->pdfTemp($html, $receiver->name);
        $fileUrl = public_path('temp/' . $pdf); // افتراض أن المجلد "temp" موجود في المجلد العام



        $fileContents = file_get_contents($fileUrl);

        $token = env('ULTRAMSG_TOKEN');
        if (!$token) {
            return 0;
        }

        $params = array(
            'token' => $token,
            'to' => $receiver->whatsapp,
            'filename' => $order->code . '  ' . $receiver->name,
            'document' => base64_encode($fileContents), // Encode the file contents
            'caption' => 'document caption',
            'priority' => '',
            'referenceId' => '',
            'nocache' => '',
            'msgId' => '',
            'mentions' => ''
        );

        $client = new \GuzzleHttp\Client();
        $headers = [
            'Content-Type' => 'application/x-www-form-urlencoded'
        ];
        $options = ['form_params' => $params];
        $request = new \GuzzleHttp\Psr7\Request('POST', 'https://api.ultramsg.com/instance88819/messages/document', $headers);

        $res = $client->sendAsync($request, $options)->wait();

        // جدولة حذف الملف بعد 15 دقيقة
        DeleteFileJob::dispatch($fileUrl)->delay(now()->addMinutes(5));
        // echo $res->getBody();

    }
}
