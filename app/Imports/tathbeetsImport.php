<?php

namespace App\Imports;

use App\Models\Category;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\Tathbeet;
use App\Models\Unit;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

class TathbeetsImport implements ToCollection
{
    /**
     * @param Collection $collection
     */
    public function collection(Collection $rows)
    {
        $rows->splice(0, 2); // Remove the headers from the collection

        foreach ($rows as $row) {
            $category_id = $this->getCategoryId($row[3]);
            $customer_id = $this->getCustomerId($row[2]);
            $currency_id = $this->getCurrencyId($row[5]);
            $unit_id = $this->getUnitId($row[7]);

            Tathbeet::updateOrCreate(
                ['number' => $row[0]],
                [
                    'date' => $row[1],
                    'supplier_id' => $this->getSupplierId($row[2]),
                    'category_id' => $category_id,
                    'value' => $row[4],
                    'currency_id' => $currency_id,
                    'quantity' => $row[6],
                    'unit_id' => $unit_id,
                    'discount' => $row[8],
                    'exchange' => $row[9],
                    'stockExchange' => $row[10],
                    'customer_id' => $customer_id,
                    'created_by' => auth()->user()->id
                ]
            );
        }
    }

    public function getCategoryId($value)
    {
        $category = Category::where('name', $value)->first();
        return $category ? $category->id : null;
    }

    public function getSupplierId($value)
    {
        $supplier = Supplier::where('name', $value)->first();
        return $supplier ? $supplier->id : null;
    }

    public function getCurrencyId($value)
    {
        $currency = Currency::where('name', $value)->first();
        return $currency ? $currency->id : null;
    }

    public function getUnitId($value)
    {
        $unit = Unit::where('name', $value)->first();
        return $unit ? $unit->id : null;
    }

    public function getCustomerId($value)
    {
        $customer = Customer::where('name', $value)->first();
        return $customer ? $customer->id : null;
    }
}
