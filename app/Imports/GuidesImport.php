<?php

namespace App\Imports;

use App\Models\Guide;
use App\Models\Supplier;
use App\Models\Customer;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\ToCollection;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request as GuzzleRequest;

class GuidesImport implements ToCollection
{
    protected $errors = []; // To store validation errors

    public function collection(Collection $rows)
    {
        // Skip the first two rows (metadata and headers)
        $rows->splice(0, 2);

        $emailOccurrences = []; // To track duplicate emails in the file

        // Step 1: Validation Loop
        foreach ($rows as $index => $row) {
            $rowNumber = $index + 3; // Adjust row number to match Excel row
            $name = $row[0] ?? null;
            $email = $row[3] ?? null;
            $whatsapp = $row[2] ?? null;

            // Validate required fields
            if (!$name) {
                $this->errors[] = "السطر {$rowNumber}: الاسم مطلوب.";
                continue;
            }

            // Validate email format
            if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->errors[] = "السطر {$rowNumber}: البريد الإلكتروني '{$email}' غير صالح.";
                continue;
            }

            // Check for duplicate emails within the file
            if ($email) {
                if (isset($emailOccurrences[$email])) {
                    $emailOccurrences[$email][] = $rowNumber;
                } else {
                    $emailOccurrences[$email] = [$rowNumber];
                }
            }

            // Validate WhatsApp number if provided
            if ($whatsapp && $this->checkWhatsappNumber($whatsapp)['status'] !== 'valid') {
                $this->errors[] = "السطر {$rowNumber}: رقم WhatsApp '{$whatsapp}' غير صالح.";
            }
        }

        // Check for duplicate emails in the file
        foreach ($emailOccurrences as $email => $dataRows) {
            if (count($dataRows) > 1) {
                $this->errors[] = "البريد الإلكتروني '{$email}' مكرر في الأسطر: " . implode(', ', $dataRows) . ".";
            }
        }

        // If there are validation errors, throw an exception
        if (!empty($this->errors)) {
            throw ValidationException::withMessages(['errors' => $this->errors]);
        }

        // Step 2: Data Insertion Loop
        foreach ($rows as $row) {
            Guide::updateOrCreate(
                ['email' => $row[3]], // Match existing guides by email
                [
                    'name' => $row[0],
                    'mobile' => $row[1],
                    'whatsapp' => $row[2],
                    'telegram_chat_id' => $row[4],
                    'supplier_id' => $this->getSupplierId($row[5]),
                    'customer_id' => $this->getCustomerId($row[6]),
                    'created_by' => auth()->user()->id,
                ]
            );
        }
    }

    private function getSupplierId($value)
    {
        $supplier = Supplier::where('name', $value)->first();
        return $supplier ? $supplier->id : null;
    }

    private function getCustomerId($value)
    {
        $customer = Customer::where('name', $value)->first();
        return $customer ? $customer->id : null;
    }

    private function checkWhatsappNumber($number)
    {
        if (!env('ULTRAMSG_TOKEN')) {
            return ['status' => 'invalid', 'message' => 'WhatsApp API token is not set.'];
        }

        $client = new Client();
        $headers = ['Content-Type' => 'application/x-www-form-urlencoded'];
        $params = [
            'token' => env('ULTRAMSG_TOKEN'),
            'chatId' => $number . '@c.us',
            'nocache' => '',
        ];

        $request = new GuzzleRequest('GET', 'https://api.ultramsg.com/instance88819/contacts/check?' . http_build_query($params), $headers);

        try {
            $response = $client->send($request);
            $body = $response->getBody()->getContents();
            return json_decode($body, true);
        } catch (\Exception $e) {
            return ['status' => 'invalid', 'message' => 'Failed to validate WhatsApp number.'];
        }
    }
}

