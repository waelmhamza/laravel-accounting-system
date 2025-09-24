<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Exports\CategoriesExport;
use App\Http\Controllers\Controller;
use App\Imports\CategoriesImport;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Product;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class CategoryController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Categories View Categories', ['only' => ['index']]);
        $this->middleware('permission:Categories View Category By ID', ['only' => ['show']]);
        $this->middleware('permission:Categories Add Category', ['only' => ['store']]);
        $this->middleware('permission:Categories Edit Category', ['only' => ['update']]);
        $this->middleware('permission:Categories Add Category|Categories Edit Category', ['only' => ['resourceData']]);
        $this->middleware('permission:Categories Archive Category', ['only' => ['delete']]);
        $this->middleware('permission:Categories View Archived Categories', ['only' => ['trashedCategories']]);
        $this->middleware('permission:Categories Restore Category', ['only' => ['restore']]);
        $this->middleware('permission:Categories Delete Category', ['only' => ['forceDelete']]);
        $this->middleware('permission:Categories Export', ['only' => ['export']]);
        $this->middleware('permission:Categories Import', ['only' => ['import']]);
    }

    /**
     * تقوم هذه الدالة بعرض قائمة الفئات مع إمكانية البحث بمعلومات محددة.
     * تقوم الدالة أولاً بتحديد المعلومات المطلوب البحث عنها مثل الكود، الاسم، الشركة المصنعة، والعملة.
     * بعد ذلك، تقوم الدالة ببناء استعلام لجلب الفئات مع معلومات المستخدم الذي أنشأ الفئة ومعلومات العملة.
     * يتم تطبيق البحث في حال وجود معلومات بحث محددة.
     * يتم تحميل الفئات الابنة لكل فئة باستخدام الدالة المحمية loadChildren.
     * في النهاية، يتم إرجاع بيانات الفئات مع رسالة النجاح المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $searchCode = $request->input('code');
        $searchName = $request->input('name');
        $searchManufacturer = $request->input('manufacturer');
        $searchCurrency = $request->input('currency');

        $query = Category::with([
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'currency',
        ])->whereNull('category_id');

        if (!empty($searchCode) || !empty($searchName) || !empty($searchManufacturer) || !empty($searchCurrency)) {
            $query->where(function ($q) use ($searchCode, $searchName, $searchManufacturer, $searchCurrency) {
                if (!empty ($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty ($searchName)) {
                    $q->where('name', 'like', '%' . $searchName . '%');
                }
                if (!empty ($searchManufacturer)) {
                    $q->where('manufacturer', 'like', '%' . $searchManufacturer . '%');
                }
                if (!empty ($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        $categories = $query->get();

        $categoriesWithChildren = $this->loadChildren($categories, 'unArchived');

        return $this->apiResponse($categoriesWithChildren, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بتحميل الفئات الابنة لكل فئة معينة.
     * يتم التحقق من وجود فئات فرعية وتحميلها باستخدام دالة loadChildren بشكل متكرر.
     * في النهاية، يتم إرجاع الفئات مع الفئات الابنة.
     *
     * @param \Illuminate\Support\Collection $categories
     * @return \Illuminate\Support\Collection
     */
    protected function loadChildren($categories, $status)
    {
        // Iterate over each category
        $categories->map(function ($category) use ($status) {
            // Fetch children categories along with associated user, currency, and parent category data
            $query = $status === 'Archived' ? Category::onlyTrashed() : Category::query();
            $children = $query->with([
                'createdBy' => function ($query) {
                    $query->select('id', 'first_name', 'last_name');
                },
                'currency',
                'parent'
            ])->where('category_id', $category->id)->get();
            // If children exist
            if ($children->isNotEmpty()) {
                // Recursively load children for each child category
                $category->children = $this->loadChildren($children, $status);
            }
            // Return the category
            return $category;
        });

        // Return the modified categories
        return $categories;
    }


    /**
     * تقوم هذه الدالة بإرجاع بيانات موارد مختلفة مثل الفئات والعملات.
     * يتم جلب بيانات الفئات والعملات من قواعد البيانات.
     * في النهاية، يتم إرجاع بيانات الفئات والعملات مع رسالة النجاح المناسبة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $categories = Category::with('currency')->get();
        $currencies = Currency::get();

        $data = [
            'categories' => $categories,
            'currencies' => $currencies,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }


    /**
     * إنشاء فئة جديدة.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        // تحقق من صحة البيانات المُدخلة باستخدام الصفحة Validator
        $validator = Validator::make($request->all(), [
            'name' => 'required|unique:categories|max:255',
            'category_id' => [
                'nullable',
                'exists:categories,id',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value) {
                        $parentCategory = Category::find($value);
                        if ($parentCategory->currency_id != $request->currency_id) {
                            $fail('يجب أن تكون العملة مطابقة لعملة الصنف الأب');
                            return;
                        }
                    }
                },
            ],
            'currency_id' => 'required|exists:currencies,id',
            'manufacturer' => 'nullable|max:255',
        ]);

        // في حالة فشل التحقق من الصحة، يتم إرجاع استجابة خطأ مع الأخطاء المُكتشفة
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // إعداد البيانات الإضافية (التي لا تُدخل من قِبل المستخدم) للفئة
        $request['created_by'] = auth()->user()->id;

        // إنشاء الفئة باستخدام البيانات المُدخلة
        $category = Category::create($request->all());

        // في حالة نجاح إنشاء الفئة، يتم إرجاع استجابة ناجحة مع الفئة المُنشأة
        if ($category) {
            return $this->apiResponse($category, MessageConstants::STORE_SUCCESS, 201);
        }

        // في حالة فشل إنشاء الفئة، يتم إرجاع استجابة خطأ
        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
    }


    /**
     * تقوم هذه الدالة بعرض تفاصيل فئة معينة بناءً على المُعرّف المقدم.
     * يتم جلب تفاصيل الفئة المطلوبة مع معلومات الفئات الابنة، الفئة الأب، العملة، والمستخدم الذي أنشأ الفئة.
     * إذا تم العثور على الفئة، يتم إرجاع تفاصيلها مع رسالة النجاح المناسبة، وإلا يتم إرجاع رسالة عدم العثور عليها.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $category = Category::with(
            [
                'children',
                'parent',
                'currency',
                'createdBy' => function ($query) {
                    $query->select('id', 'first_name', 'last_name');
                }
            ]
        )->find($id);

        if ($category) {
            return $this->apiResponse($category, MessageConstants::SHOW_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * تحديث الفئة المحددة.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        // تحقق من صحة البيانات المُدخلة
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('categories')->ignore($id),
                'max:255',
            ],
            'category_id' => [
                'nullable',
                function ($attribute, $value, $fail) use ($request, $id) {
                    // تحقق مما إذا كانت فئة الأب مماثلة للفئة التي يتم تحديثها
                    if ($value == $id) {
                        $fail("لا يمكن اختيار الصنف الذي يتم تعديله كصنف أب");
                        return;
                    }

                    if ($value) {
                        $parentCategory = Category::find($value);
                        if ($parentCategory->currency_id != $request->currency_id) {
                            $fail('يجب أن تكون العملة مطابقة لعملة الصنف الأب');
                            return;
                        }
                    }

                    // تحقق مما إذا كانت فئة الهوية هي إحدى أبناء الفئة المُحدثة
                    $category = Category::find($id);
                    if ($category->allChildren()->pluck('id')->contains($value)) {
                        $fail("لا يمكن اختيار أحد الأصناف الأبناء كصنف أب");
                        return;
                    }
                }
            ],
            'currency_id' => 'required|exists:currencies,id',
            'manufacturer' => 'nullable|max:255',
        ]);

        // في حالة فشل التحقق من الصحة، يتم إرجاع استجابة خطأ مع الأخطاء المُكتشفة
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // البحث عن الفئة المحددة بواسطة الهوية
        $category = Category::find($id);

        // في حالة عدم وجود الفئة المحددة، يتم إرجاع استجابة خطأ
        if (!$category) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تحديث سجل التاريخ للفئة
        $updateHistory = $category->update_history ?? [];
        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];
        $category->update_history = $updateHistory;

        // تحديث البيانات للفئة باستخدام البيانات المُدخلة
        $category->update($request->all());

        // في حالة نجاح التحديث، يتم إرجاع استجابة ناجحة مع الفئة المحدثة
        if ($category) {

            $this->updateCurrencies($category, $request->currency_id);

            return $this->apiResponse($category, MessageConstants::UPDATE_SUCCESS, 200);
        }

        // في حالة فشل التحديث، يتم إرجاع استجابة خطأ
        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
    }

    private function updateCurrencies($category, $newCurrencyId)
    {
        $category->products()->update(['currency_id' => $newCurrencyId]);

        $childrenCategories = $category->allChildren();
        foreach ($childrenCategories as $childCategory) {
            $childCategory->update(['currency_id' => $newCurrencyId]);
            $childCategory->products()->update(['currency_id' => $newCurrencyId]);
        }
    }

    /**
     * حذف الفئة وجميع الفئات الفرعية المتصلة بها إذا لم تكن لديها منتجات مرتبطة بها.
     * 
     * @param int $id معرف الفئة التي يجب حذفها مع فئاتها الفرعية
     * @return \Illuminate\Http\JsonResponse الاستجابة بناءً على نتيجة العملية
     */
    public function delete($id)
    {
        // البحث عن الفئة المحددة
        $category = Category::find($id);

        // التحقق مما إذا كانت الفئة موجودة
        if (!$category) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // الحصول على معرفات جميع الفئات الفرعية
        $childrenIDs = $category->allChildren()->pluck('id')->toArray();
        $childrenIDs[] = $category->id;

        // فحص وجود منتجات مرتبطة بكل فئة
        foreach ($childrenIDs as $id) {
            if ($this->checkForProducts($id)) {
                // في حال وجود منتجات مرتبطة، يتم إرجاع استجابة تنبيهية
                return $this->apiResponse(null, "Category or one of it's children contains at least on product!", 400);
            }
        }

        // إذا لم تكن هناك منتجات مرتبطة، يتم حذف الفئات وفئاتها الفرعية
        Category::whereIn('id', $childrenIDs)->delete();

        // إرجاع استجابة ناجحة بعد الحذف
        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }

    /**
     * التحقق مما إذا كانت هناك منتجات مرتبطة بفئة محددة.
     * 
     * @param int $category_id معرف الفئة للتحقق منها
     * @return bool true إذا كان هناك منتجات مرتبطة، والعكس إذا لم يكن هناك
     */
    public function checkForProducts($category_id)
    {
        // التحقق مما إذا كانت هناك منتجات مرتبطة بالفئة المعطاة
        return Product::where('category_id', $category_id)->exists();
    }




    /**
     * تقوم هذه الدالة بعرض الفئات المحذوفة.
     * يتم جلب الفئات المحذوفة فقط مع بيانات المستخدم المرتبطة والعملة والفئة الأصلية.
     * بعد ذلك يتم تحميل الأطفال لكل فئة محذوفة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedCategories(Request $request)
    {
        $searchCode = $request->input('code');
        $searchName = $request->input('name');
        $searchManufacturer = $request->input('manufacturer');
        $searchCurrency = $request->input('currency');

        $query = Category::with([
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'currency',
        ])
            // ->whereNull('category_id');
            ->where(function ($query) {
                $query->whereNull('category_id')
                    ->whereHas('parent', function ($query) {
                        $query->withoutTrashed();
                    });
            });

        if (!empty($searchCode) || !empty($searchName) || !empty($searchManufacturer) || !empty($searchCurrency)) {
            $query->where(function ($q) use ($searchCode, $searchName, $searchManufacturer, $searchCurrency) {
                if (!empty ($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty ($searchName)) {
                    $q->where('name', 'like', '%' . $searchName . '%');
                }
                if (!empty ($searchManufacturer)) {
                    $q->where('manufacturer', 'like', '%' . $searchManufacturer . '%');
                }
                if (!empty ($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        $categories = $query->onlyTrashed()->get();

        $categoriesWithChildren = $this->loadChildren($categories, 'Archived');

        return $this->apiResponse($categoriesWithChildren, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * تقوم هذه الدالة بإعادة تفعيل فئة محذوفة بناءً على المُعرّف المقدم.
     * يتم البحث عن الفئة المحذوفة وإعادة تفعيلها إذا تم العثور عليها.
     * إرجاع تفاصيل الفئة المعاد تفعيلها مع رسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $category = Category::onlyTrashed()->find($id);

        if (!$category) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $childrenIDs = $category->allChildren()->pluck('id')->toArray();
        $childrenIDs[] = $category->id;

        Category::onlyTrashed()->whereIn('id', $childrenIDs)->restore();

        return $this->apiResponse($category, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بحذف فئة محذوفة نهائياً بناءً على المُعرّف المقدم.
     * يتم البحث عن الفئة المحذوفة وحذفها نهائياً من قاعدة البيانات.
     * إرجاع رسالة النجاح في حال تمت عملية الحذف بنجاح، وإلا يتم إرجاع رسالة عدم العثور عليها.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $category = Category::onlyTrashed()->find($id);

        if (!$category) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $childrenIDs = $category->allChildren()->pluck('id')->toArray();
        $childrenIDs[] = $category->id;

        Category::onlyTrashed()->whereIn('id', $childrenIDs)->forceDelete();

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

    /**
     * يقوم هذا الدالة بتصدير البيانات إلى ملف Excel.
     * يتم استخدام المعلومات المقدمة في الطلب لتصفية البيانات قبل التصدير.
     * إذا لم يتم العثور على بيانات للتصدير، يتم إرجاع رسالة بالخطأ المناسب.
     * إلا فإن البيانات تُصدّر إلى ملف Excel ويتم تنزيله.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function export(Request $request)
    {
        $searchCode = $request->input('code');
        $searchName = $request->input('name');
        $searchManufacturer = $request->input('manufacturer');
        $searchCurrency = $request->input('currency');

        $query = Category::with([
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'currency',
        ]);

        if (!empty($searchCode) || !empty($searchName) || !empty($searchManufacturer) || !empty($searchCurrency)) {
            $query->where(function ($q) use ($searchCode, $searchName, $searchManufacturer, $searchCurrency) {
                if (!empty ($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty ($searchName)) {
                    $q->where('name', 'like', '%' . $searchName . '%');
                }
                if (!empty ($searchManufacturer)) {
                    $q->where('manufacturer', 'like', '%' . $searchManufacturer . '%');
                }
                if (!empty ($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        $categories = $query->orderBy('category_id')->get(); // من أجل ترتيب الآباء أولا ثم الأبناء

        return Excel::download(new CategoriesExport($categories), 'categories_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * يقوم هذا الدالة بإستيراد البيانات من ملف Excel.
     * يتم استخدام الملف المُرفق في الطلب لاستيراد البيانات.
     * في حال نجاح عملية الاستيراد، يتم إرجاع رسالة النجاح المناسبة.
     * في حالة حدوث خطأ أثناء عملية الاستيراد، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function import(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'categories' => 'required|file|mimes:xls,xlsx,csv|max:2048', // 
        ]);

        // في حالة فشل التحقق من الصحة، يتم إرجاع استجابة خطأ مع الأخطاء المُكتشفة
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $file = $request->file('categories');

        DB::beginTransaction();

        try {
            Excel::import(new CategoriesImport(), $file);
            DB::commit();
            return $this->apiResponse(null, "تم استيراد الفئات بنجاح.", 200);
        } catch (ValidationException $e) {
            DB::rollBack();
            return $this->apiResponse($e->errors(), "حدثت أخطاء في التحقق من البيانات.", 422);
        } catch (\Exception $ex) {
            DB::rollBack();
            return $this->apiResponse(null, $ex->getMessage(), 500);
        }
    }
}
