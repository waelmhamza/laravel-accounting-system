<?php

namespace App\Imports;

use App\Models\Price;
use App\Models\Product;
use App\Models\PriceType;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Illuminate\Validation\ValidationException;

class PricesImport implements ToCollection
{
    public function collection(Collection $rows)
    {
        if ($rows->isEmpty()) {
            return;
        }

        // Extract headers (price types) from the first row
        $headers = $rows->shift()->toArray();

        // Ensure the first header is "اسم المنتج"
        if (strtolower($headers[0]) !== 'اسم المنتج') {
            throw new \Exception('العمود الأول يجب أن يكون "اسم المنتج"');
        }

        // Validate uniqueness of headers (price type names)
        $priceTypeHeaders = array_filter($headers, function ($header, $index) {
            return $index !== 0 && $header !== null; // Exclude "اسم المنتج" and null headers
        }, ARRAY_FILTER_USE_BOTH);

        $duplicateHeaders = array_unique(array_diff_assoc($priceTypeHeaders, array_unique($priceTypeHeaders)));

        if (!empty($duplicateHeaders)) {
            throw ValidationException::withMessages([
                'price_types' => 'يوجد انواع اسعار مكررة: ' . implode(', ', $duplicateHeaders),
            ]);
        }


        // Map headers to PriceType IDs
        $priceTypeMap = [];
        foreach ($headers as $index => $header) {
            if ($index === 0 || $header === null || $header ==='آخر شراء' || $header === 'آخر مبيع' || $header === 'متوسط سعر الشراء'|| $header === 'تكلفة') {
                continue; // Skip the "اسم المنتج" column
            }

            $priceType = PriceType::firstOrCreate(['name' => $header]);
            $priceTypeMap[$index] = $priceType->id;
        }

        // Process the data rows
        foreach ($rows as $row) {
            $productName = $row[0];
            $product = Product::where('name', $productName)->first();

            if (!$product) {
                // Skip rows with missing product
                continue;
            }

            foreach ($row as $index => $value) {
                if ($index === 0 || is_null($value) || !isset($priceTypeMap[$index])) {
                    continue; // Skip the "اسم المنتج" column, empty values, and skipped headers like "تكلفة" ,"متوسط سعر الشراء", "آخر مبيع", "آخر شراء"
                }

                $priceTypeId = $priceTypeMap[$index] ?? null;

                if ($priceTypeId) {

                    $cleanedValue = preg_replace('/[^\d.]/', '', $value); // Remove all characters except digits and periods

                    // Update or create the price for the product and price type
                    Price::updateOrCreate(
                        [
                            'product_id' => $product->id,
                            'price_type_id' => $priceTypeId,
                        ],
                        [
                            'value' => $cleanedValue,
                            'created_by' => auth()->id(),
                        ]
                    );
                }
            }
        }
    }
}

