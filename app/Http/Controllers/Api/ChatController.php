<?php

namespace App\Http\Controllers\Api;

use App\Constants\FileTypeConstants;
use App\Constants\MessageConstants;
use App\Events\Event;
use App\Events\MessageEvent;
use App\Models\Chat;
use App\Models\Message;
use App\Models\User;
use App\Models\UserNotificationType;
use App\Traits\ApiResponseTrait;
use App\Traits\FileUploadTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use App\Http\Controllers\Controller;
use App\Models\SaleInvoice;
use App\Models\SaleInvoiceFile;
use App\Models\UserMoneyTransferBond;
use App\Models\UserMoneyTransferBondImage;

class ChatController extends Controller
{
    use FileUploadTrait, ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Chats Relate Chat Roles', ['only' => ['relateRoles']]);
        $this->middleware('permission:Chats View All Chats', ['only' => ['viewAllChats']]);
        $this->middleware('permission:Chats Delete Chat', ['only' => ['delete']]);
        $this->middleware('permission:Chats Delete Message', ['only' => ['deleteMessage']]);
    }

    /**
     * ربط الأدوار من أجل السماح للمستخدمين أصحاب الأدوار المرتبطة بالتحدث
     * 
     * تقوم هذه الطريقة بربط دور محدد بأدوار أخرى بناءً على معرف الدور الرئيسي 
     * ومعرفات الأدوار المرتبطة.
     *
     * @param \Illuminate\Http\Request $request
     * 
     * البيانات المطلوبة:
     * - role_id: معرف الدور الرئيسي (مطلوب ويجب أن يكون موجودًا في قاعدة البيانات)
     * - related_role_IDs: مصفوفة تحتوي على معرفات الأدوار المرتبطة (مطلوبة، وكل معرف يجب أن يكون موجودًا في قاعدة البيانات)
     * 
     * @return \Illuminate\Http\JsonResponse
     * ترجع استجابة JSON مع رسالة نجاح أو أخطاء التحقق.
     */
    public function relateRoles(Request $request)
    {
        // التحقق من صحة المدخلات
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|exists:roles,id', // التأكد من أن معرف الدور الرئيسي موجود
            'related_role_IDs' => 'required|array', // التأكد من أن معرفات الأدوار المرتبطة مصفوفة ومطلوبة
            'related_role_IDs.*' => 'required|exists:roles,id', // التأكد من أن كل معرف دور مرتبط موجود في قاعدة البيانات
        ]);

        // إذا فشل التحقق، إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على الدور الرئيسي بناءً على المعرف
        $role = Role::find($request->role_id);
        DB::beginTransaction();
        try {
            if ($role->name != "Admin") {
                // **الخطوة الجديدة**: إزالة جميع العلاقات السابقة للدور الرئيسي بشكل ثنائي الاتجاه
                // الحصول على جميع الأدوار المرتبطة بالدور الرئيسي
                $existingRelatedRoles = $role->relatedRoles()->pluck('related_role_id')->toArray();
                if (!empty($existingRelatedRoles)) {
                    $role->relatedRoles()->detach();
                    foreach ($existingRelatedRoles as $existingRoleId) {
                        $relatedRole = Role::find($existingRoleId);
                        if ($relatedRole) {
                            $relatedRole->relatedRoles()->detach($role->id);
                        }
                    }
                }
            }

            // ربط الدور الرئيسي بالأدوار المرتبطة
            foreach ($request->related_role_IDs as $relatedRoleId) {
                // الحصول على الدور المرتبط بناءً على المعرف
                $relatedRole = Role::find($relatedRoleId);

                // إذا لم يكن الدور الرئيسي مرتبطًا بالدور الآخر مسبقًا، قم بإضافة الرابط
                if (!$role->relatedRoles()->where('related_role_id', $relatedRoleId)->exists()) {
                    $role->relatedRoles()->attach($relatedRoleId);
                }

                // إذا لم يكن الدور المرتبط مرتبطًا بالدور الرئيسي مسبقًا، قم بإضافة الرابط
                if (!$relatedRole->relatedRoles()->where('related_role_id', $role->id)->exists()) {
                    $relatedRole->relatedRoles()->attach($role->id);
                }
            }
            DB::commit();
            // إرجاع استجابة النجاح
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (\Exception $e) {
            DB::rollBack();
            // إرجاع استجابة الخطأ إذا حدث استثناء
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }



    /**
     * إنشاء أو الحصول على محادثة
     * 
     * تقوم هذه الطريقة بإنشاء محادثة جديدة بين مستخدمين إذا لم تكن موجودة مسبقاً 
     * أو جلب المحادثة الحالية بينهما. كما تقوم بجلب رسائل المحادثة بناءً على معرف 
     * آخر رسالة مرسلة.
     *
     * @param \Illuminate\Http\Request $request
     * 
     * البيانات المطلوبة:
     * - user_one_id: معرف المستخدم الأول (مطلوب ويجب أن يكون موجودًا)
     * - user_two_id: معرف المستخدم الثاني (مطلوب ويجب أن يكون موجودًا)
     * - last_message_id: معرف آخر رسالة (اختياري)
     * 
     * @return \Illuminate\Http\JsonResponse
     * ترجع استجابة JSON تحتوي على بيانات المحادثة، الرسائل، وإذا كان هناك المزيد من الرسائل.
     */
    public function createOrGetChat(Request $request)
    {
        // التحقق من صحة المدخلات
        $validator = Validator::make($request->all(), [
            'user_one_id' => 'required|exists:users,id', // التأكد من أن معرف المستخدم الأول موجود
            'user_two_id' => 'required|exists:users,id', // التأكد من أن معرف المستخدم الثاني موجود
            'last_message_id' => 'nullable|exists:messages,id', // التأكد من أن معرف آخر رسالة صالح إذا تم إدخاله
        ]);

        // إذا فشل التحقق، إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        DB::beginTransaction();
        try {
            // محاولة الحصول على المحادثة بين المستخدمين
            $chat = Chat::where(function ($query) use ($request) {
                $query->where('user_one_id', $request['user_one_id'])->where('user_two_id', $request['user_two_id']);
            })->orWhere(function ($query) use ($request) {
                $query->where('user_one_id', $request['user_two_id'])->where('user_two_id', $request['user_one_id']);
            })->first();

            // إذا لم تكن المحادثة موجودة، إنشاء محادثة جديدة
            if (!$chat) {
                $chat = Chat::create(['user_one_id' => $request['user_one_id'], 'user_two_id' => $request['user_two_id']]);
                $messages = null;
                $hasMore = false;
            } else {
                // إذا تم إرسال معرف آخر رسالة، جلب الرسائل الأقدم من هذه الرسالة
                if ($request->filled('last_message_id')) {
                    $messages = $chat->messages()
                        ->where('id', '<', $request->last_message_id)
                        ->orderBy('created_at', 'desc')
                        ->orderBy('id', 'desc')
                        ->limit(25)
                        ->get()
                        ->values();

                    // التأكد إذا كان هناك المزيد من الرسائل
                    if ($messages->isEmpty()) {
                        $hasMore = false;
                    } else {
                        $hasMore = $chat->messages()->where('id', '<', $messages->last()->id)->exists();
                    }
                } else {
                    // جلب آخر 25 رسالة
                    $messages = $chat->messages()
                        ->orderBy('created_at', 'desc')
                        ->orderBy('id', 'desc')
                        ->limit(25)
                        ->get()
                        ->reverse()
                        ->values();
                    $hasMore = $chat->messages()->count() > 25;
                }
            }

            // إعداد البيانات للإرجاع
            $data = [
                'chat' => $chat,
                'messages' => $messages,
                'has_more' => $hasMore,
            ];

            DB::commit();
            // إرجاع استجابة النجاح مع البيانات
            return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
        } catch (\Exception $e) {
            DB::rollBack();
            // إرجاع استجابة الخطأ إذا حدث استثناء
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * إرسال رسالة
     * 
     * تقوم هذه الطريقة بإرسال رسالة نصية أو ملف داخل محادثة معينة. يمكن للرسالة أن تكون نصاً أو ملفاً، 
     * مع دعم لأنواع متعددة من الملفات. يتم حفظ الرسالة في قاعدة البيانات وإرسال إشعار للمستلم.
     * 
     * @param \Illuminate\Http\Request $request
     * 
     * البيانات المطلوبة:
     * - chat_id: معرف المحادثة (مطلوب ويجب أن يكون موجودًا)
     * - text: النص المراد إرساله (اختياري، بحد أقصى 255 حرف)
     * - file: الملف المراد إرساله (اختياري، يجب أن يكون من الأنواع المحددة وبحد أقصى 10MB)
     * - temp_id: معرف مؤقت للرسالة (اختياري)
     * 
     * @return \Illuminate\Http\JsonResponse
     * ترجع استجابة JSON تحتوي على حالة الإرسال.
     */
    public function sendMessage(Request $request)
    {
        // التحقق من صحة المدخلات
        $validator = Validator::make($request->all(), [
            'chat_id' => 'required|exists:chats,id', // التأكد من أن معرف المحادثة موجود
            'text' => 'nullable|string|max:255', // النص يجب أن يكون بحد أقصى 255 حرف
            'file' => 'nullable|max:20480', // التحقق من أنواع الملفات وحجمها
            'record_duration' => 'nullable', // التحقق من أنواع الملفات وحجمها
            'temp_id' => 'nullable|integer' // معرف مؤقت اختياري
        ]);

        // إذا فشل التحقق، إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // الحصول على المحادثة باستخدام معرف المحادثة
        $chat = Chat::find($request->input('chat_id'));

        DB::beginTransaction();
        try {
            // إنشاء رسالة جديدة
            $message = new Message();
            $message->chat_id = $chat->id;
            $message->sender_id = auth()->user()->id; // معرف المرسل هو المستخدم الحالي
            $message->receiver_id = ($message->sender_id === $chat->user_one_id) ? $chat->user_two_id : $chat->user_one_id; // معرف المستقبل 
            $message->text = $request->text; // تعيين النص إذا كان موجودًا
            $message->record_duration = $request->record_duration; // مدة التسجيل

            // إذا كان هناك ملف، يتم رفعه وتخزينه
            if ($request->hasFile('file')) {
                $file = $request->file('file');
                $originalName = $file->getClientOriginalName();
                $extension = $file->getClientOriginalExtension();
                $fileNewName = pathinfo($originalName, PATHINFO_FILENAME) . '_' . date('Y.m.d_His') . '.' . $extension;
                // تحديد القرص المناسب بناءً على نوع الملف
                $disk = null;
                if (in_array($extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                    $disk = 'images';
                } else {
                    $disk = 'files';
                }

                // رفع الملف إلى المجلد المناسب على القرص الصحيح
                $filePath = $file->storeAs('Chats', $fileNewName, $disk); 
                $message->file_path = $filePath; // حفظ مسار الملف
                $message->file_size = $file->getSize(); // حفظ حجم الملف
            }

            $message->save(); // حفظ الرسالة في قاعدة البيانات

            // تحديد معرف المستلم بناءً على المرسل
            $receiver_id = $chat->user_one_id == auth()->user()->id ? $chat->user_two_id : $chat->user_one_id;
            $receiverUser = User::select('id', 'first_name', 'last_name')->find($receiver_id);

            // إعداد البيانات للإشعار
            $data = [
                'chat_id' => $chat->id,
                'message_id' => $message->id,
                'text' => $message->text,
                'file' => $message->file_path,
                'file_size' => $message->file_size,
                'record_duration' => $message->record_duration,
                'created_at' => $message->created_at,
                'updated_at' => $message->updated_at,
                'sender' => User::select('id', 'first_name', 'last_name')->find(auth()->user()->id),
                'receiver' => $receiverUser,
                'temp_id' => $request['temp_id']
            ];

            // إرسال إشعار عن الرسالة الجديدة
            event(new MessageEvent('NewMessage', 'Chats', $data));

            DB::commit();
            // إرجاع استجابة النجاح
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (\Exception $e) {
            DB::rollBack();
            // إرجاع استجابة الخطأ إذا حدث استثناء
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * تحديد المستخدمين الذين يمكن للمستخدم الحالي الدردشة معهم
     * 
     * تقوم هذه الطريقة بالتحقق مما إذا كان المستخدم الحالي لديه صلاحية الدردشة، 
     * ثم تقوم بجلب قائمة بالمستخدمين الذين يمكنه الدردشة معهم بناءً على العلاقات بين الأدوار.
     * 
     * @return \Illuminate\Http\JsonResponse
     * إرجاع استجابة JSON تحتوي على قائمة بالمستخدمين الذين يمكن الدردشة معهم والأدوار المتعلقة.
     */
    public function canChatWith()
    {
        // الحصول على المستخدم الحالي من الجلسة
        $user = auth()->user();

        // التحقق من صلاحية الدردشة
        // if (!$user->can_chat) {
        //     return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 403); // إرجاع خطأ إذا لم يكن للمستخدم صلاحية الدردشة
        // }

        // جلب أدوار المستخدم الحالي
        $userRoles = $user->roles->pluck('id');

        // جلب معرفات الأدوار المرتبطة بالدردشة
        $relatedRoleIds = DB::table('role_chat_relations')
            ->whereIn('role_id', $userRoles)
            ->pluck('related_role_id');

        // جلب المستخدمين الذين لديهم أدوار متعلقة ويمكن الدردشة معهم، مع استبعاد المستخدم الحالي
        $contacts = User::whereHas('roles', function ($query) use ($relatedRoleIds) {
            $query->whereIn('id', $relatedRoleIds);
        })->where('id', '!=', $user->id)
            ->with('roles:id,name') // جلب الأدوار مع المستخدمين
            ->get();

        // لكل مستخدم يمكن الدردشة معه، التحقق مما إذا كانت هناك محادثة موجودة بالفعل
        foreach ($contacts as $contact) {
            $chat = Chat::where(function ($query) use ($user, $contact) {
                $query->where('user_one_id', $user->id)->where('user_two_id', $contact->id);
            })->orWhere(function ($query) use ($user, $contact) {
                $query->where('user_one_id', $contact->id)->where('user_two_id', $user->id);
            })->first();

            // إذا كانت المحادثة موجودة، جلب آخر رسالة و عدد الرسائل الغير مقروءة
            if ($chat) {
                $lastMessage = $chat->messages()->latest('created_at')->with('sender:id,first_name,last_name')->first();
                $contact->last_message = $lastMessage;
                $unreadMessagesCount = $chat->messages()->where('receiver_id', auth()->user()->id)->where('is_read', false)->count();
                $contact->unread_messages = $unreadMessagesCount;
                $contact->chat_id = $chat->id;
            } else {
                // إذا لم تكن المحادثة موجودة، تعيين القيم إلى null
                $contact->last_message = null;
                $contact->chat_id = null;
            }
        }

        // جلب الأدوار المرتبطة التي يمكن الدردشة معها، مع استثناء الأدوار الغير مفعلة
        $roles = Role::whereIn('id', $relatedRoleIds)
            ->where('name', '!=', 'Inactive')->get();

        // إعداد البيانات للإرجاع
        $data = [
            'contacts' => $contacts, // قائمة المستخدمين الذين يمكن الدردشة معهم
            'roles' => $roles, // قائمة الأدوار المرتبطة
        ];

        // إرجاع استجابة النجاح مع البيانات
        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }


    /**
     * تحديث حالة الرسائل إلى "تمت قراءتها" أو "تم تسليمها"
     * 
     * تقوم هذه الطريقة بتحديث حالة الرسائل إما إلى "تمت قراءتها" أو "تم تسليمها" 
     * بناءً على القيمة المحددة في الطلب (read أو deliver).
     * ترسل كذلك إشعارات حول الرسائل المحدثة.
     * 
     * @param \Illuminate\Http\Request $request
     * يحتوي على معرفات الرسائل والإجراء المطلوب (read أو deliver)
     * 
     * @return \Illuminate\Http\JsonResponse
     * إرجاع استجابة JSON تحتوي على حالة التنفيذ
     */
    public function markAsReadOrDelivered(Request $request)
    {
        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'messages_ids' => 'required|array', // الرسائل المطلوبة يجب أن تكون في شكل مصفوفة
            'messages_ids.*' => 'exists:messages,id', // التحقق من أن كل معرف للرسائل موجود في قاعدة البيانات
            'action' => 'required|string|in:read,deliver' // الإجراء يجب أن يكون إما "read" أو "deliver"
        ]);

        // إذا فشل التحقق من الصحة، إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // جلب نوع الإجراء المطلوب
        $action = $request->input('action');
        // جلب معرفات الرسائل
        $messageIds = $request->input('messages_ids');
        // جلب معرف المستخدم الحالي كمستلم
        $receiverId = auth()->user()->id;

        // بدء المعاملة لضمان استمرارية التحديثات
        DB::beginTransaction();
        try {
            // إذا كان الإجراء هو "read"، تحديث حالة الرسائل إلى "تمت قراءتها"
            if ($action === 'read') {
                Message::whereIn('id', $messageIds)->update(['is_read' => 1]);

                // إرسال حدث لكل رسالة تفيد بأنها تمت قراءتها
                foreach ($messageIds as $messageId) {
                    $message = Message::find($messageId);
                    $senderId = $message->chat->user_one_id == $receiverId ? $message->chat->user_two_id : $message->chat->user_one_id;

                    $data = [
                        'message_id' => $messageId,
                        'chat_id' => $message->chat->id,
                        'receiver_id' => $receiverId,
                        'sender_id' => $senderId,
                    ];

                    event(new MessageEvent('MessageRead', 'Chats', $data)); // حدث "تمت قراءة الرسالة"
                }
            }
            // إذا كان الإجراء هو "deliver"، تحديث حالة الرسائل إلى "تم تسليمها"
            elseif ($action === 'deliver') {
                Message::whereIn('id', $messageIds)->update(['is_delivered' => 1]);

                // إرسال حدث لكل رسالة تفيد بأنها تم تسليمها
                foreach ($messageIds as $messageId) {
                    $message = Message::find($messageId);
                    $senderId = $message->chat->user_one_id == $receiverId ? $message->chat->user_two_id : $message->chat->user_one_id;

                    $data = [
                        'message_id' => $messageId,
                        'chat_id' => $message->chat->id,
                        'receiver_id' => $receiverId,
                        'sender_id' => $senderId,
                    ];

                    event(new MessageEvent('MessageDelivered', 'Chats', $data)); // حدث "تم تسليم الرسالة"
                }
            }

            // تنفيذ المعاملة بنجاح
            DB::commit();
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (\Exception $e) {
            // في حالة حدوث خطأ، التراجع عن التغييرات
            DB::rollBack();
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }





    /**
     * عرض جميع الدردشات مع المستخدمين ورسائلهم للأدمن حصراً
     * 
     * تقوم هذه الطريقة بجلب جميع الدردشات مع معلومات المستخدمين ورسائلهم الأخيرة،
     * بما في ذلك تفاصيل المرسلين.
     * 
     * @return \Illuminate\Http\JsonResponse
     * إرجاع استجابة JSON تحتوي على قائمة بجميع الدردشات والمعلومات المتعلقة بها
     */
    public function viewAllChats()
    {
        // جلب جميع الدردشات مع معلومات المستخدمين المتورطين (userOne و userTwo) ورسائلهم
        $chats = Chat::with([
            // جلب معلومات المستخدم الأول في كل دردشة
            'userOne' => function ($q) {
                $q->with('roles:id,name')->select('id', 'first_name', 'last_name'); // اختيار حقول ID والاسم الأول والأخير فقط
            },
            // جلب معلومات المستخدم الثاني في كل دردشة
            'userTwo' => function ($q) {
                $q->with('roles:id,name')->select('id', 'first_name', 'last_name'); // اختيار حقول ID والاسم الأول والأخير فقط
            },
            // جلب الرسائل لكل دردشة مع معلومات المرسل
            'lastMessage.sender:id,first_name,last_name' // جلب معلومات المرسل مع الرسالة
        ])->get();

        // إرجاع الاستجابة التي تحتوي على جميع الدردشات مع رمز حالة HTTP 200
        return $this->apiResponse($chats, MessageConstants::QUERY_EXECUTED, 200);
    }


    /**
     * حذف دردشة محددة مع جميع رسائلها وملفاتها
     * 
     * تقوم هذه الطريقة بحذف دردشة بناءً على المعرف المعطى. يتم حذف جميع الرسائل المرتبطة
     * بها وأي ملفات تم تحميلها كجزء من تلك الرسائل.
     * 
     * @param string $id
     * معرف الدردشة المراد حذفها
     * 
     * @return \Illuminate\Http\JsonResponse
     * استجابة JSON توضح ما إذا كانت العملية ناجحة أو توضح الأخطاء
     */
    public function delete(string $id)
    {
        // العثور على الدردشة باستخدام المعرف
        $chat = Chat::find($id);

        // التحقق من وجود الدردشة
        if (!$chat) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404); // إرجاع خطأ إذا لم يتم العثور على الدردشة
        }

        DB::beginTransaction(); // بدء المعاملة
        try {
            // جلب جميع الرسائل المرتبطة بالدردشة
            $messages = $chat->messages;

            // حذف كل رسالة وملفها إذا وجد
            foreach ($messages as $message) {
                if ($message->file_path) {
                    // حذف الملف من التخزين إذا كانت الرسالة تحتوي على ملف
                    $file_extension = pathinfo($message->file_path, PATHINFO_EXTENSION);
                    if (in_array($file_extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                        $this->deleteFile($message->file_path, FileTypeConstants::FILE_TYPE_IMAGE);
                    } elseif (in_array($file_extension, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'xml','ppt','pptx'])) {
                        $this->deleteFile($message->file_path, FileTypeConstants::FILE_TYPE_FILE);
                    }
                }
                // حذف الرسالة من قاعدة البيانات
                $message->delete();
            }

            // حذف الدردشة بعد حذف الرسائل المرتبطة بها
            $chat->delete();

            DB::commit(); // إنهاء المعاملة بنجاح
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح
        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack(); // التراجع عن التغييرات إذا حدث خطأ في الاستعلام

            // التعامل مع خطأ تقييد قاعدة البيانات
            if ($e->getCode() == '23000') {
                return $this->apiResponse(null, 'لا يمكن حذف هذه المحادثة.', 400); // إرجاع خطأ مخصص عند حدوث تقييد
            }

            return $this->apiResponse(null, 'حدث خطأ في قاعدة البيانات.', 400); // إرجاع خطأ قاعدة البيانات
        } catch (\Exception $e) {
            DB::rollBack(); // التراجع عن التغييرات في حالة حدوث خطأ غير متوقع
            return $this->apiResponse(null, 'حدث خطأ غير متوقع.', 400); // إرجاع خطأ عام
        }
    }


    /**
     * حذف رسالة معينة
     * 
     * تقوم هذه الطريقة بحذف رسالة بناءً على المعرف المعطى. إذا كانت الرسالة تحتوي على ملف،
     * فسيتم أيضًا حذف الملف المرتبط بها من التخزين.
     * 
     * @param int $id
     * معرف الرسالة المراد حذفها
     * 
     * @return \Illuminate\Http\JsonResponse
     * استجابة JSON توضح ما إذا كانت العملية ناجحة أو توضح الأخطاء
     */
    public function deleteMessages(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'messages_ids' => 'required|array', // الرسائل المطلوبة يجب أن تكون في شكل مصفوفة
            'messages_ids.*' => 'exists:messages,id', // التحقق من أن كل معرف للرسائل موجود في قاعدة البيانات
        ]);

        // إذا فشل التحقق من الصحة، إرجاع الأخطاء
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        DB::beginTransaction(); // بدء المعاملة
        try {
            foreach ($request->input('messages_ids') as $id) {
                // العثور على الرسالة باستخدام المعرف
                $message = Message::find($id);

                // التحقق مما إذا كانت الرسالة تحتوي على ملف وحذف الملف إذا وجد
                if ($message->file_path) {
                    // حذف الملف من التخزين
                    $file_extension = pathinfo($message->file_path, PATHINFO_EXTENSION);
                    if (in_array($file_extension, ['jpeg', 'png', 'gif', 'svg', 'jpg'])) {
                        $this->deleteFile($message->file_path, FileTypeConstants::FILE_TYPE_IMAGE);
                    } elseif (in_array($file_extension, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'xml', 'ppt', 'pptx'])) {
                        $this->deleteFile($message->file_path, FileTypeConstants::FILE_TYPE_FILE);
                    }
                }

                // حذف الرسالة من قاعدة البيانات
                $message->delete();
            }

            DB::commit(); // إنهاء المعاملة بنجاح
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200); // إرجاع استجابة نجاح
        } catch (\Exception $e) {
            DB::rollBack(); // التراجع عن التغييرات إذا حدث خطأ غير متوقع
            return $this->apiResponse(null, $e->getMessage(), 500); // إرجاع استجابة خطأ
        }
    }

    /**
     * جلب جميع فواتير المبيع التي تمتلك مكتب شحن مع دعم التصفية حسب الكود والصفحات
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     * 
     * يتم استرجاع فواتير المبيعات التي تم شحنها من المكتب مع إمكانية تصفيتها حسب الكود ودعم تقسيم الصفحات.
     */
    public function getShippedSaleInvoices(Request $request)
    {
        // التصفية حسب الكود إن وجد
        $query = SaleInvoice::where('shipping_office', '!=', null);

        if ($request->has('code')) {
            $query->where('code', 'like', '%' . $request->code . '%');
        }

        // تقسيم النتائج إلى صفحات
        $saleInvoices = $query->paginate(10, ['id', 'code']);

        // إرجاع استجابة API مع البيانات والرسالة وحالة 200
        return $this->apiResponse($saleInvoices, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * جلب جميع سندات الحوالة مع دعم التصفية حسب الكود والصفحات
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     * 
     * يتم استرجاع سندات الحوالة مع إمكانية تصفيتها حسب الكود ودعم تقسيم الصفحات.
     */
    public function getUserMoneyTransferBonds(Request $request)
    {
        // التصفية حسب الكود إن وجد
        $query = UserMoneyTransferBond::query();

        if ($request->has('code')) {
            $query->where('code', 'like', '%' . $request->code . '%');
        }

        // تقسيم النتائج إلى صفحات
        $userMoneyTransferBonds = $query->paginate(10, ['id', 'code']);

        // إرجاع استجابة API مع البيانات والرسالة وحالة 200
        return $this->apiResponse($userMoneyTransferBonds, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * إرفاق ملف موجود بمحادثة وربطه بفاتورة البيع المحددة
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     * 
     * يتم استقبال مسار ملف موجود وفاتورة البيع، ثم يتم نسخ الملف
     * وربطه بفاتورة البيع بنفس الطريقة المتبعة في رفع الملفات.
     */
    public function attachFileToSaleInvoice(Request $request)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'file_path' => 'required|string',
            'sale_invoice_id' => 'required|exists:sale_invoices,id',
        ]);

        // إذا فشل التحقق، يتم إرجاع رسالة الخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استخراج معلومات فاتورة البيع
        $saleInvoice = SaleInvoice::find($request->input('sale_invoice_id'));
        $code = $saleInvoice->code;
        $date = date('Y.m.d_His');

        // استخراج اسم الملف والمجلد من المسار المرسل
        $filePath = $request->input('file_path');
        $extension = pathinfo($filePath, PATHINFO_EXTENSION);
        $fileName = pathinfo($filePath, PATHINFO_FILENAME);

        // إنشاء اسم جديد للملف بناءً على الفاتورة والتاريخ
        $newName = $fileName . '_' . $code . '_' . $date . '.' . $extension;

        // تحديد القرص المناسب بناءً على لاحقة الملف
        $disk = null;
        $type = null;

        if (in_array($extension, [
            'jpeg',
            'png',
            'gif',
            'svg',
            'jpg'
        ])) {
            $disk = 'images';
            $type = FileTypeConstants::FILE_TYPE_IMAGE;
        } else {
            $disk = 'files';
            $type = FileTypeConstants::FILE_TYPE_FILE;
        }

        // التحقق من وجود الملف
        if (!Storage::disk($disk)->exists($filePath)) {
            return $this->apiResponse(null, 'الملف غير موجود في المسار المحدد.', 404);
        }

        // نسخ الملف إلى وجهته الجديدة
        $newPath = "Sale-Invoice-File/{$newName}";
        Storage::disk($disk)->copy($filePath, $newPath);

        // إنشاء سجل جديد للملف المرتبط بفاتورة البيع
        $SaleInvoiceFile = SaleInvoiceFile::create([
            'file' => $newPath,
            'type' => $type,
            'sale_invoice_id' => $request->input('sale_invoice_id'),
        ]);

        // التحقق من نجاح العملية
        if (!$SaleInvoiceFile) {
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        }

        // إرجاع رسالة النجاح والسجل المنشأ
        return $this->apiResponse($SaleInvoiceFile, MessageConstants::STORE_SUCCESS, 201);
    }


    /**
     * ربط ملف موجود بسند حوالة للمستخدم.
     *
     * تقوم هذه الدالة بربط ملف (صورة أو مستند) بسند حوالة معين للمستخدم 
     * باستخدام مسار الملف المرسل وتخزينه في مجلد الملفات المناسب.
     *
     * @param Request $request الطلب الذي يحتوي على بيانات السند ومسار الملف
     * 
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على بيانات السند المحدث أو رسالة الخطأ
     */
    public function attachFileToUserMoneyTransferBond(Request $request)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'file_path' => 'required|string', // مسار الملف مطلوب ويجب أن يكون نصياً
            'user_money_transfer_bond_id' => 'required|exists:user_money_transfer_bonds,id', // التحقق من وجود معرف سند حوالة صحيح
        ]);

        // إذا فشل التحقق، يتم إرجاع رسالة الخطأ
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استخراج بيانات سند حوالة للمستخدم بناءً على المعرف المرسل
        $userBond = UserMoneyTransferBond::find($request->input('user_money_transfer_bond_id'));
        $bondCode = $userBond->bond_code; // رمز السند
        $date = date('Y.m.d_His'); // التاريخ الحالي لتكوين اسم الملف الجديد

        // استخراج اسم الملف وامتداده من المسار المرسل
        $filePath = $request->input('file_path');
        $extension = pathinfo($filePath, PATHINFO_EXTENSION); // استخراج امتداد الملف
        $fileName = pathinfo($filePath, PATHINFO_FILENAME); // استخراج اسم الملف بدون الامتداد

        // تكوين اسم جديد للملف بناءً على رمز السند والتاريخ
        $newName = $fileName . '_' . $bondCode . '_' . $date . '.' . $extension;

        // تحديد القرص المناسب بناءً على نوع الملف (هنا نفترض أنه صورة)
        $disk = null;
        $type = null;

        // تعيين القرص على 'images' ونوع الملف كصورة
        $disk = 'images';
        $type = FileTypeConstants::FILE_TYPE_IMAGE;

        // التحقق من وجود الملف في المسار المرسل
        if (!Storage::disk($disk)->exists($filePath)) {
            return $this->apiResponse(null, 'الملف غير موجود في المسار المحدد.', 404);
        }

        // نسخ الملف إلى المسار الجديد المخصص لسندات حوالة للمستخدم
        $newPath = "UserMoneyTransferBonds/{$newName}";
        Storage::disk($disk)->copy($filePath, $newPath);

        // إنشاء سجل جديد في جدول UserMoneyTransferBondImage
        $bondImage = UserMoneyTransferBondImage::create([
            'image' => $newPath, // حفظ المسار الجديد للملف
            'user_money_transfer_bond_id' => $request->input('user_money_transfer_bond_id'), // ربط الملف بمعرف السند
            'type' => $type, // نوع الملف (صورة أو ملف آخر)
        ]);

        // التحقق من نجاح عملية الإنشاء
        if (!$bondImage) {
            return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
        }

        // إرجاع استجابة بنجاح العملية مع السجل الذي تم إنشاؤه
        return $this->apiResponse($bondImage, MessageConstants::STORE_SUCCESS, 201);
    }

}
