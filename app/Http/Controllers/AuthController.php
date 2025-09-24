<?php

namespace App\Http\Controllers;

use App\Constants\MessageConstants;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\InOutStorehouse;
use App\Models\NotificationsLog;
use App\Models\NotificationType;
use App\Models\Partner;
use App\Models\PriceType;
use App\Models\User;
use App\Models\UserNotificationType;
use App\Traits\ApiResponseTrait;
use App\Traits\FileUploadTrait;
use App\Traits\InvoicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;

class AuthController extends Controller
{
    use FileUploadTrait, ApiResponseTrait, InvoicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('auth:api', ['except' => ['login']]);
        $this->middleware('permission:Users View Users', ['only' => ['index']]);
        $this->middleware('permission:Users View User By ID', ['only' => ['show']]);
        $this->middleware('permission:Users Add User', ['only' => ['register']]);
        $this->middleware('permission:Users Edit User', ['only' => ['update']]);
        $this->middleware('permission:Users Add User|Users Edit User', ['only' => ['resourceData']]);
        $this->middleware('permission:Users Forget Password', ['only' => ['forgetPassword']]);
        $this->middleware('permission:Users Archive User', ['only' => ['delete']]);
        $this->middleware('permission:Users View Archived Users', ['only' => ['trashedUser']]);
        $this->middleware('permission:Users Restore User', ['only' => ['restore']]);
        $this->middleware('permission:Users Delete User', ['only' => ['forceDelete']]);
    }

    /**
     * تقوم هذه الدالة بمعالجة طلب تسجيل الدخول للمستخدم وتقوم بالتحقق من صحة البيانات المدخلة.
     * إذا كانت البيانات صحيحة، يتم إنشاء رمز مصادقة جديد للمستخدم وإرجاعه.
     * إذا كانت البيانات غير صحيحة، يتم إرجاع رسالة خطأ غير مصرح بها مع كود الاستجابة المناسب.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function login(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string|min:6',
        ]);

        // إذا فشل التحقق، إرجاع الأخطاء مع الاستجابة
        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        // محاولة المصادقة مع التحقق من صحة المدخلات
        if (!$token = auth()->attempt($validator->validated())) {
            // إذا كانت بيانات الاعتماد غير صحيحة، إرجاع رسالة خطأ "غير مصرح"
            return response()->json(['error' => 'غير مصرح'], 401);
        }

        // تغيير حالة المستخدم إلى متاح عند تسجيل الدخول
        $user = auth()->user();
        $user->available = true;
        $user->save();

        // إرجاع رمز المصادقة الجديد
        return $this->createNewToken($token);
    }

    /**
     * تقوم هذه الدالة بمعالجة طلب تسجيل المستخدم الجديد.
     * يتم التحقق من صحة البيانات المدخلة وتطبيق القواعد المحددة.
     * في حالة فشل التحقق، يتم إرجاع الأخطاء بشكل JSON مع كود 400.
     * في حالة نجاح التحقق، يتم حفظ معلومات المستخدم في قاعدة البيانات وإعادة توجيه الاستجابة برسالة نجاح مع كود 201.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|between:2,100',
            'last_name' => 'required|string|between:2,100',
            'father_name' => 'nullable|string|max:100',
            'mother_name' => 'nullable|string|max:100',
            'birth_date' => 'nullable|date',
            'birth_place' => 'nullable|string|max:255',
            'address' => 'required|string|max:255',
            'registered' => 'nullable|string|max:255',
            'national_num' => 'required|string|unique:users|max:255',
            'card_num' => 'required|string|unique:users|max:255',
            'email' => [
                'required',
                'string',
                'email',
                'unique:users',
                'max:255',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->boolean('can_email')) {
                        $allowedDomain = env('MAIL_DOMAIN');
                        if (!str_ends_with($value, '@' . $allowedDomain)) {
                            $fail('@' . $allowedDomain . ' يجب ان ينتهي الايميل ب');
                        }
                    }
                },
            ],
            'password' => 'required|string|min:6',
            'mailing_password' => 'nullable|string',
            'front_identity_image' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
            'back_identity_image' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
            'money_transfer' => 'nullable|boolean',
            'can_chat' => 'nullable|boolean',
            'can_email' => 'nullable|boolean',
            'mobile_number' => 'required|string|max:255',
            'roles_name' => 'required|array',
            'notification_types_ids' => 'nullable|array|exists:notification_types,id',
            'branch_id' => 'nullable|exists:branches,id'
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }


        $frontImage = $request->file('front_identity_image');
        $originalName = $frontImage->getClientOriginalName();
        $extension = $frontImage->getClientOriginalExtension();
        $frontImageNewName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . date('Y.m.d_His') . '.' . $extension;
        $frontImagePath = $frontImage->storeAs('Users', $frontImageNewName, 'images');

        $backImage = $request->file('back_identity_image');
        $originalName = $backImage->getClientOriginalName();
        $extension = $backImage->getClientOriginalExtension();
        $backImageNewName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . date('Y.m.d_His') . '.' . $extension;
        $backImagePath = $backImage->storeAs('Users', $backImageNewName, 'images');


        $user = User::create([
            'first_name' => $request->input('first_name'),
            'last_name' => $request->input('last_name'),
            'father_name' => $request->input('father_name'),
            'mother_name' => $request->input('mother_name'),
            'birth_date' => $request->input('birth_date'),
            'birth_place' => $request->input('birth_place'),
            'address' => $request->input('address'),
            'registered' => $request->input('registered'),
            'national_num' => $request->input('national_num'),
            'card_num' => $request->input('card_num'),
            'email' => $request->input('email'),
            'password' => bcrypt($request->input('password')),
            'mailing_password' => $request->input('mailing_password') ? Crypt::encryptString($request->input('mailing_password')) : null,
            'front_identity_image' => $frontImagePath,
            'back_identity_image' => $backImagePath,
            'money_transfer' => $request->input('money_transfer'),
            'can_chat' => $request->input('can_chat'),
            'can_email' => $request->input('can_email'),
            'mobile_number' => $request->input('mobile_number'),
            'branch_id' => $request->input('branch_id'),
            'created_by' => auth()->user()->id,
        ]);

        $user->assignRole($request->input('roles_name'));

        if (!empty($request->input('notification_types_ids'))) {
            foreach ($request->input('notification_types_ids') as $id) {
                UserNotificationType::create([
                    'user_id' => $user->id,
                    'notification_type_id' => $id
                ]);
            }
        }

        return response()->json([
            'message' => 'User successfully registered',
            'user' => $user
        ], 201);
    }

    /**
     * تقوم هذه الدالة بتسجيل خروج المستخدم.
     * تقوم بإنهاء جلسة المصادقة للمستخدم الحالي.
     * تعيد استجابة JSON برسالة نجاح بعد تسجيل الخروج.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout()
    {
        // تغيير حالة المستخدم إلى غير متاح عند تسجيل الخروج
        $user = auth()->user();
        if ($user) {
            $user->available = false;
            $user->save();
        }

        // Log out the user
        auth()->logout();
        return response()->json(['message' => 'User successfully signed out']);
    }

    /**
     * تقوم هذه الدالة بتحديث رمز المصادقة للمستخدم.
     * تقوم بتجديد رمز المصادقة الحالي وإعادة إنشاء رمز مصادقة جديد.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function refresh()
    {
        return $this->createNewToken(auth()->refresh());
    }

    /**
     * تقوم هذه الدالة بإعادة ملف تعريف المستخدم الحالي.
     * تقوم بإرجاع بيانات المستخدم المصادق عليه حالياً بشكل JSON.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function userProfile()
    {
        $user = auth()->user()->load('roles.permissions', 'notificationTypes', 'branch'); // Load roles and their related permissions
        $user->branches = Branch::all();
        return response()->json($user);
    }

    /**
     * تقوم هذه الدالة بإنشاء رمز مصادقة جديد وإعادة توجيه الاستجابة مع المعلومات اللازمة.
     * تقوم بإعادة ملف تعريف المستخدم بالإضافة إلى الأذونات المرتبطة به.
     *
     * @param string $token
     * @return \Illuminate\Http\JsonResponse
     */
    protected function createNewToken($token)
    {
        $user = User::with([
            'roles:id,name',
            'notificationTypes' => function ($query) {
                $query->with('permissions');
            },
        ])->find(auth()->user()->id);

        $permissions = [];

        foreach ($user->getRoleNames() as $roleName) {
            $role = Role::where('name', $roleName)->first();
            foreach ($role->permissions as $permission) {
                $permissions[] = $permission;
            }
        }

        $branches = Branch::all();

        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => auth()->factory()->getTTL() * 60,
            'user' => $user,
            'permissions' => $permissions,
            'branches' => $branches,
        ]);
    }

    /**
     * تقوم هذه الدالة بعرض قائمة المستخدمين باستثناء المستخدم ذو الهوية 1، مع تقسيمهم إلى صفحات.
     * تقوم بإرجاع استجابة API تحتوي على قائمة المستخدمين مع رسالة النجاح وكود الاستجابة المحدد.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $users = User::where('id', '!=', 1)
            ->when($request->query('branch_id'), function ($query) use ($request) {
                $query->where('branch_id', $request->query('branch_id'));
            })
            ->with(['roles:id,name', 'branch:id,name', 'notificationTypes'])
            ->paginate(10);

        $users->getCollection()->transform(function ($user) {
            $user->notifications = $user->notificationTypes->isNotEmpty();
            return $user;
        });

        return $this->apiResponse($users, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * تقوم هذه الدالة بإرجاع بيانات الموارد المطلوبة، مثل قائمة الأدوار.
     * تقوم بإرجاع استجابة API تحتوي على بيانات الموارد مع رسالة النجاح وكود الاستجابة المحدد.
     *
     * @return \Illuminate\Http\JsonResponse
     */

    public function resourceData()
    {
        $roles = Role::select('id', 'name')->with([
            'permissions' => function ($query) {
                $query->select('permissions.id', 'permissions.name');
            },
        ])->get();
        $notificationTypes = NotificationType::with([
            'permissions' => function ($query) {
                $query->select('permissions.id', 'permissions.name');
            },
        ])->get();
        $mailDomain = env('MAIL_DOMAIN');

        $data = [
            'roles' => $roles,
            'notification_types' => $notificationTypes,
            'mail_domain' => $mailDomain
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * تقوم هذه الدالة بعرض معلومات مستخدم معين بناءً على معرفه.
     * إذا كان المستخدم غير موجود، يتم إرجاع رسالة الخطأ المناسبة.
     * إذا كان المستخدم موجوداً، يتم إرجاع معلوماته بالإضافة إلى رسالة النجاح.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $user = User::with(['roles:id,name', 'branch:id,name'])->find($id);

        if (!$user) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        return $this->apiResponse($user, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بتحديث معلومات المستخدم بناءً على معرفه.
     * يتم التحقق من صحة البيانات المدخلة وتطبيق القواعد المحددة.
     * في حالة فشل التحقق، يتم إرجاع الأخطاء بشكل JSON مع كود 400.
     * في حالة نجاح التحقق، يتم تحديث معلومات المستخدم وإعادة توجيه الاستجابة برسالة نجاح مع كود 200.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|between:2,100',
            'last_name' => 'required|string|between:2,100',
            'father_name' => 'nullable|string|max:100',
            'mother_name' => 'nullable|string|max:100',
            'birth_date' => 'nullable|date',
            'birth_place' => 'nullable|string|max:255',
            'address' => 'required|string|max:255',
            'registered' => 'nullable|string|max:255',
            'national_num' => 'required|string|unique:users,national_num,' . $id . '|max:255',
            'card_num' => 'required|string|unique:users,card_num,' . $id . '|max:255',
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($id),
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->boolean('can_email')) {
                        $allowedDomain = env('MAIL_DOMAIN');
                        if (!str_ends_with($value, '@' . $allowedDomain)) {
                            $fail('@' . $allowedDomain . ' يجب ان ينتهي الايميل ب');
                        }
                    }
                },
            ],
            'password' => 'nullable|string|min:6',
            'mailing_password' => 'nullable|string',
            'front_identity_image' => 'image|mimes:jpeg,png,jpg,gif|max:2048',
            'back_identity_image' => 'image|mimes:jpeg,png,jpg,gif|max:2048',
            'money_transfer' => 'nullable|boolean',
            'can_chat' => 'nullable|boolean',
            'can_email' => 'nullable|boolean',
            'mobile_number' => 'required|string|max:255',
            'roles_name' => [
                'required',
                'array',
                function ($attribute, $value, $fail) use ($id) {
                    if ($id == 1) {
                        $fail('لا يمكن تعديل صلاحية الأدمن!');
                    }
                }
            ],
            'notification_types_ids' => 'nullable|array|exists:notification_types,id',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }

        $user = User::find($id);

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $user->first_name = $request->input('first_name');
        $user->last_name = $request->input('last_name');
        $user->father_name = $request->input('father_name');
        $user->mother_name = $request->input('mother_name');
        $user->birth_date = $request->input('birth_date');
        $user->birth_place = $request->input('birth_place');
        $user->address = $request->input('address');
        $user->registered = $request->input('registered');
        $user->card_num = $request->input('card_num');
        $user->email = $request->input('email');
        $user->money_transfer = $request->input('money_transfer');
        $user->can_chat = $request->input('can_chat');
        $user->can_email = $request->input('can_email');
        $user->mobile_number = $request->input('mobile_number');
        $user->branch_id = $request->input('branch_id');

        if ($request->hasFile('front_identity_image')) {
            $this->deleteFile($user->front_identity_image, 'images');

            $frontImage = $request->file('front_identity_image');
            $originalName = $frontImage->getClientOriginalName();
            $extension = $frontImage->getClientOriginalExtension();
            $frontImageNewName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . date('Y.m.d_His') . '.' . $extension;
            $user->front_identity_image = $frontImage->storeAs('Users', $frontImageNewName, 'images');
        }

        if ($request->hasFile('back_identity_image')) {
            $this->deleteFile($user->back_identity_image, 'images');

            $backImage = $request->file('back_identity_image');
            $originalName = $backImage->getClientOriginalName();
            $extension = $backImage->getClientOriginalExtension();
            $backImageNewName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . date('Y.m.d_His') . '.' . $extension;
            $user->back_identity_image = $backImage->storeAs('Users', $backImageNewName, 'images');
        }

        if ($request->has('password')) {
            $user->password = bcrypt($request->password);
        }

        if ($request->has('mailing_password')) {
            $user->mailing_password = Crypt::encryptString($request->mailing_password);
        }

        $updateHistory = $user->update_history;
        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];
        $user->update_history = $updateHistory;


        $user->save();

        if ($user->roles()->count() > 0) {
            DB::table('model_has_roles')->where('model_id', $id)->delete();
        }

        $roles = $request->input('roles_name');
        $user->assignRole($roles);

        UserNotificationType::where('user_id', $user->id)->delete();

        if (!empty($request->input('notification_types_ids'))) {
            foreach ($request->input('notification_types_ids') as $id) {
                UserNotificationType::create([
                    'user_id' => $user->id,
                    'notification_type_id' => $id
                ]);
            }
        }

        return response()->json([
            'message' => 'User updated successfully',
            'user' => $user
        ], 200);
    }

    /**
     * تقوم هذه الدالة بحذف مستخدم بناءً على معرفه.
     * يتم التحقق من عدم حذف المستخدم الإداري (ذو المعرف 1).
     * في حالة عدم وجود المستخدم، يتم إرجاع رسالة الخطأ المناسبة.
     * في حالة نجاح الحذف، يتم إرجاع رسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */

    public function delete($id)
    {
        $user = User::where('id', '!=', 1)->find($id);

        if (!$user) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $user->delete();

        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بعرض المستخدمين المحذوفين مع تقسيمهم إلى صفحات.
     * تقوم بإرجاع استجابة API تحتوي على قائمة المستخدمين المحذوفين مع رسالة النجاح وكود الاستجابة المحدد.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function trashedUser(Request $request)
    {
        $branchesValidation = $this->validateBranchAccess($request);
        if ($branchesValidation instanceof \Illuminate\Http\JsonResponse) {
            return $branchesValidation;
        }

        $users = User::onlyTrashed()
            ->when($request->query('branch_id'), function ($query) use ($request) {
                $query->where('branch_id', $request->query('branch_id'));
            })
            ->with(['roles:id,name', 'branch:id,name', 'notificationTypes'])
            ->paginate(10);
        return $this->apiResponse($users, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بإستعادة مستخدم محذوف بناءً على معرفه.
     * في حالة عدم وجود المستخدم، يتم إرجاع رسالة الخطأ المناسبة.
     * في حالة نجاح الإستعادة، يتم إرجاع رسالة النجاح المناسبة مع بيانات المستخدم المستعاد.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore($id)
    {
        $user = User::withTrashed()->find($id);

        if (!$user) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $user->restore();

        return $this->apiResponse($user, MessageConstants::RESTORE_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بحذف دائم لمستخدم بناءً على معرفه.
     * يتم التحقق من عدم حذف المستخدم الإداري (ذو المعرف 1).
     * في حالة عدم وجود المستخدم، يتم إرجاع رسالة الخطأ المناسبة.
     * في حالة نجاح الحذف الدائم، يتم إرجاع رسالة النجاح المناسبة.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forceDelete($id)
    {
        $user = User::where('id', '!=', 1)->withTrashed()->find($id);

        if (!$user) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }
        if ($user->front_identity_image) {
            $this->deleteFile($user->front_identity_image, 'images');
        }

        if ($user->back_identity_image) {
            $this->deleteFile($user->back_identity_image, 'images');
        }

        UserNotificationType::where('user_id', $user->id)->delete();

        $user->forceDelete();

        return $this->apiResponse(null, MessageConstants::FORCE_DELETE_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بتغيير كلمة مرور المستخدم وتسجيل سجل لتاريخ التحديث.
     * إذا كانت البيانات المُرسلة غير صالحة، يتم إرجاع رسالة الخطأ المناسبة.
     * إذا لم يتم العثور على المستخدم، يتم إرجاع رسالة الخطأ المناسبة.
     * بعد تغيير كلمة المرور بنجاح، يتم إضافة سجل تحديث جديد لتاريخ التحديث.
     *
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function forgetPassword(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'password' => 'required|string|min:6',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }

        $user = User::find($id);

        if (!$user) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $userDataPassword = bcrypt($request->password);
        $user->update(['password' => bcrypt($userDataPassword)]);

        $updateHistory = $user->update_history;

        $updateHistory[] = [
            'user_id' => auth()->user()->id,
            'timestamp' => now()->toDateTimeString()
        ];

        $user->update_history = $updateHistory;

        return response()->json([
            'message' => 'User updated successfully',
            'user' => $user
        ], 200);
    }

    public function switchAvailability()
    {
        $user = User::find(auth()->user()->id);

        $user->available = !$user->available;

        $user->save();

        return response()->json([
            'message' => 'User availability updated successfully',
            'user' => $user
        ], 200);
    }


    /**
     * جلب إشعارات المستخدم.
     *
     * @param int $user_id الهوية الخاصة بالمستخدم لجلب إشعاراته.
     * @return Illuminate\Http\JsonResponse استجابة JSON تحتوي على إشعارات المستخدم.
     */
    public function getUserNotifications()
    {
        $userId = auth()->user()->id;
        $user = User::find($userId);
        $notificationsCount = $user->notificationLogs()->count();
        $notifications = $user->notificationLogs()->orderBy('created_at', 'desc') // ترتيب بناءً على created_at بالترتيب النازل (من الأحدث إلى الأقدم)
            ->paginate(10);

        $price = PriceType::where('name', 'متوسط سعر الشراء')->first(); // من أجل تقرير ميزانية الشريك
        $priceType = $price->name;
        $priceId = $price->id;

        foreach ($notifications as $notify) {
            // if ($notify['notifiable_type'] == 'InOutStorehouse') {
            //     if (InOutStorehouse::withTrashed()->find($notify['notifiable_id'])->type == 1) {
            //         $notify['notifiable_type'] = 'InStorehouse';
            //     } else {
            //         $notify['notifiable_type'] = 'OutStorehouse';
            //     }
            // }
            if ($notify['notifiable_type'] == 'InOutStorehouse') {
                $storehouse = InOutStorehouse::withTrashed()->find($notify['notifiable_id']);
                if ($storehouse) {
                    $notify['notifiable_type'] = $storehouse->type == 1 ? 'InStorehouse' : 'OutStorehouse';
                } else {
                    $notify['notifiable_type'] = 'UnknownStorehouse'; // fallback if deleted
                }
            }
            if ($notify['notifiable_type'] == 'Customer') {
                $customer = Customer::withTrashed()->find($notify['notifiable_id']);
                $notify['notifiable_type'] = 'CustomerBalanceExceededMax';
                $notify['customer_name'] = $customer->name;
                $notify['currency_id'] = $customer->currency_id;
                $notify['currency_name'] = $customer->currency->name;
                $notify['currency_is_default'] = $customer->currency->is_default;
            }
            if ($notify['notifiable_type'] == 'Partner') {
                $partner = Partner::withTrashed()->find($notify['notifiable_id']);
                $notify['notifiable_type'] = 'PartnerExpensesExceededShare';
                $notify['partner_name'] = $partner->name;
                $notify['currency_id'] = $partner->currency_id;
                $notify['currency_name'] = $partner->currency->name;
                $notify['category_id'] = $partner->category->id;
                $notify['category_name'] = $partner->category->name;
                $notify['price_type'] = $priceType;
                $notify['price_type_id'] = $priceId;
            }
        }
        $data = [
            'notificationsCount' => $notificationsCount,
            'notifications' => $notifications,
        ];
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * يحصل على الإشعارات التي لم يقرأها المستخدم.
     *
     * @param int $user_id الهوية الخاصة بالمستخدم لجلب إشعاراته.
     * @return Illuminate\Http\JsonResponse استجابة JSON تحتوي على الإشعارات التي لم يقرأها المستخدم.
     */
    public function getUnreadNotifications()
    {
        $userId = auth()->user()->id;
        $user = User::find($userId);
        $notificationsCount = $user->notificationLogs()->where('read', 0)->count();
        $data = [
            'notificationsCount' => $notificationsCount,
        ];
        return $this->apiResponse($data, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تحديث حالة الإشعار غير المقروءة إلى مقروءة.
     *
     * @param int $id معرف الإشعار الذي يجب تحديث حالته.
     * @return Illuminate\Http\JsonResponse استجابة JSON تحتوي على الإشعار بعد التحديث.
     */
    public function updateUnreadToReadNotification($id)
    {
        $notification = NotificationsLog::find($id);
        $notification->read = 1;
        $notification->save();
        return $this->apiResponse($notification, MessageConstants::UPDATE_SUCCESS, 200);
    }

    /**
     * تحديث حالة الإشعارات غير المقروءة إلى مقروءة.
     *
     * @param int $id معرف الإشعار الذي يجب تحديث حالته.
     * @return Illuminate\Http\JsonResponse استجابة JSON تحتوي على الإشعار بعد التحديث.
     */
    public function updateUnreadToReadNotifications()
    {
        $userId = auth()->user()->id;
        $user = User::find($userId);
        $notifications = $user->notificationLogs()
            ->where('read', 0)
            ->get();

        if ($notifications->count() == 0) {
            return $this->apiResponse(null, 'لا يوجد رسائل غير مقروءة', 200);
        }
        foreach ($notifications as $notification) {
            $notification->read = 1;
            $notification->save();
        }
        $data = [
            'notificationsCount' => $notifications->count(),
            'notifications' => $notifications,
        ];
        return $this->apiResponse($data, MessageConstants::UPDATE_SUCCESS, 200);
    }

}
