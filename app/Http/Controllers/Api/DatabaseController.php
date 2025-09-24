<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use App\Traits\FileUploadTrait;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Exception;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Illuminate\Support\Facades\Storage;



class DatabaseController extends Controller
{
    use ApiResponseTrait, FileUploadTrait;

    public function __construct()
    {
        $this->middleware('permission:DataBase Export', ['only' => ['export']]);
        $this->middleware('permission:DataBase Import', ['only' => ['import']]);
        $this->middleware('permission:DataBase Empty Tables', ['only' => ['emptyTables']]);
    }

    /**
     * التحقق من إعدادات قاعدة البيانات في ملف البيئة.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    /**
     * التحقق من إعدادات قاعدة البيانات في ملف البيئة والتأكد من إمكانية الاتصال بقاعدة البيانات.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function check()
    {
        // التحقق من إعدادات البيئة
        $envVariables = [
            'DB_DATABASE' => env('DB_DATABASE'),
            'DB_USERNAME' => env('DB_USERNAME'),
            'DB_PASSWORD' => env('DB_PASSWORD'),
        ];

        if (empty($envVariables['DB_DATABASE']) || empty($envVariables['DB_USERNAME']) || empty($envVariables['DB_PASSWORD'])) {
            return $this->apiResponse(false, 'Missing environment variables.', 200);
        }

        // إعداد الاتصال بقاعدة البيانات باستخدام إعدادات البيئة
        config()->set('database.connections.temp', [
            'driver' => 'mysql',
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => $envVariables['DB_DATABASE'],
            'username' => $envVariables['DB_USERNAME'],
            'password' => $envVariables['DB_PASSWORD'],
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ]);

        try {
            // محاولة الاتصال بقاعدة البيانات
            DB::connection('temp')->getPdo();

            // التحقق من وجود الترحيلات
            $migrationsTable = DB::connection('temp')->select("SHOW TABLES LIKE 'migrations'");
            if (empty($migrationsTable)) {
                return $this->apiResponse(false, 'Migrations table does not exist.', 200);
            }

            // التحقق من وجود الترحيلات في الجدول
            $migrationsCount = DB::connection('temp')->table('migrations')->count();
            if ($migrationsCount == 0) {
                return $this->apiResponse(false, 'No migrations have been run.', 200);
            }

            return $this->apiResponse(true, 'Environment variables are set and database is ready.', 200);
        } catch (Exception $e) {
            return $this->apiResponse(false, 'Unable to connect to the database: ' . $e->getMessage(), 200);
        }
    }


    /**
     * إعداد الاتصال بقاعدة البيانات وتحديث ملف البيئة.
     *
     * @param \Illuminate\Http\Request $request طلب يحتوي على بيانات قاعدة البيانات.
     * @return \Illuminate\Http\JsonResponse
     */
    public function setConnection(Request $request)
    {

        // التحقق من صحة البيانات المدخلة
        $validator = Validator::make($request->all(), [
            'DB_DATABASE' => 'required|string',
            'DB_USERNAME' => 'required|string',
            'DB_PASSWORD' => 'required|string',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // استرجاع بيانات قاعدة البيانات من الطلب
        $database = $request->input('DB_DATABASE');
        $username = $request->input('DB_USERNAME');
        $password = $request->input('DB_PASSWORD');

        try {
            // إعداد الاتصال المؤقت بقاعدة البيانات
            config()->set('database.connections.temp', [
                'driver' => 'mysql',
                'host' => env('DB_HOST', '127.0.0.1'),
                'port' => env('DB_PORT', '3306'),
                'database' => $database,
                'username' => $username,
                'password' => $password,
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
                'engine' => null,
            ]);

            // محاولة الاتصال بقاعدة البيانات
            try {
                DB::connection('temp')->getPdo();
            } catch (Exception $e) {
                return $this->apiResponse(null, 'بيانات قاعدة البيانات غير صالحة.', 400);
            }

            // حساب عدد ملفات الترحيل
            $totalMigrations = count(glob(database_path('migrations') . '/*.php'));

            // تحديث بيانات البيئة في ملف .env
            $envData = [
                'DB_DATABASE' => $database,
                'DB_USERNAME' => $username,
                'DB_PASSWORD' => $password,
            ];

            $this->setEnvDB($envData);

            return $this->apiResponse(['total_migrations' => $totalMigrations], MessageConstants::QUERY_EXECUTED, 200);
        } catch (\Exception $e) {
            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    /**
     * تشغيل مجموعة من الترحيلات.
     *
     * @param \Illuminate\Http\Request $request طلب يحتوي على رقم الدفعة.
     * @return \Illuminate\Http\JsonResponse
     */
    public function runMigrationsBatch(Request $request)
    {
        // Retrieve the batch number from the request
        $batch = $request->input('batch', 1);

        $database = $request->input('DB_DATABASE');
        $username = $request->input('DB_USERNAME');
        $password = $request->input('DB_PASSWORD');

        Config::set('database.connections.mysql.database', $database);
        Config::set('database.connections.mysql.username', $username);
        Config::set('database.connections.mysql.password', $password);
        Config::set('database.connections.mysql.host', 'localhost');

        try {
            $this->runMigrationBatch($batch);
        } catch (\Exception $e) {
            return $this->apiResponse(null, 'Error running migrations: ' . $e->getMessage(), 500);
        }

        return $this->apiResponse(true, "Migrations batch $batch run successfully.", 200);
    }

    private function runMigrationBatch($batch)
    {
        $path = database_path('migrations');
        $files = glob("$path/*.php");
        $batchSize = 20;
        $start = ($batch - 1) * $batchSize;
        $migrations = array_slice($files, $start, $batchSize);

        foreach ($migrations as $migration) {
            Artisan::call('migrate', [
                '--path' => str_replace(base_path(), '', $migration),
                '--force' => true,
            ]);
        }
    }

    /**
     * تشغيل العوامل
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function seedDatabase()
    {
        try {
            Artisan::call('db:seed', ['--force' => true]);
            return $this->apiResponse(true, 'Database seeded successfully.', 200);
        } catch (\Exception $e) {
            return $this->apiResponse(null, 'Error seeding database: ' . $e->getMessage(), 500);
        }
    }

    /**
     * تحديث قيم بيئة المشروع في ملف .env.
     *
     * @param array $data بيانات البيئة المراد تحديثها.
     * @return void
     */
    protected function setEnvDB(array $data)
    {
        $envPath = base_path('.env');
        $content = file_get_contents($envPath);
        foreach ($data as $key => $value) {
            $content = preg_replace("/{$key}=.*/", "{$key}={$value}", $content);
        }
        file_put_contents($envPath, $content);
    }

    /**
     * تصدير قاعدة البيانات وإنشاء نسخة احتياطية.
     *
     * تقوم هذه الدالة بإنشاء نسخة احتياطية من قاعدة البيانات باستخدام mysqldump 
     * وتخزينها في ملف مؤقت ثم تقدمه كاستجابة لتحميله.
     *
     * @return \Illuminate\Http\Response استجابة تحميل الملف.
     * 
     * @throws \Symfony\Component\Process\Exception\ProcessFailedException في حالة فشل عملية التصدير.
     */
    public function export()
    {
        // معلومات الاتصال بقاعدة البيانات من ملف .env
        $database = env('DB_DATABASE');
        $username = env('DB_USERNAME');
        $password = env('DB_PASSWORD');
        $host = env('DB_HOST');
        $port = env('DB_PORT', 3306);

        // مسار الملف المؤقت
        $filename = storage_path('app/backup.sql');

        // المسار الكامل لـ mysqldump
        $mysqldumpPath = '/usr/bin/mysqldump';

        // بناء الأمر بشكل صحيح
        $command = sprintf(
            '%s --user=%s --password=%s --host=%s %s > %s',
            escapeshellcmd($mysqldumpPath),
            escapeshellarg($username),
            escapeshellarg($password),
            escapeshellarg($host),
            escapeshellarg($database),
            escapeshellarg($filename)
        );

        // تشغيل الأمر باستخدام Symfony Process
        $process = new Process(['sh', '-c', $command]);
        $process->setTimeout(3600); // ضبط وقت التنفيذ بالثواني (هنا ساعة)
        $process->run();

        // التحقق من نجاح العملية
        if (!$process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        // إرجاع الملف كاستجابة للتحميل
        return response()->download($filename)->deleteFileAfterSend(true);
    }

    /**
     * استيراد قاعدة بيانات من ملف SQL.
     *
     * تقوم هذه الدالة بتحميل ملف SQL واستيراده إلى قاعدة البيانات الحالية.
     *
     * @param \Illuminate\Http\Request $request طلب HTTP يحتوي على ملف SQL.
     * @return \Illuminate\Http\JsonResponse استجابة بصيغة JSON تفيد بنجاح العملية أو فشلها.
     */
    public function import(Request $request)
    {
        // التحقق من أن الملف تم تحميله بشكل صحيح
        if (!$request->hasFile('database')) {
            return response()->json(['error' => 'No file provided'], 400);
        }

        $file = $request->file('database');

        // التحقق من نوع الملف
        if ($file->getClientOriginalExtension() !== 'sql') {
            return response()->json(['error' => 'Invalid file type. Only .sql files are allowed.'], 400);
        }

        // مسار الملف الذي تم تحميله
        $filePath = $file->storeAs('import', 'imported_database.sql');

        // معلومات الاتصال بقاعدة البيانات من ملف .env
        $database = env('DB_DATABASE');
        $username = env('DB_USERNAME');
        $password = env('DB_PASSWORD');
        $host = env('DB_HOST');
        $port = env('DB_PORT', 3306);

        // المسار الكامل لـ mysql
        $mysqlPath = '/usr/bin/mysql';

        // بناء الأمر بشكل صحيح
        $command = sprintf(
            '%s --user=%s --password=%s --host=%s %s < %s',
            escapeshellcmd($mysqlPath),
            escapeshellarg($username),
            escapeshellarg($password),
            escapeshellarg($host),
            escapeshellarg($database),
            escapeshellarg(storage_path('app/' . $filePath))
        );

        // تشغيل الأمر باستخدام Symfony Process
        $process = new Process(['sh', '-c', $command]);
        $process->setTimeout(3600); // ضبط وقت التنفيذ بالثواني (هنا ساعة)
        $process->run();

        // التحقق من نجاح العملية
        if (!$process->isSuccessful()) {
            return response()->json([
                'error' => 'Failed to import database',
                'details' => $process->getErrorOutput()
            ], 500);
        }

        // إزالة الملف المؤقت بعد الاستيراد
        unlink(storage_path('app/' . $filePath));

        return response()->json(['success' => 'Database imported successfully']);
    }

    /**
     * تقوم هذه الدالة بإفراغ مجموعة من الجداول المحددة في قاعدة البيانات.
     * يتم حذف جميع السجلات من هذه الجداول من خلال استخدام أوامر الحذف.
     * 
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على حالة النجاح
     */
    public function emptyTables()
    {
        // حذف جميع السجلات من جدول فواتير الشراء
        DB::table('purchase_invoices')->delete();

        // حذف جميع السجلات من جدول فواتير إرجاع الشراء
        DB::table('return_purchase_invoices')->delete();

        // حذف جميع السجلات من جدول فواتير البيع
        DB::table('sale_invoices')->delete();

        // حذف جميع السجلات من جدول فواتير إرجاع البيع
        DB::table('return_sale_invoices')->delete();

        // حذف جميع السجلات من جدول التثبيتات
        DB::table('tathbeets')->delete();

        // حذف جميع السجلات من جدول عروض الأسعار
        DB::table('offer_prices')->delete();//

        // حذف جميع السجلات من جدول الطلبات
        DB::table('orders')->delete();

        // حذف جميع السجلات من جدول الطلبات الداخلية
        DB::table('internal_orders')->delete();//

        // حذف جميع السجلات من جدول طلبات توريد مواد المشاريع
        DB::table('project_orders')->delete();//

        // حذف جميع السجلات من جدول مساواة المستودع
        DB::table('storehouse_equalities')->delete();

        // حذف جميع السجلات من جدول تعديلات المستودع
        DB::table('storehouse_modifications')->delete();

        // حذف جميع السجلات من جدول إدخال/إخراج المستودعات
        DB::table('in_out_storehouses')->delete();//

        // حذف جميع السجلات من جداول السندات المختلفة
        DB::table('receipt_bonds')->delete(); // سندات القبض
        DB::table('pay_bonds')->delete(); // سندات الدفع
        DB::table('money_transfer_bonds')->delete(); // سندات تحويل الأموال
        DB::table('personal_expenses_bonds')->delete(); // سندات المصاريف الشخصية
        DB::table('expenses_bonds')->delete(); // سندات المصاريف العامة
        DB::table('given_discount_bonds')->delete(); // سندات الخصم المعطى
        DB::table('gain_discount_bonds')->delete(); // سندات الخصم المكتسب
        DB::table('user_money_transfer_bonds')->delete(); // سندات تحويل الأموال بين المستخدمين
        DB::table('opening_balance_bonds')->delete(); // سندات الرصيد الافتتاحي //

        // حذف جميع السجلات من سندات الميزانية
        DB::table('first_term_bonds')->delete(); // سندات الأجل الأول
        DB::table('box_balance_bonds')->delete(); // سندات رصيد الصندوق // 

        // حذف جميع السجلات من جداول سندات الشركاء
        DB::table('partners_expenses_bonds')->delete(); // سندات مصاريف الشركاء
        DB::table('partner_pay_bonds')->delete(); // سندات دفع الشركاء
        DB::table('difference_bonds')->delete(); // سندات الفروقات

        $folderName = now()->format('Y-m-d_H-i-s');
        //ينشأ ملف جديد بتاريخ اليوم الذي تم فيه تفريغ الجداول أعلاه
        if (!Storage::disk('local')->exists("tables-logs/$folderName")) {
            Storage::disk('local')->makeDirectory("tables-logs/$folderName");
        }
        // إعادة استجابة النجاح بعد إفراغ الجداول
        return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
    }

}
