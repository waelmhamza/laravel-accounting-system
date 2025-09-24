<?php

namespace App\Http\Controllers\Api;

use App\Constants\FileTypeConstants;
use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ProductsGroup;
use App\Models\ProductsGroupFile;
use App\Models\ProductsGroupProduct;
use App\Traits\ApiResponseTrait;
use App\Traits\FileUploadTrait;
use App\Traits\resourceDataTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProductsGroupController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, FileUploadTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Products Groups View Products Groups', ['only' => ['index']]);
        $this->middleware('permission:Products Groups View Products Group By ID', ['only' => ['show']]);
        $this->middleware('permission:Products Groups Add Products Group', ['only' => ['store']]);
        $this->middleware('permission:Products Groups Edit Products Group', ['only' => ['update']]);
        $this->middleware('permission:Products Groups Edit Products Group|Products Groups Add Products Group', ['only' => ['viewProducts', 'resourceData']]);
        $this->middleware('permission:Products Groups Delete Products Group', ['only' => ['delete']]);
    }


    /**
     * عرض قائمة تجميعات المواد
     * 
     * هذه الدالة تُستخدم لجلب قائمة تجميعات المواد بناءً على معايير البحث (الكود أو الاسم).
     * يتم إرجاع البيانات في شكل مجمع مع الملفات والمنتجات المرتبطة بكل تجميعة.
     *
     * @param \Illuminate\Http\Request $request طلب HTTP يحتوي على معايير البحث.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على البيانات المُصفاة أو كافة التجميعات.
     */
    public function index(Request $request)
    {
        // الحصول على مدخلات البحث من الطلب
        $searchCode = $request->input('code'); // الكود المستخدم للبحث
        $searchName = $request->input('name'); // الاسم المستخدم للبحث

        // إنشاء استعلام للحصول على تجميعات المواد مع الملفات والمنتجات المرتبطة
        $query = ProductsGroup::with([
            'files',    // جلب الملفات المرتبطة بالتجميعة
            'products', // جلب المنتجات المرتبطة بالتجميعة
        ]);

        // التحقق إذا تم إرسال معايير بحث وتطبيقها على الاستعلام
        if ($searchCode || $searchName) {
            $query->where(function ($q) use ($searchCode, $searchName) {
                if (!empty($searchCode)) {
                    // البحث باستخدام الكود إذا كان موجوداً
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchName)) {
                    // البحث باستخدام الاسم إذا كان موجوداً
                    $q->where('name', 'like', '%' . $searchName . '%');
                }
            });
        }

        // تنفيذ الاستعلام مع تقسيم النتائج إلى صفحات (50 عنصر لكل صفحة)
        $productsGroups = $query->paginate(50);

        // إرجاع الاستجابة مع البيانات ورسالة النجاح
        return $this->apiResponse($productsGroups, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * جلب بيانات الموارد المساعدة
     * 
     * هذه الدالة تُستخدم لجلب قائمة الفئات (Categories) لتُستخدم في واجهة المستخدم أو الموارد الأخرى.
     * يتم إرجاع البيانات في شكل JSON مع رسالة نجاح.
     *
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على قائمة الفئات.
     */
    public function resourceData()
    {
        // جلب جميع الفئات من قاعدة البيانات
        $categories = Category::get();

        // إعداد البيانات للإرجاع
        $data = [
            'categories' => $categories, // قائمة الفئات
        ];

        // إرجاع الاستجابة مع البيانات ورسالة النجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }


    /**
     * تخزين تجميعة مواد جديدة
     * 
     * تقوم هذه الدالة بإنشاء تجميعة مواد جديدة مع إضافة المنتجات المرتبطة بها وتحميل الملفات.
     * يتم التحقق من صحة البيانات المدخلة قبل التنفيذ لضمان الاتساق مع قواعد قاعدة البيانات.
     * 
     * @param \Illuminate\Http\Request $request الطلب الذي يحتوي على بيانات التجميعة.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على بيانات التجميعة الجديدة أو رسالة خطأ.
     */
    public function store(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:products_groups,name', // الاسم مطلوب ويجب أن يكون فريدًا
            'files.*' => 'mimes:jpeg,jpg,png,gif,svg,mp4,avi,mov,pdf', // أنواع الملفات المسموح بها

            'products' => 'required|array', // المنتجات مطلوبة ويجب أن تكون مصفوفة
            'products.*.product_id' => 'required|exists:products,id', // المنتج يجب أن يكون موجودًا في جدول المنتجات
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'], // الكمية مطلوبة ويجب أن تكون رقمًا
            'products.*.note' => 'nullable|string|max:255', // ملاحظة اختيارية للمنتج
        ]);

        // إذا فشل التحقق من الصحة، إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // بدء المعاملة لضمان تنفيذ العمليات بشكل آمن
        DB::beginTransaction();
        try {
            // إضافة المستخدم الذي قام بإنشاء التجميعة
            $request['created_by'] = auth()->user()->id;

            // إنشاء التجميعة في قاعدة البيانات
            $productsGroup = ProductsGroup::create($request->only('name', 'created_by'));

            // إضافة المنتجات المرتبطة بالتجميعة
            $products = $request->input('products');

            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'products_group_id' => $productsGroup->id,
                    'product_id' => $product['product_id'],
                    'quantity' => $product['quantity'],
                    'note' => $product['note'],
                ];
            }
            ProductsGroupProduct::insert($productsData);

            // إذا تم رفع ملفات، معالجتها وتخزينها
            if ($request->hasFile('files')) {
                $files = $request->file('files');
                foreach ($files as $file) {
                    $path = null;
                    $type = null;
                    $originalName = $file->getClientOriginalName();
                    $extension = $file->getClientOriginalExtension();
                    $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $productsGroup->code . '_' . date('Y.m.d_His') . '.' . $extension;

                    if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                        $path = $file->storeAs('Products-Group-File', $newName, 'images'); // تخزين الصور
                        $type = FileTypeConstants::FILE_TYPE_IMAGE;
                    } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {
                        $path = $file->storeAs('Products-Group-File', $newName, 'videos'); // تخزين الفيديوهات
                        $type = FileTypeConstants::FILE_TYPE_VIDEO;
                    } elseif (in_array($extension, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'xml', 'ppt', 'pptx'])) {
                        $path = $file->storeAs('Products-Group-File', $newName, 'files'); // تخزين المستندات
                        $type = FileTypeConstants::FILE_TYPE_FILE;
                    }

                    // إنشاء سجل الملف في قاعدة البيانات
                    ProductsGroupFile::create([
                        'file' => $path,
                        'type' => $type,
                        'products_group_id' => $productsGroup->id,
                    ]);
                }
            }

            // تأكيد المعاملة
            DB::commit();
            return $this->apiResponse($productsGroup, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            // التراجع عن المعاملة إذا حدث خطأ
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }



    /**
     * عرض تفاصيل تجميعة المواد
     * 
     * تقوم هذه الدالة بجلب تفاصيل تجميعة المواد المحددة باستخدام معرفها. يتم أيضًا جلب المنتجات المرتبطة 
     * بها مع البيانات المتعلقة بكل منتج.
     * 
     * @param int $id معرف تجميعة المواد المراد عرضها.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على تفاصيل التجميعة أو رسالة خطأ إذا لم يتم العثور عليها.
     */
    public function show($id)
    {
        // جلب تجميعة المواد مع المستخدم الذي أنشأها والملفات المرتبطة
        $productsGroup = ProductsGroup::with([
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name'); // جلب اسم المستخدم ومنشئ التجميعة فقط
            },
            'files', // جلب الملفات المرتبطة بالتجميعة
        ])->find($id);

        // التحقق إذا لم يتم العثور على تجميعة المواد
        if (!$productsGroup) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة عدم العثور
        }

        // جلب المنتجات المرتبطة بالتجميعة مع البيانات المرتبطة بكل منتج
        $products = $productsGroup->products()
            ->select('products.id', 'products.name', 'products.unit_id', 'products.currency_id') // تحديد الأعمدة المراد جلبها
            ->with([
                'unit:id,name', // جلب بيانات الوحدة المرتبطة
                'category:id,name', // جلب بيانات الفئة المرتبطة
                'currency:id,name,is_default', // جلب بيانات العملة المرتبطة
            ])
            ->paginate(50); // تقسيم النتائج إلى صفحات (50 عنصر لكل صفحة)

        // إضافة قائمة المنتجات إلى بيانات التجميعة
        $productsGroup['products'] = $products;

        // إرجاع استجابة تحتوي على تفاصيل التجميعة
        return $this->apiResponse($productsGroup, MessageConstants::SHOW_SUCCESS, 200);
    }



    /**
     * تحديث بيانات تجميعة المواد
     * 
     * تقوم هذه الدالة بتحديث بيانات تجميعة المواد المحددة باستخدام معرفها. 
     * يشمل التحديث اسم التجميعة والمنتجات المرتبطة بها مع الكميات والملاحظات.
     * يتم أيضًا تسجيل معلومات المستخدم الذي قام بالتحديث.
     * 
     * @param \Illuminate\Http\Request $request الطلب الذي يحتوي على البيانات المُحدثة.
     * @param int $id معرف تجميعة المواد المراد تحديثها.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على بيانات التجميعة المُحدثة أو رسالة خطأ.
     */
    public function update(Request $request, $id)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'name' => [
                'required', // الاسم مطلوب
                'max:255', // الحد الأقصى لطول الاسم
                'string', // يجب أن يكون نصًا
                Rule::unique('products_groups')->ignore($id), // التحقق من فريدة الاسم باستثناء التجميعة الحالية
            ],
            'products' => 'required|array', // المنتجات مطلوبة ويجب أن تكون مصفوفة
            'products.*.product_id' => 'required|exists:products,id', // المنتج يجب أن يكون موجودًا في جدول المنتجات
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'], // الكمية مطلوبة وتدعم الأرقام العشرية حتى 3 خانات
            'products.*.note' => 'nullable|string|max:255', // ملاحظة اختيارية للمنتج

            'files' => 'nullable|array', // الملفات اختيارية
            'files.*.mod' => 'required|in:add,edit,delete', // العملية المطلوبة: إضافة، تعديل، حذف
            'files.*.file' => 'required_if:files.*.mod,add|mimes:jpeg,png,gif,svg,jpg,mp4,avi,mov,pdf,doc,docx,xls,xlsx,csv,xml,ppt,pptx,dwg,dxf', // الملف مطلوب عند الإضافة
            'files.*.id' => 'required_if:files.*.mod,edit,delete|exists:products_group_files,id', // معرف الملف مطلوب عند التعديل أو الحذف
        ]);

        // إذا فشل التحقق من الصحة، إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // البحث عن تجميعة المواد
        $productsGroup = ProductsGroup::find($id);

        // التحقق من وجود التجميعة
        if (!$productsGroup) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة عدم العثور
        }

        // بدء معاملة قاعدة البيانات
        DB::beginTransaction();

        try {
            // تحديث سجل التعديلات
            $updateHistory = $productsGroup->update_history ?? []; // جلب سجل التعديلات الحالي
            $updateHistory[] = [
                'user_id' => auth()->user()->id, // المستخدم الذي قام بالتحديث
                'timestamp' => now()->toDateTimeString(), // وقت التحديث
            ];

            $productsGroup->update_history = $updateHistory;

            if ($request->has('files')) {
                $filesToAdd = [];
                foreach ($request['files'] as $fileEntry) {
                    $mod = $fileEntry['mod'];
                    if ($mod === 'add') {
                        $file = $fileEntry['file'];
                        $extension = $file->getClientOriginalExtension();
                        $originalName = $file->getClientOriginalName();
                        $code = $productsGroup->code;
                        $date = date('Y.m.d_His');

                        $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                        if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $path = $file->storeAs(
                                'Products-Group-File',
                                $newName,
                                'images'
                            );
                            $type = FileTypeConstants::FILE_TYPE_IMAGE;
                        } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {
                            $path = $file->storeAs(
                                'Products-Group-File',
                                $newName,
                                'videos'
                            );
                            $type = FileTypeConstants::FILE_TYPE_VIDEO;
                        } else {
                            $path = $file->storeAs(
                                'Products-Group-File',
                                $newName,
                                'files'
                            );
                            $type = FileTypeConstants::FILE_TYPE_FILE;
                        }

                        $filesToAdd[] = [
                            'file' => $path,
                            'type' => $type,
                            'products_group_id' => $productsGroup->id,
                        ];
                    } elseif ($mod === 'edit') {
                        $productsGroupFile = productsGroupFile::find($fileEntry['id']);

                        if (!$productsGroupFile) {
                            continue;
                        }
                        if (isset($fileEntry['file'])) {
                            $file_path = $productsGroupFile->file;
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
                            } elseif (in_array($file_extension, ['mp4', 'avi', 'mov'])) {
                                $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_VIDEO);
                            } else {
                                $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_FILE);
                            }
                            $file = $fileEntry['file'];
                            $extension = $file->getClientOriginalExtension();
                            $originalName = $file->getClientOriginalName();
                            $code = $productsGroup->code;
                            $date = date('Y.m.d_His');

                            $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                            if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                                $path = $file->storeAs('Products-Group-File', $newName, 'images');
                                $type = FileTypeConstants::FILE_TYPE_IMAGE;
                            } elseif (in_array($extension, [
                                'mp4',
                                'avi',
                                'mov'
                            ])) {
                                $path = $file->storeAs('Products-Group-File', $newName, 'videos');
                                $type = FileTypeConstants::FILE_TYPE_VIDEO;
                            } else {
                                $path = $file->storeAs('Products-Group-File', $newName, 'files');
                                $type = FileTypeConstants::FILE_TYPE_FILE;
                            }

                            $productsGroupFile->update([
                                'file' => $path,
                                'type' => $type,

                            ]);
                        }
                    } elseif ($mod === 'delete') {
                        $productsGroupFile = productsGroupFile::find($fileEntry['id']);
                        if (!$productsGroupFile) {
                            continue;
                        }
                        $file_path = $productsGroupFile->file;
                        $file_extension = pathinfo($file_path, PATHINFO_EXTENSION);

                        if (in_array($file_extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_IMAGE);
                        } elseif (in_array($file_extension, ['mp4', 'avi', 'mov'])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_VIDEO);
                        } else {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_FILE);
                        }

                        $productsGroupFile->delete();
                    }
                }

                if (!empty($filesToAdd)) {
                    productsGroupFile::insert($filesToAdd);
                }
            }

            // تحديث اسم التجميعة
            $productsGroup->update($request->only('name'));

            // إزالة المنتجات المرتبطة الحالية
            $productsGroup->products()->detach();

            // إضافة المنتجات الجديدة
            $products = $request->input('products');
            
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'products_group_id' => $productsGroup->id,
                    'product_id' => $product['product_id'],
                    'quantity' => $product['quantity'],
                    'note' => $product['note'],
                ];
            }
            ProductsGroupProduct::insert($productsData);

            // تأكيد التحديث
            DB::commit();
            return $this->apiResponse($productsGroup, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            // التراجع عن التغييرات إذا حدث خطأ
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }



    /**
     * حذف تجميعة المواد
     * 
     * تقوم هذه الدالة بحذف تجميعة المواد المحددة باستخدام معرفها.
     * يتم أيضًا حذف الملفات المرتبطة بالتجميعة من التخزين.
     * 
     * @param int $id معرف تجميعة المواد المراد حذفها.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تؤكد نجاح عملية الحذف أو رسالة خطأ إذا لم يتم العثور على التجميعة.
     */
    public function delete($id)
    {
        // البحث عن تجميعة المواد
        $productsGroup = ProductsGroup::find($id);

        // جلب الملفات المرتبطة بالتجميعة
        $files = ProductsGroupFile::where('products_group_id', $id)->get();

        // التحقق من وجود التجميعة
        if (!$productsGroup) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة عدم العثور
        }

        // حذف الملفات المرتبطة بالتجميعة من التخزين
        foreach ($files as $file) {
            if ($file->type == FileTypeConstants::FILE_TYPE_IMAGE) {
                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_IMAGE); // حذف الصور
            } elseif ($file->type == FileTypeConstants::FILE_TYPE_VIDEO) {
                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_VIDEO); // حذف الفيديوهات
            } elseif ($file->type == FileTypeConstants::FILE_TYPE_FILE) {
                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_FILE); // حذف الملفات
            }
        }

        // حذف التجميعة من قاعدة البيانات
        $productsGroup->delete();

        // إرجاع استجابة نجاح
        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }


    public function viewProducts(Request $request)
    {
        $products = $this->getProducts($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

}
