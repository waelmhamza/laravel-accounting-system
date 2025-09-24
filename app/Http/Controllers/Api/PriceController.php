<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Exports\PricesExport;
use App\Http\Controllers\Controller;
use App\Imports\PricesImport;
use App\Models\Category;
use App\Models\Price;
use App\Models\PriceType;
use App\Models\Product;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;


class PriceController extends Controller
{
    use ApiResponseTrait;
    /**
     * Display a listing of the resource.
     */
    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Prices View Prices', ['only' => ['index']]);
        $this->middleware('permission:Prices View Price By ID', ['only' => ['show']]);
        $this->middleware('permission:Prices Edit Price', ['only' => ['update', 'resourceData']]);
        $this->middleware('permission:Prices Edit One Price By ID', ['only' => ['updateOnePrice']]);
        $this->middleware('permission:Prices Edit Category Prices By ID', ['only' => ['updateCategoryPrices']]);
        $this->middleware('permission:Prices Export', ['only' => ['export']]);
        $this->middleware('permission:Prices Import', ['only' => ['import']]);
    }

    /**
     * يقوم هذا الدالة بإرجاع قائمة الأسعار بناءً على البحث المُحدد في الطلب.
     * يتم استرجاع البحث باستخدام الكود، الاسم، واسم الفئة.
     * الأسعار تتضمن معلومات المنتج.
     * في حالة عدم توفر نتائج البحث، يتم إرجاع رسالة بعدم توفر البيانات.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $searchCode = $request->input('code');
        $searchName = $request->input('name');
        $searchCategory = $request->input('category');
        
        $query = Product::with([
            'category' => function ($query) {
                $query->select('id', 'name');
            },
            'currency',
            'unit',
            'price' => function ($query) {
                $query->select('id', 'price_type_id', 'value', 'product_id')
                    ->with(['priceType' => function ($q) {
                        $q->select('id', 'name');
                    }]);
            },
            'images',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);


        $query->where(function ($q) use ($searchName, $searchCode, $searchCategory) {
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
     * يقوم هذا الدالة بإعداد البيانات الأساسية المطلوبة لعرض نموذج إضافة سعر جديد.
     * يتضمن ذلك استرجاع قائمة الفئات الموجودة وقائمة الأنواع الممكنة للأسعار.
     * في حالة نجاح استرجاع البيانات، يتم إرجاع رمز النجاح المناسب.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $categories = Category::get();
        $PriceTypes = PriceType::where('name', '!=', 'آخر شراء')
        ->where('name', '!=', 'آخر مبيع')
        ->where('name', '!=', 'متوسط سعر الشراء')
        ->where('name', '!=', 'تكلفة')
        ->get();
        $generalPriceType = PriceType::get();



        $data = [
            'categories' => $categories,
            'priceType' => $PriceTypes,
            'generalPriceType' => $generalPriceType,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * يقوم هذا الدالة بعرض تفاصيل سعر محدد بمعلومات المنتج الخاصة به.
     * في حالة وجود السعر المطلوب، يتم إرجاع البيانات مع رسالة النجاح المناسبة.
     * إذا لم يتم العثور على السعر، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $price = Price::with([
            'priceType' => function ($query) {
                $query->select('id', 'name');
            },
            'product' => function ($query) {
                $query->select('id', 'name');
            },
            'product.currency' => function ($query) {
                $query->select('id', 'name');
            },
        ])->find($id);

        if ($price) {
            return $this->apiResponse($price, MessageConstants::SHOW_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * يُحدث معلومات السعر للمنتج المُعطى.
     * يتم التحقق من صحة المدخلات قبل التحديث.
     * إذا نجح التحديث، يتم إرجاع السعر المُحدث مع رسالة النجاح المناسبة.
     * إذا فشل التحديث، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'prices' => 'required|array',
            'prices.*.id' => 'required|exists:prices,id',
            'prices.*.price_type_id' => 'required|exists:price_types,id',
            'prices.*.value' => 'required|numeric|between:0.001,99999999999999.999',

        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();

        try {
            $prices = $request->input('prices');

            foreach ($prices as $pr) {

                $price = Price::find($pr['id']);

                $updateHistory = $price->update_history ?? [];

                $updateHistory[] = [
                    'user_id' => auth()->user()->id,
                    'timestamp' => now()->toDateTimeString()
                ];

                $price->update_history = $updateHistory;

                $price->update([
                    'value' => $pr['value']
                ]);
            }
            DB::commit();

            return $this->apiResponse($prices, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يُحدث نوع واحد من الأسعار للمنتج المعطى.
     * يتم التحقق من صحة المدخلات قبل التحديث.
     * إذا نجح التحديث، يتم إرجاع السعر المحدث مع رسالة النجاح المناسبة.
     * إذا فشل التحديث، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateOnePrice(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'price_id' => 'required|exists:prices,id',
            'selected_price_id' => 'required|exists:prices,id',
            'percent' => 'nullable|numeric',
            'number' => 'nullable|numeric',
            'operator' => 'nullable|in:+,-,*',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $price = Price::with([
            'priceType' => function ($query) {
                $query->select('id', 'name');
            },
            'product' => function ($query) {
                $query->select('id', 'code', 'name');
            },
        ])->find($request->input('price_id'));



        if (!$price) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }



        $selected_price = Price::with([
            'priceType' => function ($query) {
                $query->select('id', 'name');
            },
            'product' => function ($query) {
                $query->select('id', 'code', 'name');
            },
        ])->find($request->input('selected_price_id'));
        if (!$selected_price) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();

        try {

            $percent = $request->input('percent');
            $number = $request->input('number');
            $operator = $request->input('operator');
            $selected_price = $this->mathematicalOperations($price, $selected_price, $percent, $number, $operator);

            $selected_price->save();
            DB::commit();
            if ($price) {
                return $this->apiResponse($selected_price, MessageConstants::UPDATE_SUCCESS, 200);
            }

            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يُحدث أنواع الأسعار لمجموعة من المنتجات التابعة لفئة محددة.
     * يتم التحقق من صحة المدخلات قبل التحديث.
     * إذا نجح التحديث، يتم إرجاع قائمة الأسعار المحدثة مع رسالة النجاح المناسبة.
     * إذا فشل التحديث، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateCategoryPrices(Request $request)
    {
        $category_id = $request->input('category_id');

        $validator = Validator::make($request->all(), [
            'price_type_id' => 'required|exists:price_types,id',
            'selected_price_type_id' => 'required|exists:price_types,id',
            'category_id' => 'required|exists:categories,id',
            'percent' => 'nullable|numeric',
            'number' => 'nullable|numeric',
            'operator' => 'nullable|in:+,-,*',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $category = Category::find($category_id);

        if (!$category)
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); {
        }
        DB::beginTransaction();

        try {
            $childCategories = $category->allChildren()->pluck('id')->toArray();

            $childCategories[] = $category_id;

            $prices = [];

            $products = Product::whereIn('category_id', $childCategories)->get();
            // return $products;

            foreach ($products as $product) {

                $prices[] = Price::with([
                    'priceType' => function ($query) {
                        $query->select('id', 'name');
                    },
                    'product' => function ($query) {
                        $query->select('id', 'code', 'name');
                    },
                ])->where('product_id', $product->id)->where('price_type_id', $request->input('price_type_id'))->first();

                $selected_prices[] = Price::with([
                    'priceType' => function ($query) {
                        $query->select('id', 'name');
                    },
                    'product' => function ($query) {
                        $query->select('id', 'code', 'name');
                    },
                ])->where('product_id', $product->id)->where('price_type_id', $request->input('selected_price_type_id'))->first();
            }



            $percent = $request->input('percent');
            $number = $request->input('number');
            $operator = $request->input('operator');

            for ($i = 0; $i < count($selected_prices); $i++) {
                $this->mathematicalOperations($prices[$i], $selected_prices[$i], $percent, $number, $operator);
                $selected_prices[$i]->save();
            }

            DB::commit();
            return $this->apiResponse($selected_prices, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * تُنفذ العمليات الرياضية المطلوبة على السعر المعطى وتحدثه.
     *
     * @param \App\Models\Price $price
     * @param string $price_type
     * @param float|null $percent
     * @param float|null $number
     * @param string|null $operator
     * @param string $selected_price_type
     * @return \App\Models\Price
     */
    public function mathematicalOperations($price, $selected_price, $percent = null, $number = null, $operator = null)
    {


        $updatePrice = $price->value;
        if (!empty($percent)) {
            if ($percent > 0) {
                $updatePrice += ($price->value * ($percent / 100));
            } else {
                $updatePrice -= ($price->value * (abs($percent) / 100));
            }
        }

        if ($number >= 0 && $operator) {
            if ($operator == '+') {
                $updatePrice += $number;
            } elseif ($operator == '-') {
                $updatePrice -= $number;
            } elseif ($operator == '*') {
                $updatePrice *= $number;
            }
        }

        // dd($updatePrice);


        // التحقق من وجود عملية تحديث قبل تنفيذها
        if (isset($updatePrice)) {
            $selected_price->value = $updatePrice;

            $updateHistory = $selected_price->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];
            $selected_price->update_history = $updateHistory;
        }

        return $selected_price;
    }

    /**
     * يقوم بتصدير بيانات الأسعار إلى ملف Excel.
     * يتم البحث عن الأسعار بناءً على معايير البحث المُعطاة.
     * إذا لم يتم العثور على أسعار، يتم إرجاع رسالة الخطأ المناسبة.
     * إذا تم العثور على أسعار، يتم تنفيذ عملية التصدير وإرجاع الملف المُنشأ.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function export(Request $request)
    {
        $searchCode = $request->input('code');
        $searchName = $request->input('name');
        $searchCategory = $request->input('category');

        $query = Price::with([
            'priceType' => function ($query) {
                $query->select('id', 'name');
            },
            'product' => function ($query) {
                $query->select('id', 'code', 'name');
            },
        ])->whereHas('product', function ($query) {
            $query->whereNull('deleted_at'); // استبعاد المنتجات المؤرشفة
        });

        // تطبيق شروط البحث
        if (!empty($searchCode) || !empty($searchName) || !empty($searchCategory)) {
            $query->whereHas('product', function ($q) use ($searchCode, $searchName, $searchCategory) {
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchName)) {
                    $keywords = explode(' ', $searchName);
                    $q->whereHas('priceType', function ($subQuery) use ($keywords) {
                        $subQuery->where(function ($subSubQuery) use ($keywords) {
                            foreach ($keywords as $keyword) {
                                $subSubQuery->where('name', 'like', '%' . $keyword . '%');
                            }
                        });
                    });
                }
                if (!empty($searchCategory)) {
                    $category = Category::find($searchCategory);
                    $childCategories = $category->allChildren()->pluck('id')->toArray();
                    $childCategories[] = $category->id;
                    $q->whereIn('category_id', $childCategories);
                }
            });
        }

        $prices = $query->get();
        $priceTypes = PriceType::pluck('name');

        return Excel::download(new PricesExport($prices, $priceTypes), 'prices_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * يقوم بإدخال بيانات الأسعار من ملف Excel.
     * يتم التعامل مع الأخطاء المحتملة أثناء عملية الاستيراد.
     * إذا نجحت عملية الاستيراد، يتم إرجاع رسالة النجاح المناسبة.
     * إذا فشلت عملية الاستيراد، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function import(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'prices' => 'required|file|mimes:xls,xlsx,csv|max:2048',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $file = $request->file('prices');

        DB::beginTransaction();
        try {
            Excel::import(new PricesImport, $file);
            DB::commit();
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (ValidationException $ex) {
            DB::rollBack();
            return $this->apiResponse(null, $ex->errors(), 400);
        } catch (Exception $ex) {
            DB::rollBack();
            return $this->apiResponse(null, $ex->getMessage(), 400);
        }
    }
}
