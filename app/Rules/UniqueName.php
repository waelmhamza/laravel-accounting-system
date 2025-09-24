<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

class UniqueName implements ValidationRule
{
    protected $customerId;
    protected $supplierId;
    protected $partnerId;

    /**
     * إنشاء مثيل جديد من القاعدة.
     *
     * @param  int|null  $customerId
     * @param  int|null  $supplierId
     * @param  int|null  $partnerId
     */
    public function __construct($customerId = null, $supplierId = null, $partnerId = null)
    {
        $this->customerId = $customerId;
        $this->supplierId = $supplierId;
        $this->partnerId = $partnerId;
    }

    /**
     * تنفيذ قاعدة التحقق.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @param  \Closure(string): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // التحقق من وجود الاسم في جدول الزبائن مع استثناء الزبون الحالي
        $customerExists = DB::table('customers')
            ->where('name', $value)
            ->when($this->customerId, function ($query) {
                $query->where('id', '<>', $this->customerId);
            })
            ->exists();

        // التحقق من وجود الاسم في جدول الموردين مع استثناء المورد الحالي
        $supplierExists = DB::table('suppliers')
            ->where('name', $value)
            ->when($this->supplierId, function ($query) {
                $query->where('id', '<>', $this->supplierId);
            })
            ->exists();

        // التحقق من وجود الاسم في جدول الشركاء مع استثناء الشريك الحالي
        $partnerExists = DB::table('partners')
            ->where('name', $value)
            ->when($this->partnerId, function ($query) {
                $query->where('id', '<>', $this->partnerId);
            })
            ->exists();

        // إذا كان الاسم موجودًا في أي من الجداول السابقة، يتم تنفيذ شرط الفشل
        if ($customerExists || $supplierExists || $partnerExists) {
            $fail('الاسم مستخدم من قبل لزبون, مورد أو شريك');
        }
    }
}
