<?php

namespace App\Imports;

use App\Models\Product;
use Maatwebsite\Excel\Concerns\ToCollection;
use Illuminate\Support\Collection;

class FirstTermProductsProcessing implements ToCollection
{
    protected $products = [];
    protected $notExisted = [];

    public function collection(Collection $rows)
    {
        // إزالة أول سطرين (عناوين الأعمدة أو بيانات غير مطلوبة)
        $rows->shift();
        $rows->shift();

        foreach ($rows as $row) {
            // افترض أن البيانات تبدأ من العمود الثاني (index 1)
            $product = Product::where('name', $row[0])->first();
            if ($product) {
                $this->products[] = [
                    'product_id' => $product->id,
                    'name' => $row[0], // الآن نستخدم العمود الثاني كاسم
                    'unit' => $product->unit->name, // العمود الثالث كالوحدة
                    'quantity' => $row[1], // العمود الرابع
                    'price' => $row[2], // العمود الخامس
                    'net_price' => $row[3], // العمود السادس
                ];
            } else {
                $this->notExisted[] = [
                    'name' => $row[0], // تسجيل اسم المنتج المفقود من العمود الثاني
                ];
            }
        }
    }

    public function getProducts()
    {
        return $this->products;
    }

    public function getNotExistedProducts()
    {
        return $this->notExisted;
    }
}
