<?php

namespace App\Http\Controllers\Api;

use App\Constants\FileTypeConstants;
use App\Constants\MessageConstants;
use App\Models\Project;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Mail\ProjectOrderMail;
use App\Models\Category;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\Guide;
use App\Models\pdfForm;
use App\Models\PdfFormA6;
use App\Models\ProjectFile;
use App\Models\ProjectOrder;
use App\Models\ProjectOrderProduct;
use App\Models\ProjectProduct;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use App\Traits\FileUploadTrait;
use App\Traits\InvoicesTrait;
use App\Traits\NotificationsTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Exception;
use Illuminate\Support\Facades\Mail;



class ProjectOrderController extends Controller
{
    use ApiResponseTrait, InvoicesTrait, FileUploadTrait, ServicesTrait, resourceDataTrait, NotificationsTrait;
    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Project Orders View Project Orders', ['only' => ['index']]);
        $this->middleware('permission:Project Orders View Project Order By ID', ['only' => ['show']]);
        $this->middleware('permission:Project Orders Add Project Order', ['only' => ['store']]);
        $this->middleware('permission:Project Orders Edit Project Order', ['only' => ['update']]);
        $this->middleware('permission:Project Orders Edit Project Order|Project Orders Add Project Order', ['only' => ['resourceData', 'viewProducts']]);
        $this->middleware('permission:Project Orders Archive Project Order', ['only' => ['delete']]);
        $this->middleware('permission:Project Orders View Archived Project Orders', ['only' => ['trashedProjectOrders']]);
        $this->middleware('permission:Project Orders Restore Project Order', ['only' => ['restore']]);
        $this->middleware('permission:Project Orders Delete Project Order', ['only' => ['forceDelete']]);
        $this->middleware('permission:Project Orders Pricing', ['only' => ['getUnpricedProjectOrders']]);
        $this->middleware('permission:Project Orders Email Project Order', ['only' => ['email']]);
        $this->middleware('permission:Project Orders PDF Project Order', ['only' => ['downloadPDF']]);
        $this->middleware('permission:Project Orders WhatsApp Project Order', ['only' => ['whatsApp']]);
    }

    public function index(Request $request)
    {
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchProjectCode = $request->input('project_code');
        $searchProject = $request->input('project_name');

        $query = ProjectOrder::with([
            'project' => function ($query) {
                $query->select('id', 'name', 'code');
            }
        ]);

        $query->where(function ($q) use ($searchCode, $searchDate, $searchProjectCode, $searchProject) {
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%');
            }
            if (!empty($searchProjectCode)) {
                $q->whereHas('project', function ($query) use ($searchProjectCode) {
                    $query->where('code', 'like', '%' . $searchProjectCode . '%');
                });
            }
            if (!empty($searchProject)) {
                $q->whereHas('project', function ($query) use ($searchProject) {
                    $query->where('name', 'like', '%' . $searchProject . '%');
                });
            }
        });

        $projectOrders = $query->paginate(50);

        return $this->apiResponse($projectOrders, MessageConstants::INDEX_SUCCESS, 200);
    }


    public function resourceData()
    {
        $guides = Guide::with([
            'customer' => function ($query) {
                $query->select('id', 'name');
            },
            'supplier' => function ($query) {
                $query->select('id', 'name');
            },
        ])->get();

        $categories = Category::get();

        $projects = Project::where('is_approved', false)->get();

        // جلب جميع العملات من قاعدة البيانات
        $currencies = Currency::get();

        // مصفوفة لتخزين بيانات أسعار الصرف مع العملات
        $exchanges = [];
        foreach ($currencies as $currency) {
            // جلب آخر قيمة صرف مرتبطة بالعملة
            $exchange = Exchange::where('currency_id', $currency->id)
                ->select('value') // تحديد العمود المطلوب
                ->latest() // ترتيب النتائج من الأحدث إلى الأقدم
                ->first(); // جلب أول نتيجة

            // التحقق إذا كان هناك قيمة صرف للعملة
            if ($exchange) {
                $exchanges[] = [
                    "exchange" => $exchange->value, // قيمة الصرف
                    "currency_name" => $currency->name, // اسم العملة
                    "currency_id" => $currency->id, // معرف العملة
                ];
            }
        }

        $data = [
            'guides' => $guides,
            'categories' => $categories,
            'projects' => $projects,
            'currencies' => $currencies,
            'exchanges' => $exchanges,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200); // إرجاع البيانات بنجاح
    }


    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'note' => 'nullable',
            'project_id' => 'required|exists:projects,id',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'], // يسمح بالأرقام الصحيحة والأعداد العشرية مع حتى ثلاثة أماكن عشرية
            'products.*.note' => 'nullable|string|max:255',
            'exchanges' => 'required|array', // قائمة أسعار الصرف مطلوبة
            'exchanges.*.currency_id' => [
                'required',
                'exists:currencies,id',
                function ($attribute, $value, $fail) {
                    // التحقق من أن العملة ليست افتراضية
                    $defaultCurrency = Currency::where('id', $value)->where('is_default', true)->first();
                    if ($defaultCurrency) {
                        $fail('لا يمكن إضافة إيصال لعملة افتراضية!');
                        return;
                    }
                }
            ],
            'exchanges.*.exchange' => 'required|numeric', // قيمة سعر الصرف مطلوبة

        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400); // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
        }
        // بدء معاملة قاعدة البيانات
        DB::beginTransaction();
        
        try {

            // إعداد بيانات المشروع
            $requestData = $request->all();
            $requestData['created_by'] = auth()->user()->id;

            // إنشاء المشروع
            $projectOrder = ProjectOrder::create($requestData);

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $projectOrder->id, 'ProjectOrder');

            // إضافة المنتجات المرتبطة بالمشروع
            $products = $request->input('products');
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'project_order_id' => $projectOrder->id,
                    'product_id' => $product['product_id'],
                    'quantity' => $product['quantity'],
                    'note' => $product['note'],
                ];
            }

            ProjectOrderProduct::insert($productsData);

            $this->ProjectOrderPDF($projectOrder->id, 'store');



            $this->handleProjectOrderNotifications($projectOrder, 'store');

            DB::commit();
            return $this->apiResponse($projectOrder, MessageConstants::STORE_SUCCESS, 201); // إرجاع استجابة نجاح بعد إنشاء الطلب بنجاح
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    public function show($id)
    {
        $projectOrder = ProjectOrder::with([
            'project' => function ($query) {
                $query->select('id', 'name', 'code'); // تحديد البيانات المطلوبة للمشرف
            },
            'convertedToOffer',
            'pricingLog.user',
            'exchanges', // جلب أسعار الصرف المرتبطة
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name'); // تحديد البيانات المطلوبة لمنشئ المشروع
            },
        ])->find($id);

        // التحقق من وجود المشروع
        if (!$projectOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة عدم العثور
        }

        // معالجة بيانات أسعار الصرف
        $exchanges = $projectOrder->exchanges;
        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id); // جلب اسم العملة
            $exchange['currency_name'] = $currency->name; // إضافة اسم العملة إلى بيانات الصرف
            unset($exchange['id']); // إزالة الحقول غير الضرورية
            unset($exchange['invoicesable_type']);
            unset($exchange['invoicesable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        // جلب المنتجات المرتبطة بالمشروع
        $products = $projectOrder->products()
            ->select('products.id', 'products.name', 'products.unit_id', 'products.currency_id') // الأعمدة المطلوبة
            ->with([
                'unit:id,name', // جلب بيانات الوحدة
                'category:id,name', // جلب بيانات الفئة
                'price', // جلب بيانات السعر
                'currency:id,name,is_default', // جلب بيانات العملة المرتبطة
            ])
            ->paginate(50); // تقسيم النتائج إلى صفحات

        // إضافة المنتجات إلى بيانات المشروع
        $projectOrder['products'] = $products;

        // إرجاع استجابة تحتوي على تفاصيل المشروع
        return $this->apiResponse($projectOrder, MessageConstants::SHOW_SUCCESS, 200);
    }



    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'note' => 'nullable',
            'project_id' => 'required|exists:projects,id',
            'products' => 'required|array',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,3})?$/'], // يسمح بالأرقام الصحيحة والأعداد العشرية مع حتى ثلاثة أماكن عشرية
            'products.*.note' => 'nullable|string|max:255',
            'exchanges' => 'required|array', // قائمة أسعار الصرف مطلوبة
            'exchanges.*.currency_id' => [
                'required',
                'exists:currencies,id',
                function ($attribute, $value, $fail) {
                    // التحقق من أن العملة ليست افتراضية
                    $defaultCurrency = Currency::where('id', $value)->where('is_default', true)->first();
                    if ($defaultCurrency) {
                        $fail('لا يمكن إضافة إيصال لعملة افتراضية!');
                        return;
                    }
                }
            ],
            'exchanges.*.exchange' => 'required|numeric', // قيمة سعر الصرف مطلوبة

        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400); // إرجاع استجابة خطأ في حالة عدم صحة البيانات المدخلة
        }
        $projectOrder = ProjectOrder::find($id);
        
        // بدء معاملة قاعدة البيانات
        DB::beginTransaction();
        try {
            $updateHistory = $projectOrder->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $projectOrder->update_history = $updateHistory;



            $projectOrder->update($request->all()); // تحديث بيانات الطلب

            // حذف المنتجات القديمة
            $projectOrder->products()->detach();

            $products = $request->input('products');
            $productsData = [];
            foreach ($products as $product) {
                $productsData[] = [
                    'project_order_id' => $projectOrder->id,
                    'product_id' => $product['product_id'],
                    'quantity' => $product['quantity'],
                    'note' => $product['note'],
                ];
            }
            ProjectOrderProduct::insert($productsData);
            
            $this->ProjectOrderPDF($projectOrder->id, 'update');

            $this->handleProjectOrderNotifications($projectOrder, 'update');

            // إنهاء المعاملة بنجاح
            DB::commit();
            return $this->apiResponse($projectOrder, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    public function delete($id)
    {
        $projectOrder = ProjectOrder::find($id);

        if (!$projectOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }


        $projectOrder->delete(); // حذف الطلب

        $this->handleProjectOrderNotifications($projectOrder, 'archive');

        if ($projectOrder) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب بنجاح
        }
    }

    public function trashedProjectOrders(Request $request)
    {
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchProjectCode = $request->input('project_code');
        $searchProject = $request->input('project_name');

        $query = ProjectOrder::with([
            'project' => function ($query) {
                $query->select('id', 'name', 'code');
            }
        ]);

        $query->where(function ($q) use ($searchCode, $searchDate, $searchProjectCode, $searchProject) {
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%');
            }
            if (!empty($searchProjectCode)) {
                $q->whereHas('project', function ($query) use ($searchProjectCode) {
                    $query->where('code', 'like', '%' . $searchProjectCode . '%');
                });
            }
            if (!empty($searchProject)) {
                $q->whereHas('project', function ($query) use ($searchProject) {
                    $query->where('name', 'like', '%' . $searchProject . '%');
                });
            }
        });

        $projectOrders = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($projectOrders, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function restore($id)
    {
        $projectOrder = ProjectOrder::withTrashed()->find($id);

        if (!$projectOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $projectOrder->restore(); // استعادة الطلب المحذوف
        $this->handleProjectOrderNotifications($projectOrder, 'restore');

        return $this->apiResponse($projectOrder, MessageConstants::RESTORE_SUCCESS, 200); // إرجاع استجابة نجاح بعد استعادة الطلب بنجاح
    }


    public function forceDelete($id)
    {
        $projectOrder = ProjectOrder::withTrashed()->find($id);

        if (!$projectOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }
        $this->ProjectOrderPDF($projectOrder->id, 'forceDelete');

        $projectOrder->forceDelete(); // حذف الطلب نهائيًا
        $this->handleProjectOrderNotifications($projectOrder, 'delete');

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200); // إرجاع استجابة نجاح بعد حذف الطلب نهائيًا
    }

    public function email(Request $request, $id)
    {
        // التحقق من صحة البريد الإلكتروني للمستلمين
        $validator = Validator::make($request->all(), [
            'recipients' => 'required|array',
            'recipients.*' => 'email',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400); // إرجاع استجابة خطأ في حالة عدم صحة البريد الإلكتروني المدخل
        }

        $recipientEmails = $request->input('recipients');

        // استرجاع الطلب مع العلاقات المتصلة
        $projectOrder = ProjectOrder::with([
            'products',
            'exchanges',
        ])->find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$projectOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $projectOrder->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = \App\Models\Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $PdfForms = pdfForm::where('type', 'projectOrders')->where('status', 1)->get()->sortBy('index')->toArray();
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/project-order/details/' . $projectOrder->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'projectOrders')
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
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $projectOrder->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] != 'title' && $pdfFor['name'] != 'code') {
                        $filteredPdfForms[] = $pdfFor;
                    }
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

        // التحقق إذا كانت هناك أي تقاطع بين ال index لـ title و code

        $company = CompanySetting::first();

        $data = [
            'projectOrder' => $projectOrder,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];
        // التحقق مما إذا كانت البيانات موجودة
        if (!$data) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        // إرسال بريد إلكتروني لكل مستلم
        foreach ($recipientEmails as $recipient) {
            try {
                $user = auth()->user(); // Get the authenticated user
                $smtpUsername = $user->email;
                $smtpPassword = Crypt::decryptString($user->mailing_password);
                $mailable = new ProjectOrderMail($data, $smtpUsername, $smtpPassword, $user->email, $user->name);
                // return  $mailable;
                Mail::to($recipient)->queue($mailable);
            } catch (Exception $ex) {
                $message = $ex->getMessage();
                return $this->apiResponse(null, $message, 500);
            }
        }

        // إرجاع استجابة نجاح بعد إرسال البريد الإلكتروني بنجاح
        return $this->apiResponse(null, 'تم إرسال الطلب بنجاح', 200);
    }

    public function downloadPDF($id)
    {

        // استرجاع الطلب مع العلاقات المتصلة
        $projectOrder = ProjectOrder::with([
            'products',
            'exchanges',
            'project',
        ])->find($id);
        // return $projectOrder;

        // التحقق مما إذا كان الطلب موجودًا
        if (!$projectOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $projectOrder->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = \App\Models\Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $PdfForms = PdfForm::where('type', 'projectOrders')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'projectOrders')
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
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $projectOrder->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] != 'title' && $pdfFor['name'] != 'code') {
                        $filteredPdfForms[] = $pdfFor;
                    }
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

        // التحقق إذا كانت هناك أي تقاطع بين ال index لـ title و code

        $company = CompanySetting::first();

        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/projectOrder/details/' . $projectOrder->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);
        // return $projectOrder;
        $data = [
            'projectOrder' => $projectOrder,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];

        // التحقق مما إذا كانت البيانات موجودة
        if (!$data) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $html = view('pdf.projectOrder', $data)->render();
        $pdf = $this->pdf($html, 'projectOrder');
        return $pdf;
    }

    public function downloadPdfA6($id)
    {

        // استرجاع الطلب مع العلاقات المتصلة
        $projectOrder = ProjectOrder::with([
            'products',
            'exchanges',
        ])->find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$projectOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $projectOrder->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = \App\Models\Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $PdfForms = PdfFormA6::where('type', 'projectOrders')->where('status', 1)->get()->sortBy('index')->toArray();

        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfFormA6::where('type', 'projectOrders')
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
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $projectOrder->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] != 'title' && $pdfFor['name'] != 'code') {
                        $filteredPdfForms[] = $pdfFor;
                    }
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

        // التحقق إذا كانت هناك أي تقاطع بين ال index لـ title و code

        $company = CompanySetting::first();
        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/projectOrder/details/' . $projectOrder->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $data = [
            'projectOrder' => $projectOrder,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];

        // التحقق مما إذا كانت البيانات موجودة
        if (!$data) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        // عرض البيانات كـ HTML ثم تحويلها إلى PDF
        $html = view('pdf.A6_size.projectOrder', $data)->render();
        $pdf = $this->pdfA6($html, 'projectOrder');

        // إرجاع ملف PDF كاستجابة
        return $pdf;
    }

    public function whatsapp(Request $request, $id) {
        // استخراج بيانات المستلمين من الطلب
        $recipientsWhatsApp = $request->input('recipients');
        // استرجاع الطلب مع العلاقات المتصلة
        $projectOrder = ProjectOrder::with([
            'products',
            'exchanges',
        ])->find($id);

        // التحقق مما إذا كان الطلب موجودًا
        if (!$projectOrder) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        //انشاء ملف الpdf
        // تجميع المنتجات حسب معرف الوحدة وحساب الكمية الإجمالية لكل وحدة
        $unitCounts = $projectOrder->products->groupBy('unit_id')->map(function ($products, $unitId) {
            $unitName = \App\Models\Unit::find($unitId)->name; // افتراض أن اسم الوحدة مخزن في الحقل 'name'
            return [
                'name' => $unitName,
                'count' => $products->sum('pivot.quantity')
            ];
        });

        $PdfForms = PdfForm::where('type', 'projectOrders')->where('status', 1)->get()->sortBy('index')->toArray();


        // جلب الفورمات التي تطابق الشروط
        $titleCode_data = PdfForm::where('type', 'projectOrders')
        ->where('status', 1)
        ->where(function ($query) {
            $query->where('name', 'title')
                ->orWhere('name', 'code');
        })
        ->get();

        // التحقق إذا كانت هناك عناصر لـ title و code بنفس ال index
        $titleIndex = $titleCode_data->where('name', 'title')->pluck('index');
        $codeIndex = $titleCode_data->where('name', 'code')->pluck('index');

        $titleValue = $titleCode_data->where('name',
            'title'
        )->pluck('value');
        $codeValue = $titleCode_data->where('name', 'code')->pluck('value');

        $sumCodeTitle = null;
        if ($titleIndex->first() == $codeIndex->first()) {  // مقارنة أول قيمة لكل index
            // التحقق من وجود القيم قبل محاولة الوصول إليها
            if ($titleValue->isNotEmpty() && $codeValue->isNotEmpty()) {
                $sumCodeTitle = $titleValue[0] . ' ' . $codeValue[0] . ' : ' . $projectOrder->code;

                // بناء مصفوفة جديدة مع إزالة العناصر 'title' و 'code'
                $filteredPdfForms = [];

                foreach ($PdfForms as $pdfFor) {
                    if ($pdfFor['name'] != 'title' && $pdfFor['name'] != 'code'
                    ) {
                        $filteredPdfForms[] = $pdfFor;
                    }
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

        // التحقق إذا كانت هناك أي تقاطع بين ال index لـ title و code

        $company = CompanySetting::first();

        $qrCode = QrCode::size(75)->generate(env("WEB_URL") . '/invoices/projectOrder/details/' . $projectOrder->id);
        $qrCode = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrCode);

        $data = [
            'projectOrder' => $projectOrder,
            'qrCode' => $qrCode,
            'unitCounts' => $unitCounts,
            'selectedFields' => $PdfForms,
            'company' => $company,

        ];

        // التحقق مما إذا كانت البيانات موجودة
        if (!$data) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة خطأ في حالة عدم العثور على الطلب
        }

        $html = view('pdf.projectOrder', $data)->render();
        $pdf = $this->pdfForWhatsapp($html, 'projectOrder');
        // إرسال الفاتورة عبر واتساب
        return $this->sendWhatsApp(
            $projectOrder,
            $recipientsWhatsApp,
            'طلب توريد مواد مشروع رقم ' . ' ' . $projectOrder->code
            ,
            $pdf
        );
    }

    public function getUnpricedProjectOrders(Request $request)
    {
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchProjectCode = $request->input('project_code');
        $searchProject = $request->input('project_name');

        $query = ProjectOrder::whereDoesntHave('convertedToOffer')->with([
            'project' => function ($query) {
                $query->select('id', 'name', 'code');
            }
        ]);

        $query->where(function ($q) use ($searchCode, $searchDate, $searchProjectCode, $searchProject) {
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%');
            }
            if (!empty($searchProjectCode)) {
                $q->whereHas('project', function ($query) use ($searchProjectCode) {
                    $query->where('code', 'like', '%' . $searchProjectCode . '%');
                });
            }
            if (!empty($searchProject)) {
                $q->whereHas('project', function ($query) use ($searchProject) {
                    $query->where('name', 'like', '%' . $searchProject . '%');
                });
            }
        });

        $projectOrders = $query->paginate(50);

        return $this->apiResponse($projectOrders, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function viewProducts(Request $request)
    {
        $products = $this->getProducts($request);
        return $this->apiResponse($products, MessageConstants::INDEX_SUCCESS, 200);
    }

    
}
