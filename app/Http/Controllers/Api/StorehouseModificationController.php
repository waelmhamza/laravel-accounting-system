<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Storehouse;
use App\Models\StorehouseModification;
use App\Models\StorehouseModificationPorducts;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class StorehouseModificationController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Storehouse Modifications View Storehouse Modifications', ['only' => ['index']]);
        $this->middleware('permission:Storehouse Modifications View Storehouse Modification By ID', ['only' => ['show']]);
        $this->middleware('permission:Storehouse Modifications Add Storehouse Modification', ['only' => ['store']]);
        $this->middleware('permission:Storehouse Modifications Edit Storehouse Modification', ['only' => ['update']]);
        $this->middleware('permission:Storehouse Modifications Edit Storehouse Modification|Storehouse Modifications Add Storehouse Modification', ['only' => ['resourceData', 'productsFilter']]);
        $this->middleware('permission:Storehouse Modifications Archive Storehouse Modification', ['only' => ['delete']]);
        $this->middleware('permission:Storehouse Modifications View Archived Storehouse Modifications', ['only' => ['trashedStorehouseModifications']]);
        $this->middleware('permission:Storehouse Modifications Restore Storehouse Modification', ['only' => ['restore']]);
        $this->middleware('permission:Storehouse Modifications Delete Storehouse Modification', ['only' => ['forceDelete']]);
    }
    /**
     * عرض قائمة الموارد.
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
        $searchStorehouse = $request->input('storehouise'); // استلام اسم المستودع
        $branchId = $request->input('branch_id');

        // إنشاء الاستعلام مع تضمين البيانات اللازمة
        $query = StorehouseModification::with([
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'category' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'convertedToOrder'
        ]);

        // تطبيق شروط البحث
        $query->where(function ($q) use ($searchCode, $searchDate, $searchStorehouse, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز الطلب
                }
                if (!empty($searchDate)) {
                    $q->where('name', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الطلب
                }
                if (!empty($searchStorehouse)) {
                    $q->whereHas('storehouse', function ($query) use ($searchStorehouse) {
                        $query->where('name', 'like', '%' . $searchStorehouse . '%'); // البحث برمز العميل
                    });
                }
            }
        );

        // جلب البيانات مع تقسيمها لصفحات
        $storehouseModifications = $query->paginate(50);

        // إرجاع البيانات بنجاح
        return $this->apiResponse($storehouseModifications, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * جلب بيانات الموردين والفئات
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $branchId = $request->query('branch_id');
        // الحصول على قائمة المستودعات والفئات
        $storehouses = Storehouse::when($branchId, function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get();
        $categories = Category::get();

        // تجميع البيانات في مصفوفة
        $data = [
            'storehouses' => $storehouses,
            'categories' => $categories,
        ];

        // إرجاع البيانات بنجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }



    /**
     * حفظ الطلب الجديد في قاعدة البيانات
     * 
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'storehouse_id' => 'required|exists:storehouses,id',
            'category_id' => 'required|exists:categories,id',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'], // يسمح بالأرقام الصحيحة والأعداد العشرية مع حتى ثلاثة أماكن عشرية
            'products.*.note' => 'nullable|string|max:255',
            'branch_id' => 'required|exists:branches,id',
        ]);

        // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();

        try {
            // جلب البيانات المدخلة
            $requestData = $request->all();

            // إضافة معرف المستخدم الذي أنشأ الطلب
            $requestData['created_by'] = auth()->user()->id;

            // إنشاء الطلب في قاعدة البيانات
            $storehouseModification = StorehouseModification::create($requestData);

            // إرجاع استجابة خطأ في حالة فشل إنشاء الطلب
            if (!$storehouseModification) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            // إنشاء سجلات المنتجات المطلوبة للطلب
            $products = $request->input('products');
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'storehouse_modif_id' => $storehouseModification->id,
                    'product_id' => $product['product_id'],
                    'quantity' => $product['quantity'],
                    'note' => $product['note'],
                ];
            }
            StorehouseModificationPorducts::insert($productsData);

            DB::commit();
            // إرجاع استجابة نجاح بعد إنشاء الطلب بنجاح
            return $this->apiResponse($storehouseModification, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * عرض المورد المحدد.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        // البحث عن الطلب الذي يحمل الهوية المحددة مع تضمين البيانات اللازمة
        $storehouseModification = StorehouseModification::with([
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'category' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'convertedToOrder',
        ])->find($id);

        // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        if (!$storehouseModification) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 400);
        }

        $products = $storehouseModification->products()
        ->select('products.id', 'products.name', 'products.unit_id')
        ->with(['unit:id,name', 'category:id,name'])
        ->paginate(50);

        $storehouseModification['products'] = $products;

        // إرجاع بيانات الطلب بنجاح
        return $this->apiResponse($storehouseModification, MessageConstants::SHOW_SUCCESS, 200);
    }


    /**
     * تحديث المورد المحدد في قاعدة البيانات.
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
            'storehouse_id' => 'required|exists:storehouses,id',
            'category_id' => 'required|exists:categories,id',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'], // يسمح بالأرقام الصحيحة والأعداد العشرية مع حتى ثلاثة أماكن عشرية
            'products.*.note' => 'nullable|string|max:255',
        ]);

        // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // البحث عن المورد المحدد
        $storehouseModification = StorehouseModification::find($id);

        // إرجاع استجابة خطأ في حالة عدم العثور على المورد
        if (!$storehouseModification) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();

        try {
            // تحديث سجل السجل التاريخي للتعديلات
            $updateHistory = $storehouseModification->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];
            $storehouseModification->update_history = $updateHistory;

            // تحديث بيانات المورد
            $storehouseModification->update($request->all());

            // حذف المنتجات القديمة
            $storehouseModification->products()->detach();

            // إضافة المنتجات الجديدة
            $products = $request->input('products');

            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'storehouse_modif_id' => $storehouseModification->id,
                    'product_id' => $product['product_id'],
                    'quantity' => $product['quantity'],
                    'note' => $product['note'],
                ];
            }
            StorehouseModificationPorducts::insert($productsData);

            DB::commit();
            // إرجاع استجابة نجاح بعد تحديث المورد بنجاح
            if ($storehouseModification) {
                return $this->apiResponse($storehouseModification, MessageConstants::UPDATE_SUCCESS, 200);
            }

            // إرجاع استجابة خطأ في حالة فشل تحديث المورد
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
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
        $storehouseModification = StorehouseModification::find($id);

        if (!$storehouseModification) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $storehouseModification->delete(); // حذف الطلب

        if ($storehouseModification) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب بنجاح
        }
    }

    /**
     * عرض الطلبات المحذوفة
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedStorehouseModifications(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code'); // استلام رمز البحث
        $searchDate = $request->input('date'); // استلام تاريخ البحث
        $searchStorehouse = $request->input('storehouse');
        $branchId = $request->input('branch_id');


        $query = StorehouseModification::with([
            'storehouse' => function ($query) {
                $query->select('id', 'name');
            },
            'category' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        $query->where(function ($q) use ($searchCode, $searchDate, $searchStorehouse, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
                if (!empty($searchCode)) {
                    $q->orWhere('code', 'like', '%' . $searchCode . '%'); // البحث برمز الطلب
                }
                if (!empty($searchDate)) {
                    $q->where('name', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الطلب
                }
                if (!empty($searchStorehouse)) {
                    $q->orWhereHas('storehouse', function ($query) use ($searchStorehouse) {
                        $query->where('name', 'like', '%' . $searchStorehouse . '%'); // البحث برمز العميل
                    });
                }
            }
        );

        $storehouseModifications = $query->onlyTrashed()->paginate(50);  // جلب الطلبات المحذوفة مع بيانات العميل والمورد والمنتجات المرتبطة بها

        return $this->apiResponse($storehouseModifications, MessageConstants::INDEX_SUCCESS, 200); // إرجاع استجابة نجاح بعد عرض الطلبات المحذوفة
    }

    /**
     * استعادة الطلب المحذوف
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $storehouseModification = StorehouseModification::withTrashed()->find($id);

        if (!$storehouseModification) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $storehouseModification->restore(); // استعادة الطلب المحذوف

        return $this->apiResponse($storehouseModification, MessageConstants::RESTORE_SUCCESS, 200); // إرجاع استجابة نجاح بعد استعادة الطلب بنجاح
    }

    /**
     * حذف الطلب نهائيًا
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $storehouseModification = StorehouseModification::withTrashed()->find($id);

        if (!$storehouseModification) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }
        $storehouseModification->forceDelete(); // حذف الطلب نهائيًا

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب نهائيًا
    }

    /**
     * تصفية المنتجات بناءً على فئة محددة وتوفرها في مستودع معين.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function productsFilter(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'storehouse_id' => 'required|exists:storehouses,id',
            'category_id' => 'required|exists:categories,id',
        ]);

        // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // البحث عن الفئة المحددة
        $category = Category::find($request['category_id']);

        // جلب جميع الفئات الفرعية للفئة المحددة
        $childCategories = $category->allChildren()->pluck('id')->toArray();
        $childCategories[] = $category->id;

        // البحث عن المنتجات التي تنتمي إلى الفئات الفرعية
        $products = Product::where('quantity_modification', true)
            ->whereIn('category_id', $childCategories)
            ->get(['id', 'code', 'name', 'category_id', 'currency_id', 'unit_id', 'min_quantity', 'max_quantity', 'quantity_modification']);

        $productsFilter = [];

        // تحديث الكميات المتوفرة للمنتجات في المستودع المحدد وفلترتها
        foreach ($products as $product) {
            $qtyData = $this->validateProductQty($product->id, $request->input('storehouse_id'));
            $product['quantity'] = $qtyData['remainQty'];
            // فحص توفر المنتج وإضافته إلى المصفوفة إذا كانت الكمية المتوفرة أقل من الحد الأقصى وتوفر تعديل الكمية والكمية ليست صفر
            if ($product->max_quantity > $product['quantity']) {
                $productsFilter[] = $product;
            }
        }

        // حساب الكمية المتبقية لكل منتج
        foreach ($productsFilter as &$product) {
            $product['quantity'] = $product->max_quantity - $product['quantity'];
        }

        // تحويل المنتجات المصفاة إلى مجموعة Laravel لتسهيل عملية التصفح
        $productsFilterCollection = collect($productsFilter);

        // إعداد التصفح اليدوي
        $perPage = 50;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $currentPageItems = $productsFilterCollection->slice(($currentPage - 1) * $perPage, $perPage)->values();
        $paginator = new LengthAwarePaginator($currentPageItems, $productsFilterCollection->count(), $perPage);
        $paginator->setPath($request->url());

        // إرجاع المنتجات المصفاة مع التصفح
        return $paginator;
    }
}
