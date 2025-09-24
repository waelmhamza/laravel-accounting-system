<?php

namespace App\Providers;

use App\Models\BankMoneyTransferBond;
use App\Models\BoxBalanceBond;
use App\Models\Customer;
use App\Models\CustomerMatching;
use App\Models\DifferenceBond;
use App\Models\OpeningBalanceBond;
use App\Models\PayBond;
use App\Models\MoneyTransferBond;
use App\Models\ExpensesBond;
use App\Models\FirstTermBond;
use App\Models\FirstTermInvoice;
use App\Models\GainDiscountBond;
use App\Models\GivenDiscountBond;
use App\Models\InOutStorehouse;
use App\Models\InternalOrder;
use App\Models\OfferPrice;
use App\Models\Order;
use App\Models\Partner;
use App\Models\PartnerPayBond;
use App\Models\PartnersExpensesBond;
use App\Models\PersonalExpensesBond;
use App\Models\Project;
use App\Models\ProjectOrder;
use App\Models\ProjectStep;
use App\Models\PurchaseInvoice;
use App\Models\ReceiptBond;
use App\Models\ReturnPurchaseInvoice;
use App\Models\ReturnSaleInvoice;
use App\Models\SaleInvoice;
use App\Models\StorehouseEquality;
use App\Models\StorehouseModification;
use App\Models\SupplierMatching;
use App\Models\Tathbeet;
use App\Models\UserMoneyTransferBond;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * تسجيل أي خدمات التطبيق.
     *
     * @return void
     */
    public function register(): void
    {
        // تسجيل الخدمات يمكن إضافتها هنا
    }

    /**
     * تهيئة أي خدمات التطبيق.
     *
     * @return void
     */
    public function boot(): void
    {
        // تعريف الخريطة المتعددة الأشكال للنماذج
        Relation::morphMap([
            'PurchaseInvoice' => PurchaseInvoice::class,
            'SaleInvoice' => SaleInvoice::class,
            'ReturnPurchaseInvoice' => ReturnPurchaseInvoice::class,
            'ReturnSaleInvoice' => ReturnSaleInvoice::class,
            'Tathbeet' => Tathbeet::class,
            'MoneyTransferBond' => MoneyTransferBond::class,
            'BankMoneyTransferBond' => BankMoneyTransferBond::class,
            'PayBond' => PayBond::class,
            'ReceiptBond' => ReceiptBond::class,
            'ExpensesBond' => ExpensesBond::class,
            'GainDiscountBond' => GainDiscountBond::class,
            'GivenDiscountBond' => GivenDiscountBond::class,
            'PersonalExpensesBond' => PersonalExpensesBond::class,
            'BoxBalanceBond' => BoxBalanceBond::class,
            'FirstTermBond' => FirstTermBond::class,
            'PartnersExpensesBond' => PartnersExpensesBond::class,
            'OpeningBalanceBond' => OpeningBalanceBond::class,
            'UserMoneyTransferBond' => UserMoneyTransferBond::class,
            'PartnerPayBond' => PartnerPayBond::class,
            'FirstTermInvoice' => FirstTermInvoice::class,
            'DifferenceBond' => DifferenceBond::class,
            'Order' => Order::class,
            'InOutStorehouse' => InOutStorehouse::class,
            'InternalOrder' => InternalOrder::class,
            'OfferPrice' => OfferPrice::class,
            'CustomerMatching' => CustomerMatching::class,
            'SupplierMatching' => SupplierMatching::class,
            'StorehouseModification' => StorehouseModification::class,
            'StorehouseEquality' => StorehouseEquality::class,
            'Customer' => Customer::class,
            'Partner' => Partner::class,
            'Project' => Project::class,
            'ProjectOrder' => ProjectOrder::class,
            'ProjectStep' => ProjectStep::class,
        ]);
    }
}
