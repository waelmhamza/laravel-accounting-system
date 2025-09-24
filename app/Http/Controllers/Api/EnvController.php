<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;


class EnvController extends Controller
{

    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Env Variables View', ['only' => ['index']]);
        $this->middleware('permission:Env Variables Edit', ['only' => ['update']]);
    }

    protected $specificKeys = [
        'APP_NAME',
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
        'ULTRAMSG_URL',
    ];

    public function index()
    {
        $envPath = base_path('.env');
        $envContents = file_get_contents($envPath);

        $envArray = $this->parseEnv($envContents);
        $filteredEnvArray = $this->filterEnvArray($envArray);

        return $this->apiResponse($filteredEnvArray, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function update(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'APP_NAME' => 'required|string',
            'WEB_URL' => 'required|url',
            'MAIL_DOMAIN' => 'nullable|string',
            'MAIL_MAILER' => 'nullable|string',
            'MAIL_HOST' => 'nullable|string',
            'MAIL_PORT' => 'nullable|string',
            'MAIL_ENCRYPTION' => 'nullable|string',
            'IMAP_HOST' => 'nullable|string',
            'IMAP_PORT' => 'nullable|string',
            'IMAP_ENCRYPTION' => 'nullable|string',
            'PUSHER_APP_ID' => 'required|string',
            'PUSHER_APP_KEY' => 'required|string',
            'PUSHER_APP_SECRET' => 'required|string',
            'PUSHER_APP_CLUSTER' => 'required|string',
            'ULTRAMSG_TOKEN' => 'nullable|string',
            'ULTRAMSG_URL' => 'nullable|url',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // التحقق من صحة إعدادات البريد الإلكتروني
        if (
            $request->filled('MAIL_DOMAIN') ||
            $request->filled('MAIL_MAILER') ||
            $request->filled('MAIL_HOST') ||
            $request->filled('MAIL_PORT') ||
            $request->filled('MAIL_ENCRYPTION') ||
            $request->filled('IMAP_HOST') ||
            $request->filled('IMAP_PORT') ||
            $request->filled('IMAP_ENCRYPTION')
        ) {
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

        try {
            $envPath = base_path('.env');
            $envContents = file_get_contents($envPath);

            $envContents = $this->setEnvValue('APP_NAME', $request->APP_NAME, $envContents);
            $envContents = $this->setEnvValue('WEB_URL', $request->WEB_URL, $envContents);
            $envContents = $this->setEnvValue('MAIL_DOMAIN', $request->MAIL_DOMAIN, $envContents);
            $envContents = $this->setEnvValue('MAIL_MAILER', $request->MAIL_MAILER, $envContents);
            $envContents = $this->setEnvValue('MAIL_HOST', $request->MAIL_HOST, $envContents);
            $envContents = $this->setEnvValue('MAIL_PORT', $request->MAIL_PORT, $envContents);
            $envContents = $this->setEnvValue('MAIL_ENCRYPTION', $request->MAIL_ENCRYPTION, $envContents);
            $envContents = $this->setEnvValue('IMAP_HOST', $request->IMAP_HOST, $envContents);
            $envContents = $this->setEnvValue('IMAP_PORT', $request->IMAP_PORT, $envContents);
            $envContents = $this->setEnvValue('IMAP_ENCRYPTION', $request->IMAP_ENCRYPTION, $envContents);
            $envContents = $this->setEnvValue('PUSHER_APP_ID', $request->PUSHER_APP_ID, $envContents);
            $envContents = $this->setEnvValue('PUSHER_APP_KEY', $request->PUSHER_APP_KEY, $envContents);
            $envContents = $this->setEnvValue('PUSHER_APP_SECRET', $request->PUSHER_APP_SECRET, $envContents);
            $envContents = $this->setEnvValue('PUSHER_APP_CLUSTER', $request->PUSHER_APP_CLUSTER, $envContents);
            $envContents = $this->setEnvValue('ULTRAMSG_TOKEN', $request->ULTRAMSG_TOKEN, $envContents);
            $envContents = $this->setEnvValue('ULTRAMSG_URL', $request->ULTRAMSG_URL, $envContents);

            file_put_contents($envPath, $envContents);


            return $this->apiResponse(null, MessageConstants::UPDATE_SUCCESS, 200);
        } catch (\Exception $e) {

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }

    protected function setEnvValue($key, $value, $envContents)
    {
        $pattern = "/^{$key}=.*$/m";
        $replacement = "{$key}={$value}";

        if (preg_match($pattern, $envContents)) {
            $envContents = preg_replace($pattern, $replacement, $envContents);
        } else {
            $envContents .= "\n{$key}={$value}";
        }

        return $envContents;
    }

    protected function parseEnv($envContents)
    {
        $lines = explode("\n", $envContents);
        $envArray = [];

        foreach ($lines as $line) {
            if (strpos($line, '=') !== false) {
                list($key, $value) = explode('=', $line, 2);
                $envArray[$key] = $value;
            }
        }

        return $envArray;
    }

    protected function filterEnvArray($envArray)
    {
        return array_filter(
            $envArray,
            function ($key) {
                return in_array($key, $this->specificKeys);
            },
            ARRAY_FILTER_USE_KEY
        );
    }

}
