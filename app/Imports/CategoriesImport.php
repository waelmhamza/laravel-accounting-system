<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToCollection;
use App\Models\Category;
use App\Models\Currency;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CategoriesImport implements ToCollection
{
    protected $errors = []; // لتخزين الأخطاء

    public function collection(Collection $rows)
    {
        // تخطي أول صفين (صف البيانات الوصفية وصف العناوين)
        $rows->splice(0, 2);

        $nameOccurrences = []; // لتتبع الأسماء المكررة داخل الملف

        // الخطوة 1: التحقق من صحة البيانات
        foreach ($rows as $index => $row) {
            $rowNumber = $index + 3; // رقم الصف في الملف بعد تخطي أول صفين

            $name = $row[0] ?? null;
            $currency = $row[3] ?? null;

            // التحقق من الحقول المطلوبة
            if (!$name) {
                $this->errors[] = "السطر {$rowNumber}: الاسم مطلوب.";
                continue;
            }

            if (!$currency) {
                $this->errors[] = "السطر {$rowNumber}: العملة مطلوبة.";
                continue;
            }

            // التحقق من تكرار الأسماء داخل الملف
            if (isset($nameOccurrences[$name])) {
                $nameOccurrences[$name][] = $rowNumber;
            } else {
                $nameOccurrences[$name] = [$rowNumber];
            }

            // التحقق من وجود العملة
            if ($currency && !Currency::where('name', $currency)->exists()) {
                $this->errors[] = "السطر {$rowNumber}: العملة '{$currency}' غير موجودة.";
            }
        }

        // التحقق من تكرار الأسماء داخل الملف
        foreach ($nameOccurrences as $name => $dataRows) {
            if (count($dataRows) > 1) {
                $this->errors[] = "الاسم '{$name}' مكرر في الأسطر: " . implode(', ', $dataRows) . ".";
            }
        }

        // إذا كانت هناك أخطاء، يتم إلقاء استثناء
        if (!empty($this->errors)) {
            throw ValidationException::withMessages(['errors' => $this->errors]);
        }

        // الخطوة 2: إدخال البيانات في قاعدة البيانات
        foreach ($rows as $row) {
            $this->createOrUpdateCategory($row);
        }
    }

    private function createOrUpdateCategory($row)
    {
        $existingCategory = Category::withTrashed()->where('name', $row[0])->first();

        if ($existingCategory) {
            // إذا كانت الفئة موجودة كـ Soft Deleted، قم باستعادتها
            if ($existingCategory->trashed()) {
                $existingCategory->restore();
            }
            $existingCategory->update([
                'manufacturer' => $row[1] ?? null,
                'category_id' => $this->getCategoryId($row[2]),
                'currency_id' => $this->getCurrencyId($row[3]),
                'created_by' => auth()->user()->id,
            ]);
        } else {
            // قم بإنشاء سجل جديد إذا لم يكن موجودًا
            Category::create([
                'name' => $row[0],
                'manufacturer' => $row[1] ?? null,
                'category_id' => $this->getCategoryId($row[2]),
                'currency_id' => $this->getCurrencyId($row[3]),
                'created_by' => auth()->user()->id,
            ]);
        }
    }

    private function getCategoryId($value)
    {
        if ($value) {
            $parentCategory = Category::withTrashed()->where('name', $value)->first();
            if ($parentCategory) {
                if ($parentCategory->trashed()) {
                    $parentCategory->restore();
                }
                return $parentCategory->id;
            } else {
                $newParent = Category::create([
                    'name' => $value,
                    'created_by' => auth()->user()->id,
                ]);
                return $newParent->id;
            }
        }
        return null;
    }

    private function getCurrencyId($value)
    {
        $currency = Currency::where('name', $value)->first();
        return $currency->id;
    }
}
