<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToCollection;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\Supplier;
use App\Traits\NotificationsTrait;
use App\Traits\ServicesTrait;
use Illuminate\Support\Collection;
use Carbon\Carbon;

class OrderWhatsAppImport implements ToCollection
{
    use ServicesTrait, NotificationsTrait;

    public $importedRowCount = 0;

    public function collection(Collection $rows)
    {
        // الحصول على اسم الزبون من الخلية B2
        $customerName = $rows[1][1];  // الصف الثاني، العمود الثاني (B2)

        // الحصول على معرف الزبون
        $customerId = $this->getCustomer($customerName);
        
        // إنشاء الطلب باستخدام تاريخ اليوم ومعرف الزبون
        $order = Order::create([
            'date' => Carbon::now(),  // استخدام تاريخ اليوم
            'customer_id' => $customerId,
            'supplier_id' => $this->getSupplierId($customerName),
            'delivery_place' => null,
            'shipping_office' => null,
            'note' => null,
            'check_whatsapp' => true,
        ]);

        // التحقق من وجود مواد وكميات بدءًا من الصف الرابع
        $hasValidProducts = false;
        for ($i = 3; $i < $rows->count(); $i++) {
            $row = $rows[$i];

            if (isset($row[1]) && $row[1] != 0) {
                $hasValidProducts = true;
                break;
            }
        }

        // إذا لم تكن هناك مواد وكميات صالحة، قم بحذف الطلب وإلغاء العملية
        if (!$hasValidProducts) {
            $order->delete();
            return;
        }

        // معالجة المواد والكميات بدءًا من الصف الرابع
        for ($i = 3; $i < $rows->count(); $i++) {
            $row = $rows[$i];

            if (isset($row[1]) && $row[1] != 0) {
                OrderProduct::create([
                    'order_id' => $order->id,
                    'product_id' => Product::where('name', $row[0])->first()->id,  // الحصول على معرف المنتج فقط
                    'quantity' => $row[1],
                    'note' => null,
                ]);
                $this->importedRowCount++;
            }
        }

        $this->OrderPDF($order->id, 'store');
        $this->handleOrderWhatsAppNotifications($order, 'store', $customerId);
    }

    public function getSupplierId($value)
    {
        $supplier = Supplier::where('category_id', $this->getCategoryId($value))->first();
        return $supplier ? $supplier->id : null;
    }

    public function getCustomer($value)
    {
        $customer = Customer::where('name', $value)->first();
        return $customer ? $customer->id : null;
    }

    public function getCategoryId($value)
    {
        $customer = Customer::where('name', $value)->first();
        return $customer ? $customer->category_id : null;
    }
}
