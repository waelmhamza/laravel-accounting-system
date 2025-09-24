<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Jobs\SetEnvVariables;
use App\Models\Bank;
use App\Models\Box;
use App\Models\Branch;
use App\Models\City;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Exchange;
use App\Models\Guide;
use App\Models\MoneyTransfersCompany;
use App\Models\User;
use App\Traits\ApiResponseTrait;
use App\Traits\FileUploadTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use App\Models\NotificationType;
use App\Models\UserNotificationType;
use App\Models\NotificationTypePermission;
use App\Models\PriceType;
use App\Models\Statement;
use App\Models\StockExchange;
use App\Models\Storehouse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

class CompanySettingController extends Controller
{
    use ApiResponseTrait, FileUploadTrait;

    public function __construct()
    {
        $this->middleware('permission:Company Settings Update Settings', ['only' => ['update']]);
        $this->middleware('permission:Company Settings Get Settings', ['only' => ['index']]);
    }

    /**
     * التحقق من وجود إعدادات الشركة
     * 
     * تقوم هذه الدالة بالتحقق مما إذا كانت إعدادات الشركة موجودة بالفعل.
     * 
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على حالة التحقق.
     */
    public function check()
    {
        // تعيين القيمة الافتراضية للتحقق كـ false
        $check = false;

        // الحصول على إعدادات الشركة الأولى (إن وجدت)
        $companySettings = CompanySetting::first();

        // إذا كانت إعدادات الشركة موجودة، تعيين القيمة للتحقق كـ true
        if ($companySettings)
            $check = true;

        // إرجاع الاستجابة بحالة التحقق
        return $this->apiResponse($check, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * الحصول على اسم الشركة والشعارات.
     *
     * @return \Illuminate\Http\JsonResponse استجابة بصيغة JSON تحتوي على اسم الشركة والشعارات.
     */
    public function getNameAndLogos()
    {
        // الحصول على إعدادات الشركة الأولى من قاعدة البيانات
        $company = CompanySetting::first();

        // إذا لم يتم العثور على إعدادات الشركة، إرجاع استجابة بخطأ "غير موجود"
        if (!$company) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        $mailServiceEnabled = env('MAIL_DOMAIN') &&
            env('MAIL_MAILER') &&
            env('MAIL_HOST') &&
            env('MAIL_PORT') &&
            env('MAIL_ENCRYPTION') &&
            env('IMAP_HOST') &&
            env('IMAP_PORT') &&
            env('IMAP_ENCRYPTION');

        // إعداد البيانات المطلوبة للاستجابة
        $data = [
            'name' => $company->name,
            'logo_one' => $company->logo_one,
            'logo_two' => $company->logo_two,
            'logo_three' => $company->logo_three,
            'logo_four' => $company->logo_four,
            'mail_service' => $mailServiceEnabled ? true : false,
            'pusher_app_key' => env('PUSHER_APP_KEY'),
            'pusher_app_cluster' => env('PUSHER_APP_CLUSTER'),
        ];

        // إرجاع استجابة بنجاح تحتوي على البيانات المطلوبة
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }


    /**
     * دالة index تقوم بجلب إعدادات الشركة المخزنة في قاعدة البيانات.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        // جلب إعدادات الشركة من قاعدة البيانات
        $companySettings = CompanySetting::first();

        // إرجاع الاستجابة بنجاح مع البيانات
        return $this->apiResponse($companySettings, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تخزين إعدادات الشركة والمستخدم الإداري
     * 
     * تقوم هذه الدالة بإنشاء إعدادات الشركة، وإنشاء المستخدم الإداري،
     * وتكوين الأدوار والأذونات، وأنواع الإشعارات والأذونات المرتبطة بها،
     * وإنشاء العملة الافتراضية وصندوقها الافتراضي، وإنشاء بيانات تجريبية،
     * بالإضافة إلى التحقق من صحة البيانات المدخلة وتكوين البيئة (env).
     * 
     * @param \Illuminate\Http\Request $request طلب HTTP يحتوي على بيانات الإدخال.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على البيانات أو رسالة خطأ.
     */
    public function store(Request $request)
    {
        // التحقق مما إذا كانت إعدادات الشركة موجودة بالفعل
        if (CompanySetting::exists()) {
            return $this->apiResponse(null, 'Company settings already exist.', 400);
        }

        // التحقق مما إذا كان هناك مستخدمون موجودون بالفعل
        if (User::exists()) {
            return $this->apiResponse(null, 'Users already exist.', 400);
        }

        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'logo_one' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'logo_two' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'logo_three' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'logo_four' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'email' => 'required|email',
            'phone' => 'nullable|string|max:20',
            'mobile' => 'nullable|string|max:20',
            'whatsapp' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'admin_email' => 'required|string|email|max:255',
            'password' => 'required|string|confirmed|min:6',
            'mailing_password' => 'nullable|string|max:255',
            'default_currency_name' => 'required|string|max:255',
            'default_currency_type' => 'required|string|max:255',
            'default_box_name' => 'required|string|max:255',
            'default_city_name' => 'required|string|max:255',
            'default_branch_name' => 'required|string|max:255',
            'default_branch_phone' => 'nullable|string|max:255',
            'default_branch_address' => 'nullable|string|max:255',
            'price_types' => 'nullable|array',
            'price_types.*' => 'required|string|max:255',
            'WEB_URL' => 'required|url',
            'PUSHER_APP_ID' => 'required|string',
            'PUSHER_APP_KEY' => 'required|string',
            'PUSHER_APP_SECRET' => 'required|string',
            'PUSHER_APP_CLUSTER' => 'required|string',

            'MAIL_DOMAIN' => 'nullable|string',
            'MAIL_MAILER' => 'nullable|string',
            'MAIL_HOST' => 'nullable|string',
            'MAIL_PORT' => 'nullable|string',
            'MAIL_ENCRYPTION' => 'nullable|string',
            'IMAP_HOST' => 'nullable|string',
            'IMAP_PORT' => 'nullable|string',
            'IMAP_ENCRYPTION' => 'nullable|string',
            
            'ULTRAMSG_TOKEN' => 'nullable|string',
            'ULTRAMSG_URL' => 'nullable|url',
            'qr_image_path' => 'nullable|mimes:jpeg,jpg,png,gif',

        ]);

        // إذا فشل التحقق، إرجاع الأخطاء مع الاستجابة
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // التحقق من صحة إعدادات البريد الإلكتروني
        if ($request->filled('MAIL_DOMAIN') ||
            $request->filled('MAIL_MAILER') ||
            $request->filled('MAIL_HOST') ||
            $request->filled('MAIL_PORT') ||
            $request->filled('MAIL_ENCRYPTION') ||
            $request->filled('IMAP_HOST') ||
            $request->filled('IMAP_PORT') ||
            $request->filled('IMAP_ENCRYPTION')) {
            $emailValidator = Validator::make($request->all(), [
                'MAIL_DOMAIN' => 'required|string',
                'MAIL_MAILER' => 'required|string',
                'MAIL_HOST' => 'required|string',
                'MAIL_PORT' => 'required|string',
                'MAIL_ENCRYPTION' => 'required|string',
                'IMAP_HOST' => 'required|string',
                'IMAP_PORT' => 'required|string',
                'IMAP_ENCRYPTION' => 'required|string',
            ]);

            if ($emailValidator->fails()) {
                return $this->apiResponse(null, $emailValidator->errors(), 400);
            }
        }

        // التحقق من صحة إعدادات Ultramsg
        if ($request->filled('ULTRAMSG_TOKEN') || $request->filled('ULTRAMSG_URL')) {
            $ultramsgValidator = Validator::make($request->all(), [
                'ULTRAMSG_TOKEN' => 'required|string',
                'ULTRAMSG_URL' => 'required|url',
            ]);

            if ($ultramsgValidator->fails()) {
                return $this->apiResponse(null, $ultramsgValidator->errors(), 400);
            }
        }

        // بدء عملية المعاملة (Transaction)
        DB::beginTransaction();
        try {
            // إنشاء إعدادات الشركة
            $this->createCompanySetting($request);

            // إنشاء المستخدم الإداري
            $admin = $this->createAdminUser($request);

            // إنشاء الأدوار والأذونات للمستخدم الإداري
            $this->createAdminRoleAndPermissions($admin);

            // إنشاء أنواع الإشعارات والأذونات المرتبطة بها
            $this->createNotificationTypesAndPermissions($admin);

            // إنشاء العملة الافتراضية و صندوقها الافتراضي انواع الأسعار
            $this->createDefaultCurrencyBoxPriceTypes($request->input('default_currency_name'), $request->input('default_currency_type'), $request->input('default_box_name'), $request->input('price_types'), $admin->id);

            // إنشاء الفرع الافتراضي و مدينته الافتراضية
            $this->createDefaultBranchCity( $request->input('default_city_name'),$request->input('default_branch_name'),
            $request->input('default_branch_phone'), $request->input('default_branch_address'),$admin->id);

            // إنشاء بيانات تجريبية (اختياري)
            $this->createFakeData($admin->id);

            // مصادقة المستخدم الإداري وإنشاء رمز المصادقة
            $request['email'] = $request['admin_email'];
            $credentials = $request->only(['email', 'password']);
            $token = auth()->attempt($credentials);
            $token = $this->createNewToken($token);



            // تأكيد عملية المعاملة
            DB::commit();

            // تحضير بيانات بيئة المشروع من أجل إرسالها إلى وظيفتها
            $envData = $request->only([
                'WEB_URL',
                'MAIL_DOMAIN',
                'MAIL_MAILER',
                'MAIL_HOST',
                'MAIL_PORT',
                'MAIL_ENCRYPTION',
                'IMAP_HOST',
                'IMAP_PORT',
                'IMAP_ENCRYPTION',
                'PUSHER_APP_ID',
                'PUSHER_APP_KEY',
                'PUSHER_APP_SECRET',
                'PUSHER_APP_CLUSTER',
                'ULTRAMSG_TOKEN',
                'ULTRAMSG_URL'
            ]);

            $this->setEnvVariables($envData);

            $branches = Branch::all();
            // إرجاع الاستجابة بنجاح مع البيانات
            return $this->apiResponse([
                'token' => $token,
                'branches' => $branches,
            ], MessageConstants::QUERY_EXECUTED, 201);
        } catch (\Exception $e) {
            // في حالة حدوث خطأ، إلغاء عملية المعاملة
            DB::rollBack();

            // إرجاع الاستجابة مع رسالة الخطأ
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * إنشاء إعدادات الشركة وتحميل الشعارات إذا تم توفيرها.
     *
     * @param \Illuminate\Http\Request $request طلب HTTP يحتوي على بيانات الإدخال
     * @return \App\Models\CompanySetting إعدادات الشركة التي تم إنشاؤها
     */
    protected function createCompanySetting($request)
    {
        // تحميل الشعار الأول إذا كان موجودًا
        $logoOnePath = $this->uploadLogo($request, 'logo_one');

        // تحميل الشعار الثاني إذا كان موجودًا
        $logoTwoPath = $this->uploadLogo($request, 'logo_two');

        // تحميل الشعار الثالث إذا كان موجودًا
        $logoThreePath = $this->uploadLogo($request, 'logo_three');

        // تحميل الشعار الرابع إذا كان موجودًا
        $logoFourPath = $this->uploadLogo($request, 'logo_four');



        // إنشاء إعدادات الشركة في قاعدة البيانات
        $CompanySetting=    CompanySetting::create([
            'name' => $request->input('name'), // اسم الشركة
            'logo_one' => $logoOnePath, // مسار الشعار الأول
            'logo_two' => $logoTwoPath, // مسار الشعار الثاني
            'logo_three' => $logoThreePath, // مسار الشعار الثالث
            'logo_four' => $logoFourPath, // مسار الشعار الرابع
            'email' => $request->input('email'), // البريد الإلكتروني للشركة
            'phone' => $request->input('phone'), // رقم الهاتف
            'mobile' => $request->input('mobile'), // رقم الجوال
            'whatsapp' => $request->input('whatsapp'), // رقم الواتساب
            'address' => $request->input('address'), // العنوان
        ]);

        if ($request->hasFile('qr_fake_path')) {
            $file = $request->file('qr_fake_path');
            $originalName = $file->getClientOriginalName();
            $extension = $file->getClientOriginalExtension();
            $newName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . $CompanySetting->name . date('Y.m.d_His') . '.' . $extension;
            $filePath = $file->storeAs('QR-Fake-image', $newName, 'files'); // رفع الملف إلى مجلد
            $CompanySetting->update(['qr_fake_path' => $filePath]);
        }
        return  $CompanySetting;


    }

    /**
     * رفع الشعار وتحديث مساره إذا لزم الأمر.
     *
     * @param \Illuminate\Http\Request $request
     * @param string $logoField اسم الحقل في الطلب
     * @param string|null $currentLogoPath مسار الشعار الحالي (إذا كان موجوداً)
     * @param bool $deleteFlag إذا كان مطلوب حذف الشعار
     * @return string|null المسار الجديد للشعار
     */
    protected function uploadLogo($request, $logoField, $currentLogoPath = null, $deleteFlag = false)
    {
        // إذا تم توفير شعار جديد
        if ($request->hasFile($logoField)) {
            // حذف الشعار القديم إذا كان موجوداً
            if ($currentLogoPath && file_exists(public_path('images/' . $currentLogoPath))) {
                unlink(public_path('images/' . $currentLogoPath));
            }

            $logo = $request->file($logoField);
            $originalName = $logo->getClientOriginalName();
            $extension = $logo->getClientOriginalExtension();
            $logoNewName = $logoField . '_' . pathinfo($originalName, PATHINFO_FILENAME) . '_' . date('Y.m.d_His') . '.' . $extension;
            return $logo->storeAs('Company', $logoNewName, 'images');
        }

        // إذا كان مطلوب حذف الشعار الحالي
        if ($deleteFlag && $currentLogoPath) {
            if (file_exists(public_path('images/' . $currentLogoPath))) {
                unlink(public_path('images/' . $currentLogoPath));
            }
            return null;
        }

        // إذا لم يتم تقديم شعار جديد ولا يوجد طلب لحذف الشعار، يتم عدم القيام بأي شيء
        return $currentLogoPath;
    }



    /**
     * إنشاء مستخدم المدير (Admin) باستخدام بيانات الإدخال.
     *
     * @param \Illuminate\Http\Request $request طلب HTTP يحتوي على بيانات الإدخال
     * @return \App\Models\User المستخدم الذي تم إنشاؤه
     */
    protected function createAdminUser($request)
    {
        // إنشاء مستخدم المدير باستخدام البيانات المدخلة
        return User::create([
            "first_name" => $request->input('name'), // الاسم الأول للمدير يكون اسم الشركة
            "last_name" => " ", // الاسم الأخير (فارغ في هذه الحالة)
            "address" => " ", // العنوان (فارغ في هذه الحالة)
            "national_num" => " ", // الرقم الوطني (فارغ في هذه الحالة)
            "card_num" => " ", // رقم البطاقة (فارغ في هذه الحالة)
            "email" => $request->input('admin_email'), // البريد الإلكتروني للمدير
            "password" => bcrypt($request->input('password')), // كلمة المرور (مشفرة)
            "mailing_password" => Crypt::encryptString($request->input('mailing_password')), // كلمة مرور خدمة الايميل (مشفرة)
            "front_identity_image" => " ", // صورة الجهة الأمامية للهوية (فارغة في هذه الحالة)
            "back_identity_image" => " ", // صورة الجهة الخلفية للهوية (فارغة في هذه الحالة)
            "mobile_number" => " ", // رقم الجوال (فارغ في هذه الحالة)
            'available' => 1, // متاح (مفعل)
            'can_chat' => 1, // إمكانية المحادثة (مفعل)
            'can_email' => 1 // إمكانية المحادثة (مفعل)
        ]);
    }


    /**
     * إنشاء دور المدير وتعيين الأذونات للمستخدم المدير.
     *
     * @param \App\Models\User $admin المستخدم المدير الذي سيتم تعيين الدور والأذونات له
     * @return void
     */
    protected function createAdminRoleAndPermissions($admin)
    {
        // إنشاء دور المدير (Admin) وتخزينه في قاعدة البيانات
        $AdminRole = Role::create(['name' => 'Admin']);

        // الحصول على جميع الأذونات من قاعدة البيانات
        $AllPermissions = Permission::pluck('id', 'id')->all();

        // تعيين جميع الأذونات لدور المدير
        $AdminRole->syncPermissions($AllPermissions);

        // تعيين دور المدير للمستخدم الذي تم إنشاؤه
        $admin->assignRole($AdminRole->id);

        // إنشاء دور غير نشط (Inactive) لتحديد المستخدمين غير النشطين
        Role::create(['name' => 'Inactive']);
    }


    /**
     * إنشاء أنواع الإشعارات وتعيين الأذونات الخاصة بكل نوع إشعار.
     *
     * @param \App\Models\User $admin المستخدم الذي سيتم تعيين أنواع الإشعارات له
     * @return void
     */
    protected function createNotificationTypesAndPermissions($admin)
    {
        // تعريف أنواع الإشعارات التي سيتم إنشاؤها
        $notificationTypes = [
            'طلبات توريد مواد',
            'إدخال و إخراج المستودع',
            'طلبات التجهيز الداخلي',
            'عروض الأسعار',
            'تتبع الطلبات',
            'فواتير الشراء',
            'فواتير مرتجع الشراء',
            'فواتير المبيع',
            'فواتير مرتجع المبيع',
            'سندات القبض',
            'سندات الدفع',
            'سندات الحوالة',
            'سندات الحسم الممنوح',
            'سندات مسحوبات الشركاء',
            'سندات مدفوعات الشركاء',
            'طلبات توريد مواد المشاريع',
        ];

        // مصفوفة لتخزين معرفات أنواع الإشعارات التي تم إنشاؤها
        $notificationTypeIds = [];

        // إنشاء أنواع الإشعارات وتخزينها في قاعدة البيانات
        foreach ($notificationTypes as $type) {
            $notificationType = NotificationType::create(['type' => $type]);

            // تخزين معرف نوع الإشعار في المصفوفة
            $notificationTypeIds[$type] = $notificationType->id;

            // تعيين نوع الإشعار للمستخدم المدير
            UserNotificationType::create([
                'user_id' => $admin->id,
                'notification_type_id' => $notificationType->id
            ]);
        }

        // تعريف الأذونات المرتبطة بكل نوع إشعار
        $notificationPermissions = [
            'طلبات توريد مواد' => ['Orders View Order By ID', 'Checking Get Unchecked Data', 'Checking Check Order'],
            'إدخال و إخراج المستودع' => ['InOutStorehouses View InOutStorehouse By ID', 'Checking Get Unchecked Data', 'Checking Check InOutStorehouse'],
            'طلبات التجهيز الداخلي' => ['Internal Orders View Internal Order By ID', 'Preparing Get Unprepared Internal Orders', 'Preparing Prepare Internal Order'],
            'عروض الأسعار' => ['Offer Prices View Offer Price By ID'],
            'تتبع الطلبات' => ['Tracking View Finished Orders', 'Tracking View Unfinished Orders', 'Tracking View Finished Internal Orders', 'Tracking View Unfinished Internal Orders'],
            'فواتير الشراء' => ['Purchase Invoices View Purchase Invoice By ID'],
            'فواتير مرتجع الشراء' => ['Return Purchase Invoices View Return Purchase Invoice By ID'],
            'فواتير المبيع' => ['Sale Invoices View Sale Invoice By ID'],
            'فواتير مرتجع المبيع' => ['Return Sale Invoices View Return Sale Invoice By ID'],
            'سندات القبض' => ['Receipt Bonds View Receipt Bond By ID'],
            'سندات الدفع' => ['Pay Bonds View Pay Bond By ID'],
            'سندات الحوالة' => ['User Money Transfer Bonds View User Money Transfer Bonds', 'Reports Money Transfers Report'],
            'سندات الحسم الممنوح' => ['Given Discount Bonds View Given Discount Bonds'],
            'سندات مسحوبات الشركاء' => ['Partners Expenses Bonds View Partners Expenses Bonds'],
            'سندات مدفوعات الشركاء' => ['PartnerPayBonds View PartnerPayBonds'],
            'طلبات توريد مواد المشاريع' => ['Project Orders View Project Order By ID', 'Project Orders Pricing'],
        ];

        // تعيين الأذونات لأنواع الإشعارات
        foreach ($notificationPermissions as $type => $permissions) {
            foreach ($permissions as $permissionName) {
                NotificationTypePermission::create([
                    'notification_type_id' => $notificationTypeIds[$type],
                    'permission_id' => Permission::where('name', $permissionName)->first()->id,
                ]);
            }
        }
    }


    /**
     * إنشاء رمز وصول جديد مع معلومات المستخدم والأذونات.
     *
     * @param string $token الرمز المميز الذي سيتم إعادته
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على معلومات الرمز المميز والمستخدم والأذونات
     */
    protected function createNewToken($token)
    {
        // استرجاع بيانات المستخدم مع الأدوار وأنواع الإشعارات والأذونات
        $user = User::with([
            'roles:id,name',
            'notificationTypes' => function ($query) {
                $query->with('permissions');
            },
        ])->find(auth()->user()->id);

        // مصفوفة لتخزين الأذونات
        $permissions = [];

        // جمع الأذونات من الأدوار التي يمتلكها المستخدم
        foreach ($user->getRoleNames() as $roleName) {
            $role = Role::where('name', $roleName)->first();
            foreach ($role->permissions as $permission) {
                $permissions[] = $permission;
            }
        }

        // إرجاع استجابة JSON تحتوي على معلومات الرمز المميز، نوع الرمز، فترة انتهاء الصلاحية، معلومات المستخدم والأذونات
        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => auth()->factory()->getTTL() * 60,
            'user' => $user,
            'permissions' => $permissions,
        ]);
    }

    /**
     * تحديث إعدادات الشركة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'logo_one' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'logo_two' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'logo_three' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'logo_four' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'email' => 'required|email',
            'phone' => 'nullable|string|max:20',
            'mobile' => 'nullable|string|max:20',
            'whatsapp' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'delete_logo_one' => 'nullable|boolean',
            'delete_logo_two' => 'nullable|boolean',
            'delete_logo_three' => 'nullable|boolean',
            'delete_logo_four' => 'nullable|boolean',

            'qr_fake_path' => 'nullable|mimes:jpeg,jpg,png,gif',
            'qr_fake_path_is_delete' => 'boolean'
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // بدء عملية المعاملة
        DB::beginTransaction();
        try {
            $companySetting = CompanySetting::first();
            if (!$companySetting) {
                return $this->apiResponse(null, 'Company settings not found.', 404);
            }

            // تحديث إعدادات الشركة
            $logoOnePath = $this->uploadLogo($request, 'logo_one', $companySetting->logo_one, $request->input('delete_logo_one'));
            $logoTwoPath = $this->uploadLogo($request, 'logo_two', $companySetting->logo_two, $request->input('delete_logo_two'));
            $logoThreePath = $this->uploadLogo($request, 'logo_three', $companySetting->logo_three, $request->input('delete_logo_three'));
            $logoFourPath = $this->uploadLogo($request, 'logo_four', $companySetting->logo_four, $request->input('delete_logo_four'));

            // إذا تغير اسم الشركة، تحديث اسم المدير
            if ($companySetting->name !== $request->input('name')) {
                $admin = User::find(auth()->user()->id);
                $admin->update([
                    'first_name' => $request->input('name'),
                ]);
            }


            if ($request->hasFile('qr_fake_path')) {
                $file = $request->file('qr_fake_path');
                if ($companySetting->qr_fake_path)
                Storage::disk('files')->delete($companySetting->qr_fake_path);

                $extension = $file->getClientOriginalExtension();
                $newName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) . '_' . $companySetting->code . '_' . date('Y.m.d_His') . '.' . $extension;
                if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                    $filePath = $file->storeAs('QR-Fake-image', $newName, 'files'); // رفع الملف إلى مجلد
                    $companySetting['qr_fake_path'] = $filePath;
                }
            }

            if ($request->qr_fake_path_is_delete == true && $companySetting->qr_fake_path) {
                Storage::disk('files')->delete($companySetting->qr_fake_path);
                $companySetting->qr_fake_path = $companySetting->qr_fake_path = null;
            }

            //

            $companySetting->update([
                'name' => $request->input('name'),
                'logo_one' => $logoOnePath,
                'logo_two' => $logoTwoPath,
                'logo_three' => $logoThreePath,
                'logo_four' => $logoFourPath,
                'email' => $request->input('email'),
                'phone' => $request->input('phone'),
                'mobile' => $request->input('mobile'),
                'whatsapp' => $request->input('whatsapp'),
                'address' => $request->input('address'),
            ]);

            // تأكيد عملية المعاملة
            DB::commit();

            return $this->apiResponse($companySetting, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {
            // إلغاء عملية المعاملة في حالة حدوث خطأ
            DB::rollBack();
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * إنشاء العملة الافتراضية وصندوقها الافتراضي و انواع الأسعار
     * 
     * تقوم هذه الدالة بإنشاء عملة افتراضية جديدة وصندوق افتراضي مرتبط بها بالاضافة لانواع الاسعار ان وجدت.
     * 
     * @param string $defaultCurrencyName اسم العملة الافتراضية.
     * @param string $defaultCurrencyType نوع العملة الافتراضية.
     * @param string $defaultBoxName اسم الصندوق الافتراضي.
     * @param int $adminId معرف المستخدم المدير
     * @return void
     */
    protected function createDefaultCurrencyBoxPriceTypes($defaultCurrencyName, $defaultCurrencyType, $defaultBoxName, $priceTypes, $adminId)
    {
        // إنشاء العملة الافتراضية مع تعيينها كعملة افتراضية
        $defaultCurrency = Currency::create([
            'name' => $defaultCurrencyName,
            'type' => $defaultCurrencyType,
            'is_default' => 1
        ]);

        // إنشاء صندوق افتراضي مرتبط بالعملة الافتراضية التي تم إنشاؤها
        $defaultBox = Box::create([
            'name' => $defaultBoxName,
            'currency_id' => $defaultCurrency->id,
            'default_for_currency' => 1,
            'created_by' => $adminId
        ]);
        

        if(!empty($priceTypes)){
            foreach($priceTypes as $priceType){
                $priceTypesData[] = [
                    'name' => $priceType,
                    'created_by' => $adminId
                ];
            }
            PriceType::insert($priceTypesData);
        }

    }


    /**
     * إنشاء الفرع الافتراضي و مدينته
     * 
     * @param string $defaultCityName اسم المدينة الافتراضية.
     * @param string $defaultBranchName اسم الفرع الافتراضي.
     * @param string $defaultBranchPhone اسم الفرع الافتراضي.
     * @param string $defaultBranchAddress اسم الفرع الافتراضي.
     * @param int $adminId معرف المستخدم المدير
     * @return void
     */
    protected function createDefaultBranchCity($defaultCityName, $defaultBranchName, $defaultBranchPhone, $defaultBranchAddress, $adminId)
    {
        // إنشاء المدينة
        $defaultCity = City::create([
            'name' => $defaultCityName,
            'created_by' => $adminId,
        ]);

        // إنشاء فرع افتراضي مرتبط بالمدينة الافتراضية التي تم إنشاؤها
        Branch::create([
            'name' => $defaultBranchName,
            'city_id' => $defaultCity->id,
            'phone' => $defaultBranchPhone,
            'address' => $defaultBranchAddress,
            'created_by' => $adminId
        ]);

    }

    /**
     * تحديث قيم بيئة المشروع في ملف .env.
     *
     * @param array $data بيانات البيئة المراد تحديثها.
     * @return void
     */
    protected function setEnvVariables(array $data)
    {
        $envPath = base_path('.env');
        $content = file_get_contents($envPath);
        foreach ($data as $key => $value) {
            $content = preg_replace("/{$key}=.*/", "{$key}={$value}", $content);
        }
        file_put_contents($envPath, $content);
    }

    protected function createFakeData($adminId)
    {

        $usdCurrency = Currency::create([
            'name' => 'USD',
            'type' => 'دولار أمريكي',
            'is_default' => 0
        ]);

        $eurCurrency = Currency::create([
            'name' => 'EUR',
            'type' => 'يورو',
            'is_default' => 0
        ]);

        $sypCurrency = Currency::first();

        Exchange::create([
            'value' => 15000,
            'currency_id' => $usdCurrency->id,
            'created_by' => $adminId,
        ]);
        Exchange::create([
            'value' => 16000,
            'currency_id' => $eurCurrency->id,
            'created_by' => $adminId,
        ]);

        StockExchange::create(['value' => 9500, 'created_by' => $adminId]);

        $bankOne = Bank::create([
            'name' => 'Bank1',
            'account_number' => 'SY10INGB7819947683',
            'account_owner' => 'OwnerOne',
            'created_by' => $adminId
        ]);
        $bankTwo = Bank::create([
            'name' => 'Bank2',
            'account_number' => 'AE350337828648427855934',
            'account_owner' => 'OwnerTwo',
            'created_by' => $adminId
        ]);
        $bankThree = Bank::create([
            'name' => 'Bank3',
            'account_number' => 'SA3013395176652748777712',
            'account_owner' => 'OwnerThree',
            'created_by' => $adminId
        ]);
        $bankFour = Bank::create([
            'name' => 'Bank4',
            'account_number' => 'SA3013395176652748777719',
            'account_owner' => 'OwnerFour',
            'created_by' => $adminId
        ]);

        Box::create([
            'name' => 'SypBox2',
            'currency_id' => $sypCurrency->id,
            'created_by' => $adminId,
        ]);
        Box::create([
            'name' => 'SypBankBox',
            'currency_id' => $sypCurrency->id,
            'bank_id' => $bankOne->id,
            'created_by' => $adminId,
        ]);
        Box::create([
            'name' => 'SypBankBox2',
            'currency_id' => $sypCurrency->id,
            'bank_id' => $bankTwo->id,
            'created_by' => $adminId,
        ]);

        Box::create([
            'name' => 'UsdBox1',
            'currency_id' => $usdCurrency->id,
            'default_for_currency' => true,
            'created_by' => $adminId,
        ]);
        Box::create([
            'name' => 'UsdBox2',
            'currency_id' => $usdCurrency->id,
            'created_by' => $adminId,
        ]);
        Box::create([
            'name' => 'UsdBankBox',
            'currency_id' => $usdCurrency->id,
            'bank_id' => $bankThree->id,
            'created_by' => $adminId,
        ]);
        Box::create([
            'name' => 'UsdBankBox2',
            'currency_id' => $usdCurrency->id,
            'bank_id' => $bankFour->id,
            'created_by' => $adminId,
        ]);

        Box::create([
            'name' => 'EurBox1',
            'currency_id' => $eurCurrency->id,
            'created_by' => $adminId,
        ]);
        Box::create([
            'name' => 'EurBox2',
            'currency_id' => $eurCurrency->id,
            'default_for_currency' => true,
            'created_by' => $adminId,
        ]);

        $haram = MoneyTransfersCompany::create([
            'name' => 'Al-Haram','created_by' => $adminId,
        ]);
        $haram2 = MoneyTransfersCompany::create([
            'name' => 'Al-Haram Branch2','created_by' => $adminId,
        ]);
        $fouad = MoneyTransfersCompany::create([
            'name' => 'Al-Fouad','created_by' => $adminId,
        ]);
        $fouad2 = MoneyTransfersCompany::create([
            'name' => 'Al-Fouad Branch2','created_by' => $adminId,
        ]);

        Box::create([
            'name' => 'HaramBox',
            'currency_id' => $sypCurrency->id,
            'money_transfers_company_id' => $haram->id,
            'created_by' => $adminId,
        ]);

        Box::create([
            'name' => 'HaramBox2',
            'currency_id' => $sypCurrency->id,
            'money_transfers_company_id' => $haram2->id,
            'created_by' => $adminId,
        ]);

        Box::create([
            'name' => 'FouadBox',
            'currency_id' => $sypCurrency->id,
            'money_transfers_company_id' => $fouad->id,
            'created_by' => $adminId,
        ]);
        
        Box::create([
            'name' => 'FouadBox2',
            'currency_id' => $sypCurrency->id,
            'money_transfers_company_id' => $fouad2->id,
            'created_by' => $adminId,
        ]);

        Storehouse::create([
            'name' => 'Storehouse1',
            'is_default' => true,
            'created_by' => $adminId,
        ]);
        Storehouse::create([
            'name' => 'Storehouse2',
            'created_by' => $adminId,
        ]);

        Guide::create([
            'name' => 'Guide One',
            'mobile' => '0988777666',
            'whatsapp' => '0988777666',
            'email' => 'guide@MK.Com',
            'created_by' => $adminId,
        ]);

        Statement::create([
            'name' => 'StatementOne',
            'created_by' => $adminId,
        ]);
        Statement::create([
            'name' => 'StatementTwo',
            'created_by' => $adminId,
        ]);

        City::create([
            'name' => 'CityOne',
            'created_by' => $adminId,
        ]);
        City::create([
            'name' => 'CityTwo',
            'created_by' => $adminId,
        ]);

        // orders users
        $ordersNotificationTypeId = NotificationType::where('type', 'طلبات توريد مواد')->first()->id;

        $ordersRole = Role::create(['name' => 'Orders Management']);
        $ordersRolePermissions_IDs = [
            Permission::where('name', 'Orders View Orders')->first()->id,
            Permission::where('name', 'Orders View Order By ID')->first()->id,
            Permission::where('name', 'Orders Add Order')->first()->id,
            Permission::where('name', 'Orders Edit Order')->first()->id,
            Permission::where('name', 'Orders Archive Order')->first()->id,
            Permission::where('name', 'Orders View Archived Orders')->first()->id,
            Permission::where('name', 'Orders Restore Order')->first()->id,
            Permission::where('name', 'Orders Delete Order')->first()->id,
            Permission::where('name', 'Orders Export Order')->first()->id,
            Permission::where('name', 'Orders Email Order')->first()->id,
            Permission::where('name', 'Orders PDF Order')->first()->id,
            Permission::where('name', 'Checking Get Unchecked Data')->first()->id,
            Permission::where('name', 'Checking Check Order')->first()->id,
        ];
        $ordersRole->syncPermissions($ordersRolePermissions_IDs);

        $userOne = User::create([
            "first_name" => "Orders Manager",
            "last_name" => "Manager",
            "address" => "/////",
            "national_num" => "00000",
            "card_num" => "00000",
            "email" => "orders@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => "/////",
            "back_identity_image" => "/////",
            "mobile_number" => "0988777666",
            'available' => 1,
            'money_transfer' => 1
        ]);

        $userOne->assignRole($ordersRole->id);

        UserNotificationType::create([
            'user_id' => $userOne->id,
            'notification_type_id' => $ordersNotificationTypeId
        ]);

        $userTwo = User::create([
            "first_name" => "Orders Manager Two",
            "last_name" => "Manager",
            "address" => "/////",
            "national_num" => "000000",
            "card_num" => "000000",
            "email" => "orders2@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => "/////",
            "back_identity_image" => "/////",
            "mobile_number" => "0988777662",
            'available' => 1
        ]);

        $userTwo->assignRole($ordersRole->id);

        UserNotificationType::create([
            'user_id' => $userTwo->id,
            'notification_type_id' => $ordersNotificationTypeId
        ]);

        // InOutStorehouses users
        $inOutStorehousesNotificationTypeId = NotificationType::where('type', 'إدخال و إخراج المستودع')->first()->id;
        $inOutStorehousesRole = Role::create(['name' => 'InOutStorehouses Management']);
        $inOutStorehousesRolePermissions_IDs = [
            Permission::where('name', 'InOutStorehouses View InOutStorehouses')->first()->id,
            Permission::where('name', 'InOutStorehouses View InOutStorehouse By ID')->first()->id,
            Permission::where('name', 'InOutStorehouses Add InOutStorehouse')->first()->id,
            Permission::where('name', 'InOutStorehouses Edit InOutStorehouse')->first()->id,
            Permission::where('name', 'InOutStorehouses Archive InOutStorehouse')->first()->id,
            Permission::where('name', 'InOutStorehouses View Archived InOutStorehouses')->first()->id,
            Permission::where('name', 'InOutStorehouses Restore InOutStorehouse')->first()->id,
            Permission::where('name', 'InOutStorehouses Delete InOutStorehouse')->first()->id,
            Permission::where('name', 'InOutStorehouses Export InOutStorehouse')->first()->id,
            Permission::where('name', 'InOutStorehouses PDF InOutStorehouse')->first()->id,
            Permission::where('name', 'Checking Get Unchecked Data')->first()->id,
            Permission::where('name', 'Checking Check InOutStorehouse')->first()->id,
        ];
        $inOutStorehousesRole->syncPermissions($inOutStorehousesRolePermissions_IDs);

        $userThree = User::create([
            "first_name" => "InOutStorehouses Manager",
            "last_name" => "Manager",
            "address" => ".....",
            "national_num" => "9999",
            "card_num" => "9999",
            "email" => "inoutstorehouses@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => ".....",
            "back_identity_image" => ".....",
            "mobile_number" => "0988777555",
            'available' => 1
        ]);

        $userThree->assignRole($inOutStorehousesRole->id);

        UserNotificationType::create([
            'user_id' => $userThree->id,
            'notification_type_id' => $inOutStorehousesNotificationTypeId
        ]);

        $userFour = User::create([
            "first_name" => "InOutStorehouses Manager Two",
            "last_name" => "Manager",
            "address" => "..,,..,,",
            "national_num" => "888888",
            "card_num" => "888888",
            "email" => "inoutstorehouses2@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => "..,,..,,",
            "back_identity_image" => "..,,..,,",
            "mobile_number" => "0988777444",
            'available' => 1
        ]);

        $userFour->assignRole($inOutStorehousesRole->id);

        UserNotificationType::create([
            'user_id' => $userFour->id,
            'notification_type_id' => $inOutStorehousesNotificationTypeId
        ]);


        // Internal Orders users
        $internalOrdersNotificationTypeId = NotificationType::where('type', 'طلبات التجهيز الداخلي')->first()->id;
        $internalOrdersRole = Role::create(['name' => 'Internal Orders Management']);
        $internalOrdersRolePermissions_IDs = [
            Permission::where('name', 'Internal Orders View Internal Orders')->first()->id,
            Permission::where('name', 'Internal Orders View Internal Order By ID')->first()->id,
            Permission::where('name', 'Internal Orders Add Internal Order')->first()->id,
            Permission::where('name', 'Internal Orders Edit Internal Order')->first()->id,
            Permission::where('name', 'Internal Orders Archive Internal Order')->first()->id,
            Permission::where('name', 'Internal Orders View Archived Internal Orders')->first()->id,
            Permission::where('name', 'Internal Orders Restore Internal Order')->first()->id,
            Permission::where('name', 'Internal Orders Delete Internal Order')->first()->id,
            Permission::where('name', 'Internal Orders PDF Internal Order')->first()->id,
            Permission::where('name', 'Preparing Get Unprepared Internal Orders')->first()->id,
            Permission::where('name', 'Preparing Prepare Internal Order')->first()->id,
        ];
        $internalOrdersRole->syncPermissions($internalOrdersRolePermissions_IDs);

        $internalOrdersUser = User::create([
            "first_name" => "Internal Orders Manager",
            "last_name" => "Manager",
            "address" => ".....",
            "national_num" => "781245",
            "card_num" => "781245",
            "email" => "internalorders@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => ".....",
            "back_identity_image" => ".....",
            "mobile_number" => "0988777111",
            'available' => 1
        ]);

        $internalOrdersUser->assignRole($internalOrdersRole->id);

        UserNotificationType::create([
            'user_id' => $internalOrdersUser->id,
            'notification_type_id' => $internalOrdersNotificationTypeId
        ]);

        $internalOrdersUser2 = User::create([
            "first_name" => "Internal Orders Manager Two",
            "last_name" => "Manager",
            "address" => ".....",
            "national_num" => "7812457",
            "card_num" => "7812457",
            "email" => "internalorders2@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => ".....",
            "back_identity_image" => ".....",
            "mobile_number" => "0988777711",
            'available' => 1
        ]);

        $internalOrdersUser2->assignRole($internalOrdersRole->id);

        UserNotificationType::create([
            'user_id' => $internalOrdersUser2->id,
            'notification_type_id' => $internalOrdersNotificationTypeId
        ]);

        // project orders users
        $projectOrdersNotificationTypeId = NotificationType::where('type', 'طلبات توريد مواد المشاريع')->first()->id;

        $projectOrdersRole = Role::create(['name' => 'Project Orders Management']);
        $projectOrdersRolePermissions_IDs = [
            Permission::where('name', 'Project Orders View Project Orders')->first()->id,
            Permission::where('name', 'Project Orders View Project Order By ID')->first()->id,
            Permission::where('name', 'Project Orders Add Project Order')->first()->id,
            Permission::where('name', 'Project Orders Edit Project Order')->first()->id,
            Permission::where('name', 'Project Orders Archive Project Order')->first()->id,
            Permission::where('name', 'Project Orders View Archived Project Orders')->first()->id,
            Permission::where('name', 'Project Orders Restore Project Order')->first()->id,
            Permission::where('name', 'Project Orders Delete Project Order')->first()->id,
            Permission::where('name', 'Project Orders Email Project Order')->first()->id,
            Permission::where('name', 'Project Orders PDF Project Order')->first()->id,
            Permission::where('name', 'Project Orders Pricing')->first()->id,
        ];
        $projectOrdersRole->syncPermissions($projectOrdersRolePermissions_IDs);

        $projectOrderUser = User::create([
            "first_name" => "Project Orders Manager",
            "last_name" => "___",
            "address" => "/////",
            "national_num" => "00009",
            "card_num" => "00009",
            "email" => "projectorders@email.com",
            "password" => bcrypt('11111111'),
            "front_identity_image" => "/////",
            "back_identity_image" => "/////",
            "mobile_number" => "0957834172",
            'available' => 1,
            'money_transfer' => 1
        ]);

        $projectOrderUser->assignRole($projectOrdersRole->id);

        UserNotificationType::create([
            'user_id' => $projectOrderUser->id,
            'notification_type_id' => $projectOrdersNotificationTypeId
        ]);
    }
}