<?php

use App\Http\Controllers\Api\BankMoneyTransferBondController;
use App\Http\Controllers\Api\BoxBalanceBondController;
use App\Http\Controllers\Api\DifferenceBondController;
use App\Http\Controllers\Api\OpeningBalanceBondController;
use App\Http\Controllers\Api\PayBondController;
use App\Http\Controllers\Api\ExpensesBondController;
use App\Http\Controllers\Api\FirstTermBondController;
use App\Http\Controllers\Api\GainDiscountBondController;
use App\Http\Controllers\Api\GivenDiscountBondController;
use App\Http\Controllers\Api\ReceiptBondController;
use App\Http\Controllers\Api\MoneyTransferBondController;
use App\Http\Controllers\Api\PartnerPayBondController;
use App\Http\Controllers\Api\PartnersExpensesBondController;
use App\Http\Controllers\Api\PersonalExpensesBondController;
use App\Http\Controllers\Api\UserMoneyTransferBondController;
use Illuminate\Support\Facades\Route;


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/pay-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-pay-bonds', [PayBondController::class, 'index']);
        Route::get('/resource-data', [PayBondController::class, 'resourceData']);
        Route::post('/add-pay-bond', [PayBondController::class, 'store']);
        Route::get('/view-pay-bond-by-id/{id}', [PayBondController::class, 'show'])->name('view-pay-bond-by-id');
        Route::post('/edit-pay-bond/{id}', [PayBondController::class, 'update']);
        Route::delete('/archive-pay-bond/{id}', [PayBondController::class, 'delete']);
        Route::post('/view-archived-pay-bonds', [PayBondController::class, 'trashedPayBonds']);
        Route::post('/restore-pay-bond/{id}', [PayBondController::class, 'restore']);
        Route::delete('/delete-pay-bond/{id}', [PayBondController::class, 'forceDelete']);
        Route::post('/email-pay-bond/{id}', [PayBondController::class, 'email']);
        Route::get('/download-pay-bond-pdf/{id}', [PayBondController::class, 'downloadPdf']);
        Route::post('/whatsapp-pay-bond/{id}', [PayBondController::class, 'whatsApp']);

        Route::post('/view-tathbeets', [PayBondController::class, 'viewTathbeets']);
        Route::post('/view-customers-suppliers', [PayBondController::class, 'viewCustomersAndSuppliers']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/money-transfer-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-money-transfer-bonds', [MoneyTransferBondController::class, 'index']);
        Route::get('/resource-data', [MoneyTransferBondController::class, 'resourceData']);
        Route::post('/add-money-transfer-bond', [MoneyTransferBondController::class, 'store']);
        Route::get('/view-money-transfer-bond-by-id/{id}', [MoneyTransferBondController::class, 'show'])->name('view-money-transfer-bond-by-id');
        Route::post('/edit-money-transfer-bond/{id}', [MoneyTransferBondController::class, 'update']);
        Route::delete('/archive-money-transfer-bonds/{id}', [MoneyTransferBondController::class, 'delete']);
        Route::post('/view-archived-money-transfer-bond', [MoneyTransferBondController::class, 'trashedMoneyTransferBonds']);
        Route::post('/restore-money-transfer-bond/{id}', [MoneyTransferBondController::class, 'restore']);
        Route::delete('/delete-money-transfer-bond/{id}', [MoneyTransferBondController::class, 'forceDelete']);
        Route::post('/email-money-transfer-bond/{id}', [MoneyTransferBondController::class, 'email']);
        Route::post('/whatsApp-money-transfer-bond/{id}', [MoneyTransferBondController::class, 'whatsApp']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/receipt-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-receipt-bonds', [ReceiptBondController::class, 'index']);
        Route::get('/resource-data', [ReceiptBondController::class, 'resourceData']);
        Route::post('/add-receipt-bond', [ReceiptBondController::class, 'store']);
        Route::get('/view-receipt-bond-by-id/{id}', [ReceiptBondController::class, 'show'])->name('view-receipt-bond-by-id');
        Route::post('/edit-receipt-bond/{id}', [ReceiptBondController::class, 'update']);
        Route::delete('/archive-receipt-bond/{id}', [ReceiptBondController::class, 'delete']);
        Route::post('/view-archived-receipt-bonds', [ReceiptBondController::class, 'trashedReceiptBonds']);
        Route::post('/restore-receipt-bond/{id}', [ReceiptBondController::class, 'restore']);
        Route::delete('/delete-receipt-bond/{id}', [ReceiptBondController::class, 'forceDelete']);
        Route::post('/email-receipt-bond/{id}', [ReceiptBondController::class, 'email']);
        Route::get('/download-receipt-bond-pdf/{id}', [ReceiptBondController::class, 'downloadPDF']);
        Route::post('/whatsApp-receipt-bond/{id}', [ReceiptBondController::class, 'whatsApp']);

        Route::post('/view-customers-suppliers', [ReceiptBondController::class, 'viewCustomersAndSuppliers']);
        Route::post('/view-tathbeets', [ReceiptBondController::class, 'viewTathbeets']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/expenses-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-expenses-bonds', [ExpensesBondController::class, 'index']);
        Route::get('/resource-data', [ExpensesBondController::class, 'resourceData']);
        Route::post('/add-expenses-bond', [ExpensesBondController::class, 'store']);
        Route::get('/view-expenses-bond-by-id/{id}', [ExpensesBondController::class, 'show'])->name('view-expenses-bond-by-id');
        Route::post('/edit-expenses-bond/{id}', [ExpensesBondController::class, 'update']);
        Route::delete('/archive-expenses-bond/{id}', [ExpensesBondController::class, 'delete']);
        Route::post('/view-archived-expenses-bonds', [ExpensesBondController::class, 'trashedExpensesBonds']);
        Route::post('/restore-expenses-bond/{id}', [ExpensesBondController::class, 'restore']);
        Route::delete('/delete-expenses-bond/{id}', [ExpensesBondController::class, 'forceDelete']);
        Route::get('/download-expenses-bond-pdf/{id}', [ExpensesBondController::class, 'downloadPdf']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/gain-discount-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-gain-discount-bonds', [GainDiscountBondController::class, 'index']);
        Route::get('/resource-data', [GainDiscountBondController::class, 'resourceData']);
        Route::post('/add-gain-discount-bond', [GainDiscountBondController::class, 'store']);
        Route::get('/view-gain-discount-bond-by-id/{id}', [GainDiscountBondController::class, 'show'])->name('view-gain-discount-bond-by-id');
        Route::post('/edit-gain-discount-bond/{id}', [GainDiscountBondController::class, 'update']);
        Route::delete('/archive-gain-discount-bond/{id}', [GainDiscountBondController::class, 'delete']);
        Route::post('/view-archived-gain-discount-bonds', [GainDiscountBondController::class, 'trashedgainDiscountBonds']);
        Route::post('/restore-gain-discount-bond/{id}', [GainDiscountBondController::class, 'restore']);
        Route::delete('/delete-gain-discount-bond/{id}', [GainDiscountBondController::class, 'forceDelete']);
        Route::get('/download-gain-discount-bond-pdf/{id}', [GainDiscountBondController::class, 'downloadPDF']);

        Route::post('/view-suppliers', [GainDiscountBondController::class, 'viewSuppliers']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/given-discount-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-given-discount-bonds', [GivenDiscountBondController::class, 'index']);
        Route::get('/resource-data', [GivenDiscountBondController::class, 'resourceData']);
        Route::post('/add-given-discount-bond', [GivenDiscountBondController::class, 'store']);
        Route::get('/view-given-discount-bond-by-id/{id}', [GivenDiscountBondController::class, 'show'])->name('view-given-discount-bond-by-id');
        Route::post('/edit-given-discount-bond/{id}', [GivenDiscountBondController::class, 'update']);
        Route::delete('/archive-given-discount-bond/{id}', [GivenDiscountBondController::class, 'delete']);
        Route::post('/view-archived-given-discount-bonds', [GivenDiscountBondController::class, 'trashedgivenDiscountBonds']);
        Route::post('/restore-given-discount-bond/{id}', [GivenDiscountBondController::class, 'restore']);
        Route::delete('/delete-given-discount-bond/{id}', [GivenDiscountBondController::class, 'forceDelete']);
        Route::get('/download-given-discount-bond-pdf/{id}', [GivenDiscountBondController::class, 'downloadPDF']);

        Route::post('/view-customers', [GivenDiscountBondController::class, 'viewCustomers']);
    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/personal-expenses-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-personal-expenses-bonds', [PersonalExpensesBondController::class, 'index']);
        Route::get('/resource-data', [PersonalExpensesBondController::class, 'resourceData']);
        Route::post('/add-personal-expenses-bond', [PersonalExpensesBondController::class, 'store']);
        Route::get('/view-personal-expenses-bond-by-id/{id}', [PersonalExpensesBondController::class, 'show'])->name('view-personal-expenses-bond-by-id');
        Route::post('/edit-personal-expenses-bond/{id}', [PersonalExpensesBondController::class, 'update']);
        Route::delete('/archive-personal-expenses-bond/{id}', [PersonalExpensesBondController::class, 'delete']);
        Route::post('/view-archived-personal-expenses-bonds', [PersonalExpensesBondController::class, 'trashedPersonalExpensesBonds']);
        Route::post('/restore-personal-expenses-bond/{id}', [PersonalExpensesBondController::class, 'restore']);
        Route::delete('/delete-personal-expenses-bond/{id}', [PersonalExpensesBondController::class, 'forceDelete']);
        Route::post('/email-personal-expenses-bond/{id}', [PersonalExpensesBondController::class, 'email']);
        Route::get('/download-personal-expenses-bond-pdf/{id}', [PersonalExpensesBondController::class, 'downloadPdf']);
        Route::post('/whatsApp-personal-expenses-bond/{id}', [PersonalExpensesBondController::class, 'whatsApp']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/box-balance-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-box-balance-bonds', [BoxBalanceBondController::class, 'index']);
        Route::get('/resource-data', [BoxBalanceBondController::class, 'resourceData']);
        Route::post('/add-box-balance-bond', [BoxBalanceBondController::class, 'store']);
        Route::get('/view-box-balance-bond-by-id/{id}', [BoxBalanceBondController::class, 'show'])->name('view-box-balance-bond-by-id');
        Route::post('/edit-box-balance-bond/{id}', [BoxBalanceBondController::class, 'update']);
        Route::delete('/archive-box-balance-bond/{id}', [BoxBalanceBondController::class, 'delete']);
        Route::post('/view-archived-box-balance-bonds', [BoxBalanceBondController::class, 'trashedBoxBalanceBonds']);
        Route::post('/restore-box-balance-bond/{id}', [BoxBalanceBondController::class, 'restore']);
        Route::delete('/delete-box-balance-bond/{id}', [BoxBalanceBondController::class, 'forceDelete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/first-term-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-first-term-bonds', [FirstTermBondController::class, 'index']);
        Route::get('/resource-data', [FirstTermBondController::class, 'resourceData']);
        Route::post('/add-first-term-bond', [FirstTermBondController::class, 'store']);
        Route::get('/view-first-term-bond-by-id/{id}', [FirstTermBondController::class, 'show'])->name('view-first-term-bond-by-id');
        Route::post('/edit-first-term-bond/{id}', [FirstTermBondController::class, 'update']);
        Route::delete('/archive-first-term-bond/{id}', [FirstTermBondController::class, 'delete']);
        Route::post('/view-archived-first-term-bonds', [FirstTermBondController::class, 'trashedfirstTermBonds']);
        Route::post('/restore-first-term-bond/{id}', [FirstTermBondController::class, 'restore']);
        Route::delete('/delete-first-term-bond/{id}', [FirstTermBondController::class, 'forceDelete']);
        Route::get('/download-first-term-bond-pdf/{id}', [FirstTermBondController::class, 'downloadPdf']);
        Route::get('/export-first-term-bond/{id}', [FirstTermBondController::class, 'export']);
        Route::post('/filter', [FirstTermBondController::class, 'filter']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/partners-expenses-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-partners-expenses-bond', [PartnersExpensesBondController::class, 'index']);
        Route::get('/resource-data', [PartnersExpensesBondController::class, 'resourceData']);
        Route::post('/add-partners-expenses-bond', [PartnersExpensesBondController::class, 'store']);
        Route::get('/view-partners-expenses-bond-by-id/{id}', [PartnersExpensesBondController::class, 'show']);
        Route::post('/edit-partners-expenses-bond/{id}', [PartnersExpensesBondController::class, 'update']);
        Route::delete('/archive-partners-expenses-bond/{id}', [PartnersExpensesBondController::class, 'delete']);
        Route::post('/view-archived-partners-expenses-bond', [PartnersExpensesBondController::class, 'trashedpartnersExpensesBonds']);
        Route::post('/restore-partners-expenses-bond/{id}', [PartnersExpensesBondController::class, 'restore']);
        Route::delete('/delete-partners-expenses-bond/{id}', [PartnersExpensesBondController::class, 'forceDelete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/user-money-transfer-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-user-money-transfer-bonds', [UserMoneyTransferBondController::class, 'index']);
        Route::get('/resource-data', [UserMoneyTransferBondController::class, 'resourceData']);
        Route::post('/add-user-money-transfer-bond', [UserMoneyTransferBondController::class, 'store']);
        Route::get('/view-user-money-transfer-bond-by-id/{id}', [UserMoneyTransferBondController::class, 'show'])->name('view-user-money-transfer-bond-by-id');
        Route::post('/edit-user-money-transfer-bond/{id}', [UserMoneyTransferBondController::class, 'update']);
        Route::delete('/archive-user-money-transfer-bond/{id}', [UserMoneyTransferBondController::class, 'delete']);
        Route::post('/view-archived-user-money-transfer-bonds', [UserMoneyTransferBondController::class, 'trashedBonds']);
        Route::post('/restore-user-money-transfer-bond/{id}', [UserMoneyTransferBondController::class, 'restore']);
        Route::delete('/delete-user-money-transfer-bond/{id}', [UserMoneyTransferBondController::class, 'forceDelete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/opening-balance-bonds',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-opening-balance-bonds', [OpeningBalanceBondController::class, 'index']);
        Route::get('/resource-data', [OpeningBalanceBondController::class, 'resourceData']);
        Route::post('/process-opening-balance-bonds', [OpeningBalanceBondController::class, 'processBonds']);
        Route::get('/view-opening-balance-bond-by-id/{id}', [OpeningBalanceBondController::class, 'show'])->name('view-opening-balance-bond-by-id');

        Route::post('/view-customers-suppliers', [OpeningBalanceBondController::class, 'viewCustomersAndSuppliers']);

    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/difference-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-difference-bonds', [DifferenceBondController::class, 'index']);
        Route::post('/add-difference-bond', [DifferenceBondController::class, 'store']);
        Route::get('/view-difference-bond-by-id/{id}', [DifferenceBondController::class, 'show']);
        // Route::post('/edit-difference-bond/{id}', [DifferenceBondController::class, 'update']);
        Route::delete('/archive-difference-bond/{id}', [DifferenceBondController::class, 'delete']);
        Route::post('/view-archived-difference-bonds', [DifferenceBondController::class, 'trashedDifferenceBonds']);
        Route::post('/restore-difference-bond/{id}', [DifferenceBondController::class, 'restore']);
        Route::delete('/delete-difference-bond/{id}', [DifferenceBondController::class, 'forceDelete']);

    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/partner-pay-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-partner-pay-bonds', [PartnerPayBondController::class, 'index']);
        Route::get('/resource-data', [PartnerPayBondController::class, 'resourceData']);
        Route::post('/add-partner-pay-bond', [PartnerPayBondController::class, 'store']);
        Route::get('/view-partner-pay-bond-by-id/{id}', [PartnerPayBondController::class, 'show']);
        Route::post('/edit-partner-pay-bond/{id}', [PartnerPayBondController::class, 'update']);
        Route::delete('/archive-partner-pay-bond/{id}', [PartnerPayBondController::class, 'delete']);
        Route::post('/view-archived-partner-pay bonds', [PartnerPayBondController::class, 'trashedPartnerPayBonds']);
        Route::post('/restore-partner-pay-bond/{id}', [PartnerPayBondController::class, 'restore']);
        Route::delete('/delete-partner-pay-bond/{id}', [PartnerPayBondController::class, 'forceDelete']);
    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/bank-money-transfer-bonds',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-bank-money-transfer-bonds', [BankMoneyTransferBondController::class, 'index']);
        Route::get('/resource-data', [BankMoneyTransferBondController::class, 'resourceData']);
        Route::post('/add-bank-money-transfer-bond', [BankMoneyTransferBondController::class, 'store']);
        Route::get('/view-bank-money-transfer-bond-by-id/{id}', [BankMoneyTransferBondController::class, 'show'])->name('view-bank-money-transfer-bond-by-id');
        Route::post('/edit-bank-money-transfer-bond/{id}', [BankMoneyTransferBondController::class, 'update']);
        Route::delete('/archive-bank-money-transfer-bonds/{id}', [BankMoneyTransferBondController::class, 'delete']);
        Route::post('/view-archived-bank-money-transfer-bond', [BankMoneyTransferBondController::class, 'trashedBankMoneyTransferBonds']);
        Route::post('/restore-bank-money-transfer-bond/{id}', [BankMoneyTransferBondController::class, 'restore']);
        Route::delete('/delete-bank-money-transfer-bond/{id}', [BankMoneyTransferBondController::class, 'forceDelete']);
        Route::post('/email-bank-money-transfer-bond/{id}', [BankMoneyTransferBondController::class, 'email']);
        Route::post('/whatsApp-bank-money-transfer-bond/{id}', [BankMoneyTransferBondController::class, 'whatsApp']);
    }
);