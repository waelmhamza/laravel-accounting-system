<?php

namespace App\Http\Controllers\Api;

use App\Constants\FileTypeConstants;
use App\Constants\MessageConstants;
use App\Exports\ProductExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\ProductsReportController;
use App\Imports\ProductsImport;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Storehouse;
use App\Models\Unit;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use App\Traits\FileUploadTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ServicesTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Validation\ValidationException;
use PDF;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    use ApiResponseTrait, FileUploadTrait, InvoicesTrait,ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Products View Products', ['only' => ['index']]);
        $this->middleware('permission:Products View Under Min Quantity Products', ['only' => ['viewUnderMinQtyProducts']]);
        $this->middleware('permission:Products View Product By ID', ['only' => ['show']]);
        $this->middleware('permission:Products Add Product', ['only' => ['store']]);
        $this->middleware('permission:Products Edit Product', ['only' => ['update']]);
        $this->middleware('permission:Products Edit Product|Products Add Product', ['only' => ['resourceData']]);
        $this->middleware('permission:Products Archive Product', ['only' => ['delete']]);
        $this->middleware('permission:Products View Archived Products', ['only' => ['trashedProducts']]);
        $this->middleware('permission:Products Restore Product', ['only' => ['restore']]);
        $this->middleware('permission:Products Delete Product', ['only' => ['forceDelete']]);
        $this->middleware('permission:Products Export', ['only' => ['export']]);
        $this->middleware('permission:Products Import', ['only' => ['import']]);
    }

    /**
     * يقوم هذا الدالة بعرض قائمة المنتجات.
     * يتم استخدام المعلومات المقدمة في الطلب لتصفية البيانات قبل العرض.
     * إذا لم يتم العثور على بيانات، يتم إرجاع رسالة بالخطأ المناسب.
     * إلا فإن البيانات تُعرض بتقسيمها إلى صفحات بحجم 50.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $searchName = $request->input('name');
        $searchCode = $request->input('code');
        $searchCategory = $request->input('category_id');
        $searchCurrency = $request->input('currency');
        $searchBarcode = $request->input('barcode');
        $searchDescription = $request->input('description');
        $searchModel = $request->input('model');

        $query = Product::with([
            'category' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',
            'unit',
            'price' => function ($query) {
                $query->select('id', 'price_type_id', 'value', 'product_id')->with(['priceType:id,name']);
            },            'images',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        $query->where(function ($q) use ($searchName, $searchCode, $searchCategory, $searchCurrency, $searchBarcode, $searchDescription, $searchModel) {
            if (!empty($searchName)) {
                $keywords = explode(' ', $searchName);
                $q->where(function ($query) use ($keywords) {
                    foreach ($keywords as $keyword) {
                        $query->where('name', 'like', '%' . $keyword . '%');
                    }
                });
            }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty($searchCategory)) {
                $category = Category::find($searchCategory);
                $childCategories = $category->allChildren()->pluck('id')->toArray();
                $childCategories[] = $category->id;
                $q->whereIn('category_id', $childCategories);
            }
            if (!empty($searchCurrency)) {
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%');
                });
            }
            if (!empty($searchBarcode)) {
                $q->where('barcode', 'like', '%' . $searchBarcode . '%');
            }
            if (!empty($searchDescription)) {
                $q->where('description', 'like', '%' . $searchDescription . '%');
            }
            if (!empty($searchModel)) {
                $q->where('model', 'like', '%' . $searchModel . '%');
            }
        });

        $products = $query->paginate(50);

        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }
    

    /**
     * عرض المنتجات التي كميتها أقل من كمية الحد الأدنى
     *
     * هذه الوظيفة تستقبل الفلاتر الواردة من الطلب وتقوم بإعادة المنتجات التي تحتوي على كمية أقل من الحد الأدنى المحدد.
     * إذا تم تحديد مستودع معين، ستعيد المنتجات في هذا المستودع فقط.
     * إذا لم يتم تحديد مستودع، ستعيد المنتجات في جميع المستودعات.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function viewUnderMinQtyProducts(Request $request)
    {
        // التحقق من صحة الفلاتر المرسلة
        $validator = Validator::make($request->all(), [
            'name' => 'nullable|string',
            'code' => 'nullable|numeric',
            'currency_id' => 'nullable|exists:currencies,id',
            'category_id' => 'nullable|exists:categories,id',
            'storehouse_id' => 'nullable|exists:storehouses,id',
            'product_id' => 'nullable|exists:products,id',
        ]);
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استعراض الفلاتر من الطلب
        $searchName = $request->input('name');
        $searchCode = $request->input('code');
        $searchStorehouse = $request->input('storehouse_id');
        $searchCategory = $request->input('category_id');

        // إنشاء استعلام قاعدة البيانات
        $query = Product::where('min_quantity', '!=', null)->with([
            'category' => function ($query) {
                $query->select('id', 'name');
            }
        ]);

        // إذا تم تحديد مستودع معين، احصل على مجموعة منتجات تابعة له
        if (!empty($searchStorehouse)) {
            $poductsReportController = new ProductsReportController();
            $productsIDs = $poductsReportController->getProductsCollection($request);
            $query->whereIn('id', $productsIDs);
        }


        // تطبيق شروط البحث
        $query->where(function ($q) use ($searchName, $searchCode, $searchCategory) {
            if (!empty($searchName)) {
                $q->where('name', 'like', '%' . $searchName . '%');
            }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty($searchCategory)) {
                $category = Category::find($searchCategory);
                $childCategories = $category->allChildren()->pluck('id')->toArray();
                $childCategories[] = $searchCategory;
                $q->whereIn('category_id', $childCategories);
            }
        });

        // جلب المنتجات بتقسيمها إلى صفحات
        $productsQuery = $query->select('id', 'name', 'min_quantity', 'category_id')->paginate(50);
        $products = [];

        // التحقق من كمية المنتج في كل مستودع وإضافته إلى قائمة المنتجات إذا كانت كميته أقل من كمية الحد الأدنى
        foreach ($productsQuery as $product) {
            
            $storehouses = !empty($searchStorehouse) ? [Storehouse::find($searchStorehouse)] : Storehouse::get(['id', 'name']);

            foreach ($storehouses as $storehouse) {
                $qty = $this->validateProductQty($product->id, $storehouse->id);
                $qty = $qty['remainQty'];

                if ($qty <= $product->min_quantity) {
                    $products[] = [
                        'id' => $product->id,
                        'name' => $product->name,
                        'category' => $product->category,
                        'storehouse' => $storehouse->name,
                        'quantity' => $qty,
                        'min_quantity' => $product->min_quantity,
                    ];
                }
            }
        }


        // إعادة البيانات كاستجابة JSON
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * يقوم هذا الدالة بإرجاع بيانات ثابتة لاستخدامها في صفحة الإضافة أو التعديل.
     * تتضمن البيانات كل من الفئات، العملات، والوحدات.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $categories = Category::with([
            'currency' => function ($query) {
                $query->select('id', 'name');
            }
        ])->get();
        $currencies = Currency::get();
        $units = Unit::get();
        $storehouses = Storehouse::get();

        $data = [
            'categories' => $categories,
            'currencies' => $currencies,
            'units' => $units,
            'storehouses' => $storehouses,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * يقوم هذا الدالة بإضافة منتج جديد.
     * يتم التحقق من صحة البيانات المُرسلة، وفي حالة وجود أي خطأ يتم إرجاعه.
     * في حالة نجاح عملية الإضافة، يتم إرجاع رسالة النجاح المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|unique:products|max:255',
            'category_id' => 'required|exists:categories,id',
            'unit_id' => 'required|exists:units,id',
            'barcode' => 'nullable|numeric|unique:products',
            'description' => 'nullable:max:255',
            'model' => 'nullable:max:255',
            'latin_name' => 'nullable:max:255',
            'manufacturer' => 'nullable:max:255',
            'origin_country' => 'nullable:max:255',
            'net_weight' => ['nullable', 'regex:/^\d+(\.\d+)?\s*[\p{L}]+$/u'],
            'stand_weight' => ['nullable', 'regex:/^\d+(\.\d+)?\s*[\p{L}]+$/u'],
            'load_weight' => ['nullable', 'regex:/^\d+(\.\d+)?\s*[\p{L}]+$/u'],
            'length' => ['nullable', 'regex:/^\d+(\.\d+)?\s*[\p{L}]+$/u'],
            'width' => ['nullable', 'regex:/^\d+(\.\d+)?\s*[\p{L}]+$/u'],
            'height' => ['nullable', 'regex:/^\d+(\.\d+)?\s*[\p{L}]+$/u'],
            'max_quantity' => 'nullable|numeric',
            'min_quantity' => [
                'nullable', 'numeric',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value > $request['max_quantity']) {
                        $fail('لا يجب ان يكون الحد الأعلى اصغر من الحد الأدني ');
                        return;
                    }
                },
            ],
            'quantity_modification' => [
                'nullable',
                'boolean',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value == true && empty($request['max_quantity'])) {
                        $fail('يجب اختيار كمية الحد الأعلى !');
                        return;
                    }
                },
            ],
            'product_images.*' => 'image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        $requestData = $request->all();
        DB::beginTransaction();

        try {
            $requestData['created_by'] = auth()->user()->id;

            $product = Product::create($requestData);

            if (!$product) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            if ($request->hasFile('product_images')) {

                $images = $request->file('product_images');

                foreach ($images as $image) {

                    $originalName = $image->getClientOriginalName();
                    $extension = $image->getClientOriginalExtension();
                    $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $product->code . '_' . date('Y.m.d_His') . '.' . $extension;
                    $path = $image->storeAs('Products', $newName, 'images');

                    ProductImage::create([
                        'product_id' => $product->id,
                        'image' => $path,
                    ]);
                }
            }
            $product->load(['price'=> function ($q){
                $q->with('priceType:id,name');
            }]);

            DB::commit();
            return $this->apiResponse($product, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم هذا الدالة بعرض تفاصيل منتج معين بناءً على المعرّف المُمرر.
     * يشمل العرض بيانات مفصلة عن المنتج مثل الفئة، العملة، الوحدة، السعر، ومنشئ المنتج.
     * في حالة وجود المنتج، يتم إرجاع بياناته برمز النجاح المناسب.
     * إذا لم يتم العثور على المنتج، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $product = Product::with([
            'category' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',
            'unit',
            'price' => function ($query) {
                $query->select('id', 'price_type_id', 'value', 'product_id')->with(['priceType:id,name']);
            },            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'images'
        ])->find($id);

        if ($product) {
            return $this->apiResponse($product, MessageConstants::SHOW_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * يقوم هذا الدالة بتحديث بيانات منتج معين بناءً على المعرّف المُمرر.
     * يتم التحقق من صحة البيانات المُرسلة، وفي حالة وجود أي خطأ يتم إرجاعه.
     * في حالة نجاح عملية التحديث، يتم إرجاع بيانات المنتج المحدث برمز النجاح المناسب.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('products')->ignore($id),
                'max:255',
            ],
            'category_id' => 'required|exists:categories,id',
            // 'currency_id' => [
            //     'required',
            //     'exists:currencies,id',
            //     function ($attribute, $value, $fail) use ($request) {
            //         $category = Category::find($request->input('category_id'));
            //         $categoryCurrencyId = $category->currency_id;

            //         if ($value != $categoryCurrencyId) {
            //             $fail("The selected currency must match the category's currency.");
            //         }
            //     },
            // ],
            'unit_id' => 'required|exists:units,id',
            'barcode' => [
                'nullable',
                Rule::unique('products')->ignore($id),
                'numeric',
            ],
            'description' => 'nullable:max:255',
            'model' => 'nullable:max:255',
            'latin_name' => 'nullable:max:255',
            'manufacturer' => 'nullable:max:255',
            'origin_country' => 'nullable:max:255',
            'net_weight' => ['nullable', 'regex:/^\d+(\.\d+)?\s*[\p{L}]+$/u'],
            'stand_weight' => ['nullable', 'regex:/^\d+(\.\d+)?\s*[\p{L}]+$/u'],
            'load_weight' => ['nullable', 'regex:/^\d+(\.\d+)?\s*[\p{L}]+$/u'],
            'length' => ['nullable', 'regex:/^\d+(\.\d+)?\s*[\p{L}]+$/u'],
            'width' => ['nullable', 'regex:/^\d+(\.\d+)?\s*[\p{L}]+$/u'],
            'height' => ['nullable', 'regex:/^\d+(\.\d+)?\s*[\p{L}]+$/u'],
            'max_quantity' => 'nullable|numeric',
            'min_quantity' => [
                'nullable', 'numeric',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value > $request['max_quantity']) {
                        $fail('لا يجب ان يكون الحد الأعلى اصغر من الحد الأدني ');
                        return;
                    }
                },
            ],
            'quantity_modification' => [
                'nullable',
                'boolean',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value == true && empty($request['max_quantity'])) {
                        $fail('يجب اختيار كمية الحد الأعلى !');
                        return;
                    }
                },
            ],


            'product_images' => 'nullable|array', // الملفات اختيارية
            'product_images.*.mod' => 'required|in:add,edit,delete', // العملية المطلوبة: إضافة، تعديل، حذف
            'product_images.*.file' => 'required_if:product_images.*.mod,add|mimes:jpeg,png,jpg,gif', // الملف مطلوب عند الإضافة
            'product_images.*.id' => 'required_if:product_images.*.mod,edit,delete|exists:product_images,id', // 
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $product = Product::find($id);

        if (!$product) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();

        try {
            $updateHistory = $product->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $product->update_history = $updateHistory;

            if ($request->has('product_images')) {
                $filesToAdd = [];
                foreach ($request['product_images'] as $fileEntry) {
                    $mod = $fileEntry['mod'];
                    if ($mod === 'add') {
                        $file = $fileEntry['file'];
                        $extension = $file->getClientOriginalExtension();
                        $originalName = $file->getClientOriginalName();
                        $code = $product->code;
                        $date = date('Y.m.d_His');

                        $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                        if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $path = $file->storeAs(
                                'Products',
                                $newName,
                                'images'
                            );
                            $type = FileTypeConstants::FILE_TYPE_IMAGE;
                        }

                        $filesToAdd[] = [
                            'image' => $path,
                            'product_id' => $product->id,
                        ];
                    } elseif ($mod === 'edit') {
                        $ProductImage = ProductImage::find($fileEntry['id']);

                        if (!$ProductImage) {
                            continue;
                        }
                        if (isset($fileEntry['file'])) {
                            $file_path = $ProductImage->image;
                            $file_extension = pathinfo(
                                $file_path,
                                PATHINFO_EXTENSION
                            );

                            if (in_array($file_extension, [
                                'jpeg',
                                'png',
                                'gif',
                                'svg',
                                'jpg'
                            ])) {
                                $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_IMAGE);
                            }
                            $file = $fileEntry['file'];
                            $extension = $file->getClientOriginalExtension();
                            $originalName = $file->getClientOriginalName();
                            $code = $product->code;
                            $date = date('Y.m.d_His');

                            $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                            if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                                $path = $file->storeAs('Products', $newName, 'images');
                                $type = FileTypeConstants::FILE_TYPE_IMAGE;
                            }
                            $ProductImage->update([
                                'image' => $path,

                            ]);
                        }
                    } elseif ($mod === 'delete') {
                        $ProductImage = ProductImage::find($fileEntry['id']);
                        if (!$ProductImage) {
                            continue;
                        }
                        $file_path = $ProductImage->image;
                        $file_extension = pathinfo($file_path, PATHINFO_EXTENSION);

                        if (in_array($file_extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_IMAGE);
                        }

                        $ProductImage->delete();
                    }
                }

                if (!empty($filesToAdd)) {
                    ProductImage::insert($filesToAdd);
                }
            }

            $product->update($request->all());
            $product->price;

            DB::commit();
            if ($product) {
                return $this->apiResponse($product, MessageConstants::UPDATE_SUCCESS, 200);
            }
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم هذا الدالة بحذف منتج معين بناءً على المعرّف المُمرّر.
     * يتم البحث عن المنتج بناءً على المعرّف المُمرّر، وإذا تم العثور عليه يتم حذفه.
     * في حالة نجاح عملية الحذف، يتم إرجاع رمز النجاح المناسب.
     * إذا لم يتم العثور على المنتج، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $product = Product::find($id);

        if (!$product) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $product->delete();

        if ($product) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }

    /**
     * يقوم هذا الدالة بعرض قائمة المنتجات المحذوفة.
     * يتم استرجاع المنتجات التي تم حذفها نهائياً وعرضها بتقسيم لكل صفحة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedProducts(Request $request)
    {
        $searchName = $request->input('name');
        $searchCategory = $request->input('category');
        $searchCurrency = $request->input('currency');
        $searchBarcode = $request->input('barcode');
        $searchDescription = $request->input('description');
        $searchModel = $request->input('model');

        $query = Product::with([
            'category' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',
            'unit',
            'price' => function ($query) {
                $query->select('id', 'price_type_id', 'value', 'product_id')->with(['priceType:id,name']);
            },            'images',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        if (!empty($searchName) || !empty($searchCategory) || !empty($searchCurrency) || !empty($searchBarcode) || !empty($searchDescription) || !empty($searchModel)) {
            $query->where(function ($q) use ($searchName, $searchCategory, $searchCurrency, $searchBarcode, $searchDescription, $searchModel) {
                if (!empty($searchName)) {
                    $keywords = explode(' ', $searchName);
                    $q->where(function ($query) use ($keywords) {
                        foreach ($keywords as $keyword) {
                            $query->where('name', 'like', '%' . $keyword . '%');
                        }
                    });
                }
                if (!empty($searchCategory)) {
                    $categories = Category::where('name', 'like', '%' . $searchCategory . '%')->get();
                    foreach ($categories as $category) {
                        $childCategories = $category->allChildren()->pluck('name')->toArray();
                        $childCategories[] = $searchCategory;
                        $q->whereHas('category', function ($query) use ($childCategories) {
                            $query->whereIn('name', $childCategories);
                        });
                    }
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
                if (!empty($searchBarcode)) {
                    $q->where('barcode', 'like', '%' . $searchBarcode . '%');
                }
                if (!empty($searchDescription)) {
                    $q->where('description', 'like', '%' . $searchDescription . '%');
                }
                if (!empty($searchModel)) {
                    $q->where('model', 'like', '%' . $searchModel . '%');
                }
            });
        }

        $products = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * يقوم هذا الدالة بإعادة تفعيل منتج تم حذفه.
     * يتم البحث عن المنتج بناءً على المعرّف المُمرّر واسترجاعه.
     * في حالة نجاح عملية الاسترجاع، يتم إرجاع رمز النجاح المناسب.
     * إذا لم يتم العثور على المنتج، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $product = Product::withTrashed()->find($id);

        if (!$product) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $product->restore();

        return $this->apiResponse($product, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * يقوم هذا الدالة بحذف منتج نهائياً من قاعدة البيانات.
     * يتم البحث عن المنتج بناءً على المعرّف المُمرّر وحذفه نهائياً.
     * كما يتم حذف الصور المرتبطة بهذا المنتج.
     * في حالة نجاح عملية الحذف، يتم إرجاع رمز النجاح المناسب.
     * إذا لم يتم العثور على المنتج، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $product = Product::withTrashed()->find($id);

        if (!$product) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $images = ProductImage::where('product_id', $id)->get();

        $product->forceDelete();

        foreach ($images as $image) {
            $this->deleteFile($image->image, 'images');
        }

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

    /**
     * يقوم هذا الدالة بتصدير بيانات المنتجات إلى ملف Excel.
     * يتم بناء الاستعلام بناءً على المعايير الممررة واسترجاع بيانات المنتجات المطابقة.
     * في حالة عدم وجود بيانات للتصدير، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function export(Request $request)
    {
        $searchName = $request->input('name');
        $searchCategory = $request->input('category');
        $searchCurrency = $request->input('currency');
        $searchBarcode = $request->input('barcode');
        $searchDescription = $request->input('description');
        $searchModel = $request->input('model');

        $query = Product::with([
            'category' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',
            'unit',
            'price' => function ($query) {
                $query->select('id', 'price_type_id', 'value', 'product_id')->with(['priceType:id,name']);
            },            'images',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        if (!empty($searchName) || !empty($searchCategory) || !empty($searchCurrency) || !empty($searchBarcode) || !empty($searchDescription) || !empty($searchModel)) {
            $query->where(function ($q) use ($searchName, $searchCategory, $searchCurrency, $searchBarcode, $searchDescription, $searchModel) {
                if (!empty($searchName)) {
                    $keywords = explode(' ', $searchName);
                    $q->where(function ($query) use ($keywords) {
                        foreach ($keywords as $keyword) {
                            $query->where('name', 'like', '%' . $keyword . '%');
                        }
                    });
                }
                if (!empty($searchCategory)) {
                    $categories = Category::where('name', 'like', '%' . $searchCategory . '%')->get();
                    foreach ($categories as $category) {
                        $childCategories = $category->allChildren()->pluck('name')->toArray();
                        $childCategories[] = $searchCategory;
                        $q->whereHas('category', function ($query) use ($childCategories) {
                            $query->whereIn('name', $childCategories);
                        });
                    }
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
                if (!empty($searchBarcode)) {
                    $q->where('barcode', 'like', '%' . $searchBarcode . '%');
                }
                if (!empty($searchDescription)) {
                    $q->where('description', 'like', '%' . $searchDescription . '%');
                }
                if (!empty($searchModel)) {
                    $q->where('model', 'like', '%' . $searchModel . '%');
                }
            });
        }

        $products = $query->get();

        return Excel::download(new ProductExport($products), 'products_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * يقوم هذا الدالة باستيراد بيانات المنتجات من ملف Excel.
     * يتم قراءة الملف المرفق واستيراد البيانات باستخدام فئة ProductsImport.
     * في حالة نجاح عملية الاستيراد، يتم إرجاع رمز النجاح المناسب.
     * إذا حدث خطأ أثناء الاستيراد، يتم إرجاع رسالة الخطأ المناسبة مع رمز الخطأ 500.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function import(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'products' => 'required|file|mimes:xls,xlsx,csv|max:2048',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $file = $request->file('products');

        DB::beginTransaction();

        try {
            Excel::import(new ProductsImport(), $file);
            DB::commit();
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (ValidationException $e) {
            DB::rollBack();
            return $this->apiResponse($e->errors(), "حدثت أخطاء في التحقق من البيانات.", 422);
        } catch (\Exception $ex) {
            DB::rollBack();
            return $this->apiResponse(null, $ex->getMessage(), 500);
        }
    }


    /**
     * يقوم بتوليد وتنزيل ملف PDF يحتوي على بيانات فاتورة الشراء المحددة.
     *
     * @param  int  $id معرف فاتورة الشراء التي تحتاج إلى تنزيلها.
     * @return \Illuminate\Http\Response
     */
    public function downloadPdf($id)
    {
        // البحث عن فاتورة الشراء المرتبطة بالمعرف المحدد
        $product = Product::find($id);

        // التحقق مما إذا كانت الفاتورة موجودة
        if (!$product) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        // return $product;
        $data = [
            'product' => $product,

        ];
        $html = view('pdf.product', $data)->render();
        $pdf = $this->pdf($html, 'product');
        return $pdf;
    }


}
