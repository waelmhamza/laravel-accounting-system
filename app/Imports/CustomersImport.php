<?php

namespace App\Imports;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\PriceType;
use App\Models\Category;
use App\Models\Currency;
use App\Models\City;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\ToCollection;

class CustomersImport implements ToCollection
{
    protected $errors = []; // لتخزين الأخطاء

    public function collection(Collection $rows)
    {
        // تخطي أول صفين (صف البيانات الوصفية وصف العناوين)
        $rows->splice(0, 2);

        $nameOccurrences = []; // لتتبع الأسماء المكررة داخل الملف

        // Step 1: Validation Loop
        foreach ($rows as $index => $row) {
            $rowNumber = $index + 3; // رقم الصف في الملف بعد تخطي أول صفين

            $name = $row[0] ?? null;
            $priceType = $row[1] ?? null;
            $category = $row[2] ?? null;
            $currency = $row[13] ?? null;
            $branch = $row[14] ?? null;

            // Validate required fields
            if (!$name) {
                $this->errors[] = "السطر {$rowNumber}: الاسم مطلوب.";
                continue;
            }

            if (!$currency) {
                $this->errors[] = "السطر {$rowNumber}: العملة مطلوبة.";
                continue;
            }

            if (!$branch) {
                $this->errors[] = "السطر {$rowNumber}: الفرع مطلوب.";
                continue;
            }


            // Check for duplicate names within the file
            if (isset($nameOccurrences[$name])) {
                $nameOccurrences[$name][] = $rowNumber;
            } else {
                $nameOccurrences[$name] = [$rowNumber];
            }

            // Validate foreign key fields
            if ($priceType && !PriceType::where('name', $priceType)->exists()) {
                $this->errors[] = "السطر {$rowNumber}: نوع السعر '{$priceType}' غير موجود.";
            }
            if ($category && !Category::where('name', $category)->exists()) {
                $this->errors[] = "السطر {$rowNumber}: الفئة '{$category}' غير موجودة.";
            }
            if ($currency && !Currency::where('name', $currency)->exists()) {
                $this->errors[] = "السطر {$rowNumber}: العملة '{$currency}' غير موجودة.";
            }
            if ($branch && !Branch::where('name', $branch)->exists()) {
                $this->errors[] = "السطر {$rowNumber}: الفرع '{$branch}' غير موجود.";
            }
        }

        // Check for duplicate names in the file
        foreach ($nameOccurrences as $name => $dataRows) {
            if (count($dataRows) > 1) {
                $this->errors[] = "الاسم '{$name}' مكرر في الأسطر: " . implode(', ', $dataRows) . ".";
            }
        }

        // If validation errors exist, throw an exception
        if (!empty($this->errors)) {
            throw ValidationException::withMessages(['errors' => $this->errors]);
        }

        // Step 2: Data Insertion Loop
        foreach ($rows as $row) {
            $this->createOrUpdateCustomer($row);
        }
    }

    private function createOrUpdateCustomer($row)
    {
        $existingCustomer = Customer::withTrashed()->where('name', $row[0])->first();

        if ($existingCustomer) {
            // If the customer exists and is soft deleted, restore it
            if ($existingCustomer->trashed()) {
                $existingCustomer->restore();
            }
            $existingCustomer->update($this->prepareCustomerData($row));
        } else {
            // Create a new customer if not found
            Customer::create($this->prepareCustomerData($row));
        }
    }

    private function prepareCustomerData($row)
    {
        return [
            'name' => $row[0],
            'price_type_id' => $this->getPriceTypeId($row[1]),
            'category_id' => $this->getCategoryId($row[2]),
            'max_balance' => $row[3],
            'pay_term' => $row[4],
            'phone' => $row[5],
            'mobile' => $row[6],
            'whatsapp' => $row[7],
            'email' => $row[8],
            'state' => $row[9],
            'city_id' => $this->getCityId($row[10]),
            'street' => $row[11],
            'responsible' => $row[12],
            'currency_id' => $this->getCurrencyId($row[13]),
            'branch_id' => $this->getBranchId($row[14]),
            'account_edit' => 0,
            'created_by' => auth()->user()->id,
        ];
    }

    private function getPriceTypeId($value)
    {
        $type = PriceType::where('name', $value)->first();
        return $type ? $type->id : null;
    }

    private function getCategoryId($value)
    {
        if ($value) {
            $category = Category::withTrashed()->where('name', $value)->first();
            if ($category) {
                if ($category->trashed()) {
                    $category->restore();
                }
                return $category->id;
            } else {
                $newCategory = Category::create([
                    'name' => $value,
                    'created_by' => auth()->user()->id,
                ]);
                return $newCategory->id;
            }
        }
        return null;
    }

    private function getCurrencyId($value)
    {
        $currency = Currency::where('name', $value)->first();
        return $currency ? $currency->id : null;
    }

    private function getBranchId($value)
    {
        $branch = Branch::where('name', $value)->first();
        return $branch ? $branch->id : null;
    }

    private function getCityId($value)
    {
        $city = City::where('name', $value)->first();
        return $city ? $city->id : null;
    }
}
