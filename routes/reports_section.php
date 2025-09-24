<?php

use App\Http\Controllers\Api\StatsController;
use App\Http\Controllers\Reports\AccountUpdateReportController;
use App\Http\Controllers\Reports\AveragePurchasePriceReportController;
use App\Http\Controllers\Reports\BoxReportController;
use App\Http\Controllers\Reports\CustomersReportController;
use App\Http\Controllers\Reports\DsoController;
use App\Http\Controllers\Reports\ExpensesReportController;
use App\Http\Controllers\Reports\ExternalPurchaseInvoiceReportController;
use App\Http\Controllers\Reports\InOutStorehouseReportController;
use App\Http\Controllers\Reports\LastTermReportController;
use App\Http\Controllers\Reports\MoneyTransfersReportController;
use App\Http\Controllers\Reports\PartnersExpensesReportController;
use App\Http\Controllers\Reports\PartnersReportsController;
use App\Http\Controllers\Reports\PersonalExpensesReportController;
use App\Http\Controllers\Reports\PrivateReportController;
use App\Http\Controllers\Reports\ProductsReportController;
use App\Http\Controllers\Reports\ProfitAndLossReportController;
use App\Http\Controllers\Reports\PurchaseInvoiceReportController;
use App\Http\Controllers\Reports\SaleInvoiceReportController;
use App\Http\Controllers\Reports\ReturnPurchaseInvoiceReportController;
use App\Http\Controllers\Reports\ReturnSaleInvoiceReportController;
use App\Http\Controllers\Reports\SalesReportController;
use App\Http\Controllers\Reports\SuppliersReportsController;
use App\Http\Controllers\Reports\TathbeetsReportController;
use App\Http\Controllers\Reports\TradeController;
use App\Http\Controllers\Reports\TrialBalanceReportController;
use Illuminate\Support\Facades\Route;


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/purchase-invoice-report',
        'namespace' => '',
    ],
    function () {
        Route::get('/resource-data', [PurchaseInvoiceReportController::class, 'resourceData']);
        Route::post('/view-products', [PurchaseInvoiceReportController::class, 'viewProducts']);
        Route::post('/view-customers-suppliers', [PurchaseInvoiceReportController::class, 'viewCustomersAndSuppliers']);
        Route::post('/total', [PurchaseInvoiceReportController::class, 'totalPurchaseInvoice']);
        Route::post('/pdf-report', [PurchaseInvoiceReportController::class, 'pdfReportPurchaseInvoice']);
        Route::post('/excel-report', [PurchaseInvoiceReportController::class, 'excelReportPurchaseInvoice']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/tathbeet-report',
        'namespace' => '',
    ],
    function () {
        Route::post('/total', [TathbeetsReportController::class, 'totalTathbeets']);
        Route::post('/total-pdf-report', [TathbeetsReportController::class, 'pdfTotalReportathbeets']);
        Route::post('/total-excel-report', [TathbeetsReportController::class, 'excelTotalReportathbeets']);

        Route::get('/detailed-by-id/{id}', [TathbeetsReportController::class, 'detailedTathbeet']);
        Route::get('/excel-detailed-by-id/{id}', [TathbeetsReportController::class, 'excelDetailedTathbeet']);
        Route::get('/pdf-detailed-by-id/{id}', [TathbeetsReportController::class, 'pdfDetailedTathbeet']);

        Route::get('/total-tathbeet-by-id/{id}', [TathbeetsReportController::class, 'totalTathbeetByID']);
        Route::get('/pdf-total-tathbeet-by-id/{id}', [TathbeetsReportController::class, 'pdfTotalTathbeetByID']);
        Route::get('/excel-total-tathbeet-by-id/{id}', [TathbeetsReportController::class, 'excelTotalTathbeetByID']);



        Route::get('/resource-data', [TathbeetsReportController::class, 'resourceData']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/last-term',
        'namespace' => '',
    ],
    function () {
        Route::post('/total', [LastTermReportController::class, 'totalLastTerm']);
        Route::post('/total-pdf-report', [LastTermReportController::class, 'pdfReportLastTerm']);
        Route::post('/total-excel-report', [LastTermReportController::class, 'excelReportLastTerm']);

        Route::post('/view-products', [LastTermReportController::class, 'viewProducts']);
        Route::get('/resource-data', [LastTermReportController::class, 'resourceData']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/trade',
        'namespace' => '',
    ],
    function () {
        Route::post('/total', [TradeController::class, 'totalTrade']);
        Route::get('/resource-data', [TradeController::class, 'resourceData']);
        Route::post('/total-pdf-report', [TradeController::class, 'pdfReportTrade']);
        Route::post('/total-excel-report', [TradeController::class, 'excelReportTrade']);


    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/account-update',
        'namespace' => '',
    ],
    function () {
        Route::post('/total', [AccountUpdateReportController::class, 'total']);
        Route::post('/total-pdf-report', [AccountUpdateReportController::class, 'pdfReportAccountUpdate']);
        Route::post('/total-excel-report', [AccountUpdateReportController::class, 'excelReportAccountUpdate']);
        Route::get('/resource-data', [AccountUpdateReportController::class, 'resourceData']);
    }
);




Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/sale-invoices-report',
        'namespace' => '',
    ],
    function () {
        Route::get('/resource-data', [SaleInvoiceReportController::class, 'resourceData']);
        Route::post('/view-customers', [SaleInvoiceReportController::class, 'viewCustomers']);
        Route::post('/view-products', [SaleInvoiceReportController::class, 'viewProducts']);
        Route::post('/total', [SaleInvoiceReportController::class, 'totalSaleInvoice']);
        Route::post('/pdf-report', [SaleInvoiceReportController::class, 'pdfReportSaleInvoice']);
        Route::post('/excel-report', [SaleInvoiceReportController::class, 'excelReportSaleInvoice']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/return-purchase-invoice-report',
        'namespace' => '',
    ],
    function () {
        Route::get('/resource-data', [ReturnPurchaseInvoiceReportController::class, 'resourceData']);
        Route::post('/view-customers-suppliers', [ReturnPurchaseInvoiceReportController::class, 'viewCustomersAndSuppliers']);
        Route::post('/view-products', [ReturnPurchaseInvoiceReportController::class, 'viewProducts']);
        Route::post('/total', [ReturnPurchaseInvoiceReportController::class, 'totalReturnPurchaseInvoice']);
        Route::post('/pdf-report', [ReturnPurchaseInvoiceReportController::class, 'pdfReportReturnPurchaseInvoice']);
        Route::post('/excel-report', [ReturnPurchaseInvoiceReportController::class, 'excelReportReturnPurchaseInvoice']);
    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/return-sale-invoice-report',
        'namespace' => '',
    ],
    function () {
        Route::get('/resource-data', [ReturnSaleInvoiceReportController::class, 'resourceData']);
        Route::post('/view-customers', [ReturnSaleInvoiceReportController::class, 'viewCustomers']);
        Route::post('/view-products', [ReturnSaleInvoiceReportController::class, 'viewProducts']);
        Route::post('/total', [ReturnSaleInvoiceReportController::class, 'totalReturnSaleInvoice']);
        Route::post('/pdf-report', [ReturnSaleInvoiceReportController::class, 'pdfReportReturnSaleInvoice']);
        Route::post('/excel-report', [ReturnSaleInvoiceReportController::class, 'excelReportReturnSaleInvoice']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/customers-reports',
        'namespace' => '',
    ],
    function () {
        Route::post('/total-customer', [CustomersReportController::class, 'totalCustomer']);
        Route::post('/total-customer-pdf-report', [CustomersReportController::class, 'pdfTotalCustomer']);
        Route::post('/total-customer-excel-report', [CustomersReportController::class, 'excelTotalCustomer']);
        Route::post('/total-customers', [CustomersReportController::class, 'totalCustomers']);
        Route::post('/total-customers-pdf-report', [CustomersReportController::class, 'pdfTotalCustomers']);
        Route::post('/total-customers-excel-report', [CustomersReportController::class, 'excelTotalCustomers']);

        Route::post('/view-customers', [CustomersReportController::class, 'viewCustomers']);
        Route::get('/resource-data', [CustomersReportController::class, 'resourceData']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/suppliers-reports',
        'namespace' => '',
    ],
    function () {
        Route::post('/total-supplier', [SuppliersReportsController::class, 'totalSupplier']);
        Route::post('/total-supplier-pdf-report', [SuppliersReportsController::class, 'pdfTotalSupplier']);
        Route::post('/total-supplier-excel-report', [SuppliersReportsController::class, 'excelTotalSupplier']);
        Route::post('/total-suppliers', [SuppliersReportsController::class, 'totalSuppliers']);
        Route::post('/total-suppliers-pdf-report', [SuppliersReportsController::class, 'pdfTotalSuppliers']);
        Route::post('/total-suppliers-excel-report', [SuppliersReportsController::class, 'excelTotalSuppliers']);

        Route::post('/view-suppliers', [SuppliersReportsController::class, 'viewSuppliers']);
        Route::get('/resource-data', [SuppliersReportsController::class, 'resourceData']);
    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/sales-reports',
        'namespace' => '',
    ],
    function () {
        Route::post('/total', [SalesReportController::class, 'total']);
        Route::post('/total-pdf-report', [SalesReportController::class, 'pdfReportSales']);
        Route::post('/total-excel-report', [SalesReportController::class, 'excelReportSales']);

        Route::post('/view-customers-and-suppliers', [SalesReportController::class, 'viewCustomersAndSuppliers']);
        Route::get('/resource-data', [SalesReportController::class, 'resourceData']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/boxes-report',
        'namespace' => '',
    ],
    function () {
        Route::post('/total', [BoxReportController::class, 'total']);
        Route::post('/total-pdf-report', [BoxReportController::class, 'pdfBoxReport']);
        Route::post('/total-excel-report', [BoxReportController::class, 'excelBoxReport']);

        Route::get('/resource-data', [BoxReportController::class, 'resourceData']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/products-report',
        'namespace' => '',
    ],
    function () {
        Route::post('/total-product-movement', [ProductsReportController::class, 'totalProductMovement']);
        Route::post('/total-pdf-report', [ProductsReportController::class, 'pdfProductMovement']);
        Route::post('/total-excel-report', [ProductsReportController::class, 'excelProductMovement']);

        Route::post('/orders-purchases-differences', [ProductsReportController::class, 'ordersPurchasesDifferences']);
        Route::post('/orders-purchases-differences-excel', [ProductsReportController::class, 'excelDifferencesReport']);
        Route::post('/orders-purchases-differences-pdf', [ProductsReportController::class, 'pdfDifferencesReport']);
        
        Route::get('/resource-data', [ProductsReportController::class, 'resourceData']);
        Route::post('/view-products', [ProductsReportController::class, 'viewProducts']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/stocktaking-report',
        'namespace' => '',
    ],
    function () {
        Route::post('/total-stocktaking', [ProductsReportController::class, 'totalStocktakingReport']);
        Route::post('/total-pdf-report', [ProductsReportController::class, 'pdfStocktakingReport']);
        Route::post('/total-excel-report', [ProductsReportController::class, 'excelStocktakingReport']);
        Route::get('/get-reminder', [ProductsReportController::class, 'getStocktakingReminder']);
        Route::post('/set-reminder', [ProductsReportController::class, 'setStocktakingReminder']);

        Route::post('/view-products', [ProductsReportController::class, 'viewProducts']);
        Route::get('/resource-data', [ProductsReportController::class, 'resourceData']);

    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/in-out-storehouse',
        'namespace' => '',
    ],
    function () {
        Route::post('/total', [InOutStorehouseReportController::class, 'total']);
        Route::post('/total-pdf-report', [InOutStorehouseReportController::class, 'pdfInOutStorehouse']);
        Route::post('/total-excel-report', [InOutStorehouseReportController::class, 'excelInOutStorehouse']);

        Route::post('/view-products', [InOutStorehouseReportController::class, 'viewProducts']);
        Route::get('/resource-data', [InOutStorehouseReportController::class, 'resourceData']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/personal-expenses',
        'namespace' => '',
    ],
    function () {
        Route::post('/personal-expenses-report', [PersonalExpensesReportController::class, 'PersonalExpensesReport']);
        Route::post('/personal-expenses-pdf-report', [PersonalExpensesReportController::class, 'pdfPersonalExpensesReport']);
        Route::post('/personal-expenses-excel-report', [PersonalExpensesReportController::class, 'excelPersonalExpensesReport']);

        Route::get('/resource-data', [PersonalExpensesReportController::class, 'resourceData']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/money-transfers',
        'namespace' => '',
    ],
    function () {
        Route::post('/report', [MoneyTransfersReportController::class, 'report']);
        Route::post('/report-pdf', [MoneyTransfersReportController::class, 'reportPdf']);
        Route::post('/report-excel', [MoneyTransfersReportController::class, 'reportExcel']);

        Route::get('/resource-data', [MoneyTransfersReportController::class, 'resourceData']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/expenses',
        'namespace' => '',
    ],
    function () {
        Route::post('/expenses-report', [ExpensesReportController::class, 'expensesReport']);
        Route::post('/expenses-pdf-report', [ExpensesReportController::class, 'pdfexpensesReport']);
        Route::post('/expenses-excel-report', [ExpensesReportController::class, 'excelExpensesReport']);

        Route::get('/resource-data', [ExpensesReportController::class, 'resourceData']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/partners-expenses',
        'namespace' => '',
    ],
    function () {
        Route::post('/partners-expenses-report', [PartnersExpensesReportController::class, 'partnersExpensesReport']);
        Route::post('/partners-expenses-pdf-report', [PartnersExpensesReportController::class, 'pdfPartnersExpensesReport']);
        Route::post('/partners-expenses-excel-report', [PartnersExpensesReportController::class, 'excelPartnersExpensesReport']);

        Route::get('/resource-data', [PartnersExpensesReportController::class, 'resourceData']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/profit-and-loss',
        'namespace' => '',
    ],
    function () {
        Route::post('/profit-and-loss-report', [ProfitAndLossReportController::class, 'ProfitAndLossReport']);
        Route::post('/profit-and-loss-pdf-report', [ProfitAndLossReportController::class, 'pdfProfitAndLossReport']);
        Route::post('/profit-and-loss-excel-report', [ProfitAndLossReportController::class, 'excelProfitAndLossReport']);

        Route::get('/resource-data', [ProfitAndLossReportController::class, 'resourceData']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/trial-balance',
        'namespace' => '',
    ],
    function () {
        Route::post('/report', [TrialBalanceReportController::class, 'report']);
        Route::post('/report-pdf', [TrialBalanceReportController::class, 'reportPdf']);
        Route::post('/report-excel', [TrialBalanceReportController::class, 'reportExcel']);

        Route::get('/resource-data', [TrialBalanceReportController::class, 'resourceData']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/average-purchase-price',
        'namespace' => '',
    ],
    function () {
        Route::post('/report', [AveragePurchasePriceReportController::class, 'report']);
        Route::post('/report-pdf', [AveragePurchasePriceReportController::class, 'reportPdf']);
        Route::post('/report-excel', [AveragePurchasePriceReportController::class, 'reportExcel']);

        Route::post('/view-products', [AveragePurchasePriceReportController::class, 'viewProducts']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/partners-reports',
        'namespace' => '',
    ],
    function () {
        Route::post('/trial-balance-report', [PartnersReportsController::class, 'trialBalanceReport']);
        Route::post('/trial-balance-report-pdf', [PartnersReportsController::class, 'trialBalanceReportPdf']);
        Route::post('/trial-balance-report-excel', [PartnersReportsController::class, 'trialBalanceReportExcel']);

        Route::get('/resource-data', [PartnersReportsController::class, 'resourceData']);


        Route::post('/trade-balance-report', [PartnersReportsController::class, 'tradeBalanceReport']);
        Route::post('/trade-balance-report-pdf', [PartnersReportsController::class, 'tradeBalanceReportPdf']);
        Route::post('/trade-balance-report-excel', [PartnersReportsController::class, 'tradeBalanceReportExcel']);

        Route::post('/profit-and-loss-report', [PartnersReportsController::class, 'profitAndLossReport']);
        Route::post('/profit-and-loss-report-pdf', [PartnersReportsController::class, 'profitAndLossReportPdf']);
        Route::post('/profit-and-loss-report-excel', [PartnersReportsController::class, 'profitAndLossReportExcel']);

    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/private-report',
        'namespace' => '',
    ],
    function () {
        Route::post('/', [PrivateReportController::class, 'report']);
        Route::post('/pdf', [PrivateReportController::class, 'reportPdf']);
        Route::post('/excel', [PrivateReportController::class, 'reportExcel']);

        Route::get('/resource-data', [PrivateReportController::class, 'resourceData']);

    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/external-purchase-invoice-report',
        'namespace' => '',
    ],
    function () {
        Route::post('/', [ExternalPurchaseInvoiceReportController::class, 'getPurchaseInvoices']);
        Route::post('/finished-purchase-invoices-by/{id}', [ExternalPurchaseInvoiceReportController::class, 'finishedPurchaseInvoicesById']);
        Route::post('/pdf/{id}', [ExternalPurchaseInvoiceReportController::class, 'reportPdf']);
        Route::post('/excel/{id}', [ExternalPurchaseInvoiceReportController::class, 'reportExcel']);

    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/dso-report',
        'namespace' => '',
    ],
    function () {
        Route::post('/', [DsoController::class, 'total']);
        Route::post('/pdf', [DsoController::class, 'pdfReport']);
        Route::post('/excel', [DsoController::class, 'excelReport']);

        Route::get('/resource-data', [DsoController::class, 'resourceData']);
    }
);