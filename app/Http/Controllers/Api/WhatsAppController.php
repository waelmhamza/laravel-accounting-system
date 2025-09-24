<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Exports\OrderExportWhatsApp;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reports\CustomersReportController;
use App\Imports\OrderWhatsAppImport;
use App\Jobs\DeleteFileJob;
use App\Jobs\DeleteMessageWhatsApp;
use App\Jobs\ProcessWebhookJob;
use App\Models\Bank;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Guide;
use App\Models\pdfForm;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\Unit;
use App\Traits\ApiResponseTrait;
use App\Traits\resourceDataTrait;
use App\Traits\ServicesTrait;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Validator;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use Illuminate\Http\Request as HttpRequest;
use Mpdf\Mpdf;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Tymon\JWTAuth\Claims\Custom;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;
use Exception;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;



class WhatsAppController extends Controller
{
    use ApiResponseTrait, resourceDataTrait, ServicesTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:WhatsApp Delete Messages By Phone', ['only' => ['getMessagesByPhone', 'deleteMessages', 'resourceData', 'viewCustomers']]);
        $this->middleware('permission:WhatsApp Service Toggle', ['only' => ['whatsAppServiceToggle']]);
    }

    public function viewCustomers(HttpRequest $request)
    {
        $customers = $this->getCustomers($request);
        return $this->apiResponse($customers, MessageConstants::INDEX_SUCCESS, 200);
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

        $ultraMsgToken = env('ULTRAMSG_TOKEN') ? true : false;
        $ultraMsgUrl = env('ULTRAMSG_URL') ? true : false;

        $whatsAppServiceEnabled = config('globals.whatsapp_service');

        $data = [
            'guides' => $guides,
            'ultramsg_token' => $ultraMsgToken,
            'ultramsg_url' => $ultraMsgUrl,
            'whatsapp_service' => $whatsAppServiceEnabled,
        ];

        return $this->apiResponse($data, MessageConstants::QUERY_EXECUTED, 200);
    }

    /**
     * استرجاع الرسائل بواسطة رقم الهاتف.
     *
     * يقوم هذا التابع بالتحقق من صحة إدخال رقم الهاتف باستخدام التعبير العادي (regex).
     * إذا كان الرقم صالحًا، يتم إرسال طلب HTTP لجلب الرسائل من خدمة UltraMSG.
     * يقوم بتنسيق الرسائل المسترجعة ويقوم بإرجاعها كاستجابة API.
     *
     * @param  Illuminate\Http\Request  $request  البيانات المرسلة مع الطلب.
     * @return mixed  مصفوفة الرسائل المنسقة وكود حالة الاستجابة.
     */
    public function getMessagesByPhone(HttpRequest $request)
    {
        // التحقق من صحة إدخال رقم الهاتف باستخدام التعبير العادي (regex)
        $validator = Validator::make($request->all(), [
            'phone' => 'required|regex:/^[0-9]{10,15}$/'
        ]);

        // إذا فشل التحقق، قم بإرجاع استجابة API مع الأخطاء وكود حالة 400
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // إنشاء عميل HTTP جديد لإرسال الطلب
        $client = new Client();
        $headers = [
            'Content-Type' => 'application/x-www-form-urlencoded'
        ];

        // إعداد المعاملات التي سيتم إرسالها مع الطلب
        $params = array(
            'token' =>  env('ULTRAMSG_TOKEN'), // استرجاع التوكن من ملف البيئة
            'chatId' => $request->input('phone') . '@c.us', // إعداد معرف الدردشة بناءً على رقم الهاتف المدخل
            'limit' => '50' // تحديد عدد الرسائل المطلوب استرجاعها
        );

        // إعداد طلب GET باستخدام Guzzle HTTP client
        //api لجلب الرسائل من ultraMSG
        $request = new GuzzleRequest('GET', 'https://api.ultramsg.com/instance88819/chats/messages?' . http_build_query($params), $headers);

        // إرسال الطلب بشكل غير متزامن وانتظار الاستجابة
        $promise = $client->sendAsync($request)->then(function ($response) {
            // التعامل مع الاستجابة
            $body = $response->getBody()->getContents();
            return json_decode($body, true); // تحويل الاستجابة من JSON إلى مصفوفة
        });

        // انتظار نتيجة الطلب
        $result = $promise->wait();

        if (isset($result['error'])){
            return $this->apiResponse(null, $result['error'], 400);
        }

        $formattedMessages = [];

        $textBot = "🤖  اهلا وسهلا بك استاذ  انا البوت الخاص ب مايكروتيك كيف استطيع مساعدتك 🥰";

        // معالجة الرسائل المسترجعة وتنسيقها
        foreach ($result as $message) {

            // التحقق من أن نوع الرسالة ليس "revoked" وأن الرسالة موجهة إلى المعرف الصحيح
            if (
                $message['type'] != 'revoked' && $message['to'] == $params['chatId'] && $message['body'] != 'لا يوجد بيانات' &&
                $message['body'] != 'عذرا, يبدو ان ليس لديك فواتير' && $message['body'] != 'يرجى  ارسال الرقم الخاص بك'
                && $message['body'] != 'الرقم الذي ادخلته خاطئ' && $message['body'] != 'عذرا , يبدو ان الرقم الذي رسلته خاطئ' && !strpos(
                    $message['body'],
                    'يرجى إرسال الرقم الخاص بك'
                )
                && !strpos(
                    $message['body'],
                    $textBot
                )
            ) {
                $formattedMessages[] = [
                    'id' => $message['id'], // معرف الرسالة
                    'from' => $message['from'], // المرسل
                    'to' => $message['to'], // المستلم
                    'body' => $message['body'], // محتوى الرسالة
                    'type' => $message['type'], // نوع الرسالة
                    'timestamp' =>  $message['timestamp'] // تنسيق الطابع الزمني
                ];
            }
        }

        sleep(2);
        // إرجاع مصفوفة الرسائل المنسقة
        return $this->apiResponse($formattedMessages, MessageConstants::INDEX_SUCCESS, 200);
    }



    /**
     * حذف الرسائل بواسطة معرفات الرسائل.
     *
     * يقوم هذا التابع بالتحقق من صحة إدخال معرفات الرسائل للتأكد من أن المعرفات موجودة وهي مصفوفة،
     * وأن كل عنصر في المصفوفة يحتوي على معرف رسالة (msgId) كحقل نصي مطلوب. بعد التحقق من صحة الإدخال،
     * يقوم التابع بإرسال طلبات حذف متزامنة لكل معرف رسالة باستخدام مكتبة Guzzle HTTP client.
     *
     * @param HttpRequest $request طلب HTTP يحتوي على معرفات الرسائل المطلوب حذفها.
     * 
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على نتيجة عملية الحذف.
     */
    public function deleteMessages(HttpRequest $request)
    {
        // التحقق من صحة الإدخال للتأكد من أن messagesIds موجودة وهي مصفوفة، وأن كل عنصر في المصفوفة يحتوي على msgId كحقل نصي مطلوب
        $validator = Validator::make($request->all(), [
            'messagesIds' => 'required|array',
            'messagesIds.*.msgId' => 'required|string',
        ]);

        // إذا فشل التحقق، قم بإرجاع استجابة API مع الأخطاء وكود حالة 400
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استرجاع معرفات الرسائل من الطلب
        $messagesIds = $request->input('messagesIds');
        $count = 0;

        foreach ($messagesIds as $messagesId) {
            // إعداد المعاملات التي سيتم إرسالها مع الطلب
            $params = array(
                'token' => env('ULTRAMSG_TOKEN'), // استخدام التوكن المخزن في ملف البيئة
                'msgId' =>  $messagesId['msgId'], // إعداد معرف الرسالة للحذف
            );

            // إنشاء عميل HTTP جديد لإرسال الطلب
            $client = new Client();
            $headers = [
                'Content-Type' => 'application/x-www-form-urlencoded'
            ];
            $options = ['form_params' => $params];

            // إعداد طلب POST باستخدام Guzzle HTTP client
            $request = new GuzzleRequest('POST', 'https://api.ultramsg.com/instance88819/messages/delete', $headers);

            // إرسال الطلب بشكل غير متزامن وانتظار الاستجابة
            $res = $client->sendAsync($request, $options)->wait();
            // return $res;
            // return  $res->getBody();
            $count++;
        }

        // إذا تم حذف جميع الرسائل، قم بإرجاع استجابة ناجحة
        if ($count == count($messagesIds)) {
            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        }
    }



    /**
     * إنشاء تقرير كشف حساب للعميل بصيغة PDF وإرساله إلى العميل عبر WhatsApp.
     *
     * يقوم هذا التابع بالتحقق من وجود العميل باستخدام رقم الهاتف (WhatsApp) المدخل،
     * ثم يقوم بإنشاء طلب جديد للحصول على بيانات تقرير كشف الحساب الخاص بالعميل.
     * بعد ذلك، يتم تحويل التقرير إلى صيغة PDF وحفظه في المجلد المؤقت، ثم يتم إرسال التقرير إلى العميل عبر WhatsApp.
     * إذا تم إنشاء الملف بنجاح، يتم جدولة حذف الملف بعد فترة محددة.
     *
     * @param HttpRequest $request طلب HTTP يحتوي على رقم الهاتف (WhatsApp) الخاص بالعميل.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على رابط الملف واسم الملف والتعليق.
     */
    public function pdfCustomerAccountStatement(HttpRequest $request)
    {
        // الحصول على رقم المستخدم من الطلب
        $user_number = $request->query('user_number');

        // البحث عن العميل بناءً على رقم الواتساب
        $customer = Customer::where('whatsapp', $user_number)->first();

        // إذا لم يتم العثور على العميل، إرجاع استجابة خطأ
        if (!$customer) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء طلب جديد وتعيين معرف العميل ومعرف العملة إلى الطلب
        $request = new HttpRequest;
        $request['customer_id'] = $customer->id;
        $request['report_currency_id'] = $customer->currency_id;
        $request['phone'] = $customer->whatsapp;

        // الحصول على بيانات تقرير كشف الحساب
        $customerAccountStatementController = new CustomersReportController();
        $customerAccountStatement = $customerAccountStatementController->getReportData($request);
        $customerAccountStatement['detailed'] = $request->input('detailed', false);

        // تحويل التقرير إلى HTML
        $html = view('pdf.reports.CustomerReport', $customerAccountStatement)->render();

        // تحويل HTML إلى PDF وحفظه في المجلد المؤقت
        $pdf = $this->pdfTemp($html, 'كشف حسابي  ' . $customer->name);
        $fileUrl = public_path('temp/' . $pdf); // افتراض أن المجلد "temp" موجود في المجلد العام

        // التحقق من وجود الملف
        if (file_exists($fileUrl)) {
            // جدولة حذف الملف بعد 15 دقيقة
            DeleteFileJob::dispatch($fileUrl)->delay(now()->addMinutes(5));

            // الانتظار لمدة 3 ثوانٍ
            sleep(3);

            // استرجاع الرسائل من WhatsApp
            $whatsAppFunction = $this->getMessagesByPhone($request);
            // $whatsAppControllerOriginal = $whatsAppFunction->getOriginalContent();
            // $whatsAppControllerData = $whatsAppControllerOriginal['data'];

            // // الحصول على آخر رسالة
            // $lastMessage = end($whatsAppControllerData);
            // DeleteMessageWhatsApp::dispatch($lastMessage['id'])->delay(now()->addDay());

            // إرجاع استجابة JSON تحتوي على رابط الملف واسم الملف والتعليق
            return response()->json([
                "file_url" => $pdf,
                "Filename" => 'كشف حساب ' . $customer->name,
                "Caption" => 'كشف حساب ' . $customer->name
            ], 200);
        } else {
            // إذا لم يتم العثور على الملف، إرجاع استجابة خطأ
            return $this->apiResponse(null, 'File not found', 404);
        }
    }



    /**
     * إنشاء ملف PDF يحتوي على كشف حساب تفصيلي للعميل.
     *
     * @param HttpRequest $request كائن الطلب الذي يحتوي على رقم المستخدم.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على رابط الملف والمعلومات الوصفية أو رسالة خطأ.
     */
    public function pdfDetailedCustomerAccountStatement(HttpRequest $request)
    {
        // الحصول على رقم المستخدم من الطلب
        $user_number = $request->query('user_number');

        // البحث عن العميل بناءً على رقم الواتساب
        $customer = Customer::where('whatsapp', $user_number)->first();

        // إذا لم يتم العثور على العميل، قم بإرجاع استجابة خطأ
        if (!$customer) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إنشاء كائن طلب جديد وضبط المعلمات المطلوبة
        $reportRequest = new HttpRequest;
        $reportRequest['customer_id'] = $customer->id;
        $reportRequest['report_currency_id'] = $customer->currency_id;
        $reportRequest['phone'] = $customer->whatsapp;

        // الحصول على بيانات التقرير
        $customerAccountStatementController = new CustomersReportController();
        $customerAccountStatement = $customerAccountStatementController->getReportData($reportRequest);
        $customerAccountStatement['detailed'] = true; // تأكيد طلب تقرير مفصل

        // توليد العرض كـ HTML
        $html = view('pdf.reports.CustomerReport', $customerAccountStatement)->render();

        // إنشاء ملف PDF
        $pdf = $this->pdfTemp($html, 'كشف حساب تفصيلي  ' . $customer->name);
        $fileUrl = public_path('temp/' . $pdf);

        // التحقق من وجود الملف
        if (file_exists($fileUrl)) {
            // جدولة حذف الملف بعد 15 دقيقة
            DeleteFileJob::dispatch($fileUrl)->delay(now()->addMinutes(5));

            // انتظار فترة قصيرة لضمان توفر الملف

            // // الحصول على رسائل الواتساب بناءً على رقم الهاتف
            // $whatsAppResponse = $this->getMessagesByPhone($reportRequest);
            // $whatsAppData = $whatsAppResponse->getOriginalContent();
            // $lastMessage = end($whatsAppData['data'] ?? []);

            // // إذا كانت هناك رسالة أخيرة، قم بجدولة حذفها بعد يوم
            // if ($lastMessage) {
            //     DeleteMessageWhatsApp::dispatch($lastMessage['id'])->delay(now()->addDay());
            // }

            // إرجاع الاستجابة مع رابط الملف والبيانات الوصفية
            return response()->json([
                "file_url" => $pdf,
                "Filename" => 'كشف حساب تفصيلي ' . $customer->name,
                "Caption" => 'كشف حساب تفصيلي ' . $customer->name
            ], 200);
        } else {
            // إذا لم يتم العثور على الملف، قم بإرجاع استجابة خطأ
            return $this->apiResponse(null, 'File not found', 404);
        }
    }



    /**
     * إنشاء ملف PDF وحفظه في مجلد مؤقت أو إرجاع كائن mPDF.
     *
     * @param string $html محتوى HTML الذي سيتم تحويله إلى PDF.
     * @param string $namePath مسار واسم الملف الذي سيتم حفظه.
     * @param string $type نوع الإخراج ('S' للحفظ في مجلد مؤقت، أي قيمة أخرى سترجع كائن mPDF).
     * @return mixed إما اسم الملف المحفوظ أو كائن mPDF بناءً على نوع الإخراج.
     */
    public function pdfTemp($html, $namePath, $type = 'S')
    {
        // الحصول على إعدادات الخط الافتراضية من مكتبة mPDF
        $defaultConfig = (new ConfigVariables())->getDefaults();
        $fontDirs = $defaultConfig['fontDir'];
        $fontData = (new FontVariables())->getDefaults()['fontdata'];

        // إعداد كائن mPDF مع تضمين الخطوط المطلوبة
        $mpdf = new Mpdf([
            'format' => [210, 297], // تحديد حجم الورق إلى A4
            'fontDir' => array_merge($fontDirs, [
                public_path('fonts') // إضافة مجلد الخطوط العامة
            ]),
            'fontdata' => $fontData + [
                'cairo' => [
                    'R' => 'Cairo-Regular.ttf',
                    'B' => 'Cairo-Bold.ttf',
                    'useOTL' => 0xFF, // استخدام OpenType Layout
                    'useKashida' => 75, // استخدام الكشيدة للنص العربي
                ]
            ],
            'default_font' => 'cairo' // تحديد الخط الافتراضي إلى 'cairo'
        ]);

        // كتابة محتوى HTML إلى كائن mPDF
        $mpdf->WriteHTML($html);

        // تحديد نوع الإخراج
        if ($type == 'S') {
            // توليد اسم الملف مع التاريخ والوقت الحالي
            $filename = $namePath . '_' . now()->format('Y-m-d_H-i-s') . '.pdf';

            // حفظ ملف PDF في مجلد 'temp'
            $mpdf->Output('temp/' . $filename, 'F');
            return $filename; // إرجاع اسم الملف
        } else {
            return $mpdf; // إرجاع كائن mPDF
        }
    }


    /**
     * التحقق مما إذا كانت كلمة مرور تأكيد واتساب مطابقة لعميل معين.
     *
     * @param HttpRequest $request كائن الطلب الوارد.
     * @return \Illuminate\Http\JsonResponse استجابة توضح ما إذا كان التحقق ناجحًا أم لا.
     */
    public function CheckPassword(HttpRequest $request)
    {
        $user_number = $request->query('user_number');
        $whatsAppVerification = $request->query('whatsAppVerification');

        // البحث عن العميل باستخدام رقم واتسابه
        $customer = Customer::where('whatsapp', $user_number)->first();

        // إذا لم يتم العثور على العميل، إرجاع استجابة 404
        if (!$customer) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // التحقق من تطابق كلمة مرور تأكيد واتساب
        if ($whatsAppVerification == $customer->whatsAppVerification) {
            // إذا كانت كلمة المرور تأكيد واتساب متطابقة، إرجاع استجابة ناجحة
            return response()->json([
                "status" =>  true,
            ], 200);
        }

        // إذا لم تتطابق كلمة المرور تأكيد واتساب، إرجاع استجابة خطأ
        return response()->json([
            "status" =>  false,
        ], 400);
    }

    /**
     * إنشاء ملف PDF يحتوي على أسعار المنتجات لعميل معين وإرجاع رابط الملف.
     *
     * @param HttpRequest $request كائن الطلب الوارد.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على رابط الملف PDF إذا تم إنشاؤه بنجاح.
     */
    public function pdfPrices(HttpRequest $request)
    {
        $user_number = $request->query('user_number');

        // البحث عن العميل باستخدام رقم واتسابه
        $customer = Customer::where('whatsapp', $user_number)->first();

        // إذا لم يتم العثور على العميل، إرجاع استجابة 404
        if (!$customer) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // البحث عن الفئة التي ينتمي إليها العميل
        $category = Category::find($customer->category_id);

        // الحصول على جميع الفئات الفرعية تحت الفئة الرئيسية للعميل
        $childCategories = $category->allChildren()->pluck('id')->toArray();
        $childCategories[] = $category->id;

        // استعلام لجلب المنتجات التي تنتمي إلى الفئات المحددة مع أنواع الأسعار المحددة بناءً على نوع السعر للعميل
        $products = Product::whereIn('category_id', $childCategories)
            ->with(['price' => function ($query) use ($customer) {
                switch ($customer->price_type_id) {
                    case 1:
                        $query->select('product_id', 'wholesale_price');
                        break;
                    case 2:
                        $query->select('product_id', 'separate_price');
                        break;
                    case 3:
                        $query->select('product_id', 'consumer_price');
                        break;
                    case 4:
                        $query->select('product_id', 'state_price');
                        break;
                    case 5:
                        $query->select('product_id', 'cost_price');
                        break;
                    case 6:
                        $query->select('product_id', 'purchasing_price');
                        break;
                    case 7:
                        $query->select('product_id', 'list_price');
                        break;
                    default:
                        break;
                }
            }])
            ->get(['id', 'code', 'name', 'category_id', 'unit_id', 'currency_id']);

        // حلقة لإضافة السعر النهائي لكل منتج
        foreach ($products as $product) {
            $product['finalPrice'] = $this->getProductPriceForCustomer($product->id, $customer->id);
        }

        // بناء البيانات لتمريرها إلى عرض PDF
        $data = [
            'category' => $category,
            'customer' => $customer,
            'products' => $products
        ];

        // إنشاء HTML لعرض المنتجات وأسعارها كملف PDF
        $html = view('pdf.WhatsApp.productsPrice', $data)->render();

        // إنشاء ملف PDF مؤقت وإرجاع اسم الملف
        $pdf = $this->pdfTemp($html, 'اسعار المنتجات ' . $customer->name);
        $fileUrl = public_path('temp/' . $pdf); // نفترض أن مجلد 'temp' موجود في مجلد العام الخاص بالمشروع

        // إذا تم إنشاء الملف بنجاح، جدولة حذفه وإرجاع رابط الملف كاستجابة JSON
        if (file_exists($fileUrl)) {
            DeleteFileJob::dispatch($fileUrl)->delay(now()->addMinutes(5)); // جدولة الحذف بعد 15 دقيقة

            return response()->json([
                "file_url" =>  $pdf,
                "Filename" => 'اسعار المنتجات',
                "Caption" => 'اسعار المنتجات'
            ], 200);
        } else {
            return $this->apiResponse(null, 'File not found', 404); // إرجاع رسالة خطأ إذا لم يتم العثور على الملف
        }
    }



    /**
     * إنشاء ملف PDF يحتوي على قائمة البنوك وإرجاع رابط الملف.
     *
     * @param HttpRequest $request كائن الطلب الوارد.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على رابط الملف PDF إذا تم إنشاؤه بنجاح.
     */
    public function pdfBank(HttpRequest $request)
    {
        $user_number = $request->query('user_number');

        // البحث عن العميل باستخدام رقم واتسابه
        $customer = Customer::where('whatsapp', $user_number)->first();

        // إذا لم يتم العثور على العميل، إرجاع استجابة 404
        if (!$customer) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // الحصول على جميع البنوك من قاعدة البيانات
        $banks = Bank::get();

        // تجهيز البيانات لتمريرها إلى عرض PDF
        $data = [
            'banks' => $banks,
        ];

        // إنشاء HTML لعرض قائمة البنوك كملف PDF
        $html = view('pdf.WhatsApp.banks', $data)->render();

        // إنشاء ملف PDF مؤقت وإرجاع اسم الملف
        $pdf = $this->pdfTemp($html, 'البنوك ' . $customer->name);
        $fileUrl = public_path('temp/' . $pdf); // نفترض أن مجلد 'temp' موجود في مجلد العام الخاص بالمشروع

        // إذا تم إنشاء الملف بنجاح، جدولة حذفه وإرجاع رابط الملف كاستجابة JSON
        if (file_exists($fileUrl)) {
            DeleteFileJob::dispatch($fileUrl)->delay(now()->addMinutes(5)); // جدولة الحذف بعد 15 دقيقة

            return response()->json([
                "file_url" =>  $pdf,
                "Filename" => 'البنوك',
                "Caption" => 'البنوك',
            ], 200);
        } else {
            return $this->apiResponse(null, 'File not found', 404); // إرجاع رسالة خطأ إذا لم يتم العثور على الملف
        }
    }

    /**
     * إنشاء ملف Excel يحتوي على طلب توريد المواد وإرجاع رابط الملف.
     *
     * @param HttpRequest $request كائن الطلب الوارد.
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على رابط الملف Excel إذا تم إنشاؤه بنجاح.
     */
    public function excelOrder(HttpRequest $request)
    {
        $user_number = $request->query('user_number');

        // البحث عن العميل باستخدام رقم واتسابه
        $customer = Customer::where('whatsapp', $user_number)->first();

        // إذا لم يتم العثور على العميل، إرجاع استجابة 404
        if (!$customer) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // البحث عن الفئة التي ينتمي إليها العميل
        $category = Category::find($customer->category_id);

        // الحصول على جميع الفئات الفرعية تحت الفئة الرئيسية للعميل
        $childCategories = $category->allChildren()->pluck('id')->toArray();
        $childCategories[] = $category->id;

        // استعلام لجلب المنتجات التي تنتمي إلى الفئات المحددة
        $products = Product::whereIn('category_id', $childCategories)
            ->get(['id', 'code', 'name', 'category_id', 'unit_id', 'currency_id']);

        // بناء البيانات لتمريرها إلى عرض Excel
        $data = [
            'category' => $category,
            'customer' => $customer,
            'products' => $products
        ];

        // إنشاء اسم ملف Excel مؤقت
        $fileName = 'order_for_whatsapp_' . now()->format('Y-m-d_H-i-s') . '.xlsx';
        $filePath = 'public/temp/' . $fileName; // استخدام المسار النسبي داخل مجلد التخزين

        // حفظ الملف في المسار المؤقت باستخدام الاستيراد Excel
        Excel::store(new OrderExportWhatsApp($data), $filePath);

        // الحصول على المسار الكامل للملف
        $fullFilePath = storage_path('app/' . $filePath);

        // إذا تم إنشاء الملف بنجاح، جدولة حذفه وإرجاع رابط الملف كاستجابة JSON
        if (file_exists($fullFilePath)) {
            DeleteFileJob::dispatch($fullFilePath)->delay(now()->addMinutes(5)); // جدولة الحذف بعد 15 دقيقة

            return response()->json([
                "file_url" =>  $fileName,
                "Filename" => 'طلب توريد مواد',
                "Caption" => 'طلب توريد مواد'
            ], 200);
        } else {
            return $this->apiResponse(null, 'File not found', 404); // إرجاع رسالة خطأ إذا لم يتم العثور على الملف
        }
    }

    /**
     * استيراد طلب من ملف تم إرساله عبر واتساب
     *
     * @param HttpRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function importOrder(HttpRequest $request)
    {
        $user_number = $request->query('user_number');

        // البحث عن العميل باستخدام رقم واتسابه
        $customer = Customer::where('whatsapp', $user_number)->first();

        // إذا لم يتم العثور على العميل، إرجاع استجابة 404
        if (!$customer) {
            return $this->apiResponse(null, 'Customer not found', 404);
        }

        // قراءة محتويات الملف
        $path = public_path('log.txt');
        $contents = file_get_contents($path);

        // تقسيم المحتويات إلى سطور
        $lines = explode(PHP_EOL, trim($contents));

        $lastMessage = null;

        // البحث عن الرسالة قبل الأخيرة بناءً على رقم واتساب العميل
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $line = $lines[$i];
            $message = json_decode($line, true);

            // إزالة @c.us من رقم الواتساب في الرسالة
            $fromNumber = isset($message['data']['from']) ? str_replace('@c.us', '', $message['data']['from']) : '';

            if ($fromNumber == $customer->whatsapp) {
                if ($lastMessage === null) {
                    // العثور على آخر رسالة
                    $lastMessage = $message;
                } else {
                    // العثور على الرسالة قبل الأخيرة
                    $lastMessage = $message;
                    break;
                }
            }
        }

        if ($lastMessage === null) {
            return $this->apiResponse(null, 'No messages found for this customer', 404);
        }

        // استخراج رابط الملف من الحقل `media`
        $mediaUrl = $lastMessage['data']['media'] ?? null;

        if ($mediaUrl) {
            // إزالة \ من الرابط
            $mediaUrl = str_replace('\\', '', $mediaUrl);
        } else {
            throw new \Exception('No media URL found in the message');
        }

        // تنزيل الملف
        $client = new Client(['decode_content' => false]);
        $response = $client->get($mediaUrl);

        // استخراج اسم الملف من الرابط
        $filename = basename($mediaUrl) . '.xlsx';

        // تحديد مسار الحفظ داخل المشروع
        $savePath = storage_path('app/public/' . $filename);

        // حفظ الملف
        file_put_contents($savePath, $response->getBody());

        // جدولة الحذف بعد 5 دقائق
        DeleteFileJob::dispatch($savePath)->delay(now()->addMinutes(5));

        // تحقق من وجود امتداد صالح للملف
        $extension = pathinfo($savePath, PATHINFO_EXTENSION);
        if (!in_array($extension, ['xls', 'xlsx', 'csv'])) {
            return $this->apiResponse(null, 'Invalid file extension.', 400);
        }

        // إنشاء كائن UploadedFile
        $file = new \Illuminate\Http\UploadedFile(
            $savePath,
            basename($savePath),
            mime_content_type($savePath),
            null,
            true // هذا يعني أن الملف تم نقله بالفعل
        );

        // استيراد الملف باستخدام Excel
        DB::beginTransaction();

        try {
            $import = new OrderWhatsAppImport;

            Excel::import($import, $file);
            DB::commit();
            if ($import->importedRowCount > 0) {
                return response()->json([
                    "Caption" => 'تم الارسال بنجاح'
                ], 200);
            } else {
                return response()->json([
                    "Caption" => 'لم يتم العثور على مواد وكميات صالحة'
                ], 400);
            }
        } catch (Exception $ex) {
            DB::rollBack();
            return response()->json([
                "Caption" => 'لم يتم العثور على اسم الزبون بداخل الملف '
            ], 500);
        }
    }

    public function whatsAppServiceToggle(HttpRequest $request)
    {
        $validator = Validator::make($request->all(), [
            'value' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        if ($request->value) {
            $ultraMsgToken = env('ULTRAMSG_TOKEN');
            $ultraMsgUrl = env('ULTRAMSG_URL');

            if (empty($ultraMsgToken) || empty($ultraMsgUrl)) {
                return $this->apiResponse(null, 'لا يمكن تفعيل خدمة WhatsApp. ULTRAMSG_TOKEN أو ULTRAMSG_URL مفقود.', 400);
            }
        }

        $this->setGlobalConfig('whatsapp_service', $request->value);

        return $this->apiResponse(null, MessageConstants::UPDATE_SUCCESS, 200); // 

    }

    protected function setGlobalConfig($key, $value)
    {
        $path = config_path('globals.php');

        $config = File::get($path);
        $config = preg_replace(
            "/'{$key}'\s*=>\s*(.*),/",
            "'{$key}' => " . ($value ? 'true' : 'false') . ",",
            $config
        );

        File::put($path, $config);

        // Artisan::call('config:cache');
    }

}
