<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Exports\GuidesExport;
use App\Http\Controllers\Controller;
use App\Imports\GuidesImport;
use App\Models\Customer;
use App\Models\Guide;
use App\Models\Supplier;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Facades\Excel;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\DB;

class GuideController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Guides View Guides', ['only' => ['index']]);
        $this->middleware('permission:Guides View Guide By ID', ['only' => ['show']]);
        $this->middleware('permission:Guides Add Guide', ['only' => ['store']]);
        $this->middleware('permission:Guides Edit Guide', ['only' => ['update']]);
        $this->middleware('permission:Guides Add Guide|Guides Edit Guide', ['only' => ['resourceData']]);
        $this->middleware('permission:Guides Archive Guide', ['only' => ['delete']]);
        $this->middleware('permission:Guides View Archived Guides', ['only' => ['trashedGuides']]);
        $this->middleware('permission:Guides Restore Guide', ['only' => ['restore']]);
        $this->middleware('permission:Guides Delete Guide', ['only' => ['forceDelete']]);
        $this->middleware('permission:Guides Export', ['only' => ['export']]);
        $this->middleware('permission:Guides Import', ['only' => ['import']]);
    }

    /**
     * الدالة index تسترجع قائمة الدلائل مع إمكانية تصفية النتائج بواسطة معايير البحث المقدمة في الطلب.
     * تقوم بجلب قائمة الدلائل مع بيانات العملاء والموردين المرتبطين بها والمستخدمين الذين أنشأوا الدلائل.
     * تقوم بتطبيق معايير البحث المقدمة في الطلب وتصفية النتائج بناءً عليها.
     * في حالة عدم العثور على نتائج، يتم إرجاع استجابة JSON تحتوي على رسالة بأنه لا توجد بيانات متاحة.
     * في حالة وجود نتائج، يتم إرجاع استجابة JSON تحتوي على قائمة الدلائل المطابقة للبحث.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $searchName = $request->input('name');
        $searchMobile = $request->input('mobile');
        $searchWhatsapp = $request->input('whatsapp');
        $searchEmail = $request->input('email');
        $searchCustomer = $request->input('customer');
        $searchSupplier = $request->input('supplier');

        $query = Guide::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ]);

        if (!empty($searchName) || !empty($searchMobile) || !empty($searchWhatsapp) || !empty($searchSupplier) || !empty($searchEmail) || !empty($searchCustomer)) {
            $query->where(function ($query) use ($searchName, $searchMobile, $searchWhatsapp, $searchSupplier, $searchEmail, $searchCustomer) {

                if (!empty($searchName)) {
                    $query->where('name', 'like', '%' . $searchName . '%');
                }



                if (!empty($searchMobile)) {
                    $query->where('mobile', 'like', '%' . $searchMobile . '%');
                }

                if (!empty($searchWhatsapp)) {
                    $query->where('whatsapp', 'like', '%' . $searchWhatsapp . '%');
                }

                if (!empty($searchEmail)) {
                    $query->where('email', 'like', '%' . $searchEmail . '%');
                }

                if (!empty($searchSupplier)) {
                    $query->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }

                if (!empty($searchCustomer)) {
                    $query->whereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%');
                    });
                }
            });
        }

        $guides = $query->paginate(50);

        return $this->apiResponse($guides, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * الدالة resourceData تسترجع بيانات موردين وعملاء لاستخدامها في صفحة إنشاء الدلائل.
     * تقوم بجلب بيانات العملاء والموردين وتقسيمها لتكون جزءًا من بيانات مصدر الموردين والعملاء.
     * في حالة نجاح العملية، يتم إرجاع استجابة JSON تحتوي على بيانات الموردين والعملاء.
     *
     * @return \Illuminate\Http\JsonResponse
     */

    public function resourceData()
    {
        $customers = Customer::get();
        $suppliers = Supplier::get();

        $data = [
            'customers' => $customers,
            'suppliers' => $suppliers,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * الدالة store تقوم بإنشاء دليل جديد بناءً على البيانات المقدمة في الطلب.
     * تقوم بتحقق من صحة البيانات المقدمة والتحقق من عدم تعارض قيم معرف العميل ومعرف المورد في الطلب.
     * تقوم بإنشاء الدليل الجديد وحفظه في قاعدة البيانات.
     * في حالة نجاح العملية، يتم إرجاع استجابة JSON تحتوي على الدليل المنشأ.
     * في حالة فشل العملية، يتم إرجاع استجابة JSON تحتوي على رسالة الخطأ التي حدثت.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'customer_id' => 'nullable|exists:customers,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'name' => 'required|max:255',
            'mobile' => 'nullable|string|max:255',
            'whatsapp' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255|unique:guides',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        if (!empty($request->input('supplier_id')) && !empty($request->input('customer_id'))) {
            return $this->apiResponse(null, 'لا يمكن أن يحتوي كل من مورد وزبون بنفس الوقت', 400);
        }

        $request['created_by'] = auth()->user()->id;

        if ($this->checkWhatsappNumber($request->whatsapp)['status'] != 'valid') {
            return $this->apiResponse(null, 'رقم whatsapp غير صالح', 400);
        }
        $guide = Guide::create($request->all());

        if ($guide) {
            return $this->apiResponse($guide, MessageConstants::STORE_SUCCESS, 200);
        }

        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
    }

    /**
     * الدالة show تقوم بجلب بيانات دليل معين بناءً على الرقم المعرفي الممرر إليها.
     * تقوم بجلب بيانات الدليل مع تفاصيل العميل والمورد المرتبطين به، بالإضافة إلى بيانات الشخص الذي أنشأ الدليل.
     * إذا لم يتم العثور على الدليل المطلوب باستخدام الرقم الممرر، يتم إرجاع رسالة خطأ.
     * في حالة نجاح البحث، يتم إرجاع بيانات الدليل برسالة نجاح.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $guide = Guide::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ])->find($id);

        if (!$guide) {
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        }

        return $this->apiResponse($guide, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * الدالة update تقوم بتحديث بيانات دليل معين بناءً على الرقم المعرفي الممرر إليها.
     * تقوم بالتحقق من صحة البيانات المرسلة في الطلب باستخدام المحددات المعطاة.
     * في حالة عدم صحة البيانات المرسلة، يتم إرجاع رسالة خطأ توضح الأخطاء.
     * تقوم بالتحقق من عدم تعارض القيم بين معرف العميل ومعرف المورد في الحالة التي تحمل قيمتين.
     * تقوم بجلب الدليل المراد تحديثه من قاعدة البيانات باستخدام الرقم المعرفي.
     * إذا لم يتم العثور على الدليل المطلوب، يتم إرجاع رسالة خطأ.
     * تقوم بتحديث بيانات الدليل بالبيانات المرسلة في الطلب.
     * تقوم بتسجيل سجل التحديث مع القيمة الجديدة للحقل المحدث.
     * في حالة نجاح التحديث، يتم إرجاع بيانات الدليل المحدث برسالة نجاح.
     * في حالة فشل التحديث، يتم إرجاع رسالة خطأ.
     *
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'customer_id' => 'nullable|exists:customers,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'name' => 'required|max:255',
            'mobile' => 'nullable|string|max:255',
            'whatsapp' => 'nullable|string|max:255',
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('guides')->ignore($id),
            ],
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        if (!empty($request->input('supplier_id')) && !empty($request->input('customer_id'))) {
            return $this->apiResponse(null, 'Both supplier_id and customer_id cannot have values at the same time', 400);
        }
        if ($this->checkWhatsappNumber($request->whatsapp)['status'] != 'valid') {
            return $this->apiResponse(null, 'رقم whatsapp غير صالح', 400);
        }

        $guide = Guide::find($id);

        if (!$guide) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $updateHistory = $guide->update_history ?? [];

        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];

        $guide->update_history = $updateHistory;

        if ($request->has('supplier_id')) {
            $guide->customer_id = null;
        } elseif ($request->has('customer_id')) {
            $guide->supplier_id = null;
        }

        $guide->update($request->all());

        if ($guide) {
            return $this->apiResponse($guide, MessageConstants::UPDATE_SUCCESS, 200);
        }

        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
    }

    /**
     * الدالة delete تقوم بحذف دليل محدد باستخدام الرقم المعرفي الممرر إليها.
     * تقوم بالبحث عن الدليل المطلوب باستخدام الرقم المعرفي.
     * إذا تم العثور على الدليل، يتم حذفه من قاعدة البيانات.
     * في حالة نجاح العملية، يتم إرجاع رسالة نجاح.
     * في حالة عدم العثور على الدليل، يتم إرجاع رسالة خطأ.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $guide = Guide::find($id);

        if (!$guide) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $guide->delete();

        if ($guide) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }

    /**
     * الدالة trashedGuides تقوم باسترجاع جميع الدلائل المحذوفة من قاعدة البيانات.
     * تقوم بجلب الدلائل المحذوفة مع العلاقات المرتبطة بها مثل العميل والمورد والمستخدم الذي أنشأ الدليل.
     * يتم استرجاع الدلائل المحذوفة بتقسيمها إلى صفحات مع حجم الصفحة المحدد.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedGuides(Request $request)
    {
        $searchName = $request->input('name');
        $searchMobile = $request->input('mobile');
        $searchWhatsapp = $request->input('whatsapp');
        $searchEmail = $request->input('email');
        $searchCustomer = $request->input('customer');
        $searchSupplier = $request->input('supplier');

        $query = Guide::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ]);

        if (!empty($searchName) || !empty($searchMobile) || !empty($searchWhatsapp) || !empty($searchSupplier) || !empty($searchEmail) || !empty($searchCustomer)) {
            $query->where(function ($query) use ($searchName, $searchMobile, $searchWhatsapp, $searchSupplier, $searchEmail, $searchCustomer) {

                if (!empty($searchName)) {
                    $query->where('name', 'like', '%' . $searchName . '%');
                }

                if (!empty($searchMobile)) {
                    $query->where('mobile', 'like', '%' . $searchMobile . '%');
                }

                if (!empty($searchWhatsapp)) {
                    $query->where('whatsapp', 'like', '%' . $searchWhatsapp . '%');
                }

                if (!empty($searchEmail)) {
                    $query->where('email', 'like', '%' . $searchEmail . '%');
                }

                if (!empty($searchSupplier)) {
                    $query->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }

                if (!empty($searchCustomer)) {
                    $query->whereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%');
                    });
                }
            });
        }

        $guides = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($guides, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * الدالة restore تستعيد دليل محذوف من قاعدة البيانات.
     * تقوم بجلب الدليل المحذوف مع جميع البيانات المرتبطة به.
     * في حالة عدم وجود الدليل المحذوف، يتم إرجاع رسالة الخطأ.
     * في حالة نجاح عملية استعادة الدليل، يتم إرجاع رسالة النجاح مع الدليل المستعاد.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $guide = Guide::withTrashed()->find($id);

        if (!$guide) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $guide->restore();

        return $this->apiResponse($guide, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * الدالة forceDelete تقوم بحذف دليل نهائياً من قاعدة البيانات.
     * تقوم بالبحث عن الدليل سواء كان محذوفًا أو لا.
     * في حالة عدم وجود الدليل، يتم إرجاع رسالة الخطأ.
     * في حالة نجاح عملية حذف الدليل، يتم إرجاع رسالة النجاح.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $guide = Guide::withTrashed()->find($id);

        if (!$guide) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $guide->forceDelete();

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

    /**
     * الدالة export تقوم بتصدير بيانات الدلائل من قاعدة البيانات إلى ملف Excel.
     * تقوم بتطبيق معايير البحث المقدمة في الطلب إذا تم تحديدها.
     * في حالة عدم وجود بيانات للتصدير، يتم إرجاع رسالة الخطأ.
     * في حالة نجاح التصدير، يتم إرجاع الملف Excel كاستجابة.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function export(Request $request)
    {
        $searchName = $request->input('name');
        $searchMobile = $request->input('mobile');
        $searchWhatsapp = $request->input('whatsapp');
        $searchEmail = $request->input('email');
        $searchCustomer = $request->input('customer');
        $searchSupplier = $request->input('supplier');

        $query = Guide::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            }
        ]);

        if (!empty($searchName) || !empty($searchMobile) || !empty($searchWhatsapp) || !empty($searchSupplier) || !empty($searchEmail) || !empty($searchCustomer)) {
            $query->where(function ($query) use ($searchName, $searchMobile, $searchWhatsapp, $searchSupplier, $searchEmail, $searchCustomer) {

                if (!empty($searchName)) {
                    $query->where('name', 'like', '%' . $searchName . '%');
                }

                if (!empty($searchMobile)) {
                    $query->where('mobile', 'like', '%' . $searchMobile . '%');
                }

                if (!empty($searchWhatsapp)) {
                    $query->where('whatsapp', 'like', '%' . $searchWhatsapp . '%');
                }

                if (!empty($searchEmail)) {
                    $query->where('email', 'like', '%' . $searchEmail . '%');
                }

                if (!empty($searchSupplier)) {
                    $query->whereHas('supplier', function ($query) use ($searchSupplier) {
                        $query->where('name', 'like', '%' . $searchSupplier . '%');
                    });
                }

                if (!empty($searchCustomer)) {
                    $query->whereHas('customer', function ($query) use ($searchCustomer) {
                        $query->where('name', 'like', '%' . $searchCustomer . '%');
                    });
                }
            });
        }

        $guides = $query->get();

        return Excel::download(new GuidesExport($guides), 'guides_' . now()->format('Y-m-d_H-i-s') . '.xlsx');
    }

    /**
     * الدالة import تقوم باستيراد بيانات الدلائل من ملف Excel إلى قاعدة البيانات.
     * تقوم بمعالجة الملف المستورد واستخراج البيانات منه.
     * في حالة نجاح الاستيراد، يتم إرجاع رسالة النجاح.
     * في حالة فشل الاستيراد، يتم إرجاع رسالة الخطأ التي حدثت.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function import(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'guides' => 'required|file|mimes:xls,xlsx,csv|max:2048',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $file = $request->file('guides');

        DB::beginTransaction();

        try {
            Excel::import(new GuidesImport(), $file);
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
