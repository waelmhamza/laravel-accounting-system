<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Jobs\DeleteFileJob;
use App\Mail\ComposeEmail;
use App\Services\MailService;
use App\Traits\ApiResponseTrait;
use App\Traits\NotificationsTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Pagination\LengthAwarePaginator;
use Webklex\PHPIMAP\Exceptions\ImapServerErrorException;


/**
 * فئة للتحكم في عمليات البريد الإلكتروني.
 * 
 * توفر هذه الفئة طرقاً للتعامل مع البريد الوارد، المرسل، إرسال بريد جديد، وتحميل المرفقات.
 * 
 * تستخدم هذه الفئة عدة صفات لدعم الاستجابة API، التعامل مع الخدمات، 
 * بيانات الموارد، والإشعارات.
 */
class EmailController extends Controller
{
    // استخدام صفات مساعدة لتوفير وظائف إضافية للفئة
    use ApiResponseTrait, ServicesTrait, resourceDataTrait, NotificationsTrait;

    /**
     * خدمة البريد للتعامل مع عمليات IMAP.
     *
     * @var MailService
     */
    protected $mailService;

    /**
     * منشئ الفئة لتعيين خدمة البريد وإعداد الوسطاء.
     *
     * @param MailService $mailService خدمة البريد للتعامل مع عمليات IMAP
     */
    public function __construct(MailService $mailService)
    {
        // تعيين الوسيط للتحقق من إعدادات الشركة
        $this->middleware('check.company.settings');
        // تعيين الوسيط للتحقق من حالة دور المستخدم
        $this->middleware('check.inactive.role');
        // تعيين خدمة البريد للوصول إليها في طرق الفئة
        $this->mailService = $mailService;
    }

    /**
     * عرض البريد الوارد للمستخدم مع الرسائل المرفقة.
     * 
     * تستدعي هذه الطريقة رسائل البريد الوارد من خدمة IMAP وترتب الرسائل حسب التاريخ
     * كما تقوم بتقسيم الرسائل إلى صفحات وتضمين المرفقات المتعلقة بكل رسالة.
     *
     * @param Request $request طلب HTTP يتضمن معلومات الترقيم (الصفحة وعدد الرسائل لكل صفحة)
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على الرسائل الموجودة في البريد الوارد
     */
    public function inbox(Request $request)
    {
        // الحصول على عميل IMAP من خدمة البريد
        $client = $this->mailService->getImapClient();
        // تحديد مجلد البريد الوارد
        $inbox = $client->getFolder('INBOX');

        // الحصول على رقم الصفحة وعدد الرسائل لكل صفحة من الطلب
        $page = $request->input('page', 1);
        $perPage = $request->input('per_page', 10);

        // جلب جميع الرسائل من مجلد البريد الوارد وتحويلها إلى مصفوفة
        $allMessages = $inbox->messages()->all()->get()->toArray();

        // ترتيب الرسائل حسب التاريخ تنازلياً (من الأحدث إلى الأقدم)
        usort($allMessages, function ($a, $b) {
            return strtotime($b->date) <=> strtotime($a->date);
        });

        // حساب الإزاحة للصفحة الحالية بناءً على الرقم وعدد الرسائل لكل صفحة
        $offset = ($page - 1) * $perPage;

        // استخراج الرسائل الخاصة بالصفحة المطلوبة
        $paginatedMessages = array_slice($allMessages, $offset, $perPage);

        $messageData = [];

        // تكرار الرسائل وإعداد بيانات كل رسالة مع المرفقات
        foreach ($paginatedMessages as $message) {
            $attachments = [];

            // جلب ومعالجة المرفقات لكل رسالة
            foreach ($message->getAttachments() as $attachment) {
                $fileName = uniqid() . '_' . $attachment->getName();
                // حفظ المرفق في المسار المحدد
                $attachment->save(storage_path('app/public/temp'), $fileName);
                DeleteFileJob::dispatch(storage_path('app/public/temp/') . $fileName)->delay(now()->addMinutes(5));
                // إنشاء رابط تحميل للمرفق
                $downloadUrl = route('download.attachment', ['filename' => $fileName]);

                $attachments[] = [
                    'name' => $attachment->getName(),
                    'mime' => $attachment->getMimeType(),
                    'size' => $attachment->getSize(),
                    'url' => $downloadUrl,
                ];
            }

            // الحصول على رأس الرسالة واستخراج الموضوع والتاريخ
            $rawHeader = $message->header->raw ?? '';
            preg_match('/^Subject: (.*)$/mi', $rawHeader, $subjectMatches);
            preg_match('/^Date: (.*)$/mi', $rawHeader, $dateMatches);
            $subject = isset($subjectMatches[1]) ? trim($subjectMatches[1]) : '(بدون موضوع)';
            $date = isset($dateMatches[1]) ? trim($dateMatches[1]) : '(بدون تاريخ)';

            // إعداد بيانات الرسالة النهائية
            $messageData[] = [
                'message_id' => $message->getMessageId()[0],
                'subject' => $subject,
                'from' => $message->getFrom()[0]->mail ?? '',
                'date' => $date,
                'body' => $message->getTextBody(),
                'html_body' => $message->getHTMLBody(),
                'attachments' => $attachments,
                'flags' => $message->getFlags(),
            ];
        }

        // إنشاء كائن المرقّم لتهيئة الرسائل على هيئة صفحات
        $paginator = new LengthAwarePaginator(
            $messageData,
            count($allMessages),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // إعادة استجابة JSON تحتوي على الرسائل
        return $this->apiResponse($paginator, MessageConstants::QUERY_EXECUTED, 200);
    }


    public function markAsSeen(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'message_id' => 'required|string',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        $messageId = html_entity_decode($request->input('message_id'));

        try {
            $client = $this->mailService->getImapClient();
            $inbox = $client->getFolder('INBOX');

            $message = $inbox->query()->whereMessageId("\"$messageId\"")->get()->first();

            if (!$message) {
                return $this->apiResponse(null, 'Message not found', 404);
            }

            $message->setFlag(['Seen']);

            return $this->apiResponse(['message_id' => $messageId, 'status' => 'Marked as seen'], MessageConstants::QUERY_EXECUTED, 200);
        } catch (ImapServerErrorException $e) {
            return $this->apiResponse(null, 'IMAP Server Error: ' . $e->getMessage(), 500);
        } catch (\Exception $e) {
            return $this->apiResponse(null, 'An unexpected error occurred: ' . $e->getMessage(), 500);
        }
    }





    /**
     * عرض رسائل البريد المرسلة للمستخدم.
     * 
     * تقوم هذه الطريقة بجلب جميع رسائل البريد من مجلد "المرسلة" وترتب الرسائل حسب التاريخ.
     * كما تقوم بتقسيم الرسائل إلى صفحات وتضمين المرفقات لكل رسالة.
     *
     * @param Request $request طلب HTTP يتضمن معلومات الترقيم (الصفحة وعدد الرسائل لكل صفحة)
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على الرسائل الموجودة في مجلد المرسلة
     */
    public function sent(Request $request)
    {
        // الحصول على عميل IMAP من خدمة البريد
        $client = $this->mailService->getImapClient();
        // تحديد مجلد الرسائل المرسلة
        $sent = $client->getFolder('Sent');

        // الحصول على رقم الصفحة وعدد الرسائل لكل صفحة من الطلب
        $page = $request->input('page', 1);
        $perPage = $request->input('per_page', 10);

        // جلب جميع الرسائل من مجلد المرسلة وتحويلها إلى مصفوفة
        $allMessages = $sent->messages()->all()->get()->toArray();

        // ترتيب الرسائل حسب التاريخ تنازلياً (من الأحدث إلى الأقدم)
        usort($allMessages, function ($a, $b) {
            return strtotime($b->date) <=> strtotime($a->date);
        });

        // حساب الإزاحة للصفحة الحالية بناءً على الرقم وعدد الرسائل لكل صفحة
        $offset = ($page - 1) * $perPage;

        // استخراج الرسائل الخاصة بالصفحة المطلوبة
        $paginatedMessages = array_slice($allMessages, $offset, $perPage);
        $messageData = [];

        // تكرار الرسائل وإعداد بيانات كل رسالة مع المرفقات
        foreach ($paginatedMessages as $message) {
            $attachments = [];

            // جلب ومعالجة المرفقات لكل رسالة
            foreach ($message->getAttachments() as $attachment) {
                $fileName = uniqid() . '_' . $attachment->getName();
                // حفظ المرفق في المسار المحدد
                $attachment->save(storage_path('app/public/temp'), $fileName);
                DeleteFileJob::dispatch(storage_path('app/public/temp/') . $fileName)->delay(now()->addMinutes(5));
                // إنشاء رابط تحميل للمرفق
                $downloadUrl = route('download.attachment', ['filename' => $fileName]);

                $attachments[] = [
                    'name' => $attachment->getName(),
                    'mime' => $attachment->getMimeType(),
                    'size' => $attachment->getSize(),
                    'url' => $downloadUrl,
                ];
            }

            // الحصول على رأس الرسالة واستخراج الموضوع والتاريخ
            $rawHeader = $message->header->raw ?? '';
            preg_match('/^Subject: (.*)$/mi', $rawHeader, $subjectMatches);
            preg_match('/^Date: (.*)$/mi', $rawHeader, $dateMatches);

            // إعداد الموضوع والتاريخ إذا كان متوفراً
            $subject = isset($subjectMatches[1]) ? trim($subjectMatches[1]) : '(بدون موضوع)';
            $date = isset($dateMatches[1]) ? trim($dateMatches[1]) : '(بدون تاريخ)';

            // الحصول على النصوص (الـ HTML والنص العادي) للرسالة
            $htmlBody = $message->getHTMLBody();
            $plainBody = $this->extractPlainText($htmlBody);

            // إعداد بيانات الرسالة النهائية
            $messageData[] = [
                'subject' => $subject,
                'from' => $message->getFrom()[0]->mail ?? '',
                'date' => $date,
                'body' => $plainBody,
                'html_body' => $htmlBody,
                'attachments' => $attachments,
                'flags' => $message->getFlags(),
            ];
        }

        // إنشاء كائن المرقّم لتهيئة الرسائل على هيئة صفحات
        $paginator = new LengthAwarePaginator(
            $messageData,
            count($allMessages),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // إعادة استجابة JSON تحتوي على الرسائل
        return $this->apiResponse($paginator, MessageConstants::QUERY_EXECUTED, 200);
    }


    /**
     * استخراج النص العادي من محتوى HTML.
     * 
     * تقوم هذه الطريقة بتحويل محتوى HTML إلى نص عادي عن طريق إزالة علامات HTML.
     * 
     * @param string $htmlBody محتوى HTML
     * @return string النص العادي المستخرج من HTML
     */
    private function extractPlainText($htmlBody)
    {
        // التحقق من أن محتوى HTML غير فارغ
        if (empty($htmlBody)) return '';

        // تحميل محتوى HTML إلى كائن DOMDocument
        $dom = new \DOMDocument();
        // تحميل HTML وإهمال أي تحذيرات أو أخطاء
        @$dom->loadHTML($htmlBody);

        // استخراج محتوى عنصر <body> وتحويله إلى نص عادي
        $bodyContent = $dom->getElementsByTagName('body')->item(0);
        $plainText = $bodyContent ? $bodyContent->textContent : '';

        // تنظيف النص بإزالة المسافات الزائدة
        return trim(preg_replace('/\s+/', ' ', $plainText));
    }

    /**
     * تحميل مرفق معين من مسار التخزين.
     * 
     * تقوم هذه الطريقة بالتحقق من وجود الملف المطلوب في المسار المحدد وتحميله إذا كان موجوداً.
     * 
     * @param string $filename اسم الملف المطلوب تحميله
     * @return \Illuminate\Http\Response استجابة تحتوي على الملف المطلوب
     */
    public function downloadAttachment($filename)
    {
        // تحديد مسار الملف في التخزين
        $filePath = storage_path('app/attachments/' . $filename);

        // التحقق من وجود الملف في المسار
        if (!file_exists($filePath)) {
            // إعادة استجابة خطأ إذا لم يكن الملف موجوداً
            return response()->json(['error' => 'File not found.'], 404);
        }

        // إعداد استجابة لتحميل الملف مع تهيئة نوع المحتوى
        $response = response()->download($filePath, $filename, [
            'Content-Type' => mime_content_type($filePath),
        ]);

        return $response;
    }



    /**
     * إرسال بريد إلكتروني جديد مع إمكانية إضافة مرفقات.
     * 
     * تقوم هذه الطريقة بالتحقق من صحة البيانات المدخلة، وتجهيز تفاصيل البريد،
     * ثم إرسال البريد الإلكتروني باستخدام خدمة البريد.
     *
     * @param Request $request طلب HTTP يحتوي على البيانات المطلوبة لإرسال البريد
     * @return \Illuminate\Http\JsonResponse استجابة JSON توضح نجاح عملية إرسال البريد
     */
    public function compose(Request $request)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'recipients'          => 'required|array', // يجب أن يكون المستلمين مصفوفة
            'recipients.*'        => 'required|email',          // التأكد أن كل عنصر في المصفوفة هو بريد إلكتروني صالح
            'subject'             => 'required|string|max:255', // الموضوع مطلوب وبحد أقصى 255 حرف
            'body'                => 'required|string', // محتوى الرسالة مطلوب
            'attachments'         => 'array',           // المرفقات يجب أن تكون مصفوفة من الملفات
            'attachments.*'       => 'file|mimes:jpeg,png,gif,svg,jpg,mp4,avi,mov,pdf,doc,docx,xls,xlsx,csv,xml,ppt,pptx|max:2048', // أنواع الملفات المسموحة وحجم أقصى 2 ميجابايت
        ]);

        // في حالة وجود خطأ في البيانات المرسلة
        if ($validator->fails()) {
            // إرجاع رسالة خطأ للمستخدم
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // تجهيز تفاصيل البريد الإلكتروني
        $details = [
            'recipients'  => $request->recipients,
            'subject'     => $request->subject,
            'body'        => $request->body,
            'attachments' => [],
        ];

        // التعامل مع المرفقات إذا كانت موجودة
        if ($request->has('attachments')) {
            foreach ($request->file('attachments') as $file) {
                // إنشاء اسم فريد لكل ملف مرفق وحفظه في التخزين
                $fileName = uniqid() . '_' . $file->getClientOriginalName();
                $filePath = $file->storeAs('public/temp', $fileName);
                DeleteFileJob::dispatch(storage_path('app/'. $filePath))->delay(now()->addMinutes(5));
                $details['attachments'][] = storage_path('app/' . $filePath);

            }
        }

        // جلب معلومات المستخدم الحالي
        $user = auth()->user();

        // استخدام خدمة Mail لإرسال البريد الإلكتروني مع وضعه في قائمة الانتظار
        Mail::to($details['recipients'])->queue(new ComposeEmail(
            $details,
            $user->email,
            Crypt::decryptString($user->mailing_password),
            $user->email,
            $user->name
        ));

        // إرجاع استجابة نجاح بعد إرسال البريد
        return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * جلب جميع الرسائل من كافة المجلدات مع تضمين المرفقات وترتيب الرسائل حسب الأحدث.
     * 
     * تقوم هذه الطريقة بالوصول إلى كافة مجلدات البريد وتحميل الرسائل من كل مجلد،
     * كما تقوم بترتيب الرسائل حسب الأحدث وتجزئتها إلى صفحات (كل صفحة تحتوي على 10 رسائل).
     *
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على الرسائل الموجودة في كافة المجلدات
     */
    public function allMessages(Request $request)
    {
        // الحصول على عميل IMAP من خدمة البريد
        $client = $this->mailService->getImapClient();
        // الحصول على كافة مجلدات البريد
        $folders = $client->getFolders();
        $allMessages = [];

        // التكرار عبر جميع المجلدات لتحميل الرسائل
        foreach ($folders as $folder) {
            // جلب كل الرسائل في المجلد الحالي
            $messages = $folder->messages()->all()->get();

            foreach ($messages as $message) {
                $attachments = [];

                // معالجة كل مرفق في الرسالة الحالية
                foreach ($message->getAttachments() as $attachment) {
                    // إنشاء اسم فريد لكل مرفق
                    $fileName = uniqid() . '_' . $attachment->getName();

                    // حفظ محتوى المرفق
                    $attachment->save(storage_path('app/public/temp'), $fileName);
                    DeleteFileJob::dispatch(storage_path('app/public/temp/') . $fileName)->delay(now()->addMinutes(5));

                    // توليد رابط تنزيل للمرفق
                    $downloadUrl = route('download.attachment', ['filename' => $fileName]);

                    $attachments[] = [
                        'name' => $attachment->getName(),
                        'mime' => $attachment->getMimeType(),
                        'size' => $attachment->getSize(),
                        'url' => $downloadUrl,
                    ];
                }

                // الحصول على رأس الرسالة واستخراج الموضوع والتاريخ
                $rawHeader = $message->header->raw ?? '';
                preg_match('/^Subject: (.*)$/mi', $rawHeader, $subjectMatches);
                preg_match('/^Date: (.*)$/mi', $rawHeader, $dateMatches);

                $subject = isset($subjectMatches[1]) ? trim($subjectMatches[1]) : '(بدون موضوع)';
                $date = isset($dateMatches[1]) ? trim($dateMatches[1]) : '(بدون تاريخ)';

                // إعداد بيانات الرسالة النهائية
                $allMessages[] = [
                    'message_id' => $message->getMessageId()[0],
                    'folder' => $folder->name,
                    'subject' => $subject,
                    'from' => $message->getFrom()[0]->mail ?? '',
                    'date' => $date,
                    'body' => $message->getTextBody(),
                    'html_body' => $message->getHTMLBody(),
                    'attachments' => $attachments,
                    'flags' => $message->getFlags(),
                ];
            }
        }

        // ترتيب الرسائل حسب الأحدث
        usort($allMessages, function ($a, $b) {
            return strtotime($b['date']) <=> strtotime($a['date']);
        });

        // إضافة منطق الترقيم للصفحات (كل صفحة تحتوي على 10 رسائل)
        $page = $request->input('page', 1);
        $perPage = $request->input('per_page', 10);
        $offset = ($page - 1) * $perPage;

        // تقسيم الرسائل إلى الصفحات المطلوبة
        $paginatedMessages = array_slice($allMessages, $offset, $perPage);

        // إنشاء كائن المرقّم لتهيئة الرسائل على هيئة صفحات
        $paginator = new LengthAwarePaginator(
            $paginatedMessages,
            count($allMessages),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // إعادة استجابة JSON تحتوي على الرسائل
        return $this->apiResponse($paginator, MessageConstants::QUERY_EXECUTED, 200);
    }
}
