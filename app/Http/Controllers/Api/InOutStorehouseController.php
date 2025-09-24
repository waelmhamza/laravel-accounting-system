<?php

namespace App\Http\Controllers\Api;

use App\Constants\InOutStorehouseConstants;
use App\Constants\MessageConstants;
use App\Constants\OrderDeliveryTypes;
use App\Exports\InOutStorehouseExport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\InOutStorehouse;
use App\Models\InOutStorehouseProducts;
use App\Models\Order;
use App\Models\pdfForm;
use App\Models\PdfFormA6;
use App\Models\Product;
use App\Models\Storehouse;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use App\Traits\NotificationsTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PDF;
use Maatwebsite\Excel\Facades\Excel;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Facades\Storage;

class InOutStorehouseController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, NotificationsTrait, ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:InOutStorehouses View InOutStorehouses', ['only' => ['index']]);
        $this->middleware('permission:InOutStorehouses View InOutStorehouse By ID', ['only' => ['show']]);
        $this->middleware('permission:InOutStorehouses Add InOutStorehouse', ['only' => ['store']]);
        $this->middleware('permission:InOutStorehouses Edit InOutStorehouse', ['only' => ['update']]);
        $this->middleware('permission:InOutStorehouses Add InOutStorehouse|InOutStorehouses Edit InOutStorehouse', ['only' => ['resourceData', 'viewSuppliers', 'viewCustomers', 'viewProducts']]);
        $this->middleware('permission:InOutStorehouses Archive InOutStorehouse', ['only' => ['delete']]);
        $this->middleware('permission:InOutStorehouses View Archived InOutStorehouses', ['only' => ['trashedInOutStorehouse']]);
        $this->middleware('permission:InOutStorehouses Restore InOutStorehouse', ['only' => ['restore']]);
        $this->middleware('permission:InOutStorehouses Delete InOutStorehouse', ['only' => ['forceDelete']]);
        $this->middleware('permission:InOutStorehouses Export InOutStorehouse', ['only' => ['export']]);
        $this->middleware('permission:InOutStorehouses PDF InOutStorehouse', ['only' => ['downloadPDF']]);
    }

    /**
     * استرجاع البيانات بناءً على معايير البحث المحددة
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {

        if (empty($request->type)) {
            return $this->apiResponse(null, 'رجاءاً!اختر نوع ', 400);
        }

        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }
        
        
        // استرجاع بيانات البحث من الطلب
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchSupplier = $request->input('supplier');
        $searchCustomer = $request->input('customer');
        $branchId = $request->input('branch_id');

        if ($request->input('type') == 1) {
            $query = InOutStorehouse::with([
                'supplier' => function ($query) {
                    $query->select('id', 'name', 'code');
                },
                'branch' => function ($query) {
                    $query->select('id', 'name');
                },
                'createdBy' => function ($query) {
                    $query->select('id', 'first_name', 'last_name');
                },
                'convertedToPurchase',
            ])->where('type', 1);
        } elseif ($request->input('type') == 2) {
            $query = InOutStorehouse::with([
                'customer' => function ($query) {
                    $query->select('id', 'name', 'code');
                },
                'branch' => function ($query) {
                    $query->select('id', 'name');
                },
                'createdBy' => function ($query) {
                    $query->select('id', 'first_name', 'last_name');
                },
                'convertedToSale',
            ])->where('type', 2);
        }
        // إضافة شروط البحث إذا كانت البيانات المقدمة موجودة
        if ($searchCode || $searchDate || $searchSupplier || $searchCustomer || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchSupplier, $searchCustomer, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty($searchSupplier)) {
                    $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }
                if (!empty($searchCustomer)) {
                    $q->whereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%');
                    });
                }
            });
        }
        // استرجاع النتائج مع تقسيمها لعدة صفحات
        $InOutStorehouses = $query->paginate(50);

        // إرجاع الاستجابة بقائمة إدخال/إخراج المستودع المطابقة
        return $this->apiResponse($InOutStorehouses, MessageConstants::INDEX_SUCCESS, 200);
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
     * حفظ الطلب الجديد في قاعدة البيانات
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => [
                'required',
                'in:1,2',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value == 1) {
                        if (!empty($request->input('customer_id'))) {
                            $fail('يجب اختيار مورد بدلا من زبون');
                        }
                    }
                    if ($value == 2) {
                        if (!empty($request->input('supplier_id'))) {
                            $fail('يجب اختيار زبون بدلا من مورد');
                        }
                    }
                }
            ],
            'customer_id' => [
                'required_without:supplier_id',
                function ($attribute, $value, $fail) use ($request) {
                    if (!empty($request->input('customer_id')) && !empty($request->input('supplier_id'))) {
                        $fail('يرجى إما إرسال الزبون أول المورد, ليس كلاهما!.');
                    }
                },
                'exists:customers,id',
            ],
            'supplier_id' => [
                'required_without:customer_id',
                'exists:suppliers,id',
            ],
            'date' => 'required|date',
            'note' => 'nullable',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'], // يسمح بالأرقام الصحيحة والأعداد العشرية مع حتى ثلاثة أماكن عشرية
            'products.*.note' => 'nullable|string|max:255',

            'convertible_type' => [
                'nullable',
                'string',
                'in:Order',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value === 'Order') {
                        if ($request['type'] == InOutStorehouseConstants::OUTSTOREHOUSE) {
                            $fail('لا يمكن تحويل طلب لإخراج مستودع');
                            return;
                        }
                        $order = Order::find($request->input('convertible_id'));
                        if (!$order) {
                            $fail('الطلب الذي يتم تحويله غير موجود');
                            return;
                        }
                        if ($order->customer_id) {
                            $fail('لا يمكن تحويل هذا الطلب لإدخال مستودع لوجود زبون');
                            return;
                        }
                    }
                }
            ],
            'convertible_id' => 'required_if:convertible_type,Order|int',
            'branch_id' => 'required|exists:branches,id',

        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400); // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
        }
        DB::beginTransaction();
        try {
            $requestData = $request->all();

            if ($requestData['type'] == 1) {
                $requestData['type'] = InOutStorehouseConstants::INSTOREHOUSE;
            } else {
                $requestData['type'] = InOutStorehouseConstants::OUTSTOREHOUSE;
            }
            $requestData['created_by'] = auth()->user()->id;

            $InOutStorehouse = InOutStorehouse::create($requestData); // إنشاء الطلب في قاعدة البيانات

            if (!$InOutStorehouse) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400); // إرجاع استجابة خطأ في حالة فشل إنشاء الطلب
            }

            $products = $request->input('products');

            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'in_out_storehouse_id' => $InOutStorehouse->id,
                    'product_id' => $product['product_id'],
                    'quantity' => $product['quantity'],
                    'note' => $product['note'],
                ];
            }
            InOutStorehouseProducts::insert($productsData);

            // معالجة سجل النموذج المحول إلى فاتورة الشراء
            $convertedItemValidation = $this->handleConvertedItemToInStorehouse($InOutStorehouse, $request->input('convertible_type'), $request->input('convertible_id'));
            if ($convertedItemValidation === 'model_does_not_exist') {
                return $this->apiResponse(null, 'العنصر الذي يتم تحويله غير موجود!', 403);
            } elseif ($convertedItemValidation === 'wrong_date') {
                return $this->apiResponse(null, 'تاريخ إدخال المستودع يجب ان يكون بعد او مساوي لتاريخ العنصر المحول منه!', 403);
            } elseif ($convertedItemValidation === 'already_converted') {
                return $this->apiResponse(null, 'العنصر الذي يتم تحويله محول بالفعل!', 403);
            }
  
            $this->handleInOutStorehouseNotifications($InOutStorehouse, 'store');
            DB::commit();
            return $this->apiResponse($InOutStorehouse, MessageConstants::STORE_SUCCESS, 201); // إرجاع استجابة نجاح بعد إنشاء الطلب بنجاح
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
        $InOutStorehouse = InOutStorehouse::with([
            'customer' => function ($query) {
                $query->select('id', 'name', 'code', 'currency_id', 'price_type_id', 'branch_id')->with(['currency', 'priceType', 'branch']);
            },
            'supplier' => function ($query) {
                $query->select('id', 'name', 'code', 'currency_id')->with(['currency', 'branch']);
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'convertedToSale',
            'convertedToPurchase',
            'convertedFrom.convertible.createdBy',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'checkingLog.user',
        ])->find($id); // جلب بيانات الطلب مع بيانات العميل والمورد والمنتجات المرتبطة به

        if (!$InOutStorehouse) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }
        $conversionChain = $this->getConversionChain($InOutStorehouse);
        $InOutStorehouse['conversion_chain'] = $conversionChain;

        $products = $InOutStorehouse->products()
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

        $InOutStorehouse['products'] = $products;

        return $this->apiResponse($InOutStorehouse, MessageConstants::SHOW_SUCCESS, 200); // إرجاع بيانات الطلب بنجاح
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
            'type' => [
                'required',
                'in:1,2',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value == 1) {
                        if (!empty($request->input('customer_id'))) {
                            $fail('يجب اختيار مورد بدلا من زبون');
                        }
                    }
                    if ($value == 2) {
                        if (!empty($request->input('supplier_id'))) {
                            $fail('يجب اختيار زبون بدلا من مورد');
                        }
                    }
                }
            ],
            'customer_id' => [
                'required_without:supplier_id',
                function ($attribute, $value, $fail) use ($request) {
                    if (!empty($request->input('customer_id')) && !empty($request->input('supplier_id'))) {
                        $fail('يرجى إما إرسال الزبون أول المورد, ليس كلاهما!.');
                    }
                },
                'exists:customers,id',
            ],
            'supplier_id' => [
                'required_without:customer_id',
                'exists:suppliers,id',
            ],
            'date' => 'required|date',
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

        $InOutStorehouse = InOutStorehouse::find($id);
        if (!$InOutStorehouse) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }
        DB::beginTransaction();
        try {

            $requestData = $request->all();
            if ($requestData['type'] == 1) {
                $requestData['type'] = InOutStorehouseConstants::INSTOREHOUSE;
            } else {
                $requestData['type'] = InOutStorehouseConstants::OUTSTOREHOUSE;
            }



            if ($InOutStorehouse->checked == true) {
                return $this->apiResponse(null, 'لا يمكن التعديل على هذا الطلب لأنه قد تم تدقيقه', 403); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
            }
            $updateHistory = $InOutStorehouse->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $InOutStorehouse->update_history = $updateHistory;
            


            $InOutStorehouse->update($requestData); // تحديث بيانات الطلب

            // حذف المنتجات القديمة
            $InOutStorehouse->products()->detach();



            // إضافة منتجات جديدة
            $products = $request->input('products');

            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'in_out_storehouse_id' => $InOutStorehouse->id,
                    'product_id' => $product['product_id'],
                    'quantity' => $product['quantity'],
                    'note' => $product['note'],
                ];
            }
            InOutStorehouseProducts::insert($productsData);

            if ($InOutStorehouse) {
                $this->handleInOutStorehouseNotifications($InOutStorehouse, 'update');
                DB::commit();
                return $this->apiResponse($InOutStorehouse, MessageConstants::UPDATE_SUCCESS, 200); // إرجاع استجابة نجاح بعد تحديث الطلب بنجاح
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
        $InOutStorehouse = InOutStorehouse::find($id);

        if (!$InOutStorehouse) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $InOutStorehouse->delete(); // حذف الطلب

        $this->handleInOutStorehouseNotifications($InOutStorehouse, 'archive');

        if ($InOutStorehouse) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب بنجاح
        }
    }

    /**
     * عرض الطلبات المحذوفة
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedInOutStorehouse(Request $request)
    {
        if (empty($request->type)) {
            return $this->apiResponse(null, 'Please! select a type', 400);
        }

        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استرجاع بيانات البحث من الطلب
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchSupplier = $request->input('supplier');
        $searchCustomer = $request->input('customer');
        $branchId = $request->input('branch_id');

        if ($request->input('type') == 1) {
            $query = InOutStorehouse::with([
                'supplier' => function ($query) {
                    $query->select('id', 'name');
                },
                'branch' => function ($query) {
                    $query->select('id', 'name');
                },
                'createdBy' => function ($query) {
                    $query->select('id', 'first_name', 'last_name');
                },
            ])->where('type', 1);
        } elseif ($request->input('type') == 2) {
            $query = InOutStorehouse::with([
                'customer' => function ($query) {
                    $query->select('id', 'name');
                },
                'branch' => function ($query) {
                    $query->select('id', 'name');
                },
                'createdBy' => function ($query) {
                    $query->select('id', 'first_name', 'last_name');
                },
            ])->where('type', 2);
        }
        // إضافة شروط البحث إذا كانت البيانات المقدمة موجودة
        if ($searchCode || $searchDate || $searchSupplier || $searchCustomer || $branchId) {
            $query->where(function ($q) use ($searchCode, $searchDate, $searchSupplier, $searchCustomer, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                    if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchDate)) {
                    $q->where('date', 'like', '%' . $searchDate . '%');
                }
                if (!empty($searchSupplier)) {
                    $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }
                if (!empty($searchCustomer)) {
                    $q->whereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%');
                    });
                }
            });
        }

        // استرجاع النتائج المحذوفة مع تقسيمها لعدة صفحات
        $InOutStorehouses = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($InOutStorehouses, MessageConstants::INDEX_SUCCESS, 200); // إرجاع استجابة نجاح بعد عرض الطلبات المحذوفة
    }

    /**
     * استعادة الطلب المحذوف
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $InOutStorehouse = InOutStorehouse::withTrashed()->find($id);

        if (!$InOutStorehouse) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $InOutStorehouse->restore(); // استعادة الطلب المحذوف
        $this->handleInOutStorehouseNotifications($InOutStorehouse, 'restore');

        return $this->apiResponse($InOutStorehouse, MessageConstants::RESTORE_SUCCESS, 200); // إرجاع استجابة نجاح بعد استعادة الطلب بنجاح
    }

    /**
     * حذف الطلب نهائيًا
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $InOutStorehouse = InOutStorehouse::withTrashed()->find($id);

        if (!$InOutStorehouse) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $InOutStorehouse->forceDelete(); // حذف الطلب نهائيًا
        $this->handleInOutStorehouseNotifications($InOutStorehouse, 'delete');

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
        $InOutStorehouse = InOutStorehouse::find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$InOutStorehouse) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        if ($InOutStorehouse->type == 1) {
            $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/in-out-storehouses/inStorehouses/details/' . $InOutStorehouse->id);
        } else {
            $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/in-out-storehouses/outStorehouses/details/' . $InOutStorehouse->id);
        }
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);
        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $InOutStorehouse->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });
        $PdfForms = PdfForm::where('type', 'In_out_storehouse')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'In_out_storehouse')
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
        if (
            $titleIndex->first() == $codeIndex->first()
        ) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $InOutStorehouse->code;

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
            'InOutStorehouse' => $InOutStorehouse,
            'unitCounts' => $unitCounts,
            'qrCode' => $qrCode,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];


        // return $data;
        $html = view('pdf.InOutStorehouse', $data)->render();
        $pdf = $this->pdf($html, 'In_Out_Storehouse');
        return $pdf;
    }

    /**
     * تصدير بيانات الطلب إلى ملف Excel
     * @param int $id
     * @return \Illuminate\Http\Response|\Illuminate\Contracts\Routing\ResponseFactory
     */
    public function export($id)
    {
        $InOutStorehouse = InOutStorehouse::with('products')->find($id);

        if (!$InOutStorehouse) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        // حساب العدد الإجمالي لكل وحدة في الفاتورة
        $unitCounts = $InOutStorehouse->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name;
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        // إعداد البيانات المطلوبة لتصدير الفاتورة
        $data = [
            'InOutStorehouse' => $InOutStorehouse,
            'unitCounts' => $unitCounts,
        ];

        return Excel::download(new InOutStorehouseExport($data), 'InOutStorehouse_number_' . $InOutStorehouse->code . '_' . now()->format('Y-m-d_H-i-s') . '.xlsx'); // تنزيل ملف Excel لبيانات الطلب
    }


    // __________ هذان التابعان من أجل جلب الزبائن و المواد أثناء إنشاء عرض سعر مع إمكانية الفلترة. __________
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
     * توليد وتحميل ملف PDF بحجم A6 لتفاصيل إدخال أو خروج من المستودع.
     *
     * @param int $id معرف إدخال أو خروج المستودع.
     * @return \Illuminate\Http\Response استجابة تحتوي على ملف PDF المُولد.
     */
    public function downloadPdfA6($id)
    {
        // استرجاع إدخال أو خروج المستودع بناءً على المعرف
        $InOutStorehouse = InOutStorehouse::find($id);

        // التحقق مما إذا كان إدخال أو خروج المستودع موجودًا
        if (!$InOutStorehouse) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // توليد رمز QR بناءً على نوع إدخال أو خروج المستودع
        if ($InOutStorehouse->type == 1) {
            $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/in-out-storehouses/inStorehouses/details/' . $InOutStorehouse->id);
        } else {
            $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/in-out-storehouses/outStorehouses/details/' . $InOutStorehouse->id);
        }
        // إزالة إعلان XML من ناتج رمز QR
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $InOutStorehouse->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $PdfForms = PdfFormA6::where('type', 'In_out_storehouse')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfFormA6::where('type', 'In_out_storehouse')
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
        if (
            $titleIndex->first() == $codeIndex->first()
        ) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $InOutStorehouse->code;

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
            'InOutStorehouse' => $InOutStorehouse,
            'unitCounts' => $unitCounts,
            'qrCode' => $qrCode,
            'selectedFields' => $PdfForms,
            'company' => $company,
        ];

        // توليد HTML من قالب العرض
        $html = view('pdf.A6_size.InOutStorehouse', $data)->render();

        // توليد وإرجاع استجابة PDF
        $pdf = $this->pdfA6($html, 'InOutStorehouse');
        return $pdf;
    }
}
