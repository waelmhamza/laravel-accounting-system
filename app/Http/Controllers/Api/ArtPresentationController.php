<?php

namespace App\Http\Controllers\Api;

use App\Constants\FileTypeConstants;
use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\ArtPresentation;
use App\Models\ArtPresentationFile;
use App\Models\Category;
use App\Models\Product;
use App\Traits\ApiResponseTrait;
use App\Traits\FileUploadTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;


class ArtPresentationController extends Controller
{
    
    use ApiResponseTrait, FileUploadTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Art Presentations View Art Presentations', ['only' => ['index']]);
        $this->middleware('permission:Art Presentations View Art Presentation By ID', ['only' => ['show']]);
        $this->middleware('permission:Art Presentations Add Art Presentation', ['only' => ['store']]);
        $this->middleware('permission:Art Presentations Edit Art Presentation', ['only' => ['update']]);
        $this->middleware('permission:Art Presentations Add Art Presentation|Art Presentations Edit Art Presentation', ['only' => ['resourceData']]);
        $this->middleware('permission:Art Presentations Archive Art Presentation', ['only' => ['delete']]);
        $this->middleware('permission:Art Presentations View Archived Art Presentation', ['only' => ['trashedProducts']]);
        $this->middleware('permission:Art Presentations Restore Art Presentation', ['only' => ['restore']]);
        $this->middleware('permission:Art Presentations Delete Art Presentation', ['only' => ['forceDelete']]);
    }

    /**
     * يقوم بعرض قائمة العروض الفنية.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCategory = $request->input('category');
        $searchProduct = $request->input('product');

        $query = ArtPresentation::with([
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

        $artPresentations = $query->paginate(50);

        return $this->apiResponse($artPresentations, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * يقوم بتوفير بيانات المورد اللازمة لإنشاء العروض الفنية.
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
     * يقوم بإنشاء عرض فني جديد.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'product_id' => 'exists:products,id',
            'category_id' => 'exists:categories,id',
            'files.*' => 'mimes:jpeg,png,gif,svg,jpg,mp4,avi,mov,pdf,doc,docx,xls,xlsx,csv,xml,ppt,pptx'
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        
        $request['created_by'] = auth()->user()->id;

        DB::beginTransaction();
        try {
        $artPresentation = ArtPresentation::create($request->all());

        if ($request->hasFile('files')) {

            $files = $request->file('files');

            foreach ($files as $file) {
                $path = null;
                $type = null;

                $originalName = $file->getClientOriginalName();
                $extension = $file->getClientOriginalExtension();
                $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $artPresentation->code . '_' . date('Y.m.d_His') . '.' . $extension;

                if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {

                    $path = $file->storeAs('Art-Presentation-File', $newName, 'images');
                    $type = FileTypeConstants::FILE_TYPE_IMAGE;

                } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {

                    $path = $file->storeAs('Art-Presentation-File', $newName, 'videos');
                    $type = FileTypeConstants::FILE_TYPE_VIDEO;

                } elseif (in_array($extension, ['pdf','doc','docx','xls','xlsx','csv','xml','ppt','pptx'])) {

                    $path = $file->storeAs('Art-Presentation-File', $newName, 'files');
                    $type = FileTypeConstants::FILE_TYPE_FILE;

                }

                ArtPresentationFile::create([
                    'file' => $path,
                    'type' => $type,
                    'art_presentation_id' => $artPresentation->id,
                ]);
            }
        }
            DB::commit();
        return $this->apiResponse($artPresentation, MessageConstants::STORE_SUCCESS, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
        
    }

    /**
     * يقوم بعرض عرض فني محدد.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $artPresentation = ArtPresentation::with([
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
        ])->find($id);

        if ($artPresentation) {
            return $this->apiResponse($artPresentation, MessageConstants::SHOW_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * يقوم بتحديث عرض فني محدد.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'product_id' => 'exists:products,id',
            'category_id' => 'exists:categories,id',
            'files' => 'nullable|array', // الملفات اختيارية
            'files.*.mod' => 'required|in:add,edit,delete', // العملية المطلوبة: إضافة، تعديل، حذف
            'files.*.file' => 'required_if:files.*.mod,add|mimes:jpeg,png,gif,svg,jpg,mp4,avi,mov,pdf,doc,docx,xls,xlsx,csv,xml,ppt,pptx,dwg,dxf', // الملف مطلوب عند الإضافة
            'files.*.id' => 'required_if:files.*.mod,edit,delete|exists:art_presentation_files,id', // معرف الملف مطلوب عند التعديل أو الحذف
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $artPresentation = ArtPresentation::find($id);

        if (!$artPresentation) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();

        try {
        $updateHistory = $artPresentation->update_history ?? [];

        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];

        $artPresentation->update_history = $updateHistory;

        if ($request->product_id == null) {
            $artPresentation['product_id'] = null;
        }

        if ($request->category_id == null) {
            $artPresentation['category_id'] = null;
        }

            if ($request->has('files')) {
                $filesToAdd = [];
                foreach ($request['files'] as $fileEntry) {
                    $mod = $fileEntry['mod'];
                    if ($mod === 'add') {
                        $file = $fileEntry['file'];
                        $extension = $file->getClientOriginalExtension();
                        $originalName = $file->getClientOriginalName();
                        $code = $artPresentation->code;
                        $date = date('Y.m.d_His');

                        $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                        if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                            $path = $file->storeAs(
                                'Art-Presentation-File',
                                $newName,
                                'images'
                            );
                            $type = FileTypeConstants::FILE_TYPE_IMAGE;
                        } elseif (in_array($extension, ['mp4', 'avi', 'mov'])) {
                            $path = $file->storeAs(
                                'Art-Presentation-File',
                                $newName,
                                'videos'
                            );
                            $type = FileTypeConstants::FILE_TYPE_VIDEO;
                        } else {
                            $path = $file->storeAs(
                                'Art-Presentation-File',
                                $newName,
                                'files'
                            );
                            $type = FileTypeConstants::FILE_TYPE_FILE;
                        }

                        $filesToAdd[] = [
                            'file' => $path,
                            'type' => $type,
                            'art_presentation_id' => $artPresentation->id,
                        ];
                    } elseif ($mod === 'edit') {
                        $ArtPresentationFile = ArtPresentationFile::find($fileEntry['id']);

                        if (!$ArtPresentationFile) {
                            continue;
                        }
                        if (isset($fileEntry['file'])) {
                            $file_path = $ArtPresentationFile->file;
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
                            $code = $artPresentation->code;
                            $date = date('Y.m.d_His');

                            $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $code . '_' . $date . '.' . $extension;

                            if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                                $path = $file->storeAs('Art-Presentation-File', $newName, 'images');
                                $type = FileTypeConstants::FILE_TYPE_IMAGE;
                            } elseif (in_array($extension, [
                                'mp4',
                                'avi',
                                'mov'
                            ])) {
                                $path = $file->storeAs('Art-Presentation-File', $newName, 'videos');
                                $type = FileTypeConstants::FILE_TYPE_VIDEO;
                            } else {
                                $path = $file->storeAs('Art-Presentation-File', $newName, 'files');
                                $type = FileTypeConstants::FILE_TYPE_FILE;
                            }

                            $ArtPresentationFile->update([
                                'file' => $path,
                                'type' => $type,
                           
                            ]);
                        }
                    } elseif ($mod === 'delete') {
                        $projectFile = ArtPresentationFile::find($fileEntry['id']);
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
                    ArtPresentationFile::insert($filesToAdd);
                }
            }
        $artPresentation->update($request->all());
            DB::commit();
        if ($artPresentation) {
            return $this->apiResponse($artPresentation, MessageConstants::UPDATE_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }

    }

    /**
     * يقوم بحذف عرض فني محدد.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $artPresentation = ArtPresentation::find($id);

        if (!$artPresentation) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $artPresentation->delete();

        if ($artPresentation) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }

    /**
     * يقوم بعرض العروض الفنية المحذوفة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedCustomsData(Request $request)
    {
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCategory = $request->input('category');
        $searchProduct = $request->input('product');

        $query = ArtPresentation::with([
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

        $artPresentations = $query->onlyTrashed()->paginate(50);

        return $this->apiResponse($artPresentations, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * يقوم بإستعادة عرض فني محدد من الحذف.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $artPresentation = ArtPresentation::withTrashed()->find($id);

        if (!$artPresentation) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $artPresentation->restore();

        return $this->apiResponse($artPresentation, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * يقوم بحذف عرض فني نهائيًا من قاعدة البيانات.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $artPresentation = ArtPresentation::withTrashed()->find($id);

        if (!$artPresentation) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $files = ArtPresentationFile::where('art_presentation_id', $id)->get();

        $artPresentation->forceDelete();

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
