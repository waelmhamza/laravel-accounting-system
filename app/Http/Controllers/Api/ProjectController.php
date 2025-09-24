<?php

namespace App\Http\Controllers\Api;

use App\Constants\FileTypeConstants;
use App\Constants\MessageConstants;
use App\Constants\ProjectStepCompletionConstans;
use App\Models\Project;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Jobs\BroadcastProjectStepCheckingJob;
use App\Jobs\CancelStepJob;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Exchange;
use App\Models\ProjectEvaluation;
use App\Models\ProjectFile;
use App\Models\ProjectProblem;
use App\Models\ProjectProduct;
use App\Models\ProjectStep;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use App\Traits\FileUploadTrait;
use App\Traits\InvoicesTrait;
use App\Traits\resourceDataTrait;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ProjectController extends Controller
{
    use ApiResponseTrait, InvoicesTrait, FileUploadTrait, resourceDataTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Projects View Projects', ['only' => ['index']]);
        $this->middleware('permission:Projects View Project By ID', ['only' => ['show']]);
        $this->middleware('permission:Projects Add Project', ['only' => ['store']]);
        $this->middleware('permission:Projects Edit Project', ['only' => ['update', 'modifyProblems']]);
        $this->middleware('permission:Projects Edit Project|Projects Add Project', ['only' => ['resourceData']]);
        $this->middleware('permission:Projects Delete Project', ['only' => ['delete']]);
        $this->middleware('permission:Projects Evaluate Project', ['only' => ['evaluateProject']]);
    }

    /**
     * عرض قائمة المشاريع
     * 
     * تقوم هذه الدالة بجلب قائمة المشاريع مع إمكانية البحث باستخدام عدة معايير مثل الكود، 
     * التاريخ، اسم المشرف، أو العملة المرتبطة بالمشروع.
     * 
     * @param \Illuminate\Http\Request $request الطلب الذي يحتوي على معايير البحث.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على قائمة المشاريع أو رسالة نجاح.
     */
    public function index(Request $request)
    {
        // الحصول على معايير البحث من الطلب
        $searchCode = $request->input('code'); // البحث باستخدام الكود
        $searchDate = $request->input('date'); // البحث باستخدام التاريخ
        $searchSupervisor = $request->input('supervisor'); // البحث باستخدام اسم المشرف
        $searchCurrency = $request->input('currency'); // البحث باستخدام اسم العملة

        // إنشاء استعلام لجلب المشاريع مع العلاقات المرتبطة
        $query = Project::with([
            'supervisor' => function ($query) {
                $query->select('id', 'first_name', 'last_name'); // جلب اسم المشرف فقط
            },
            'currency', // جلب بيانات العملة المرتبطة بالمشروع
            'evaluations.user', // التقييمات
            'orders.convertedToOffer', 
        ]);

        // تطبيق شروط البحث إذا كانت موجودة
        $query->where(function ($q) use ($searchCode, $searchDate, $searchSupervisor, $searchCurrency) {
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث بالكود
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بالتاريخ
            }
            if (!empty($searchSupervisor)) {
                // البحث بالمشرف
                $q->whereHas('supervisor', function ($query) use ($searchSupervisor) {
                    $query->where('name', 'like', '%' . $searchSupervisor . '%');
                });
            }
            if (!empty($searchCurrency)) {
                // البحث بالعملة
                $q->whereHas('currency', function ($query) use ($searchCurrency) {
                    $query->where('name', 'like', '%' . $searchCurrency . '%');
                });
            }
        });

        // تنفيذ الاستعلام مع تقسيم النتائج إلى صفحات (50 عنصر لكل صفحة)
        $projects = $query->paginate(50);

        // إرجاع استجابة تحتوي على قائمة المشاريع
        return $this->apiResponse($projects, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * جلب بيانات الموارد المساعدة للمشروع
     * 
     * تقوم هذه الدالة بجلب قائمة العملات مع أسعار الصرف الأخيرة، بالإضافة إلى قائمة المستخدمين 
     * الذين لا يملكون دور "Admin".
     * 
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على بيانات العملات، أسعار الصرف، وقائمة المستخدمين.
     */
    public function resourceData()
    {
        // جلب جميع العملات من قاعدة البيانات
        $currencies = Currency::get();

        // جلب جميع التصنيفات من قاعدة البيانات
        $categories = Category::get();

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

        // جلب جميع المستخدمين الذين ليس لديهم دور "Admin"
        $users = User::whereDoesntHave('roles', function ($query) {
            $query->where('name', '=', 'Admin'); // استبعاد المستخدمين الذين لديهم دور "Admin"
        })->get();

        // إعداد البيانات للإرجاع
        $data = [
            'currencies' => $currencies, // قائمة العملات
            'categories' => $categories, // قائمة التصنيفات
            'exchanges' => $exchanges, // أسعار الصرف مع العملات
            'users' => $users, // قائمة المستخدمين
        ];

        // إرجاع الاستجابة مع البيانات ورسالة النجاح
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }


    /**
     * إنشاء مشروع جديد
     * 
     * تقوم هذه الدالة بإنشاء مشروع جديد مع إدراج المنتجات المرتبطة به، الملفات، 
     * وأسعار الصرف. يتم التحقق من صحة البيانات المدخلة قبل الحفظ لضمان اتساق البيانات.
     * 
     * @param \Illuminate\Http\Request $request الطلب الذي يحتوي على بيانات المشروع.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على بيانات المشروع الجديد أو رسالة خطأ.
     */
    public function store(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255', // اسم المشروع مطلوب
            'supervisor_type' => 'required|in:1,2', // نوع المشرف مطلوب
            'start_date' => 'nullable|date', // تاريخ البدء اختياري
            'end_date' => 'nullable|date', // تاريخ الانتهاء اختياري
            'description' => 'nullable|string', // وصف المشروع اختياري
            'note' => 'nullable|string', // ملاحظات المشروع اختيارية
            'cost' => 'nullable|numeric|between:1,99999999999999.999', // التكلفة اختيارية وتدعم القيم الرقمية الكبيرة
            'cost_name' => 'nullable|string|max:255', // اسم التكلفة اختياري
            'execution_duration' => 'nullable|string|max:255', // مدة التنفيذ اختيارية
            'workshop_type' => 'nullable|string|max:255', // نوع الورشة اختياري
            'workshop_responsible_name' => 'nullable|string|max:255', // اسم مسؤول الورشة اختياري
            'workshop_phone' => 'nullable|string|max:255', // رقم هاتف الورشة اختياري
            'supervisor_id' => 'required|exists:users,id', // المشرف يجب أن يكون معرفًا صالحًا
            'currency_id' => 'required|exists:currencies,id', // العملة مطلوبة ويجب أن تكون معرفًا صالحًا
            'files' => 'nullable|array', // الملفات اختيارية
            'files.*.file' => 'mimes:jpeg,png,gif,svg,jpg,mp4,avi,mov,pdf,doc,docx,xls,xlsx,csv,xml,ppt,pptx,dwg,dxf', // أنواع الملفات المسموح بها
            'files.*.kind' => 'required|in:1,2', // نوع الملف مطلوب
            'files.*.note' => 'nullable|string|max:255', // ملاحظات الملف اختيارية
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

        // إذا فشل التحقق من صحة البيانات، يتم إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // بدء معاملة قاعدة البيانات
        DB::beginTransaction();

        try {
            // إعداد بيانات المشروع
            $requestData = $request->all();
            $requestData['created_by'] = auth()->user()->id;

            // إنشاء المشروع
            $project = Project::create($requestData);

            // معالجة أسعار الصرف
            $this->handleExchanges($request, $project->id, 'Project');

            // معالجة الملفات إذا وجدت
            $filesData = [];
            if ($request->has('files')) {
                foreach ($request['files'] as $fileEntry) {
                    $file = $fileEntry['file']; // الملف
                    $kind = $fileEntry['kind']; // نوع الملف
                    $note = $fileEntry['note']; // ملاحظات الملف

                    $path = null;
                    $type = null;

                    $extension = $file->getClientOriginalExtension();
                    $originalName = $file->getClientOriginalName();
                    $code = $project->code;
                    $date = date('Y.m.d_His');

                    $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                    if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                        $path = $file->storeAs('Project-File', $newName, 'images'); // تخزين الصور
                        $type = FileTypeConstants::FILE_TYPE_IMAGE;
                    } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {
                        $path = $file->storeAs('Project-File', $newName, 'videos'); // تخزين الفيديوهات
                        $type = FileTypeConstants::FILE_TYPE_VIDEO;
                    } elseif (in_array($extension, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'xml', 'ppt', 'pptx', 'dwg', 'dxf'])) {
                        $path = $file->storeAs('Project-File', $newName, 'files'); // تخزين المستندات
                        $type = FileTypeConstants::FILE_TYPE_FILE;
                    }

                    $filesData[] = [
                        'file' => $path,
                        'type' => $type,
                        'kind' => $kind,
                        'note' => $note,
                        'project_id' => $project->id,
                    ];
                }
                ProjectFile::insert($filesData);
            }

            // تأكيد المعاملة
            DB::commit();

            // إرجاع استجابة نجاح مع بيانات المشروع
            return $this->apiResponse($project, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            // التراجع عن المعاملة إذا حدث خطأ
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * عرض تفاصيل المشروع
     * 
     * تقوم هذه الدالة بجلب تفاصيل المشروع المحدد باستخدام معرفه. 
     * يتم تضمين البيانات المرتبطة مثل المشرف، العملة، الملفات، أسعار الصرف، والمنتجات.
     * 
     * @param int $id معرف المشروع المراد عرضه.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على تفاصيل المشروع أو رسالة خطأ إذا لم يتم العثور عليه.
     */
    public function show($id)
    {
        // جلب المشروع مع البيانات المرتبطة
        $project = Project::with([
            'supervisor' => function ($query) {
                $query->select('id', 'first_name', 'last_name'); // تحديد البيانات المطلوبة للمشرف
            },
            'currency' => function ($query) {
                $query->select('id', 'name', 'type'); // تحديد البيانات المطلوبة للعملة
            },
            'steps',
            'problems',
            'files', // جلب الملفات المرتبطة بالمشروع
            'exchanges', // جلب أسعار الصرف المرتبطة
            'evaluations.user', // التقييمات
            'orders' => function ($query) {
                $query->with(['convertedToOffer', 'pricingLog.user']);
            },
            'purchaseInvoices',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name'); // تحديد البيانات المطلوبة لمنشئ المشروع
            },
        ])->find($id);

        // التحقق من وجود المشروع
        if (!$project) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع استجابة عدم العثور
        }

        $averageRating = $project->averageRating();

        $totalEvaluations = $project->evaluations()->count();

        $evaluations = $project->evaluations->map(function ($evaluation) {
            return [
                'user_id' => $evaluation->user->id,
                'user_name' => $evaluation->user->first_name . ' ' . $evaluation->user->last_name,
                'rating' => $evaluation->rating,
                'note' => $evaluation->note,
                'created_at' => $evaluation->created_at->toDateTimeString(),
            ];
        });

        $project['average_rating'] = round($averageRating, 1);
        $project['total_evaluations'] = $totalEvaluations;
        $project['evaluations'] = $evaluations;

        // معالجة بيانات أسعار الصرف
        $exchanges = $project->exchanges;
        foreach ($exchanges as $exchange) {
            $currency = Currency::select('name')->find($exchange->currency_id); // جلب اسم العملة
            $exchange['currency_name'] = $currency->name; // إضافة اسم العملة إلى بيانات الصرف
            unset($exchange['id']); // إزالة الحقول غير الضرورية
            unset($exchange['invoicesable_type']);
            unset($exchange['invoicesable_id']);
            unset($exchange['created_at']);
            unset($exchange['updated_at']);
        }

        // إرجاع استجابة تحتوي على تفاصيل المشروع
        return $this->apiResponse($project, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * تحديث مشروع
     *
     * تقوم هذه الدالة بتحديث بيانات مشروع محدد بناءً على معرّف المشروع، مع التحقق من صحة المدخلات.
     * يتم تحديث التاريخ والتكلفة ووصف المشروع، إضافة إلى إضافة منتجات جديدة وصرف العملات.
     *
     * @param \Illuminate\Http\Request $request طلب يحتوي على البيانات المحدثة.
     * @param int $id معرّف المشروع الذي سيتم تحديثه.
     * @return \Illuminate\Http\Response استجابة تحتوي على حالة العملية والبيانات المحدثة أو رسالة الخطأ.
     */
    public function update(Request $request, $id)
    {
        // التحقق من صحة المدخلات
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'supervisor_type' => 'required|in:1,2',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'description' => 'nullable|string',
            'note' => 'nullable|string',
            'cost' => 'nullable|numeric|between:1,99999999999999.999',
            'cost_name' => 'nullable|string|max:255',
            'execution_duration' => 'nullable|string|max:255',
            'workshop_type' => 'nullable|string|max:255',
            'workshop_responsible_name' => 'nullable|string|max:255',
            'workshop_phone' => 'nullable|string|max:255',
            'supervisor_id' => 'required|exists:users,id',
            'currency_id' => 'required|exists:currencies,id',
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
            'files' => 'nullable|array', // الملفات اختيارية
            'files.*.mod' => 'required|in:add,edit,delete', // العملية المطلوبة: إضافة، تعديل، حذف
            'files.*.id' => 'required_if:files.*.mod,edit,delete|exists:project_files,id', // معرف الملف مطلوب عند التعديل أو الحذف
            'files.*.file' => 'required_if:files.*.mod,add|mimes:jpeg,png,gif,svg,jpg,mp4,avi,mov,pdf,doc,docx,xls,xlsx,csv,xml,ppt,pptx,dwg,dxf', // الملف مطلوب عند الإضافة
            'files.*.kind' => 'required_if:files.*.mod,add,edit|in:1,2', // النوع مطلوب عند الإضافة أو التعديل
            'files.*.note' => 'nullable|string|max:255', // الملاحظة اختيارية

        ]);

        // إذا فشلت عملية التحقق، إرجاع استجابة مع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // البحث عن المشروع بناءً على معرّفه
        $project = Project::find($id);

        // إذا لم يتم العثور على المشروع، إرجاع استجابة بخطأ
        if (!$project) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // بدء المعاملة
        DB::beginTransaction();

        try {
            // إضافة بيانات تاريخ التحديث
            $request['project_id'] = $id;
            $updateHistory = $project->update_history ?? [];
            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $project->update_history = $updateHistory;

            // تحديث المشروع بالبيانات الجديدة
            $project->update($request->all());

            if ($project->customer) {
                $project->customer->update([
                    'name' => $project->name,
                    'currency_id' => $project->currency_id
                ]);
            }
            // معالجة تبادل العملات
            $this->handleExchanges($request, $project->id, 'Project');

            if ($request->has('files')) {
                $filesToAdd = [];
                foreach ($request['files'] as $fileEntry) {
                    $mod = $fileEntry['mod'];
                    if ($mod === 'add') {
                        $file = $fileEntry['file'];
                        $kind = $fileEntry['kind'];
                        $note = $fileEntry['note'] ?? null;

                        $extension = $file->getClientOriginalExtension();
                        $originalName = $file->getClientOriginalName();
                        $code = $project->code;
                        $date = date('Y.m.d_His');

                        $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                        if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $path = $file->storeAs(
                                'Project-File',
                                $newName,
                                'images'
                            );
                            $type = FileTypeConstants::FILE_TYPE_IMAGE;
                        } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {
                            $path = $file->storeAs(
                                'Project-File',
                                $newName,
                                'videos'
                            );
                            $type = FileTypeConstants::FILE_TYPE_VIDEO;
                        } else {
                            $path = $file->storeAs(
                                'Project-File',
                                $newName,
                                'files'
                            );
                            $type = FileTypeConstants::FILE_TYPE_FILE;
                        }

                        $filesToAdd[] = [
                            'file' => $path,
                            'type' => $type,
                            'kind' => $kind,
                            'note' => $note,
                            'project_id' => $project->id,
                        ];
                    } elseif ($mod === 'edit') {
                        $projectFile = ProjectFile::find($fileEntry['id']);

                        if (!$projectFile) {
                            continue;
                        }

                        $kind = $fileEntry['kind'];
                        $note = $fileEntry['note'] ?? $projectFile->note;

                        if (isset($fileEntry['file'])) {
                            $file_path = $projectFile->file;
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
                            $code = $project->code;
                            $date = date('Y.m.d_His');

                            $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                            if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                                $path = $file->storeAs('Project-File', $newName, 'images');
                                $type = FileTypeConstants::FILE_TYPE_IMAGE;
                            } elseif (in_array($extension, [
                                'mp4',
                                'avi',
                                'mov'
                            ])) {
                                $path = $file->storeAs('Project-File', $newName, 'videos');
                                $type = FileTypeConstants::FILE_TYPE_VIDEO;
                            } else {
                                $path = $file->storeAs('Project-File', $newName, 'files');
                                $type = FileTypeConstants::FILE_TYPE_FILE;
                            }

                            $projectFile->update([
                                'file' => $path,
                                'type' => $type,
                                'kind' => $kind,
                                'note' => $note,
                            ]);
                        } else {
                            $projectFile->update([
                                'kind' => $kind,
                                'note' => $note,
                            ]);
                        }
                    } elseif ($mod === 'delete') {
                        $projectFile = ProjectFile::find($fileEntry['id']);
                        if (!$projectFile) {
                            continue;
                        }
                        $file_path = $projectFile->file;
                        $file_extension = pathinfo($file_path, PATHINFO_EXTENSION);

                        if (in_array($file_extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_IMAGE);
                        } elseif (in_array($file_extension, ['mp4', 'avi', 'mov'])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_VIDEO);
                        } else {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_FILE);
                        }

                        $projectFile->delete();
                    }
                }

                if (!empty($filesToAdd)) {
                    ProjectFile::insert($filesToAdd);
                }
            }


            // إنهاء المعاملة بنجاح
            DB::commit();
            return $this->apiResponse($project, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            // التراجع في حالة حدوث خطأ
            DB::rollBack();
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * تقييم المشروع
     * 
     * هذه الطريقة تسمح للمستخدم بتقييم مشروع معين. يتم التحقق من وجود المشروع والتحقق من صحة المدخلات
     * (مثل التقييم والملاحظات). إذا كان التقييم موجودًا مسبقًا للمستخدم والمشروع، يتم تحديثه.
     * إذا لم يكن موجودًا، يتم إنشاؤه. يتم الرد برسالة نجاح عند اكتمال العملية.
     * 
     * @param Request $request كائن الطلب الذي يحتوي على بيانات التقييم
     * @param int $id رقم تعريف المشروع الذي سيتم تقييمه
     * @return JsonResponse استجابة JSON تحتوي على النتيجة أو رسالة خطأ
     */
    public function evaluateProject(Request $request, $id)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'rating' => 'required|integer|min:1|max:5', // يجب أن يكون التقييم بين 1 و 5
            'note' => 'nullable|string', // الملاحظة اختيارية ويجب أن تكون نصية
        ]);

        // في حالة فشل التحقق، يتم إرجاع رسالة خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // البحث عن المشروع باستخدام رقم التعريف
        $project = Project::find($id);
        if (!$project) {
            // إذا لم يتم العثور على المشروع، يتم إرجاع رسالة خطأ
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء أو تحديث تقييم المشروع بناءً على المستخدم والمشروع
        $evaluation = ProjectEvaluation::updateOrCreate(
            [
                'project_id' => $project->id, // رقم تعريف المشروع
                'user_id' => auth()->id(),    // رقم تعريف المستخدم المصادق عليه
            ],
            [
                'rating' => $request['rating'],            // تقييم المستخدم
                'note' => $request['note'] ?? null,        // ملاحظة المستخدم (إذا وجدت)
            ]
        );

        // إرجاع استجابة نجاح تحتوي على التقييم المحدث أو المنشأ
        return $this->apiResponse($evaluation, MessageConstants::UPDATE_SUCCESS, 200);
    }


    /**
     * الموافقة على المشروع
     *
     * تُستخدم هذه الطريقة للسماح للمشرف بقبول أو رفض مشروع معين. إذا تمت الموافقة على المشروع،
     * يمكن للمشرف إضافة خطوات المشروع، وإذا لم تتم الموافقة، يتم تسجيل المشاكل المرتبطة بالمشروع.
     *
     * @param Request $request كائن الطلب الذي يحتوي على بيانات الموافقة أو الرفض
     * @param int $id رقم تعريف المشروع
     * @return JsonResponse استجابة JSON تحتوي على النتيجة أو رسالة خطأ
     */
    public function projectApproval(Request $request, $id)
    {
        // البحث عن المشروع باستخدام رقم التعريف
        $project = Project::find($id);
        if (!$project) {
            // إذا لم يتم العثور على المشروع، يتم إرجاع رسالة خطأ
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // التحقق من أن المستخدم الحالي هو المشرف على المشروع
        if (auth()->user()->id != $project->supervisor_id) {
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 403);
        }

        // التأكد من أن المشروع لديه طلبات توريد مواد
        if ($project->orders->isEmpty()) {
            return $this->apiResponse(null, 'المشروع لا يحتوي على طلبات. لا يمكن الموافقة على المشروع.', 400);
        }

        // التأكد من ان كل الطلبات محولة إلى عروض أسعار
        $unconvertedOrders = $project->orders->filter(function ($order) {
            return $order->convertedToOffer === null;
        });

        if ($unconvertedOrders->isNotEmpty()) {
            return $this->apiResponse(null, 'جميع طلبات المشروع يجب أن تكون محولة إلى عروض أسعار قبل الموافقة عليه.', 400);
        }

        // التحقق من صحة حقل "is_approved"
        $validator = Validator::make($request->all(), [
            'is_approved' => 'required|boolean', // يجب أن يكون إما true أو false
            'problems' => 'nullable|array',
            'problems.*.mod' => 'required|in:add,edit,delete',
            'problems.*.id' => 'required_if:problems.*.mod,edit,delete|exists:project_problems,id',
            'problems.*.name' => 'required_if:problems.*.mod,add,edit|string|max:255',
            'problems.*.description' => 'nullable|string',
            'problems.*.step_id' => 'nullable|exists:project_steps,id',
        ]);

        if ($validator->fails()) {
            // إذا فشلت عملية التحقق، يتم إرجاع رسالة خطأ
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // التحقق مما إذا كان المشروع قد تمت الموافقة عليه أم لا
        $isApproved = $request->input('is_approved', false);

        if ($isApproved) {

            // التحقق من صحة بيانات الخطوات في حالة الموافقة
            $stepsValidator = Validator::make($request->all(), [
                'steps' => 'nullable|array', // يجب توفير خطوات المشروع
                'steps.*.mod' => 'required|in:add,edit,delete', // العملية المطلوبة: إضافة، تعديل، حذف
                'steps.*.id' => 'required_if:steps.*.mod,edit,delete|exists:project_steps,id', // معرف الملف مطلوب عند التعديل أو الحذف
                'steps.*.name' => 'required_if:steps.*.mod,add,edit|string|max:255', // النوع مطلوب عند الإضافة أو التعديل
                'steps.*.description' => 'nullable|string', // الوصف اختياري
                'steps.*.duration' => 'required_if:steps.*.mod,add,edit|integer|min:1', // مدة الخطوة بالأيام
                'steps.*.cost' => 'nullable|numeric|between:1,99999999999999.999', // التكلفة اختيارية ويجب أن تكون رقمية
                'steps.*.responsible_name' => 'nullable|string', // اسم المسؤول مطلوب
            ]);

            if ($stepsValidator->fails()) {
                // إذا فشلت عملية التحقق من الخطوات، يتم إرجاع رسالة خطأ
                return $this->apiResponse(null, $stepsValidator->errors(), 400);
            }

            DB::beginTransaction();
            try {
                // تعيين المشروع كموافَق عليه
                $project->is_approved = true;
                $project->save();

                if (!$project->customer) {
                    Customer::create([
                        'name' => $project->name,
                        'currency_id' => $project->currency_id,
                        'created_by' => auth()->id(),
                        'project_id' => $project->id,
                    ]);
                } else {
                    $project->customer->update([
                        'name' => $project->name,
                        'currency_id' => $project->currency_id
                    ]);
                }

                if (!empty($request['steps'])) {
                    // إضافة خطوات المشروع
                    foreach ($request['steps'] as $stepEntry) {
                        $mod = $stepEntry['mod'];
                        if ($mod === 'add') {
                            $step = ProjectStep::create([
                                'name' => $stepEntry['name'],
                                'description' => $stepEntry['description'] ?? null,
                                'duration' => $stepEntry['duration'],
                                'cost' => $stepEntry['cost'] ?? null,
                                'responsible_name' => $stepEntry['responsible_name'] ?? null,
                                'project_id' => $project->id,
                            ]);

                            if ($project->steps()->whereNull('completed_at')->count() == 1) {
                                // جدولة إشعار بفحص الخطوة عند انتهاء المدة
                                $completionDate = now()->addMinutes($step->duration);
                                BroadcastProjectStepCheckingJob::dispatch($step->load('project.supervisor'))->delay($completionDate);
                                $jobId = DB::table('jobs')->latest('id')->first()->id;
                                $step->update(['job_id' => $jobId]);
                            }
                        } elseif ($mod === 'edit') {
                            $step = ProjectStep::find($stepEntry['id']);

                            $timeElapsed = now()->diffInMinutes($step->created_at);
                            $originalDuration = $step->duration;

                            $step->update([
                                'name' => $stepEntry['name'],
                                'description' => $stepEntry['description'] ?? null,
                                'duration' => $stepEntry['duration'],
                                'cost' => $stepEntry['cost'] ?? null,
                                'responsible_name' => $stepEntry['responsible_name'] ?? null,
                            ]);

                            $newDuration = $step->duration;

                            if ($newDuration > $timeElapsed) {
                                // Case 1: Time remains to reschedule the job
                                $remainingTime = $newDuration - $timeElapsed;

                                // Cancel any existing job (if it hasn't executed yet or to clean stale jobs)
                                DB::table('jobs')->where('id', $step->job_id)->delete();


                                // Schedule the new job
                                BroadcastProjectStepCheckingJob::dispatch($step->load('project.supervisor'))->delay(now()->addMinutes($remainingTime));
                                $jobId = DB::table('jobs')->latest('id')->first()->id;
                                $step->update(['job_id' => $jobId]);
                            } else if ($timeElapsed > $originalDuration && $newDuration > $timeElapsed) {
                                // Case 3: Original job executed; schedule a new job for the extended time
                                $remainingTime = $newDuration - $timeElapsed;

                                // Schedule the new job
                                BroadcastProjectStepCheckingJob::dispatch($step->load('project.supervisor'))->delay(now()->addMinutes($remainingTime));
                                $jobId = DB::table('jobs')->latest('id')->first()->id;
                                $step->update(['job_id' => $jobId]);
                            }
                            // If newDuration <= timeElapsed, no new job is required
                        } elseif ($mod === 'delete') {

                            // Delete an existing step
                            $step = ProjectStep::find($stepEntry['id']);

                            // Cancel any existing job for the step
                            DB::table('jobs')->where('id', $step->job_id)->delete();

                            // Delete the step from the database
                            $step->delete();
                        }
                    }
                }

                if (!empty($request['problems'])) {
                    $problemsToAdd = [];
                    $currentUserId = auth()->user()->id;
                    foreach ($request['problems'] as $problemEntry) {
                        $mod = $problemEntry['mod'];
                        if ($mod === 'add') {
                            $problemsToAdd[] = [
                                'name' => $problemEntry['name'],
                                'description' => $problemEntry['description'] ?? null,
                                'project_id' => $project->id,
                                'step_id' => $problemEntry['step_id'] ?? null,
                                'created_by' => $currentUserId,
                            ];
                        } elseif ($mod === 'edit') {
                            $problem = ProjectProblem::find($problemEntry['id']);

                            $updateHistory = $problem->update_history ?? [];
                            $updateHistory[] = [
                                'user_id' => $currentUserId,
                                'timestamp' => now()->toDateTimeString()
                            ];

                            $problem->update_history = $updateHistory;


                            $problem->update([
                                'name' => $problemEntry['name'],
                                'description' => $problemEntry['description']  ?? null,
                                'step_id' => $problemEntry['step_id'] ?? null,
                                'update_history' => $updateHistory,
                            ]);
                        } elseif ($mod === 'delete') {
                            $problem = ProjectProblem::find($problemEntry['id']);
                            $problem->delete();
                        }
                    }

                    if (!empty($problemsToAdd)) {
                        ProjectProblem::insert($problemsToAdd);
                    }
                }

                DB::commit(); // حفظ التغييرات
                return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
            } catch (\Exception $e) {
                DB::rollBack(); // التراجع عن التغييرات عند حدوث خطأ
                return $this->apiResponse(null, $e->getMessage(), 500);
            }
        } else {
            DB::beginTransaction();
            try {

                $project->is_approved = false;
                $project->save();

                if ($project->customer) {
                    $project->customer->forceDelete();
                }

                if (!empty($request['problems'])) {
                    $problemsToAdd = [];
                    $currentUserId = auth()->user()->id;
                    foreach ($request['problems'] as $problemEntry) {
                        $mod = $problemEntry['mod'];
                        if ($mod === 'add') {
                            $problemsToAdd[] = [
                                'name' => $problemEntry['name'],
                                'description' => $problemEntry['description'] ?? null,
                                'project_id' => $project->id,
                                'step_id' => $problemEntry['step_id'] ?? null,
                                'created_by' => $currentUserId,
                            ];
                        } elseif ($mod === 'edit') {
                            $problem = ProjectProblem::find($problemEntry['id']);

                            $updateHistory = $problem->update_history ?? [];
                            $updateHistory[] = [
                                'user_id' => $currentUserId,
                                'timestamp' => now()->toDateTimeString()
                            ];

                            $problem->update_history = $updateHistory;


                            $problem->update([
                                'name' => $problemEntry['name'],
                                'description' => $problemEntry['description'] ?? null,
                                'step_id' => $problemEntry['step_id'] ?? null,
                                'update_history' => $updateHistory,
                            ]);
                        } elseif ($mod === 'delete') {
                            $problem = ProjectProblem::find($problemEntry['id']);
                            $problem->delete();
                        }
                    }

                    if (!empty($problemsToAdd)) {
                        ProjectProblem::insert($problemsToAdd);
                    }
                }
                DB::commit(); // حفظ التغييرات

                return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
            } catch (\Exception $e) {
                DB::rollBack(); // التراجع عن التغييرات عند حدوث خطأ
                return $this->apiResponse(null, $e->getMessage(), 500);
            }
        }
    }

    public function modifyProblems(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'project_id' => 'required|exists:projects,id',
            'problems' => 'required|array',
            'problems.*.mod' => 'required|in:add,edit,delete',
            'problems.*.id' => 'required_if:problems.*.mod,edit,delete|exists:project_problems,id',
            'problems.*.name' => 'required_if:problems.*.mod,add,edit|string|max:255',
            'problems.*.description' => 'nullable|string',
            'problems.*.step_id' => 'nullable|exists:project_steps,id',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $project = Project::find($request->input('project_id'));

        DB::beginTransaction();
        try {
            $problemsToAdd = [];
            $currentUserId = auth()->user()->id;
            foreach ($request['problems'] as $problemEntry) {
                $mod = $problemEntry['mod'];
                if ($mod === 'add') {
                    $problemsToAdd[] = [
                        'name' => $problemEntry['name'],
                        'description' => $problemEntry['description'] ?? null,
                        'step_id' => $problemEntry['step_id'] ?? null,
                        'project_id' => $project->id,
                        'created_by' => $currentUserId,
                    ];
                } elseif ($mod === 'edit') {
                    $problem = ProjectProblem::find($problemEntry['id']);

                    $updateHistory = $problem->update_history ?? [];
                    $updateHistory[] = [
                        'user_id' => $currentUserId,
                        'timestamp' => now()->toDateTimeString()
                    ];

                    $problem->update_history = $updateHistory;


                    $problem->update([
                        'name' => $problemEntry['name'],
                        'description' => $problemEntry['description'] ?? null,
                        'step_id' => $problemEntry['step_id'] ?? null,
                        'update_history' => $updateHistory,
                    ]);
                } elseif ($mod === 'delete') {
                    $problem = ProjectProblem::find($problemEntry['id']);
                    $problem->delete();
                }
            }

            if (!empty($problemsToAdd)) {
                ProjectProblem::insert($problemsToAdd);
            }


            DB::commit(); // حفظ التغييرات
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (\Exception $e) {
            DB::rollBack(); // التراجع عن التغييرات عند حدوث خطأ
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }



    /**
     * إكمال خطوة المشروع
     *
     * تُستخدم هذه الطريقة لتحديد حالة إكمال خطوة معينة من خطوات المشروع. 
     * إذا تم إكمال الخطوة، يتم تحديث حالتها. إذا لم تُكتمل الخطوة، يمكن للمستخدم 
     * تسجيل المشاكل المرتبطة بها.
     *
     * @param Request $request كائن الطلب الذي يحتوي على بيانات الإكمال أو المشاكل
     * @param int $id رقم تعريف الخطوة المراد تعديل حالتها
     * @return JsonResponse استجابة JSON تحتوي على النتيجة أو رسالة خطأ
     */
    public function stepCompletion(Request $request, $id)
    {
        // البحث عن خطوة المشروع باستخدام رقم التعريف
        $projectStep = ProjectStep::find($id);
        if (!$projectStep) {
            // إذا لم يتم العثور على الخطوة، يتم إرجاع رسالة خطأ
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // التحقق من أن المستخدم الحالي هو المشرف على المشروع
        if (auth()->user()->id != $projectStep->project->supervisor_id) {
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 403);
        }

        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'is_completed' => 'required|in:1,2', // يجب تحديد ما إذا كانت الخطوة مكتملة أم لا
        ]);

        if ($validator->fails()) {
            // إذا فشلت عملية التحقق، يتم إرجاع رسالة خطأ
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على قيمة "is_completed" من الطلب
        $completion = $request->input('is_completed');

        if ($completion == 1) {
            // التحقق من وجود خطوات سابقة غير مكتملة
            $previousIncompleteStep = ProjectStep::where('project_id', $projectStep->project_id)
                ->where('id', '<', $projectStep->id) // الخطوات السابقة
                ->whereNull('completed_at') // غير مكتملة
                ->exists();

                if ($previousIncompleteStep) {
                    // إذا كانت هناك خطوة سابقة غير مكتملة، يتم إرجاع رسالة خطأ
                    return $this->apiResponse(null, 'لا يمكن إكمال هذه الخطوة قبل إكمال الخطوات السابقة.', 400);
                }

            // حساب الوقت المنقضي
            // $timeElapsed = now()->diffInDays($projectStep->created_at); // عدد الأيام منذ إنشاء الخطوة
            // $originalDuration = $projectStep->duration;

            DB::beginTransaction();
            try {
            $projectStep->is_completed = ProjectStepCompletionConstans::COMPLETED;
            $projectStep->completed_at = now();
            $projectStep->save();

            if ($projectStep->job_id) {
                DB::table('jobs')->where('id', $projectStep->job_id)->delete();
            }

            $nextStep = ProjectStep::where('project_id', $projectStep->project_id)
                ->whereNull('completed_at') 
                ->orderBy('id')
                ->first();

            if ($nextStep) {
                $completionDate = now()->addMinutes($nextStep->duration);
                BroadcastProjectStepCheckingJob::dispatch($nextStep->load('project.supervisor'))->delay($completionDate);
                $jobId = DB::table('jobs')->latest('id')->first()->id;
                $nextStep->update(['job_id' => $jobId]);
            }

                DB::commit(); // حفظ التغييرات
                return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
            } catch (\Exception $e) {
                DB::rollBack(); // التراجع عن التغييرات عند حدوث خطأ
                return $this->apiResponse(null, $e->getMessage(), 500);
            }
        } elseif($completion == 2) {
            if($projectStep->is_completed == 1){
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            // التحقق من صحة بيانات المشاكل إذا كانت الخطوة غير مكتملة
            $problemsValidator = Validator::make($request->all(), [
                'problems' => 'nullable|array', // قائمة المشاكل اختيارية
                'problems.*.name' => 'required|string', // اسم المشكلة مطلوب
                'problems.*.description' => 'nullable|string', // الوصف اختياري
            ]);

            if ($problemsValidator->fails()) {
                // إذا فشلت عملية التحقق، يتم إرجاع رسالة خطأ
                return $this->apiResponse(null, $problemsValidator->errors(), 400);
            }

            DB::beginTransaction();
            try {
                // تحديث حالة الخطوة إلى غير مكتملة
                $projectStep->is_completed = ProjectStepCompletionConstans::UNCOMPLETED;
                $projectStep->save();

                $problems = [];
                if (!empty($request['problems'])) {
                    // تسجيل المشاكل المرتبطة بالخطوة غير المكتملة
                    foreach ($request['problems'] as $problemData) {
                        $problemData['created_by'] = auth()->user()->id; // المستخدم المنشئ
                        $problemData['project_id'] = $projectStep->project_id; // ربط المشكلة بالمشروع
                        $problemData['step_id'] = $projectStep->id; // ربط المشكلة بالخطوة
                        $problems[] = $problemData;
                    }

                    ProjectProblem::insert($problems); // الإدخال بالجملة لتحسين الأداء

                }
                
                DB::commit(); // حفظ التغييرات
                return $this->apiResponse($problems, MessageConstants::QUERY_EXECUTED, 200);
            } catch (\Exception $e) {
                DB::rollBack(); // التراجع عن التغييرات عند حدوث خطأ
                return $this->apiResponse(null, $e->getMessage(), 500);
            }
        }
    }


    /**
     * حذف مشروع
     *
     * تقوم هذه الدالة بحذف مشروع محدد بناءً على معرّف المشروع. 
     * يشمل الحذف جميع الملفات المرتبطة بالمشروع من نوع صورة أو فيديو أو مستند، بالإضافة إلى حذف بيانات التبادلات المتعلقة بالمشروع.
     *
     * @param int $id معرّف المشروع الذي سيتم حذفه.
     * @return \Illuminate\Http\Response استجابة تحتوي على حالة العملية.
     */
    public function delete($id)
    {
        // البحث عن المشروع بناءً على معرّفه
        $project = Project::find($id);

        // إذا لم يتم العثور على المشروع، إرجاع استجابة بخطأ
        if (!$project) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // الحصول على جميع الملفات المرتبطة بالمشروع
        $files = ProjectFile::where('project_id', $id)->get();

        // حذف الملفات المرتبطة بالمشروع بناءً على نوع الملف
        foreach ($files as $file) {
            if ($file->type == FileTypeConstants::FILE_TYPE_IMAGE) {
                // حذف الصور
                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_IMAGE);
            } elseif ($file->type == FileTypeConstants::FILE_TYPE_VIDEO) {
                // حذف الفيديوهات
                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_VIDEO);
            } elseif ($file->type == FileTypeConstants::FILE_TYPE_FILE) {
                // حذف المستندات
                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_FILE);
            }
        }

        // حذف التبادلات المرتبطة بالمشروع
        $project->exchanges()->delete();

        // حذف المشروع من قاعدة البيانات
        $project->delete();

        if ($project->customer) {
            $project->customer->forceDelete();
        }

        // إرجاع استجابة بتأكيد الحذف
        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }
}
