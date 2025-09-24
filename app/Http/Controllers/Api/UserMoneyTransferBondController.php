<?php

namespace App\Http\Controllers\Api;

use App\Constants\FileTypeConstants;
use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Box;
use App\Models\MoneyTransfer;
use App\Models\UserMoneyTransferBond;
use App\Models\UserMoneyTransferBondImage;
use App\Traits\ApiResponseTrait;
use App\Traits\FileUploadTrait;
use App\Traits\InvoicesTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class UserMoneyTransferBondController extends Controller
{
    use ApiResponseTrait,
        FileUploadTrait,
        ServicesTrait,
        InvoicesTrait;
    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:User Money Transfer Bonds View User Money Transfer Bonds', ['only' => ['index']]);
        $this->middleware('permission:User Money Transfer Bonds View User Money Transfer Bond By ID', ['only' => ['show']]);
        $this->middleware('permission:User Money Transfer Bonds Add User Money Transfer Bond', ['only' => ['store']]);
        $this->middleware('permission:User Money Transfer Bonds Edit User Money Transfer Bond', ['only' => ['update']]);
        $this->middleware('permission:User Money Transfer Bonds Edit User Money Transfer Bond|User Money Transfer Bonds Add User Money Transfer Bond', ['only' => ['resourceData']]);
        $this->middleware('permission:User Money Transfer Bonds Archive User Money Transfer Bond', ['only' => ['delete']]);
        $this->middleware('permission:User Money Transfer Bonds View Archived User Money Transfer Bonds', ['only' => ['trashedBonds']]);
        $this->middleware('permission:User Money Transfer Bonds Restore User Money Transfer Bond', ['only' => ['restore']]);
        $this->middleware('permission:User Money Transfer Bonds Delete User Money Transfer Bond', ['only' => ['forceDelete']]);
    }

    /**
     * استرجاع جميع سندات الحوالة مع إمكانية تصفية البيانات حسب البحث.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استقبال البيانات المرسلة في الطلب، مثل رمز البحث، التاريخ، اسم الزبون واسم المورد
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchUserFirstName = $request->input('userFirstName');
        $searchUserLastName = $request->input('userLastName');
        $searchSaleInvoiceCode = $request->input('saleInvoiceCode');
        $searchBox = $request->input('box');
        $branchId = $request->input('branch_id');

        // بناء الاستعلام للحصول على سندات الحوالة
        $query = UserMoneyTransferBond::with([
            'user' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'saleInvoice' => function ($query) {
                $query->select('id', 'code', 'total_net_price');
            },
            'box' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        // إضافة شروط البحث إلى الاستعلام
        $query->where(function ($q) use ($searchCode, $searchDate, $searchUserFirstName, $searchUserLastName, $searchSaleInvoiceCode, $searchBox, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز السند
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ السند
            }
            if (!empty($searchUserFirstName)) {
                $q->whereHas('user', function ($query) use ($searchUserFirstName) {
                    $query->where('first_name', 'like', '%' . $searchUserFirstName . '%'); // البحث بإسم المستخدم الأول
                });
            }
            if (!empty($searchUserLastName)) {
                $q->whereHas('user', function ($query) use ($searchUserLastName) {
                    $query->where('last_name', 'like', '%' . $searchUserLastName . '%'); // البحث بإسم المستخدم الأخير
                });
            }
            if (!empty($searchSaleInvoiceCode)) {
                $q->whereHas('saleInvoice', function ($query) use ($searchSaleInvoiceCode) {
                    $query->where('code', 'like', '%' . $searchSaleInvoiceCode . '%'); // البحث بإسم المستخدم الأخير
                });
            }
            if (!empty($searchBox)) {
                $q->whereHas('box', function ($query) use ($searchBox) {
                    $query->where('name', 'like', '%' . $searchBox . '%'); // البحث بإسم العملة
                });
            }
        });

        // جلب السندات الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $userMoneyTransferBonds = $query->paginate(50);

        // إرجاع الرد بالبيانات الناتجة مع رسالة نجاح
        return $this->apiResponse($userMoneyTransferBonds, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * استعلام عن بيانات الموراد
     * 
     * هذه الوظيفة تقوم بجلب بيانات الموراد المختلفة من قواعد البيانات وتقسيمها للعرض.
     * تشمل هذه البيانات: الزبائن، أنواع الأسعار، العملات، الصناديق، المستودعات، آخر سعر صرف، آخر سعر للصرف في البورصة، التثبيتات، المنتجات، والمستخدمين المسؤولين عن تحويل الأموال.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $branchId = $request->query('branch_id');

        $moneyTransfers = MoneyTransfer::with([
            'user' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'saleInvoice' => function ($query) {
                $query->with([
                    'customer' => function ($q) {
                        $q->select('id', 'name');
                    },
                    'currency' => function ($q) {
                        $q->select('id', 'name', 'type');
                    },
                    'branch' => function ($q) {
                        $q->select('id', 'name');
                    },
                    'box' => function ($q) {
                        $q->with(['currency:id,name,is_default,type', 'bank:id,name'])
                            ->select('id', 'name', 'currency_id');
                    },
                ])->select('id', 'code', 'total_net_price', 'total_net_price_name', 'customer_id', 'currency_id', 'box_id');
            },
        ])
        ->whereHas('saleInvoice', function ($q) use ($branchId){
            $q->when($branchId, function ($saleQ) use ($branchId){
                $saleQ->where('branch_id', $branchId);
            });
        })
        ->get();

        $groupedTransfers = $moneyTransfers->groupBy('user_id');

        $combinedTransfers = $groupedTransfers->map(function ($transfers) {
            $combinedUser = $transfers->first()->user;

            $saleInvoices = $transfers->map(function ($transfer) {
                if ($transfer->saleInvoice) {
                    $bondsAmounts = UserMoneyTransferBond::where('user_id', $transfer->user_id)->where('sale_invoice_id', $transfer->sale_invoice_id)->get()->sum('amount');
                    $transferAmount = $transfer->amount - $bondsAmounts;

                    if ($transferAmount > 0) {
                        return array_merge(
                            $transfer->saleInvoice->toArray(),
                            ['transfer_amount' => $transferAmount]
                        );
                    }
                }
                return null;
            })->filter();

            return [
                'user_id' => $combinedUser->id,
                'first_name' => $combinedUser->first_name,
                'last_name' => $combinedUser->last_name,
                'sale_invoices' => $saleInvoices,
            ];
        });

        $data = [
            'moneyTransfers' => $combinedTransfers->values()->all(),
            'boxes' => Box::whereDoesntHave('bank')
            ->whereDoesntHave('moneyTransfersCompany')
            ->when($branchId, function ($boxQ) use ($branchId){
                $boxQ->where('branch_id', $branchId);
            })
            ->get()
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    public function store(Request $request)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'note' => 'nullable|string|max:1000',
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'required|string|max:255',
            'user_id' => 'required|exists:users,id',
            'sale_invoice_id' => 'required|exists:sale_invoices,id',
            'box_id' => 'required|exists:boxes,id',
            'bond_images.*' => 'image|mimes:jpeg,png,jpg,gif|max:2048',
            'branch_id' => 'required|exists:branches,id',
        ]);
        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();

        try {
            // التحقق مما إذا كان مبلغ الحوالة قد تجاوز الحد المتبقي لفاتورة المبيع أم لا و التأكد من أن مبلغ السند لا يتخطى الحوالة المخصصة للمستخدم
            $moneyTransferValidationMessage = $this->validateMoneyTransfer($request->all());
            if (!empty($moneyTransferValidationMessage)) {
                return $this->apiResponse(null, $moneyTransferValidationMessage, 403);
            }

            $requestData = $request->all();

            //إسناد معرف المستخدم الذي يقوم بإنشاء السند إلى البيانات الواردة
            $requestData['created_by'] = auth()->user()->id;

            // إنشاء سجل سند دفع جديد باستخدام البيانات المحققة
            $bond = UserMoneyTransferBond::create($requestData);

            // إذا فشل إنشاء سند الحوالة, قم بإرجاع رد خطأ
            if (!$bond) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }

            if ($request->hasFile('bond_images')) {

                $images = $request->file('bond_images');

                foreach ($images as $image) {

                    $originalName = $image->getClientOriginalName();
                    $extension = $image->getClientOriginalExtension();
                    $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $bond->code . '_' . date('Y.m.d_His') . '.' . $extension;
                    $path = $image->storeAs('UserMoneyTransferBonds', $newName, 'images');

                    UserMoneyTransferBondImage::create([
                        'user_money_transfer_bond_id' => $bond->id,
                        'image' => $path,
                    ]);
                }
            }
            // إنشاء ملف بي دي إف للسند
            $this->userMoneyTransferBondPDF($bond->id, 'store');

            // إرسال الإشعارات و تخزينها
            $this->handleUserMoneyTransferNotifications($bond, 'store');

            DB::commit();
            // إرجاع استجابة ناجحة مع بيانات سند الحوالة المنشأة
            return $this->apiResponse($bond, MessageConstants::STORE_SUCCESS, 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * استعراض بيانات سند الحوالة.
     *
     * يقوم هذا التابع بجلب بيانات سند الحوالة بناءً على معرف السند المحدد.
     *
     * @param int $id معرف سند الحوالة
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات سند الحوالةات، أو رسالة خطأ إذا لم يتم العثور على السند
     */
    public function show($id)
    {
        // جلب بيانات سند الحوالة مع العلاقات
        $bond = UserMoneyTransferBond::with([
            // جلب المستخدم المتعلق بهذه الحوالة
            'user' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            // جلب فاتورة المبيع المتعلقة بهذه الحوالة مع زبونها
            'saleInvoice' => function ($query) {
                $query->with([
                    'customer' => function ($q) {
                        $q->select('id', 'name');
                    },
                    'currency' => function ($q) {
                        $q->select('id', 'name', 'type');
                    },
                    'box' => function ($q) {
                        $q->select('id', 'name', 'currency_id');
                    },
                ])->select('id', 'code', 'customer_id', 'currency_id', 'box_id');
            },
            // استعلام لجلب بيانات الصندوق واختيار الحقول المطلوبة فقط
            'box' => function ($query) {
                $query->select('id', 'name', 'currency_id');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
            'images',
        ])->find($id);

        // إذا لم يتم العثور على سند الحوالة، قم بإرجاع رد برسالة خطأ
        if (!$bond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إرجاع استجابة ناجحة مع بيانات سند الحوالة المطلوبة
        return $this->apiResponse($bond, MessageConstants::SHOW_SUCCESS, 200);
    }


    /**
     * تحديث بيانات سند الحوالة.
     *
     * يستخدم هذا التابع لتحديث بيانات سند الحوالة بناءً على معرف السند المحدد.
     *
     * @param \Illuminate\Http\Request $request الطلب الوارد
     * @param int $id معرف سند الحوالة التي سيتم تحديثها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على بيانات السند المحدثة أو رسالة خطأ إذا فشل التحديث
     */
    public function update(Request $request, $id)
    {
        // تحقق من صحة البيانات الواردة
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'note' => 'nullable|string|max:1000',
            'amount' => 'required|numeric|between:1,99999999999999.999',
            'amount_name' => 'required|string|max:255',
            'user_id' => 'required|exists:users,id',
            'sale_invoice_id' => 'required|exists:sale_invoices,id',
            'box_id' => 'required|exists:boxes,id',

            'bond_images' => 'nullable|array', // الملفات اختيارية
            'bond_images.*.mod' => 'required|in:add,edit,delete', // العملية المطلوبة: إضافة، تعديل، حذف
            'bond_images.*.file' => 'required_if:bond_images.*.mod,add|mimes:jpeg,png,jpg,gif', // الملف مطلوب عند الإضافة
            'bond_images.*.id' => 'required_if:bond_images.*.mod,edit,delete|exists:user_money_transfer_bond_images,id', // معرف الملف مطلوب عند التعديل أو الحذف
            'branch_id' => 'required|exists:branches,id',

        ]);
        // إذا فشلت عملية التحقق، قم بإرجاع رد خطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // العثور على سند الحوالة بناءً على المعرف المحدد
        $bond = UserMoneyTransferBond::find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رد خطأ
        if (!$bond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();

        try {
            // التحقق مما إذا كان مبلغ الحوالة قد تجاوز الحد المتبقي لفاتورة المبيع أم لا و التأكد من أن مبلغ السند لا يتخطى الحوالة المخصصة للمستخدم
            $requestData = $request->all();

            // اسناد معرف السند الذي يتم تعديله من أجل استثنائه من عملية الحوسبة
            $requestData['bond_id'] = $bond->id;

            $moneyTransferValidationMessage = $this->validateMoneyTransfer($requestData, 'update');
            if (!empty($moneyTransferValidationMessage)) {
                return $this->apiResponse(null, $moneyTransferValidationMessage, 403);
            }

            // تحديث سجل تاريخ التحديث في سند الحوالة
            $updateHistory = $bond->update_history ?? [];

            $updateHistory[] = [
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ];

            $bond->update_history = $updateHistory;

            if ($request->has('bond_images')) {
                $filesToAdd = [];
                foreach ($request['bond_images'] as $fileEntry) {
                    $mod = $fileEntry['mod'];
                    if ($mod === 'add') {
                        $file = $fileEntry['file'];
                        $extension = $file->getClientOriginalExtension();
                        $originalName = $file->getClientOriginalName();
                        $code = $bond->code;
                        $date = date('Y.m.d_His');

                        $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                        if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $path = $file->storeAs(
                                'UserMoneyTransferBonds',
                                $newName,
                                'images'
                            );
                            $type = FileTypeConstants::FILE_TYPE_IMAGE;
                        } 

                        $filesToAdd[] = [
                            'image' => $path,
                            'user_money_transfer_bond_id' => $bond->id,
                        ];
                    } elseif ($mod === 'edit') {
                        $UserMoneyTransferBondImage = UserMoneyTransferBondImage::find($fileEntry['id']);

                        if (!$UserMoneyTransferBondImage) {
                            continue;
                        }
                        if (isset($fileEntry['file'])) {
                            $file_path = $UserMoneyTransferBondImage->image;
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
                            $code = $bond->code;
                            $date = date('Y.m.d_His');

                            $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                            if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                                $path = $file->storeAs('UserMoneyTransferBonds', $newName, 'images');
                                $type = FileTypeConstants::FILE_TYPE_IMAGE;
                            }
                            $UserMoneyTransferBondImage->update([
                                'image' => $path,

                            ]);
                        }
                    } elseif ($mod === 'delete') {
                        $UserMoneyTransferBondImage = UserMoneyTransferBondImage::find($fileEntry['id']);
                        if (!$UserMoneyTransferBondImage) {
                            continue;
                        }
                        $file_path = $UserMoneyTransferBondImage->image;
                        $file_extension = pathinfo($file_path, PATHINFO_EXTENSION);

                        if (in_array($file_extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_IMAGE);
                        } 

                        $UserMoneyTransferBondImage->delete();
                    }
                }

                if (!empty($filesToAdd)) {
                    UserMoneyTransferBondImage::insert($filesToAdd);
                }
            }

            // تحديث بيانات سند الحوالة باستخدام البيانات الواردة في الطلب
            $bond->update($request->all());

            // إذا تم تحديث سند الحوالة بنجاح
            if ($bond) {

                // إنشاء ملف بي دي إف للسند
                $this->userMoneyTransferBondPDF($bond->id, 'update');

                // إرسال الإشعارات و تخزينها
                $this->handleUserMoneyTransferNotifications($bond, 'update');
                DB::commit();
                // إرجاع استجابة ناجحة مع بيانات سند الحوالة المحدثة
                return $this->apiResponse($bond, MessageConstants::UPDATE_SUCCESS, 200);
            }


            // إذا فشل تحديث سند الحوالة، قم بإرجاع رسالة خطأ
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * أرشفة سند الحوالة.
     *
     * يقوم هذا التابع بأرشفة سند الحوالة بناءً على معرف السند المحدد.
     *
     * @param int $id معرف سند الحوالة التي سيتم حذفها
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تمت أرشفة السند بنجاح، ورسالة خطأ إذا فشلت الأرشفة
     */
    public function delete($id)
    {
        // العثور على سند الحوالة بناءً على المعرف المحدد
        $bond = UserMoneyTransferBond::find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رد خطأ
        if (!$bond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // أرشفة سند الحوالة
        $bond->delete();

        // إرسال الإشعارات و تخزينها
        $this->handleUserMoneyTransferNotifications($bond, 'archive');

        // إذا تمت أرشفة سند الحوالة بنجاح
        if ($bond) {
            // ارجاع رسالة نجاح لعملية الأرشفة
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }


    /**
     * عرض السندات المؤرشفة مع إمكانية البحث.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedBonds(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        // استقبال البيانات المرسلة في الطلب، مثل رمز البحث، التاريخ، اسم الزبون واسم المورد
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchUserFirstName = $request->input('userFirstName');
        $searchUserLastName = $request->input('userLastName');
        $searchSaleInvoiceCode = $request->input('saleInvoiceCode');
        $searchBox = $request->input('box');
        $branchId = $request->input('branch_id');

        // بناء الاستعلام للحصول على سندات الحوالة
        $query = UserMoneyTransferBond::with([
            'user' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
            'saleInvoice' => function ($query) {
                $query->select('id', 'code', 'total_net_price');
            },
            'box' => function ($query) {
                $query->select('id', 'name');
            },
            'branch' => function ($query) {
                $query->select('id', 'name');
            },
        ]);

        // إضافة شروط البحث إلى الاستعلام
        $query->where(function ($q) use ($searchCode, $searchDate, $searchUserFirstName, $searchUserLastName, $searchSaleInvoiceCode, $searchBox, $branchId) {
            if (!empty($branchId)) {
                $q->where('branch_id', $branchId);
                }
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز السند
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ السند
            }
            if (!empty($searchUserFirstName)) {
                $q->whereHas('user', function ($query) use ($searchUserFirstName) {
                    $query->where('first_name', 'like', '%' . $searchUserFirstName . '%'); // البحث بإسم المستخدم الأول
                });
            }
            if (!empty($searchUserLastName)) {
                $q->whereHas('user', function ($query) use ($searchUserLastName) {
                    $query->where('last_name', 'like', '%' . $searchUserLastName . '%'); // البحث بإسم المستخدم الأخير
                });
            }
            if (!empty($searchSaleInvoiceCode)) {
                $q->whereHas('saleInvoice', function ($query) use ($searchSaleInvoiceCode) {
                    $query->where('code', 'like', '%' . $searchSaleInvoiceCode . '%'); // البحث بإسم المستخدم الأخير
                });
            }
            if (!empty($searchBox)) {
                $q->whereHas('box', function ($query) use ($searchBox) {
                    $query->where('name', 'like', '%' . $searchBox . '%'); // البحث بإسم العملة
                });
            }
        });

        // جلب السندات الناتجة من الاستعلام وتقسيمها على صفحات لتسهيل العرض
        $userMoneyTransferBonds = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($userMoneyTransferBonds, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * استعادة السند المؤرشفة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        // البحث عن السند المؤرشفة باستخدام المعرف
        $bond = UserMoneyTransferBond::onlyTrashed()->find($id);

        // التحقق مما إذا كانت السند المؤرشفة موجودة
        if (!$bond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // استعادة السند المؤرشفة
        $bond->restore();

        // إرسال الإشعارات و تخزينها
        $this->handleUserMoneyTransferNotifications($bond, 'restore');

        // إرجاع رد الاستجابة بنجاح الاستعادة
        return $this->apiResponse($bond, MessageConstants::RESTORE_SUCCESS, 200);
    }


    /**
     * حذف دائم لسند الحوالة.
     *
     * يقوم هذا التابع بحذف سند الحوالة بشكل دائم (بدون إمكانية استرجاعها) بناءً على معرف السند المحدد.
     *
     * @param int $id معرف سند الحوالة التي سيتم حذفها بشكل دائم
     * @return \Illuminate\Http\JsonResponse استجابة بيانات من نوع جيسون تحتوي على رسالة نجاح إذا تم حذف السند بشكل دائم 
     */
    public function forceDelete($id)
    {
        // العثور على سند الحوالة (حتى المحذوفة) بناءً على المعرف المحدد
        $bond = UserMoneyTransferBond::onlyTrashed()->find($id);

        // إذا لم يتم العثور على السند، قم بإرجاع رد خطأ
        if (!$bond) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // حذف ملف ال بي دي إف لسند الحوالة قبل حذفها بشكل دائم
        $this->userMoneyTransferBondPDF($bond->id, 'forceDelete');

        // حذف سند الحوالة بشكل دائم
        $bond->forceDelete();

        // إرسال الإشعارات و تخزينها
        $this->handleUserMoneyTransferNotifications($bond, 'delete');

        // إرجاع استجابة ناجحة بعد حذف السند بشكل دائم
        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }
}
