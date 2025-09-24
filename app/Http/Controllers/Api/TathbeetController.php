<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Constants\TathbeetConstants;
use App\Exports\TathbeetExport;
use App\Exports\TathbeetsExport;
use App\Http\Controllers\Controller;
use App\Imports\tathbeetsImport;
use App\Mail\TathbeetMail;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\Guide;
use App\Models\PurchaseInvoice;
use App\Models\ReturnPurchaseInvoice;
use App\Models\ReturnSaleInvoice;
use App\Models\SaleInvoice;
use App\Models\StockExchange;
use App\Models\Supplier;
use App\Models\Tathbeet;
use App\Models\Unit;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Exception;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;


class TathbeetController extends Controller
{
    use ApiResponseTrait, ServicesTrait, InvoicesTrait, resourceDataTrait;
    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Tathbeets View Tathbeets', ['only' => ['index']]);
        $this->middleware('permission:Tathbeets View Tathbeet By ID', ['only' => ['show']]);
        $this->middleware('permission:Tathbeets Add Tathbeet', ['only' => ['store']]);
        $this->middleware('permission:Tathbeets Edit Tathbeet', ['only' => ['update']]);
        $this->middleware('permission:Tathbeets Edit Tathbeet|Tathbeets Add Tathbeet', ['only' => ['resourceData', 'viewSuppliers', 'viewCustomers']]);
        $this->middleware('permission:Tathbeets Archive Tathbeet', ['only' => ['delete']]);
        $this->middleware('permission:Tathbeets View Archived Tathbeets', ['only' => ['trashedTathbeets']]);
        $this->middleware('permission:Tathbeets Restore Tathbeet', ['only' => ['restore']]);
        $this->middleware('permission:Tathbeets Delete Tathbeet', ['only' => ['forceDelete']]);
        $this->middleware('permission:Tathbeets Export All Tathbeets ', ['only' => ['exportAll']]);
        $this->middleware('permission:Tathbeets Import', ['only' => ['import']]);
        $this->middleware('permission:Tathbeets Export', ['only' => ['export']]);
        $this->middleware('permission:Tathbeets Email Tathbeet', ['only' => ['email']]);
        $this->middleware('permission:Tathbeets PDF Tathbeet', ['only' => ['downloadPdf']]);
        $this->middleware('permission:Tathbeets WhatsApp Tathbeet', ['only' => ['whatsApp']]);
    }

    /**
     * تقوم هذه الدالة بعرض قائمة التثبيتات مع إمكانية البحث بمعلومات محددة.
     * الدالة تستقبل معلومات البحث مثل الكود، المورد، الفئة.
     * تقوم الدالة بجلب بيانات التثبيتات مع بيانات المستخدم الذي أنشأ التثبيت وبيانات العملات والفئات والموردين والوحدات والعملاء.
     * إذا كانت هناك معلومات بحث محددة، سيتم تطبيقها على الاستعلام.
     * في النهاية، ستُرجع استجابة ببيانات التثبيتات المطابقة مع رسالة النجاح المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $searchNumber = $request->input('number');
        $searchSupplier = $request->input('supplier');
        $searchCategory = $request->input('category');

        $query = Tathbeet::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'unit' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        if ($searchNumber || $searchSupplier || $searchCategory) {
            $query->where(function ($q) use ($searchNumber, $searchCategory, $searchSupplier) {
                if (!empty($searchNumber)) {
                    $q->orWhere('number', 'like', '%' . $searchNumber . '%');
                }
                if (!empty($searchCategory)) {
                    $q->orWhereHas('category', function ($query) use ($searchCategory) {
                        $query->where('name', 'like', '%' . $searchCategory . '%');
                    });
                }
                if (!empty($searchSupplier)) {
                    $q->orWhereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }
            });
        }

        $tathbeets = $query->paginate(50);

        return $this->apiResponse($tathbeets, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بجلب بيانات الإعدادات اللازمة لإنشاء الموارد.
     * الدالة تقوم بجلب بيانات الفئات والعملات والعملاء والموردين والوحدات وآخر صرفة وآخر بورصة.
     * في النهاية، ستُرجع استجابة ببيانات الإعدادات مع رسالة النجاح المناسبة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $categories = Category::get();
        $currencies = Currency::get();
        $customers = Customer::get();
        $suppliers = Supplier::get();
        $units = Unit::get();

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

        $lastStockExchange = StockExchange::latest()->first();
        $guides = Guide::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
        ])->get();

        $data = [
            'categories' => $categories,
            'currencies' => $currencies,
            'customers' => $customers,
            'suppliers' => $suppliers,
            'units' => $units,
            // 'lastExchange' => $lastExchange,
            'lastStockExchange' => $lastStockExchange,
            'guides' => $guides,
            'exchanges' => $exchanges,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * تقوم هذه الدالة بإنشاء تثبيت جديد.
     * الدالة تقوم أولاً بالتحقق من صحة البيانات المُمرة وفقًا للقواعد المحددة.
     * إذا كان هناك أي خطأ في البيانات، ستُرجع استجابة برسالة الأخطاء المناسبة.
     * إذا كانت البيانات صحيحة، سيتم إنشاء التثبيت باستخدام البيانات المُمرة.
     * إذا تم إنشاء التثبيت بنجاح، ستُرجع استجابة ببيانات التثبيت المُنشأ مع رسالة النجاح المناسبة.
     * إذا فشل إنشاء التثبيت، ستُرجع استجابة برسالة خطأ.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'number' => 'required|unique:tathbeets',
            'date' => 'required|date',
            'supplier_id' => 'required|exists:suppliers,id',
            'category_id' => 'required|exists:categories,id',

            'currency_id' => 'required|exists:currencies,id',

            'unit_id' => 'required|exists:units,id',
            'discount' => 'nullable',
            'type' =>   ['required', 'in:1,2'],
            'value' => [
                'nullable',
                'numeric',
                function ($attribute, $value, $fail) use ($request) {
                    if (!empty($request['value']) && !empty($request['quantity'])) {
                        $fail('يرجى تعبئة إما قيمة او كمية ليس كلاهما!.');
                        return;
                    }
                },
                function ($attribute, $value, $fail) use ($request) {
                    if (!empty($request['value']) && $request['type'] == 2) {
                        $fail('يرجى تعبئة الكمية وليس القيمة !.');
                        return;
                    }
                }
            ],
            'quantity' => [
                'nullable',
                'numeric',
                function ($attribute, $value, $fail) use ($request) {
                    if (!empty($request['quantity']) && $request['type'] == 1) {
                        $fail('يرجى تعبئة القيمة وليس الكمية !.');
                        return;
                    }
                }
            ],

            // مصفوفة أسعار الصرف مطلوبة و يجب أن يحتوي كل عنصر منها معرف عملة و قيمة الصرف 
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

            'stockExchange' => 'required',
            'customer_id' => 'nullable|exists:customers,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();

        try {
            $request['created_by'] = auth()->user()->id;

            if ($request->input('type') == 1) {
                $request['type'] = TathbeetConstants::TYPE_VALUE;
            } else {
                $request['type'] = TathbeetConstants::TYPE_QUANTITY;
            }

            $tathbeet = Tathbeet::create($request->all());

            if ($tathbeet) {
                $this->TathbeetPDF($tathbeet->id, 'store');

                // معالجة أسعار الصرف
                $this->handleExchanges($request, $tathbeet->id, 'Tathbeet');
                DB::commit();
                return $this->apiResponse($tathbeet, MessageConstants::STORE_SUCCESS, 201);
            }

            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 404);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * تقوم هذه الدالة بجلب تفاصيل تثبيت محدد بواسطة المعرف الممرر.
     * الدالة تقوم بجلب بيانات التثبيت مع بيانات المستخدم الذي أنشأ التثبيت وبيانات العملات والفئات والموردين والوحدات والعملاء.
     * إذا لم يتم العثور على التثبيت، ستُرجع استجابة برسالة خطأ مناسبة.
     * في النهاية، ستُرجع استجابة ببيانات التثبيت مع رسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $tathbeet = Tathbeet::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'unit' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'exchanges',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ])->find($id);

        if (!$tathbeet) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $exchanges = $tathbeet->exchanges;

        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id);
            $exchange['currency_name'] = $currency->name;
            unset($exchange['id']);
            unset($exchange['invoicesable_type']);
            unset($exchange['invoicesable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        return $this->apiResponse($tathbeet, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بتحديث بيانات تثبيت محدد.
     * الدالة أولاً تقوم بالتحقق من صحة البيانات المُمرة وفقًا للقواعد المحددة.
     * إذا كانت هناك أي أخطاء في البيانات، ستُرجع استجابة برسالة الأخطاء المناسبة.
     * بعد ذلك، تقوم الدالة بجلب التثبيت المطلوب تحديثه بناءً على المعرف الممرر.
     * إذا لم يتم العثور على التثبيت، ستُرجع استجابة برسالة خطأ.
     * إذا تم العثور على التثبيت، ستُقوم الدالة بتحديث البيانات المُمرة وتسجيل سجل التحديث.
     * في النهاية، ستُرجع استجابة ببيانات التثبيت المُحدثة مع رسالة النجاح المناسبة.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'number' => [
                'required',
                Rule::unique('tathbeets')->ignore($id),
            ],
            'date' => 'required|date',
            'supplier_id' => 'required|exists:suppliers,id',
            'category_id' => 'required|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
            'unit_id' => 'required|exists:units,id',
            'discount' => 'nullable',
            'type' =>   ['required', 'in:1,2'],
            'value' => [
                'nullable',
                'numeric',
                function ($attribute, $value, $fail) use ($request) {
                    if (!empty($request['value']) && !empty($request['quantity'])) {
                        $fail('يرجى تعبئة إما قيمة او كمية ليس كلاهما!.');
                        return;
                    }
                },
                function ($attribute, $value, $fail) use ($request) {
                    if (!empty($request['value']) && $request['type'] == 2) {
                        $fail('يرجى تعبئة الكمية وليس القيمة !.');
                        return;
                    }
                }
            ],
            'quantity' => [
                'nullable',
                'numeric',
                function ($attribute, $value, $fail) use ($request) {
                    if (!empty($request['quantity']) && $request['type'] == 1) {
                        $fail('يرجى تعبئة القيمة وليس الكمية !.');
                        return;
                    }
                }
            ],
            // مصفوفة أسعار الصرف مطلوبة و يجب أن يحتوي كل عنصر منها معرف عملة و قيمة الصرف 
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

            'stockExchange' => 'required',
            'customer_id' => 'nullable|exists:customers,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $tathbeet = Tathbeet::find($id);

        if (!$tathbeet) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();

        try {

            if ($request->input('type') == 1) {
                $request['type'] = TathbeetConstants::TYPE_VALUE;
            } else {
                $request['type'] = TathbeetConstants::TYPE_QUANTITY;
            }
            $updateHistory = $tathbeet->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $tathbeet->update_history = $updateHistory;

            $tathbeet->update($request->all());

            if ($tathbeet) {
                $this->TathbeetPDF($tathbeet->id, 'update');

                // معالجة أسعار الصرف
                $this->handleExchanges($request, $tathbeet->id, 'Tathbeet');
                DB::commit();
                return $this->apiResponse($tathbeet, MessageConstants::UPDATE_SUCCESS, 200);
            }

            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * تقوم هذه الدالة بحذف تثبيت محدد.
     * الدالة تقوم أولاً بالبحث عن التثبيت المطلوب حذفه بناءً على المعرف الممرر.
     * إذا لم يتم العثور على التثبيت، ستُرجع استجابة برسالة خطأ.
     * إذا تم العثور على التثبيت، ستقوم الدالة بحذفه من قاعدة البيانات.
     * في النهاية، ستُرجع استجابة برسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $tathbeet = Tathbeet::find($id);

        if (!$tathbeet) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $tathbeet->delete();

        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بجلب التثبيتات المحذوفة.
     * الدالة تقوم بجلب بيانات التثبيتات المحذوفة مع بيانات المستخدم الذي أنشأ التثبيت وبيانات العملات والفئات والموردين والوحدات والعملاء.
     * ستُرجع استجابة ببيانات التثبيتات المحذوفة مع رسالة النجاح المناسبة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedTathbeets(Request $request)
    {
        $searchNumber = $request->input('number');
        $searchSupplier = $request->input('supplier');
        $searchCategory = $request->input('category');

        $query = Tathbeet::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'unit' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        if ($searchNumber || $searchSupplier || $searchCategory) {
            $query->where(function ($q) use ($searchNumber, $searchCategory, $searchSupplier) {
                if (!empty($searchNumber)) {
                    $q->orWhere('number', 'like', '%' . $searchNumber . '%');
                }
                if (!empty($searchCategory)) {
                    $q->orWhereHas('category', function ($query) use ($searchCategory) {
                        $query->where('name', 'like', '%' . $searchCategory . '%');
                    });
                }
                if (!empty($searchSupplier)) {
                    $q->orWhereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }
            });
        }

        $tathbeets = $query->onlyTrashed()->paginate(10);



        return $this->apiResponse($tathbeets, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بإعادة تفعيل تثبيت محدد.
     * الدالة تقوم بالبحث عن التثبيت المطلوب إعادة تفعيله بناءً على المعرف الممرر.
     * إذا لم يتم العثور على التثبيت، ستُرجع استجابة برسالة خطأ.
     * إذا تم العثور على التثبيت، ستقوم الدالة بإعادة تفعيله.
     * ستُرجع استجابة ببيانات التثبيت المعاد تفعيله مع رسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $tathbeet = Tathbeet::withTrashed()->find($id);

        if (!$tathbeet) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $tathbeet->restore();

        return $this->apiResponse($tathbeet, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بحذف تثبيت محدد نهائيًا من قاعدة البيانات.
     * الدالة تبحث عن التثبيت المطلوب حذفه بناءً على المعرف المُمرر.
     * إذا لم يتم العثور على التثبيت، ستُرجع استجابة برسالة خطأ.
     * إذا تم العثور على التثبيت، ستقوم الدالة بحذفه نهائيًا من قاعدة البيانات.
     * ستُرجع استجابة برسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $tathbeet = Tathbeet::withTrashed()->find($id);

        if (!$tathbeet) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        try {


            $this->TathbeetPDF($tathbeet->id, 'forceDelete');

            $tathbeet->exchanges()->delete();

            $tathbeet->forceDelete();


            return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
        } catch (\Illuminate\Database\QueryException $e) {
            // Check for integrity constraint violation (foreign key constraint)
            if ($e->getCode() == '23000') {
                return $this->apiResponse(null, 'لا يمكن حذف هذا التثبيت بسبب الإشارة اليه بواسطة سجلات أخرى.', 400);
            }
            // Handle other query exceptions
            return $this->apiResponse(null, 'حدث خطأ في قاعدة البيانات.', 400);
        } catch (\Exception $e) {
            // Handle general exceptions
            return $this->apiResponse(null, 'حدث خطأ غير متوقع.', 400);
        }

    }

    private function getInvoiceCounts($tathbeet_id)
    {
        $invoiceCounts = [
            'PurchaseInvoice' => PurchaseInvoice::where('tathbeet_id', $tathbeet_id)->count(),
            'ReturnPurchaseInvoice' => ReturnPurchaseInvoice::where('tathbeet_id', $tathbeet_id)->count(),
            'SaleInvoice' => SaleInvoice::where('tathbeet_id', $tathbeet_id)->count(),
            'ReturnSaleInvoice' => ReturnSaleInvoice::where('tathbeet_id', $tathbeet_id)->count(),
        ];

        return $invoiceCounts;
    }


    /**
     * تقوم هذه الدالة بتصدير جميع بيانات التثبيتات إلى ملف Excel.
     * الدالة تقوم بجلب بيانات التثبيتات بناءً على المعايير المُمررة في الطلب.
     * إذا لم يتم العثور على بيانات، ستُرجع استجابة برسالة خطأ.
     * إذا تم العثور على بيانات، ستقوم الدالة بتصديرها إلى ملف Excel وإرجاعه.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function exportALL(Request $request)
    {
        $searchNumber = $request->input('number');
        $searchSupplier = $request->input('supplier');
        $searchCategory = $request->input('category');

        $query = Tathbeet::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'unit' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        if ($searchNumber || $searchSupplier || $searchCategory) {
            $query->where(function ($q) use ($searchNumber, $searchCategory, $searchSupplier) {
                if (!empty($searchNumber)) {
                    $q->orWhere('number', 'like', '%' . $searchNumber . '%');
                }
                if (!empty($searchCategory)) {
                    $q->orWhereHas('category', function ($query) use ($searchCategory) {
                        $query->where('name', 'like', '%' . $searchCategory . '%');
                    });
                }
                if (!empty($searchSupplier)) {
                    $q->orWhereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }
            });
        }

        $tathbeets = $query->get();

        return Excel::download(new TathbeetsExport($tathbeets), 'tathbeets_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * تقوم هذه الدالة بإستيراد بيانات التثبيتات من ملف.
     * يتم استقبال الملف كمدخل ومن ثم يتم محاولة استيراد البيانات من الملف المُرسل.
     * في حال نجاح العملية، ستُرجع استجابة برسالة النجاح المناسبة.
     * إذا فشلت العملية، ستُرجع استجابة برسالة الخطأ المعنية.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function import(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tathbeets' => 'required|file|mimes:xls,xlsx,csv|max:2048', // 
        ]);

        // في حالة فشل التحقق من الصحة، يتم إرجاع استجابة خطأ مع الأخطاء المُكتشفة
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $file = $request->file('tathbeets');

        try {
            Excel::import(new tathbeetsImport, $file);
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (Exception $ex) {
            $message = $ex->getMessage();
            return $this->apiResponse(null, $message, 500);
        }
    }

    /**
     * تقوم هذه الدالة بتصدير بيانات التثبيت معينة إلى ملف Excel.
     * تُستقبل معرف التثبيت كمدخل، حيث يتم البحث عن التثبيت المُطلوب تصدير بناءً على هذا المعرف.
     * إذا تم العثور على التثبيت، يتم إنشاء ملف Excel يحتوي على بيانات هذا التثبيت.
     * في حالة عدم العثور على التثبيت، ستُرجع استجابة برسالة الخطأ المعنية.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function export($id)
    {
        $tathbeet = Tathbeet::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'unit' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ])->find($id);

        if (!$tathbeet) {
            return $this->apiResponse(null, 'No data available for export.', 404);
        }

        return Excel::download(new TathbeetExport($tathbeet), 'tathbeet_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * إرسال بريد إلكتروني لمستلمين معينين
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function email(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'recipients' => 'required|array',
            'recipients.*' => 'email',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $recipientEmails = $request->input('recipients');

        $tathbeet = Tathbeet::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'unit' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ])->find($id);

        if (!$tathbeet) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        foreach ($recipientEmails as $recipientEmail) {

            try {
                $user = auth()->user(); // Get the authenticated user
                $smtpUsername = $user->email;
                $smtpPassword = Crypt::decryptString($user->mailing_password);   
                $mailable = new TathbeetMail($tathbeet, $smtpUsername, $smtpPassword, $user->email, $user->name);
                Mail::to($recipientEmail)->queue($mailable);
            } catch (Exception $ex) {

                $message = $ex->getMessage();
                return $this->apiResponse(null, $message, 500);
            }
        }

        return $this->apiResponse(null, 'تم إرسال التثبيت بنجاح', 200);
    }

    /**
     * يقوم هذا الدالة بتوليد وتنزيل ملف PDF لتفاصيل التثبيت.
     * 
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function downloadPDF($id)
    {
        // استرجاع التثبيت مع العلاقات المتصلة
        $tathbeet = Tathbeet::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'unit' => function ($query) {
                $query->select('id', 'name');
            },
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ])->find($id);

        // التحقق مما إذا كان التثبيت موجودًا
        if (!$tathbeet) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجهيز البيانات لعرض PDF
        $data = [
            'tathbeet' => $tathbeet,
        ];

        $html = view('pdf.tathbeet', $data)->render();
        $pdf = $this->pdf($html, 'tathbeet');
        return $pdf;
    }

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


    public function whatsApp(Request $request, $id)
    {
        $recipientsWhatsApp = $request->input('recipients');
        $tathbeet = Tathbeet::find($id);
        if (!$tathbeet) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        // تجهيز البيانات لعرض PDF
        $data = [
            'tathbeet' => $tathbeet,
        ];

        $html = view('pdf.tathbeet', $data)->render();
        $pdf = $this->pdfForWhatsapp($html, 'tathbeet');

        return $this->sendWhatsApp($tathbeet, $recipientsWhatsApp, 'التثبيت رقم ' ."  " . $tathbeet->number, $pdf );
    }
}
