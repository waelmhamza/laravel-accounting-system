<?php

namespace App\Imports;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\Currency;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\ToCollection;

class ProductsImport implements ToCollection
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
            $category = $row[1] ?? null;
            $unit = $row[2] ?? null;
            $barcode = $row[5] ?? null;

            // Validate required fields
            if (!$name) {
                $this->errors[] = "السطر {$rowNumber}: الاسم مطلوب.";
                continue;
            }

            // Check for duplicate names within the file
            if (isset($nameOccurrences[$name])) {
                $nameOccurrences[$name][] = $rowNumber;
            } else {
                $nameOccurrences[$name] = [$rowNumber];
            }

            // Validate category existence
            if ($category && !Category::where('name', $category)->exists()) {
                $this->errors[] = "السطر {$rowNumber}: الفئة '{$category}' غير موجودة.";
            }

            // Validate unit existence
            if ($unit && !Unit::where('name', $unit)->exists()) {
                $this->errors[] = "السطر {$rowNumber}: الوحدة '{$unit}' غير موجودة.";
            }

            // Validate barcode uniqueness
            if ($barcode && Product::withTrashed()->where('barcode', $barcode)->exists()) {
                $this->errors[] = "السطر {$rowNumber}: الباركود '{$barcode}' مستخدم بالفعل.";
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
            $maxQty = $row[3] !== '' ? $row[3] : null;
            $qtyModification = $maxQty !== null;
            $minQty = $row[4] !== '' ? $row[4] : null;
            $barcode = $row[5] !== '' ? $row[5] : null;

            Product::updateOrCreate(
                ['name' => $row[0]],
                [
                    'category_id' => $this->getCategoryId($row[1]),
                    'unit_id' => $this->getUnitId($row[2]),
                    'max_quantity' => $maxQty,
                    'quantity_modification' => $qtyModification,
                    'min_quantity' => $minQty,
                    'barcode' => $barcode,
                    'description' => $row[6],
                    'model' => $row[7],
                    'latin_name' => $row[8],
                    'net_weight' => $row[9],
                    'stand_weight' => $row[10],
                    'load_weight' => $row[11],
                    'length' => $row[12],
                    'width' => $row[13],
                    'height' => $row[14],
                    'created_by' => auth()->user()->id,
                ]
            );
        }
    }

    private function getCategoryId($value)
    {
        if ($value === null) {
            return null;
        }

        $category = Category::withTrashed()->where('name', $value)->first();
        if ($category) {
            if ($category->trashed()) {
                $category->restore();
            }
            return $category->id;
        }

        return null;
    }

    private function getUnitId($value)
    {
        if ($value === null) {
            return null;
        }

        $unit = Unit::firstOrCreate(['name' => $value]);

        return $unit->id;
    }
}
