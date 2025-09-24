<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\DB;


class RoleController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Roles View Roles', ['only' => ['index']]);
        $this->middleware('permission:Roles View Role By ID', ['only' => ['show']]);
        $this->middleware('permission:Roles Add Role', ['only' => ['store']]);
        $this->middleware('permission:Roles Edit Role', ['only' => ['update']]);
        $this->middleware('permission:Roles Edit Role|Roles Add Role', ['only' => ['permissions']]);
        $this->middleware('permission:Roles Delete Role', ['only' => ['delete']]);
    }

    /**
     * تقوم هذه الدالة بعرض قائمة الأدوار مع تقسيمها إلى صفحات.
     * في حالة نجاح الاستعلام، يتم إرجاع رسالة النجاح المناسبة مع بيانات الأدوار.
     * في حالة عدم نجاح الاستعلام، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        // $roles = Role::where('id', '!=', 1)->paginate(10);
        $roles = Role::with('relatedRoles')->paginate(10);
        return $this->apiResponse($roles, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بعرض قائمة الصلاحيات ما عدا جلب و تعديل معلومات الشركة و تصدير و استيراد قاعدة البيانات و بعض صلاحيات المحادثات الخاصة بالمسؤلين فقط.
     * في حالة نجاح الاستعلام، يتم إرجاع رسالة النجاح المناسبة مع بيانات الصلاحيات.
     * في حالة عدم نجاح الاستعلام، يتم إرجاع رسالة الخطأ المناسبة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function permissions()
    {
        $permissions = Permission::where('name', '!=', 'Company Settings Update Settings')
        ->where('name', '!=', 'Company Settings Get Settings')
        ->where('name', '!=', 'DataBase Export')
        ->where('name', '!=', 'DataBase Import')
        ->where('name', '!=', 'DataBase Empty Tables')
        ->where('name', '!=', 'WhatsApp Service Toggle')
        ->where('name', '!=', 'Chats Relate Chat Roles')
        ->where('name', '!=', 'Chats View All Chats')
        ->where('name', '!=', 'Chats Delete Chat')
        ->where('name', '!=', 'Chats Delete Message')
        ->get();

        return $this->apiResponse($permissions, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بإنشاء دور جديد بناءً على البيانات المقدمة.
     * يتم التحقق من صحة البيانات المدخلة وتطبيق القواعد المحددة.
     * في حالة عدم نجاح الاستعلام، يتم إرجاع رسالة الخطأ المناسبة.
     * في حالة نجاح الاستعلام، يتم إرجاع رسالة النجاح المناسبة مع بيانات الدور الجديد.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|unique:roles|max:255',
            'permissions_IDs' => 'required|array',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        DB::beginTransaction();

        try {

        $role = Role::create(['name' => $request->input('name')]);

        $permissions_IDs = $request->input('permissions_IDs');
        $permissions = [];
        foreach ($permissions_IDs as $id) {
            $permissions[] = Permission::find($id);
        }

        $role->syncPermissions($permissions);

        $adminRole = Role::where('name', 'Admin')->first();
        $request['role_id'] = $adminRole->id;
        $request['related_role_IDs'] = [$role->id];
        $chatController = new ChatController();
        $chatController = $chatController->relateRoles($request);

        DB::commit();
        if ($role) {
            return $this->apiResponse($role, MessageConstants::STORE_SUCCESS, 201);
        }

        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * تقوم هذه الدالة بعرض بيانات دور معين بناءً على معرفه.
     * يتم التحقق من عدم وجود الدور الإداري (ذو المعرف 1).
     * في حالة عدم وجود الدور، يتم إرجاع رسالة الخطأ المناسبة.
     * في حالة نجاح العملية، يتم إرجاع بيانات الدور مع الصلاحيات المرتبطة به.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $role = Role::with(['permissions'])->where('id', '!=', 1)->find($id);

        if ($role) {
            return $this->apiResponse($role, MessageConstants::SHOW_SUCCESS, 200);
        }
        return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
    }

    /**
     * تقوم هذه الدالة بتحديث بيانات دور معين بناءً على البيانات المقدمة.
     * يتم التحقق من صحة البيانات المدخلة وتطبيق القواعد المحددة.
     * في حالة عدم نجاح العملية، يتم إرجاع رسالة الخطأ المناسبة.
     * في حالة نجاح العملية، يتم إرجاع بيانات الدور المحدثة مع الصلاحيات المحدثة.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('roles')->ignore($id),
                'max:255',
            ],
            'permissions_IDs' => 'required|array',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $role = Role::where('id', '!=', 1)->find($id);

        if (!$role) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        DB::beginTransaction();

        try {
        $role->update($request->all());

        $permissions_IDs = $request->input('permissions_IDs');
        $permissions = [];
        foreach ($permissions_IDs as $id) {
            $permissions[] = Permission::find($id);
        }

        $role->syncPermissions($permissions);
        DB::commit();
        if ($role) {
            return $this->apiResponse($role, MessageConstants::UPDATE_SUCCESS, 200);
        }
          } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * تقوم هذه الدالة بحذف دور معين بناءً على معرفه.
     * يتم التحقق من عدم وجود الدور الإداري (ذو المعرف 1).
     * في حالة عدم وجود الدور، يتم إرجاع رسالة الخطأ المناسبة.
     * في حالة نجاح العملية، يتم إرجاع رسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete($id)
    {
        $role = Role::whereNotIn('name', ['Admin', 'Inactive'])->find($id);

        if (!$role) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $role->delete();

        if ($role) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }
}
