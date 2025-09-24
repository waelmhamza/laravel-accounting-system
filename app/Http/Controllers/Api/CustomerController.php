<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Exports\CustomersExport;
use App\Http\Controllers\Controller;
use App\Imports\CustomersImport;
use App\Models\Category;
use App\Models\City;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\PriceType;
use App\Models\Supplier;
use App\Rules\UniqueName;
use App\Traits\ApiResponseTrait;
use App\Traits\InvoicesTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    use ApiResponseTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Customers View Customers', ['only' => ['index']]);
        $this->middleware('permission:Customers View Customer By ID', ['only' => ['show']]);
        $this->middleware('permission:Customers Add Customer', ['only' => ['store']]);
        $this->middleware('permission:Customers Edit Customer', ['only' => ['update']]);
        $this->middleware('permission:Customers Add Customer|Customers Edit Customer', ['only' => ['resourceData']]);
        $this->middleware('permission:Customers Archive Customer', ['only' => ['delete']]);
        $this->middleware('permission:Customers View Archived Customers', ['only' => ['trashedCustomers']]);
        $this->middleware('permission:Customers Restore Customer', ['only' => ['restore']]);
        $this->middleware('permission:Customers Delete Customer', ['only' => ['forceDelete']]);
        $this->middleware('permission:Customers Export', ['only' => ['export']]);
        $this->middleware('permission:Customers Import', ['only' => ['import']]);
    }

    /**
     * الدالة index تستقبل طلب Request وتقوم بإرجاع قائمة العملاء المطابقة للمعايير المعطاة.
     * تقوم بفحص البيانات المدخلة واستعراض قائمة العملاء وفقًا للمعايير المحددة، وتقدم النتائج بصورة مرتبة ومقسمة إلى صفحات.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code');
        $searchName = $request->input('name');
        $searchCategory = $request->input('category');
        $searchCurrency = $request->input('currency');
        $searchCity = $request->input('city');
        $searchPriceType = $request->input('price_type');
        $branchId = $request->input('branch_id');

        $query = Customer::with([
            'category' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'city' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'priceType' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        if (!empty($searchCode) || !empty($searchName) || !empty($searchCategory) || !empty($searchCurrency) || !empty($searchPriceType) || !empty($searchCity) || !empty($branchId)) {
            $query->where(function ($q) use ($searchCode, $searchName, $searchCategory, $searchCurrency, $searchPriceType, $searchCity, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchName)) {
                    $q->where('name', 'like', '%' . $searchName . '%');
                }
                if (!empty($searchCategory)) {
                    $q->whereHas('category', function ($query) use ($searchCategory) {
                        $query->where('name', 'like', '%' . $searchCategory . '%');
                    });
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
                if (!empty($searchCity)) {
                    $q->whereHas('city', function ($query) use ($searchCity) {
                        $query->where('name', 'like', '%' . $searchCity . '%');
                    });
                }
                if (!empty($searchPriceType)) {
                    $q->whereHas('priceType', function ($query) use ($searchPriceType) {
                        $query->where('name', 'like', '%' . $searchPriceType . '%');
                    });
                }
            });
        }

        $customers = $query->paginate(50);

        return $this->apiResponse($customers, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * الدالة resourceData تسترجع بيانات الموراد المطلوبة من القاعدة، مثل الفئات، العملات، وأنواع العملاء.
     * تقوم بجمع البيانات وإرجاعها كاستجابة JSON.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $categories = Category::get();
        $currencies = Currency::get();
        $priceTypes = PriceType::get();
        $cities = City::get();

        $data = [
            'categories' => $categories,
            'currencies' => $currencies,
            'types' => $priceTypes,
            'cities' => $cities,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * الدالة store تقوم بإنشاء عميل جديد بناءً على البيانات المقدمة في الطلب.
     * تقوم بالتحقق من صحة البيانات المدخلة باستخدام الـ Validator.
     * في حالة وجود أخطاء في البيانات، تُرجع استجابة JSON تحتوي على قائمة الأخطاء.
     * في حالة نجاح الإنشاء، يتم إنشاء العميل وإرجاع استجابة JSON تحتوي على العميل الجديد.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        // return 1 ;
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'max:255',
                new UniqueName
            ],
            'pay_term' => 'required|integer',
            'category_id' => 'required|exists:categories,id',
            'price_type_id' => 'required|exists:price_types,id',
            'currency_id' => 'required|exists:currencies,id',
            'city_id' => 'required|exists:cities,id',
            'responsible' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
            'mobile' => 'nullable|string|max:255',
            'whatsapp' => 'nullable|string|max:255',
            'whatsAppVerification' => 'nullable|string|max:255|unique:customers',
            'email' => 'nullable|string|email|unique:customers|max:255',
            'state' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'street' => 'nullable|string|max:255',
            'max_balance' => 'nullable|numeric|between:1,99999999999999.999',
            'account_edit' => 'boolean',
            'branch_id' => 'required|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $request['created_by'] = auth()->user()->id;

        if ($request['whatsapp']) {
            $whatsappResponse = $this->checkWhatsappNumber($request->whatsapp);
            if (isset($whatsappResponse['error'])) {
                return $this->apiResponse(null, $whatsappResponse['error'], 400);
            }

            if ($whatsappResponse['status'] != 'valid') {
                return $this->apiResponse(null, 'رقم whatsapp غير صالح', 400);
            }
        }
        $customer = Customer::create($request->all());

        if ($customer->whatsAppVerification && $customer->whatsapp) {

            $this->sendWelcomeMessage($customer->id);
        }

        if (!$customer) {
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        }

        return $this->apiResponse($customer, MessageConstants::STORE_SUCCESS, 201);
    }

    /**
     * الدالة show تقوم بإرجاع بيانات عميل معين بناءً على معرف العميل المقدم.
     * تقوم بجلب بيانات العميل وتضمين بعض العلاقات مثل الفئة والعملة والنوع.
     * إذا وُجِدَ العميل، يتم إرجاع استجابة JSON تحتوي على بيانات العميل.
     * إذا لم يتم العثور على العميل، يتم إرجاع استجابة JSON تحتوي على رسالة بأن العميل غير موجود.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $customer = Customer::with([
            'category' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'city' => function ($query) {
                $query->select('id', 'name');
            },
            'priceType' => function ($query) {
                $query->select('id', 'name');
            },
            'project' => function ($query) {
                $query->select('id', 'name');
            },
        ])->find($id);
        if ($customer) {
            return $this->apiResponse($customer, MessageConstants::SHOW_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * الدالة update تقوم بتحديث بيانات عميل معين بناءً على معرف العميل المقدم والبيانات الجديدة.
     * تقوم بالتحقق من صحة البيانات المدخلة باستخدام الـ Validator.
     * في حالة وجود أخطاء في البيانات، تُرجع استجابة JSON تحتوي على قائمة الأخطاء.
     * إذا لم يتم العثور على العميل، يتم إرجاع استجابة JSON تحتوي على رسالة بأن العميل غير موجود.
     * في حالة نجاح التحديث، يتم تحديث بيانات العميل وإرجاع استجابة JSON تحتوي على العميل المحدث.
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
                new UniqueName($id)
            ],
            'pay_term' => 'required|integer',
            'category_id' => 'required|exists:categories,id',
            'price_type_id' => 'required|exists:price_types,id',
            'currency_id' => 'required|exists:currencies,id',
            'city_id' => 'required|exists:cities,id',
            'responsible' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
            'mobile' => 'nullable|string|max:255',
            'whatsAppVerification' => 'nullable|string|max:255',
            'email' => [
                Rule::unique('customers')->ignore($id),
                'nullable',
                'string',
                'email',
                'max:255'
            ],
            'whatsapp' => [
                Rule::unique('customers')->ignore($id),
                'nullable',
                'string',
                'max:255'
            ],

            'state' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'street' => 'nullable|string|max:255',
            'max_balance' => 'nullable|numeric|between:1,99999999999999.999',
            'account_edit' => 'boolean',
            'branch_id' => 'required|exists:branches,id',

        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $customer = Customer::find($id);

        if (!$customer) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        
        if ($customer->project_id) {
            return $this->apiResponse(null, 'لا يمكن تعديل زبون مرتبط بمشروع', 403);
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

        $updateHistory = $customer->update_history ?? [];

        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];

        $customer->update_history = $updateHistory;



        $customer->update($request->all());



        if ($customer->whatsAppVerification && $customer->whatsapp) {
            $this->sendWelcomeMessage($customer->id);
        }

        if ($customer) {
            return $this->apiResponse($customer, MessageConstants::UPDATE_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
    }

    /**
     * الدالة delete تقوم بحذف عميل معين بناءً على معرف العميل المقدم.
     * إذا لم يتم العثور على العميل، يتم إرجاع استجابة JSON تحتوي على رسالة بأن العميل غير موجود.
     * في حالة نجاح الحذف، يتم حذف العميل وإرجاع استجابة JSON تحتوي على رسالة بأن الحذف ناجح.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $customer = Customer::find($id);

        if (!$customer) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $customer->delete();

        if ($customer->project_id) {
            return $this->apiResponse(null, 'لا يمكن حذف زبون مرتبط بمشروع', 403);
        }

        if ($customer) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }

    /**
     * الدالة trashedCustomers تقوم بإرجاع قائمة بالعملاء المحذوفين.
     * تقوم بجلب بيانات العملاء المحذوفين وتضمين بعض العلاقات مثل الفئة والعملة والنوع.
     * إذا لم يتم العثور على بيانات للعملاء المحذوفين، يتم إرجاع استجابة JSON تحتوي على رسالة بأنه لا توجد بيانات متاحة للتصدير.
     * في حالة وجود بيانات، يتم إرجاع استجابة JSON تحتوي على قائمة العملاء المحذوفين.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedCustomers(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code');
        $searchName = $request->input('name');
        $searchCategory = $request->input('category');
        $searchCurrency = $request->input('currency');
        $searchPriceType = $request->input('price_type');
        $branchId = $request->input('branch_id');


        $query = Customer::with([
            'category' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'city' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'priceType' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        if (!empty($searchCode) || !empty($searchName) || !empty($searchCategory) || !empty($searchCurrency) || !empty($searchPriceType) || !empty($branchId)) {
            $query->where(function ($q) use ($searchCode, $searchName, $searchCategory, $searchCurrency, $searchPriceType, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchName)) {
                    $q->where('name', 'like', '%' . $searchName . '%');
                }
                if (!empty($searchCategory)) {
                    $q->whereHas('category', function ($query) use ($searchCategory) {
                        $query->where('name', 'like', '%' . $searchCategory . '%');
                    });
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
                if (!empty($searchPriceType)) {
                    $q->whereHas('priceType', function ($query) use ($searchPriceType) {
                        $query->where('name', 'like', '%' . $searchPriceType . '%');
                    });
                }
            });
        }

        $customers = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($customers, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * الدالة restore تقوم بإستعادة عميل محذوف بناءً على معرف العميل المقدم.
     * تقوم بالبحث عن العميل المحذوف وإعادته إلى الحالة الأصلية.
     * إذا لم يتم العثور على العميل، يتم إرجاع استجابة JSON تحتوي على رسالة بأن العميل غير موجود.
     * في حالة نجاح إستعادة العميل، يتم إرجاع استجابة JSON تحتوي على العميل المستعاد.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $customer = Customer::withTrashed()->find($id);

        if (!$customer) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $customer->restore();

        return $this->apiResponse($customer, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * الدالة forceDelete تقوم بحذف عميل نهائياً بشكل دائم بناءً على معرف العميل المقدم.
     * تقوم بالبحث عن العميل، حتى لو كان محذوفاً، ثم تقوم بحذفه نهائياً بشكل دائم.
     * إذا لم يتم العثور على العميل، يتم إرجاع استجابة JSON تحتوي على رسالة بأن العميل غير موجود.
     * في حالة نجاح حذف العميل بشكل دائم، يتم إرجاع استجابة JSON تحتوي على رسالة بأن الحذف بشكل دائم ناجح.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $customer = Customer::withTrashed()->find($id);

        if (!$customer) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }


        try {
            $customer->forceDelete();
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        } catch (\Illuminate\Database\QueryException $e) {
            // Check for integrity constraint violation (foreign key constraint)
            if ($e->getCode() == '23000') {
                return $this->apiResponse(null, 'لا يمكن حذف هذا الزبون لأنه قد تمت الإشارة اليه بواسطة سجلات أخرى.', 400);
            }
            // Handle other query exceptions
            return $this->apiResponse(null, 'حدث خطأ في قاعدة البيانات.', 400);
        } catch (\Exception $e) {
            // Handle general exceptions
            return $this->apiResponse(null, 'حدث خطأ غير متوقع.', 400);
        }
    }

    /**
     * الدالة export تقوم بتصدير بيانات العملاء المطابقة للمعايير المحددة إلى ملف Excel.
     * تقوم بتلقي معايير البحث من الطلب وفرز البيانات وفقًا لهذه المعايير.
     * إذا لم يتم العثور على بيانات تتوافق مع المعايير، يتم إرجاع استجابة JSON تحتوي على رسالة بأنه لا توجد بيانات متاحة للتصدير.
     * في حالة وجود بيانات، يتم تصديرها إلى ملف Excel باستخدام مصدر بيانات من فئة CustomersExport وإرجاع الملف كاستجابة.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function export(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $searchCode = $request->input('code');
        $searchName = $request->input('name');
        $searchCategory = $request->input('category');
        $searchCurrency = $request->input('currency');
        $searchPriceType = $request->input('price_type');
        $branchId = $request->input('branch_id');

        $query = Customer::with([
            'category' => function ($query) {
                $query->select('id', 'name', 'code');
            },
            'currency' => function ($query) {
                $query->select('id', 'name');
            },
            'city' => function ($query) {
                $query->select('id', 'name');
            },
            'priceType' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        if (!empty($searchCode) || !empty($searchName) || !empty($searchCategory) || !empty($searchCurrency) || !empty($searchPriceType) || !empty($branchId)) {
            $query->where(function ($q) use ($searchCode, $searchName, $searchCategory, $searchCurrency, $searchPriceType, $branchId) {
                if (!empty($branchId)) {
                    $q->where('branch_id', $branchId);
                    }
                if (!empty($searchCode)) {
                    $q->where('code', 'like', '%' . $searchCode . '%');
                }
                if (!empty($searchName)) {
                    $q->where('name', 'like', '%' . $searchName . '%');
                }
                if (!empty($searchCategory)) {
                    $q->whereHas('category', function ($query) use ($searchCategory) {
                        $query->where('name', 'like', '%' . $searchCategory . '%');
                    });
                }
                if (!empty($searchCurrency)) {
                    $q->whereHas('currency', function ($query) use ($searchCurrency) {
                        $query->where('name', 'like', '%' . $searchCurrency . '%');
                    });
                }
                if (!empty($searchPriceType)) {
                    $q->whereHas('priceType', function ($query) use ($searchPriceType) {
                        $query->where('name', 'like', '%' . $searchPriceType . '%');
                    });
                }
            });
        }

        $customers = $query->get()->toArray();

        return Excel::download(new CustomersExport($customers), 'customers_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * الدالة import تقوم بإستيراد بيانات العملاء من ملف Excel.
     * تقوم بتلقي ملف العملاء المحمل من الطلب واستخدامه كمصدر بيانات للاستيراد.
     * في حالة نجاح الاستيراد، يتم إرجاع استجابة JSON تحتوي على رسالة بأن الاستيراد تم بنجاح.
     * في حالة حدوث أي خطأ أثناء الاستيراد، يتم التعامل مع الخطأ وإرجاع استجابة JSON تحتوي على رسالة الخطأ.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function import(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'customers' => 'required|file|mimes:xls,xlsx,csv|max:2048',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $file = $request->file('customers');

        DB::beginTransaction();

        try {
            Excel::import(new CustomersImport, $file);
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
