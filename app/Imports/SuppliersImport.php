<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToCollection;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Supplier;
use Illuminate\Support\Collection;

class SuppliersImport implements ToCollection
{
    public function collection(Collection $rows)
    {
        $rows->splice(0, 2);

        foreach ($rows as $row) {
            Supplier::updateOrCreate(
                ['name' => $row[0]],
                [
                    'category_id' => $this->getCategoryId($row[1]),
                    'currency_id' => $this->getCurrencyId($row[2]),
                    'company' => $row[3],
                    'phone' => $row[4],
                    'mobile' => $row[5],
                    'whatsapp' => $row[6],
                    'email' => $row[7],
                    'responsible' => $row[8],
                    'created_by' => auth()->user()->id
                ]
            );
        }
    }

    public function getCategoryId($value)
    {
        $category = Category::where('name', $value)->first();
        if ($category) {
            return $category->id;
        }
    }

    public function getCurrencyId($value)
    {
        $currency = Currency::where('name', $value)->first();
        if ($currency) {
            return $currency->id;
        }
    }
}
