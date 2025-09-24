<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Exports\SuppliersExport;
use App\Http\Controllers\Controller;
use App\Imports\SuppliersImport;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Supplier;
use App\Rules\UniqueName;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request as GuzzleRequest;

use Maatwebsite\Excel\Facades\Excel;

class SupplierController extends Controller
{
    use ApiResponseTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');
        
        $this->middleware('permission:Suppliers View Suppliers', ['only' => ['index']]);
        $this->middleware('permission:Suppliers View supplier By ID', ['only' => ['show']]);
        $this->middleware('permission:Suppliers Add supplier', ['only' => ['store']]);
        $this->middleware('permission:Suppliers Edit supplier', ['only' => ['update']]);
        $this->middleware('permission:Suppliers Edit supplier|Suppliers Add supplier', ['only' => ['resourceData']]);
        $this->middleware('permission:Suppliers Archive Supplier', ['only' => ['delete']]);
        $this->middleware('permission:Suppliers View Archived Suppliers', ['only' => ['trashedCategories']]);
        $this->middleware('permission:Suppliers Restore Supplier', ['only' => ['restore']]);
        $this->middleware('permission:Suppliers Delete Supplier', ['only' => ['forceDelete']]);
        $this->middleware('permission:Suppliers Export', ['only' => ['export']]);
        $this->middleware('permission:Suppliers Import', ['only' => ['import']]);
    }

    /**
     * الدالة index تقوم بعرض قائمة الموردين مع إمكانية البحث والتصفية.
     * تقوم بتلقي معايير البحث من الطلب وفرز البيانات وفقًا لهذه المعايير، ثم تقوم بتقسيم البيانات إلى صفحات.
     * إذا لم يتم العثور على بيانات، يتم إرجاع استجابة JSON تحتوي على رسالة بأنه لا توجد بيانات متاحة.
     * في حالة وجود بيانات، يتم إرجاع استجابة JSON تحتوي على قائمة الموردين المطابقين.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $branches = $this->validateBranchAccess($request);
        if ($branches instanceof \Illuminate\Http\JsonResponse) {
            return $branches;
        }

        $searchCode = $request->input('code');
        $searchName = $request->input('name');
        $searchCategory = $request->input('category');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        $query = Supplier::with([
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'currency',
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ]);

        if (!empty($searchCode) || !empty($searchName) || !empty($searchCategory) || !empty($searchCurrency)|| !empty($branchId)) {
            $query->where(function ($query) use ($searchCode, $searchName, $searchCategory, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $query->where('branch_id', $branchId);
                    }

                if (!empty($searchCode)) {
                    $query->where('code', 'like', '%' . $searchCode . '%');
                }

                if (!empty($searchName)) {
                    $query->where('name', 'like', '%' . $searchName . '%');
                }

                if (!empty($searchCategory)) {
                    $query->whereHas('category', function ($query) use ($searchCategory) {
                        $query->where('name', 'like', '%' . $searchCategory . '%');
                    });
                }

                if (!empty($searchCurrency)) {
                    $query->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        $suppliers = $query->paginate(10);

        return $this->apiResponse($suppliers, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * الدالة resourceData تقوم بإرجاع بيانات الموردين المطلوبة لإنشاء مورد جديد.
     * تقوم بجلب بيانات الفئات والعملات لعرضها في واجهة المستخدم.
     * إذا لم يتم العثور على بيانات، يتم إرجاع استجابة JSON تحتوي على رسالة بأنه لا توجد بيانات متاحة للعرض.
     * في حالة وجود بيانات، يتم إرجاع استجابة JSON تحتوي على بيانات الفئات والعملات.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $categories = Category::get();
        $currencies = Currency::get();

        $data = [
            'categories' => $categories,
            'currencies' => $currencies,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * الدالة store تقوم بإنشاء مورد جديد بناءً على البيانات المقدمة في الطلب.
     * تقوم بالتحقق من صحة البيانات المدخلة باستخدام الـ Validator.
     * إذا كانت البيانات غير صالحة، يتم إرجاع استجابة JSON تحتوي على قائمة الأخطاء.
     * في حالة نجاح الإنشاء، يتم إرجاع استجابة JSON تحتوي على بيانات المورد الجديد.
     * في حالة فشل العملية، يتم إرجاع استجابة JSON تحتوي على رسالة بأن العملية لم تتم بنجاح.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'max:255',
                new UniqueName
            ],
            'company' => 'nullable|max:255',
            'phone' => ['nullable', 'max:255', 'unique:suppliers'],
            'mobile' => ['nullable', 'max:255', 'unique:suppliers'],
            'whatsapp' => ['nullable', 'max:255', 'unique:suppliers'],
            'email' => 'nullable|email|max:255|unique:suppliers',
            'responsible' => 'nullable|max:255',
            'category_id' => 'required|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
            'branch_id' => 'required|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        if ($request['whatsapp']) {
            $whatsappResponse = $this->checkWhatsappNumber($request->whatsapp);
            if (isset($whatsappResponse['error'])) {
                return $this->apiResponse(null, $whatsappResponse['error'], 400);
            }

            if ($whatsappResponse['status'] != 'valid') {
                return $this->apiResponse(null, 'رقم whatsapp غير صالح', 400);
            }
        }

        $request['created_by'] = auth()->user()->id;
        $supplier = Supplier::create($request->all());

        if ($supplier)
            return $this->apiResponse($supplier, MessageConstants::STORE_SUCCESS, 200); {
        }

        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
    }

    /**
     * الدالة show تقوم بعرض تفاصيل مورد محدد بناءً على معرف المورد المقدم.
     * تقوم بجلب بيانات المورد مع تضمين بعض العلاقات مثل العملة والفئة والمستخدم الذي أنشأ المورد.
     * إذا لم يتم العثور على المورد، يتم إرجاع استجابة JSON تحتوي على رسالة بأن الاستعلام لم ينجح.
     * في حالة وجود بيانات، يتم إرجاع استجابة JSON تحتوي على بيانات المورد.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $supplier = Supplier::with([
            'currency',
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ])->find($id);

        if (!$supplier)
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400); {
        }

        return $this->apiResponse($supplier, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * الدالة update تقوم بتحديث بيانات مورد محدد بناءً على معرف المورد المقدم والبيانات الجديدة.
     * تقوم بالتحقق من صحة البيانات المدخلة باستخدام الـ Validator.
     * إذا كانت البيانات غير صالحة، يتم إرجاع استجابة JSON تحتوي على قائمة الأخطاء.
     * إذا لم يتم العثور على المورد، يتم إرجاع استجابة JSON تحتوي على رسالة بأن المورد غير موجود.
     * في حالة نجاح التحديث، يتم تحديث بيانات المورد وإرجاع استجابة JSON تحتوي على بيانات المورد المحدث.
     * في حالة فشل العملية، يتم إرجاع استجابة JSON تحتوي على رسالة بأن الاستعلام لم ينجح.
     *
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'max:255',
                new UniqueName(null,$id)
            ],
            'company' => 'nullable|max:255',
            'phone' => [
                'nullable',
                'max:255',
                Rule::unique('suppliers')->ignore($id),
            ],
            'mobile' => [
                'nullable',
                'max:255',
                Rule::unique('suppliers')->ignore($id),
            ],
            'whatsapp' => [
                'nullable',
                'max:255',
                Rule::unique('suppliers')->ignore($id),
            ],
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('suppliers')->ignore($id),
            ],
            'responsible' => 'nullable|max:255',
            'category_id' => 'required|exists:categories,id',
            'currency_id' => 'required|exists:currencies,id',
            'branch_id' => 'required|exists:branches,id',
        ], [

            'name.not_in' => 'لا يمكن استخدام هذا الاسم هنا لأنه مستخدم بالفعل كاسم لزبون آخر!',

        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $supplier = Supplier::find($id);



        if (!$supplier) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        if ($request['whatsapp']) {
            $whatsappResponse = $this->checkWhatsappNumber($request->whatsapp);
            if (isset($whatsappResponse['error'])) {
                return $this->apiResponse(null, $whatsappResponse['error'], 400);
            }

            if ($whatsappResponse['status'] != 'valid') {
                return $this->apiResponse(null, 'رقم whatsapp غير صالح', 400);
            }
        }
        
        $updateHistory = $supplier->update_history ?? [];

        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];

        $supplier->update_history = $updateHistory;

        $supplier->update($request->all());

        if ($supplier) {
            return $this->apiResponse($supplier, MessageConstants::UPDATE_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
    }

    /**
     * الدالة delete تقوم بحذف مورد محدد بناءً على معرف المورد المقدم.
     * إذا لم يتم العثور على المورد، يتم إرجاع استجابة JSON تحتوي على رسالة بأن المورد غير موجود.
     * في حالة نجاح الحذف، يتم حذف المورد وإرجاع استجابة JSON تحتوي على رسالة بأن الحذف ناجح.
     *
     * @param string $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete(string $id)
    {
        $supplier = Supplier::find($id);

        if (!$supplier) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $supplier->delete();

        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }

    /**
     * الدالة trashedSuppliers تقوم بعرض قائمة الموردين المحذوفين.
     * تقوم بجلب بيانات الموردين المحذوفين وتقسيمها إلى صفحات.
     * إذا لم يتم العثور على بيانات، يتم إرجاع استجابة JSON تحتوي على رسالة بأنه لا توجد بيانات متاحة.
     * في حالة وجود بيانات، يتم إرجاع استجابة JSON تحتوي على قائمة الموردين المحذوفين.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedSuppliers(Request $request)
    {
        $branches = $this->validateBranchAccess($request);
        if ($branches instanceof \Illuminate\Http\JsonResponse) {
            return $branches;
        }

        $searchCode = $request->input('code');
        $searchName = $request->input('name');
        $searchCategory = $request->input('category');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        $query = Supplier::with([
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'currency',
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ]);

        if (!empty($searchCode) || !empty($searchName) || !empty($searchCategory) || !empty($searchCurrency)|| !empty($branchId)) {
            $query->where(function ($query) use ($searchCode, $searchName, $searchCategory, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $query->where('branch_id', $branchId);
                    }

                if (!empty($searchCode)) {
                    $query->where('code', 'like', '%' . $searchCode . '%');
                }

                if (!empty($searchName)) {
                    $query->where('name', 'like', '%' . $searchName . '%');
                }

                if (!empty($searchCategory)) {
                    $query->whereHas('category', function ($query) use ($searchCategory) {
                        $query->where('name', 'like', '%' . $searchCategory . '%');
                    });
                }

                if (!empty($searchCurrency)) {
                    $query->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        $suppliers = $query->onlyTrashed()->paginate(10);

        return $this->apiResponse($suppliers, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * الدالة restore تقوم بإستعادة مورد محذوف بناءً على معرف المورد المقدم.
     * تقوم بجلب بيانات المورد المحذوف وإعادته إلى الحالة الأصلية.
     * إذا لم يتم العثور على المورد، يتم إرجاع استجابة JSON تحتوي على رسالة بأن المورد غير موجود.
     * في حالة نجاح استعادة المورد، يتم إرجاع استجابة JSON تحتوي على بيانات المورد المستعاد.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $supplier = Supplier::withTrashed()->find($id);

        if (!$supplier) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $supplier->restore();

        return $this->apiResponse($supplier, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * الدالة forceDelete تقوم بحذف نهائي لمورد محدد بناءً على معرف المورد المقدم.
     * تقوم بالبحث عن المورد سواء كان محذوفًا أو لم يتم حذفه، ثم تقوم بحذفه بشكل نهائي من قاعدة البيانات.
     * إذا لم يتم العثور على المورد، يتم إرجاع استجابة JSON تحتوي على رسالة بأن المورد غير موجود.
     * في حالة نجاح الحذف النهائي، يتم إرجاع استجابة JSON تحتوي على رسالة بأن الحذف ناجح.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $supplier = Supplier::withTrashed()->find($id);

        if (!$supplier) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        
        try {
            $supplier->forceDelete();
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        } catch (\Illuminate\Database\QueryException $e) {
            // Check for integrity constraint violation (foreign key constraint)
            if ($e->getCode() == '23000') {
                return $this->apiResponse(null, 'لا يمكن حذف هذا المورد لأنه قد تمت الإشارة اليه بواسطة سجلات أخرى.', 400);
            }
            // Handle other query exceptions
            return $this->apiResponse(null, 'حدث خطأ في قاعدة البيانات.', 400);
        } catch (\Exception $e) {
            // Handle general exceptions
            return $this->apiResponse(null, 'حدث خطأ غير متوقع.', 400);
        }

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

    /**
     * الدالة export تقوم بتصدير بيانات الموردين بناءً على معايير البحث المقدمة في الطلب.
     * تقوم بجلب بيانات الموردين وتضمين بعض العلاقات مثل العملة والفئة والمستخدم الذي أنشأ المورد.
     * تقوم بتطبيق معايير البحث المقدمة في الطلب وتصفية البيانات بناءً عليها.
     * إذا لم يتم العثور على بيانات، يتم إرجاع استجابة JSON تحتوي على رسالة بأنه لا توجد بيانات متاحة للتصدير.
     * في حالة وجود بيانات، يتم إرجاع ملف Excel يحتوي على بيانات الموردين المطابقين للبحث.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function export(Request $request)
    {
        $branches = $this->validateBranchAccess($request);
        if ($branches instanceof \Illuminate\Http\JsonResponse) {
            return $branches;
        }

        $searchCode = $request->input('code');
        $searchName = $request->input('name');
        $searchCategory = $request->input('category');
        $searchCurrency = $request->input('currency');
        $branchId = $request->input('branch_id');

        $query = Supplier::with([
            'category' => function ($query) {
                $query->select('id', 'code', 'name');
            },
            'currency',
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ]);

        if (!empty($searchCode) || !empty($searchName) || !empty($searchCategory) || !empty($searchCurrency)|| !empty($branchId)) {
            $query->where(function ($query) use ($searchCode, $searchName, $searchCategory, $searchCurrency, $branchId) {
                if (!empty($branchId)) {
                    $query->where('branch_id', $branchId);
                    }
                    
                if (!empty($searchCode)) {
                    $query->where('code', 'like', '%' . $searchCode . '%');
                }

                if (!empty($searchName)) {
                    $query->where('name', 'like', '%' . $searchName . '%');
                }

                if (!empty($searchCategory)) {
                    $query->whereHas('category', function ($query) use ($searchCategory) {
                        $query->where('name', 'like', '%' . $searchCategory . '%');
                    });
                }

                if (!empty($searchCurrency)) {
                    $query->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
            });
        }

        $suppliers = $query->get();

        return Excel::download(new SuppliersExport($suppliers), 'suppliers_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * الدالة import تقوم بإستيراد بيانات الموردين من ملف محدد وحفظها في قاعدة البيانات.
     * تقوم بتلقي الملف المرفق مع الطلب واستخدام مكتبة Excel لقراءة البيانات وحفظها في قاعدة البيانات.
     * إذا نجحت عملية الاستيراد، يتم إرجاع استجابة JSON تحتوي على رسالة بأن الاستيراد ناجح.
     * في حالة فشل العملية، يتم إرجاع استجابة JSON تحتوي على رسالة الخطأ التي حدثت.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function import(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'suppliers' => 'required|file|mimes:xls,xlsx,csv|max:2048', // 
        ]);

        // في حالة فشل التحقق من الصحة، يتم إرجاع استجابة خطأ مع الأخطاء المُكتشفة
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $file = $request->file('suppliers');

        try {
            Excel::import(new SuppliersImport, $file);
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (Exception $ex) {
            $message = $ex->getMessage();
            return $this->apiResponse(null, $message, 500);
        }
    }


    public function checkWhatsappNumber($number)
    {
        if (!env('ULTRAMSG_TOKEN')) return 0;
        $client = new Client();
        $headers = [
            'Content-Type' => 'application/x-www-form-urlencoded'
        ];
        $params = array(
            'token' => env('ULTRAMSG_TOKEN'),
            'chatId' =>  $number . '@c.us',
            'nocache' => ''
        );
        $request = new GuzzleRequest('GET', 'https://api.ultramsg.com/instance88819/contacts/check?' . http_build_query($params), $headers);
        // إرسال الطلب بشكل غير متزامن وانتظار الاستجابة
        $promise = $client->sendAsync($request)->then(function ($response) {
            // التعامل مع الاستجابة
            $body = $response->getBody()->getContents();
            return json_decode($body, true); // تحويل الاستجابة من JSON إلى مصفوفة
        });

        // انتظار نتيجة الطلب
        return $promise->wait();
    }
}
