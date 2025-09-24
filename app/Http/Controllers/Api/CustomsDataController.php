<?php

namespace App\Http\Controllers\APi;

use App\Constants\FileTypeConstants;
use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CustomsData;
use App\Models\CustomsDataFile;
use App\Models\Product;
use App\Traits\ApiResponseTrait;
use App\Traits\FileUploadTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class CustomsDataController extends Controller
{
    use ApiResponseTrait, FileUploadTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Customs Data View Customs Data', ['only' => ['index']]);
        $this->middleware('permission:Customs Data View Customs Data By ID', ['only' => ['show']]);
        $this->middleware('permission:Customs Data Add Customs Data', ['only' => ['store']]);
        $this->middleware('permission:Customs Data Edit Customs Data', ['only' => ['update']]);
        $this->middleware('permission:Customs Data Add Customs Data|Customs Data Edit Customs Data', ['only' => ['resourceData']]);
        $this->middleware('permission:Customs Data Archive Customs Data', ['only' => ['delete']]);
        $this->middleware('permission:Customs Data View Archived Customs Data', ['only' => ['trashedProducts']]);
        $this->middleware('permission:Customs Data Restore Customs Data', ['only' => ['restore']]);
        $this->middleware('permission:Customs Data Delete Customs Data', ['only' => ['forceDelete']]);
    }

    /**
     * يستعرض البيانات الجمركية مع خيارات الفئة والمنتج والملفات المرفقة.
     * يتم فرز البيانات وجلبها بشكل مقسم على عدة صفحات.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCategory = $request->input('category');
        $searchProduct = $request->input('product');
        $purchaseInvoiceCode = $request->input('purchase_invoice_code');

        $query = CustomsData::with([
            'category' => function ($query) {
                $query->select('id', 'name');
            },
            'product' => function ($query) {
                $query->select('id', 'name');
            },
            'purchaseInvoice' => function ($query) {
                $query->select('id', 'code');
            },
            'files',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        $query->where(function ($q) use ($searchCode, $searchDate, $searchCategory, $searchProduct, $purchaseInvoiceCode) {
            if (!empty ($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty ($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%');
            }
            if (!empty ($searchCategory)) {
                $q->whereHas('category', function ($query) use ($searchCategory) {
                    $query->where('name', 'like', '%' . $searchCategory . '%');
                });
            }
            if (!empty ($searchProduct)) {
                $q->whereHas('product', function ($query) use ($searchProduct) {
                    $query->where('name', 'like', '%' . $searchProduct . '%');
                });
            }
            if (!empty ($purchaseInvoiceCode)) {
                $q->whereHas('purchaseInvoice', function ($query) use ($purchaseInvoiceCode) {
                    $query->where('code', 'like', '%' . $purchaseInvoiceCode . '%');
                });
            }
        });

        $customsData = $query->paginate(50);


        return $this->apiResponse($customsData, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * يقوم بتوفير بيانات المورد للعملية.
     * يتم جلب الفئات والمنتجات المتاحة للاستخدام.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resourceData()
    {
        $categories = Category::get();
        $products = Product::get();

        $data = [
            'categories' => $categories,
            'products' => $products,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * يقوم بحفظ بيانات جمركية جديدة مع ملفات مرفقة إن وجدت.
     * يتم التحقق من صحة البيانات المُدخلة قبل الحفظ.
     * يتم تحديد نوع الملف ومساره وحفظه.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'product_id' => 'required_without:category_id|exists:products,id',
            'category_id' => 'required_without:product_id|exists:categories,id',
            'purchase_invoice_id' => 'nullable|exists:purchase_invoices,id',
            'files.*' => 'required|mimes:jpeg,jpg,png,gif,svg,mp4,avi,mov,pdf'
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();
        try {
        $request['created_by'] = auth()->user()->id; 
        $customsData = CustomsData::create($request->all());
   

        if ($request->hasFile('files')) {

            $files = $request->file('files');

            foreach ($files as $file) {
                $path = null;
                $type = null;

                $originalName = $file->getClientOriginalName();
                $extension = $file->getClientOriginalExtension();
                $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $customsData->code . '_' . date('Y.m.d_His') . '.' . $extension;

                if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {

                    $type = FileTypeConstants::FILE_TYPE_IMAGE;
                    $path = $file->storeAs('Customs-Data-Files', $newName, 'images');

                } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {

                    $type = FileTypeConstants::FILE_TYPE_VIDEO;
                    $path = $file->storeAs('Customs-Data-Files', $newName, 'videos');

                } elseif (in_array($extension, ['pdf'])) {

                    $type = FileTypeConstants::FILE_TYPE_FILE;
                    $path = $file->storeAs('Customs-Data-Files', $newName, 'files');
                }

                CustomsDataFile::create([
                    'file' => $path,
                    'type' => $type,
                    'customs_data_id' => $customsData->id,
                ]);
            }
        }
            DB::commit();
        return $this->apiResponse($customsData, MessageConstants::STORE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم بعرض بيانات جمركية محددة مع خيارات الفئة والمنتج والملفات المرفقة.
     * في حالة وجود البيانات، يتم إرجاعها برمز 200، وإلا يتم إرجاع رسالة الخطأ برمز 404.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $customsData = CustomsData::with([
            'category' => function ($query) {
                $query->select('id', 'name');
            },
            'product' => function ($query) {
                $query->select('id', 'name');
            },
            'purchaseInvoice' => function ($query) {
                $query->select('id', 'code');
            },
            'files',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ])->find($id);

        if ($customsData) {
            return $this->apiResponse($customsData, MessageConstants::SHOW_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * يقوم بتحديث بيانات جمركية معينة.
     * يتم التحقق من صحة البيانات المُدخلة قبل التحديث.
     * يتم تحديث سجل التحديثات مع كل عملية تحديث.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'product_id' => 'required_without:category_id|exists:products,id',
            'category_id' => 'required_without:product_id|exists:categories,id',
            'purchase_invoice_id' => 'nullable|exists:purchase_invoices,id',
            'files' => 'nullable|array', // الملفات اختيارية
            'files.*.mod' => 'required|in:add,edit,delete', // العملية المطلوبة: إضافة، تعديل، حذف
            'files.*.file' => 'required_if:files.*.mod,add|mimes:jpeg,png,gif,svg,jpg,mp4,avi,mov,pdf,doc,docx,xls,xlsx,csv,xml,ppt,pptx,dwg,dxf', // الملف مطلوب عند الإضافة
            'files.*.id' => 'required_if:files.*.mod,edit,delete|exists:customs_data,id', // معرف الملف مطلوب عند التعديل أو الحذف
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $customsData = CustomsData::find($id);

        if (!$customsData) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        DB::beginTransaction();
        try {
        if ($request->product_id == null) {
            $customsData['product_id'] = null;
        }
        if ($request->category_id == null) {
            $customsData['category_id'] = null;
        }
        if ($request->purchase_invoice_id == null) {
            $customsData['purchase_invoice_id'] = null;
        }
        $updateHistory = $customsData->update_history ?? [];

        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];

        $customsData->update_history = $updateHistory;

            if ($request->has('files')) {
                $filesToAdd = [];
                foreach ($request['files'] as $fileEntry) {
                    $mod = $fileEntry['mod'];
                    if ($mod === 'add') {
                        $file = $fileEntry['file'];
                        $extension = $file->getClientOriginalExtension();
                        $originalName = $file->getClientOriginalName();
                        $code = $customsData->code;
                        $date = date('Y.m.d_His');

                        $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                        if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $path = $file->storeAs(
                                'Customs-Data-Files',
                                $newName,
                                'images'
                            );
                            $type = FileTypeConstants::FILE_TYPE_IMAGE;
                        } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {
                            $path = $file->storeAs(
                                'Customs-Data-Files',
                                $newName,
                                'videos'
                            );
                            $type = FileTypeConstants::FILE_TYPE_VIDEO;
                        } else {
                            $path = $file->storeAs(
                                'Customs-Data-Files',
                                $newName,
                                'files'
                            );
                            $type = FileTypeConstants::FILE_TYPE_FILE;
                        }

                        $filesToAdd[] = [
                            'file' => $path,
                            'type' => $type,
                            'customs_data_id' => $customsData->id,
                        ];
                    } elseif ($mod === 'edit') {
                        $CustomsDataFile = CustomsDataFile::find($fileEntry['id']);

                        if (!$CustomsDataFile) {
                            continue;
                        }
                        if (isset($fileEntry['file'])) {
                            $file_path = $CustomsDataFile->file;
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
                            $code = $customsData->code;
                            $date = date('Y.m.d_His');

                            $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                            if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                                $path = $file->storeAs('Customs-Data-Files', $newName, 'images');
                                $type = FileTypeConstants::FILE_TYPE_IMAGE;
                            } elseif (in_array($extension, [
                                'mp4',
                                'avi',
                                'mov'
                            ])) {
                                $path = $file->storeAs('Customs-Data-Files', $newName, 'videos');
                                $type = FileTypeConstants::FILE_TYPE_VIDEO;
                            } else {
                                $path = $file->storeAs('Customs-Data-Files', $newName, 'files');
                                $type = FileTypeConstants::FILE_TYPE_FILE;
                            }

                            $CustomsDataFile->update([
                                'file' => $path,
                                'type' => $type,

                            ]);
                        }
                    } elseif ($mod === 'delete') {
                        $CustomsDataFile = CustomsDataFile::find($fileEntry['id']);
                        if (!$CustomsDataFile) {
                            continue;
                        }
                        $file_path = $CustomsDataFile->file;
                        $file_extension = pathinfo($file_path, PATHINFO_EXTENSION);

                        if (in_array($file_extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_IMAGE);
                        } elseif (in_array($file_extension, ['mp4', 'avi', 'mov'])) {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_VIDEO);
                        } else {
                            $this->deleteFile($file_path, FileTypeConstants::FILE_TYPE_FILE);
                        }

                        $CustomsDataFile->delete();
                    }
                }

                if (!empty($filesToAdd)) {
                    CustomsDataFile::insert($filesToAdd);
                }
            }

        $customsData->update($request->all());
            DB::commit();
        if ($customsData) {
            return $this->apiResponse($customsData, MessageConstants::UPDATE_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * يقوم بحذف بيانات جمركية محددة.
     * يتم التحقق مما إذا كانت البيانات موجودة للحذف أم لا.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $customsData = CustomsData::find($id);

        if (!$customsData) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $customsData->delete();

        if ($customsData) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }

    /**
     * يستعرض بيانات الجمارك المحذوفة مع خيارات الفئة والمنتج والملفات المرفقة.
     * يتم فرز البيانات وجلبها بشكل مقسم على عدة صفحات.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedCustomsData(Request $request)
    {
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCategory = $request->input('category');
        $searchProduct = $request->input('product');

        $query = CustomsData::with([
            'category' => function ($query) {
                $query->select('id', 'name');
            },
            'product' => function ($query) {
                $query->select('id', 'name');
            },
            'files',
            'createdBy' => function ($query) {
                $query->select('id', 'first_name', 'last_name');
            },
        ]);

        $query->where(function ($q) use ($searchCode, $searchDate, $searchCategory, $searchProduct) {
            if (!empty ($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty ($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%');
            }
            if (!empty ($searchCategory)) {
                $q->whereHas('category', function ($query) use ($searchCategory) {
                    $query->where('name', 'like', '%' . $searchCategory . '%');
                });
            }
            if (!empty ($searchProduct)) {
                $q->whereHas('product', function ($query) use ($searchProduct) {
                    $query->where('name', 'like', '%' . $searchProduct . '%');
                });
            }
        });

        $customsData = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($customsData, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * يقوم بإستعادة بيانات الجمارك المحذوفة.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $customsData = CustomsData::withTrashed()->find($id);

        if (!$customsData) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $customsData->restore();

        return $this->apiResponse($customsData, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * يقوم بحذف بيانات الجمارك نهائيًا بما في ذلك الملفات المرفقة إن وجدت.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $customsData = CustomsData::withTrashed()->find($id);

        if (!$customsData) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $files = CustomsDataFile::where('customs_data_id', $id)->get();

        $customsData->forceDelete();

        foreach ($files as $file) {

            if ($file->type == FileTypeConstants::FILE_TYPE_IMAGE) {

                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_IMAGE);
            } elseif ($file->type == FileTypeConstants::FILE_TYPE_VIDEO) {

                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_VIDEO);
            } elseif ($file->type == FileTypeConstants::FILE_TYPE_FILE) {

                $this->deleteFile($file->file, FileTypeConstants::FILE_TYPE_FILE);
            }
        }

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }
}
