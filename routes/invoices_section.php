<?php

use App\Http\Controllers\Api\BoxController;
use App\Http\Controllers\Api\CheckingController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CustomerMatchingController;
use App\Http\Controllers\Api\ExchangeController;
use App\Http\Controllers\Api\FirstTermInvoiceController;
use App\Http\Controllers\Api\ReturnPurchaseInvoiceController;
use App\Http\Controllers\Api\StockExchangeController;
use App\Http\Controllers\Api\GuideController;
use App\Http\Controllers\Api\InOutStorehouseController;
use App\Http\Controllers\Api\InternalOrderController;
use App\Http\Controllers\Api\OfferPriceController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PartnersController;
use App\Http\Controllers\Api\PdfFormController;
use App\Http\Controllers\Api\PreparingController;
use App\Http\Controllers\Api\PurchaseInvoiceController;
use App\Http\Controllers\Api\ReturnSaleInvoiceController;
use App\Http\Controllers\Api\ReturnSaleInvoiceFileController;
use App\Http\Controllers\Api\SaleInvoiceController;
use App\Http\Controllers\Api\SaleInvoiceFileController;
use App\Http\Controllers\Api\StorehouseController;
use App\Http\Controllers\Api\StorehouseEqualityController;
use App\Http\Controllers\Api\StorehouseModificationController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\SupplierMatchingController;
use App\Http\Controllers\Api\TathbeetController;
use App\Http\Controllers\Api\TrackingController;
use Illuminate\Support\Facades\Route;


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/customers',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-customers', [CustomerController::class, 'index']);
        Route::get('/resource-data', [CustomerController::class, 'resourceData']);
        Route::post('/add-customer', [CustomerController::class, 'store']);
        Route::get('/view-customer-by-id/{id}', [CustomerController::class, 'show']);
        Route::post('/edit-customer/{id}', [CustomerController::class, 'update']);
        Route::delete('/archive-customer/{id}', [CustomerController::class, 'delete']);
        Route::post('/view-archived-customers', [CustomerController::class, 'trashedCustomers']);
        Route::post('/restore-customer/{id}', [CustomerController::class, 'restore']);
        Route::delete('/delete-customer/{id}', [CustomerController::class, 'forceDelete']);
        Route::post('/export-customers', [CustomerController::class, 'export']);
        Route::post('/import-customers', [CustomerController::class, 'import']);

        
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/customer-matchings',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-customer-matchings', [CustomerMatchingController::class, 'index']);
        Route::post('/resource-data', [CustomerMatchingController::class, 'resourceData']);
        Route::post('/add-customer-matching', [CustomerMatchingController::class, 'store']);
        Route::get('/view-customer-matching-by-id/{id}', [CustomerMatchingController::class, 'show']);
        Route::post('/edit-customer-matching/{id}', [CustomerMatchingController::class, 'update']);
        Route::delete('/archive-customer-matching/{id}', [CustomerMatchingController::class, 'delete']);
        Route::post('/view-archived-customer-matchings', [CustomerMatchingController::class, 'trashedCustomerMatchings']);
        Route::post('/restore-customer-matching/{id}', [CustomerMatchingController::class, 'restore']);
        Route::delete('/delete-customer-matching/{id}', [CustomerMatchingController::class, 'forceDelete']);

        Route::post('/get-customer-balance-customer-matching', [CustomerMatchingController::class, 'getCustomerBalance']);


        Route::post('/view-customers', [CustomerMatchingController::class, 'viewCustomers']);

    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/suppliers',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-suppliers', [SupplierController::class, 'index']);
        Route::get('/resource-data', [SupplierController::class, 'resourceData']);
        Route::post('/add-supplier', [SupplierController::class, 'store']);
        Route::get('/view-supplier-by-id/{id}', [SupplierController::class, 'show']);
        Route::post('/edit-supplier/{id}', [SupplierController::class, 'update']);
        Route::delete('/archive-supplier/{id}', [SupplierController::class, 'delete']);
        Route::post('/view-archived-suppliers', [SupplierController::class, 'trashedSuppliers']);
        Route::post('/restore-supplier/{id}', [SupplierController::class, 'restore']);
        Route::delete('/delete-supplier/{id}', [SupplierController::class, 'forceDelete']);
        Route::post('/export-suppliers', [SupplierController::class, 'export']);
        Route::post('/import-suppliers', [SupplierController::class, 'import']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/supplier-matchings',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-supplier-matchings', [SupplierMatchingController::class, 'index']);
        Route::get('/resource-data', [SupplierMatchingController::class, 'resourceData']);
        Route::post('/add-supplier-matching', [SupplierMatchingController::class, 'store']);
        Route::get('/view-supplier-matching-by-id/{id}', [SupplierMatchingController::class, 'show']);
        Route::post('/edit-supplier-matching/{id}', [SupplierMatchingController::class, 'update']);
        Route::delete('/archive-supplier-matching/{id}', [SupplierMatchingController::class, 'delete']);
        Route::post('/view-archived-supplier-matchings', [SupplierMatchingController::class, 'trashedSupplierMatchings']);
        Route::post('/restore-supplier-matching/{id}', [SupplierMatchingController::class, 'restore']);
        Route::delete('/delete-supplier-matching/{id}', [SupplierMatchingController::class, 'forceDelete']);
        Route::post('/view-suppliers', [SupplierMatchingController::class, 'viewSuppliers']);
    }
);



Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/tathbeets',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-tathbeets', [TathbeetController::class, 'index']);
        Route::get('/resource-data', [TathbeetController::class, 'resourceData']);
        Route::post('/add-tathbeet', [TathbeetController::class, 'store']);
        Route::get('/view-tathbeet-by-id/{id}', [TathbeetController::class, 'show']);
        Route::post('/edit-tathbeet/{id}', [TathbeetController::class, 'update']);
        Route::delete('/archive-tathbeet/{id}', [TathbeetController::class, 'delete']);
        Route::post('/view-archived-tathbeets', [TathbeetController::class, 'trashedTathbeets']);
        Route::post('/restore-tathbeet/{id}', [TathbeetController::class, 'restore']);
        Route::delete('/delete-tathbeet/{id}', [TathbeetController::class, 'forceDelete']);
        Route::post('/export-tathbeets', [TathbeetController::class, 'exportALL']);
        Route::post('/import-tathbeets', [TathbeetController::class, 'import']);
        Route::post('/export-tathbeet/{id}', [TathbeetController::class, 'export']);
        Route::post('/email-tathbeet/{id}', [TathbeetController::class, 'email']);
        Route::get('/download-tathbeet-pdf/{id}', [TathbeetController::class, 'downloadPdf']);
        Route::post('/whatsapp-tathbeet/{id}', [TathbeetController::class, 'whatsApp']);

        Route::post('/view-suppliers', [TathbeetController::class, 'viewSuppliers']);
        Route::post('/view-customers', [TathbeetController::class, 'viewCustomers']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/orders',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-orders', [OrderController::class, 'index']);
        Route::get('/resource-data', [OrderController::class, 'resourceData']);
        Route::post('/add-order', [OrderController::class, 'store']);
        Route::get('/view-order-by-id/{id}', [OrderController::class, 'show'])->name('view-order-by-id');
        Route::post('/edit-order/{id}', [OrderController::class, 'update']);
        Route::delete('/archive-order/{id}', [OrderController::class, 'delete']);
        Route::post('/view-archived-orders', [OrderController::class, 'trashedOrders']);
        Route::post('/restore-order/{id}', [OrderController::class, 'restore']);
        Route::delete('/delete-order/{id}', [OrderController::class, 'forceDelete']);
        Route::post('/export-order/{id}', [OrderController::class, 'export']);
        Route::post('/email-order/{id}', [OrderController::class, 'email']);
        Route::get('/download-order-pdf/{id}', [OrderController::class, 'downloadPDF']);
        Route::post('/whatsapp-order/{id}', [OrderController::class, 'whatsApp']);

        Route::get('/download-order-pdf-a6/{id}', [OrderController::class, 'downloadPdfA6']);


        Route::post('/view-customers', [OrderController::class, 'viewCustomers']);
        Route::post('/view-suppliers', [OrderController::class, 'viewSuppliers']);
        Route::post('/view-products', [OrderController::class, 'viewProducts']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/purchase-invoices',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-purchase-invoices', [PurchaseInvoiceController::class, 'index']);
        Route::get('/resource-data', [PurchaseInvoiceController::class, 'resourceData']);
        Route::post('/add-purchase-invoice', [PurchaseInvoiceController::class, 'store']);
        Route::get('/view-purchase-invoice-by-id/{id}', [PurchaseInvoiceController::class, 'show'])->name('view-purchase-invoice-by-id');
        Route::post('/edit-purchase-invoice/{id}', [PurchaseInvoiceController::class, 'update']);
        Route::delete('/archive-purchase-invoice/{id}', [PurchaseInvoiceController::class, 'delete']);
        Route::post('/view-archived-purchase-invoices', [PurchaseInvoiceController::class, 'trashedPurchaseInvoices']);
        Route::post('/restore-purchase-invoice/{id}', [PurchaseInvoiceController::class, 'restore']);
        Route::delete('/delete-purchase-invoice/{id}', [PurchaseInvoiceController::class, 'forceDelete']);
        Route::post('/export-all-purchase-invoice', [PurchaseInvoiceController::class, 'exportALL']);
        Route::post('/export-purchase-invoice/{id}', [PurchaseInvoiceController::class, 'export']);
        Route::post('/email-purchase-invoice/{id}', [PurchaseInvoiceController::class, 'email']);
        Route::get('/download-purchase-invoice-pdf/{id}', [PurchaseInvoiceController::class, 'downloadPdf']);
        Route::post('/whatsapp-purchase-invoice/{id}', [PurchaseInvoiceController::class, 'whatsapp']);

        Route::get('/download-purchase-invoice-pdf-a6/{id}', [PurchaseInvoiceController::class, 'downloadPdfA6']);

        Route::post('/view-customers-suppliers', [PurchaseInvoiceController::class, 'viewCustomersAndSuppliers']);
        Route::post('/view-tathbeets', [PurchaseInvoiceController::class, 'viewTathbeets']);
        Route::post('/view-products', [PurchaseInvoiceController::class, 'viewProducts']);
        Route::post('/validate-tathbeet', [PurchaseInvoiceController::class, 'validateTathbeetById']);
    }
);



Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/return-purchase-invoices',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-return-purchase-invoices', [ReturnPurchaseInvoiceController::class, 'index']);
        Route::get('/resource-data', [ReturnPurchaseInvoiceController::class, 'resourceData']);
        Route::post('/add-return-purchase-invoice', [ReturnPurchaseInvoiceController::class, 'store']);
        Route::get('/view-return-purchase-invoice-by-id/{id}', [ReturnPurchaseInvoiceController::class, 'show'])->name('view-return-purchase-invoice-by-id');
        Route::post('/edit-return-purchase-invoice/{id}', [ReturnPurchaseInvoiceController::class, 'update']);
        Route::delete('/archive-return-purchase-invoice/{id}', [ReturnPurchaseInvoiceController::class, 'delete']);
        Route::post('/view-archived-return-purchase-invoices', [ReturnPurchaseInvoiceController::class, 'trashedReturnPurchaseInvoice']);
        Route::post('/restore-return-purchase-invoice/{id}', [ReturnPurchaseInvoiceController::class, 'restore']);
        Route::delete('/delete-return-purchase-invoice/{id}', [ReturnPurchaseInvoiceController::class, 'forceDelete']);
        Route::post('/export-all-return-purchase-invoice', [ReturnPurchaseInvoiceController::class, 'exportALL']);
        Route::post('/export-return-purchase-invoice/{id}', [ReturnPurchaseInvoiceController::class, 'export']);
        Route::post('/email-return-purchase-invoice/{id}', [ReturnPurchaseInvoiceController::class, 'email']);
        Route::get('/download-return-purchase-invoice-pdf/{id}', [ReturnPurchaseInvoiceController::class, 'downloadPdf']);
        Route::post('/whatsapp-return-purchase-invoice/{id}', [ReturnPurchaseInvoiceController::class, 'whatsapp']);


        Route::get('/download-return-purchase-invoice-pdf-a6/{id}', [ReturnPurchaseInvoiceController::class, 'downloadPdfA6']);


        Route::post('/view-customers-suppliers', [ReturnPurchaseInvoiceController::class, 'viewCustomersAndSuppliers']);
        Route::post('/view-tathbeets', [ReturnPurchaseInvoiceController::class, 'viewTathbeets']);
        Route::post('/view-products', [ReturnPurchaseInvoiceController::class, 'viewProducts']);
        Route::post('/validate-products-qty', [ReturnPurchaseInvoiceController::class, 'validateProductsQty']);
        Route::post('/validate-tathbeet', [ReturnPurchaseInvoiceController::class, 'validateTathbeetById']);

    }
);



Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/sale-invoices',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-sale-invoices', [SaleInvoiceController::class, 'index']);
        Route::get('/resource-data', [SaleInvoiceController::class, 'resourceData']);
        Route::post('/add-sale-invoice', [SaleInvoiceController::class, 'store']);
        Route::get('/view-sale-invoice-by-id/{id}', [SaleInvoiceController::class, 'show'])->name('view-sale-invoice-by-id');
        Route::post('/edit-sale-invoice/{id}', [SaleInvoiceController::class, 'update']);
        Route::delete('/archive-sale-invoice/{id}', [SaleInvoiceController::class, 'delete']);
        Route::post('/view-archived-sale-invoices', [SaleInvoiceController::class, 'trashedSaleInvoices']);
        Route::post('/restore-sale-invoice/{id}', [SaleInvoiceController::class, 'restore']);
        Route::delete('/delete-sale-invoice/{id}', [SaleInvoiceController::class, 'forceDelete']);
        Route::post('/export-sale-invoice/{id}', [SaleInvoiceController::class, 'export']);
        Route::post('/export-sale-invoices', [SaleInvoiceController::class, 'exportAll']);
        Route::post('/email-sale-invoice/{id}', [SaleInvoiceController::class, 'email']);
        Route::get('/download-sale-invoice-pdf/{id}', [SaleInvoiceController::class, 'downloadPDF']);
        Route::post('/whatsapp-sale-invoice/{id}', [SaleInvoiceController::class, 'whatsapp']);


        Route::get('/download-sale-invoice-pdf-a6/{id}', [SaleInvoiceController::class, 'downloadPdfA6']);
        Route::get('/download-sale-invoice-pdf-consignment-stocks/{id}', [SaleInvoiceController::class, 'consignmentStocks']);
    

        Route::post('/view-customers', [SaleInvoiceController::class, 'viewCustomers']);
        Route::post('/view-tathbeets', [SaleInvoiceController::class, 'viewTathbeets']);
        Route::post('/view-products', [SaleInvoiceController::class, 'viewProducts']);
        Route::post('/validate-products-qty', [SaleInvoiceController::class, 'validateProductsQty']);
        Route::post('/validate-tathbeet', [SaleInvoiceController::class, 'validateTathbeetById']);
    }
);



Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/return-sale-invoices',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-return-sale-invoices', [ReturnSaleInvoiceController::class, 'index']);
        Route::get('/resource-data', [ReturnSaleInvoiceController::class, 'resourceData']);
        Route::post('/add-return-sale-invoice', [ReturnSaleInvoiceController::class, 'store']);
        Route::get('/view-return-sale-invoice-by-id/{id}', [ReturnSaleInvoiceController::class, 'show'])->name('view-return-sale-invoice-by-id');
        Route::post('/edit-return-sale-invoice/{id}', [ReturnSaleInvoiceController::class, 'update']);
        Route::delete('/archive-return-sale-invoice/{id}', [ReturnSaleInvoiceController::class, 'delete']);
        Route::post('/view-archived-return-sale-invoices', [ReturnSaleInvoiceController::class, 'trashedReturnSaleInvoices']);
        Route::post('/restore-return-sale-invoice/{id}', [ReturnSaleInvoiceController::class, 'restore']);
        Route::delete('/delete-return-sale-invoice/{id}', [ReturnSaleInvoiceController::class, 'forceDelete']);
        Route::post('/export-return-sale-invoice/{id}', [ReturnSaleInvoiceController::class, 'export']);
        Route::post('/export-return-sale-invoices', [ReturnSaleInvoiceController::class, 'exportAll']);
        Route::post('/email-return-sale-invoice/{id}', [ReturnSaleInvoiceController::class, 'email']);
        Route::get('/download-return-sale-invoice-pdf/{id}', [ReturnSaleInvoiceController::class, 'downloadPDF']);
        Route::post('/whatsapp-return-sale-invoice/{id}', [ReturnSaleInvoiceController::class, 'whatsapp']);

        Route::get('/download-return-sale-invoice-pdf-a6/{id}', [ReturnSaleInvoiceController::class, 'downloadPdfA6']);


        Route::post('/view-customers', [ReturnSaleInvoiceController::class, 'viewCustomers']);
        Route::post('/view-tathbeets', [ReturnSaleInvoiceController::class, 'viewTathbeets']);
        Route::post('/view-products', [ReturnSaleInvoiceController::class, 'viewProducts']);
        Route::post('/validate-tathbeet', [ReturnSaleInvoiceController::class, 'validateTathbeetById']);
    }
);



Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/offer-price',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-offer-prices', [OfferPriceController::class, 'index']);
        Route::get('/resource-data', [OfferPriceController::class, 'resourceData']);
        Route::post('/add-offer-price', [OfferPriceController::class, 'store']);
        Route::get('/view-offer-price-by-id/{id}', [OfferPriceController::class, 'show'])->name('view-offer-price-by-id');
        Route::post('/edit-offer-price/{id}', [OfferPriceController::class, 'update']);
        Route::delete('/archive-offer-price/{id}', [OfferPriceController::class, 'delete']);
        Route::post('/view-archived-offer-prices', [OfferPriceController::class, 'trashedOfferPrices']);
        Route::post('/restore-offer-price/{id}', [OfferPriceController::class, 'restore']);
        Route::delete('/delete-offer-price/{id}', [OfferPriceController::class, 'forceDelete']);
        Route::get('/download-offer-price-pdf/{id}', [OfferPriceController::class, 'downloadPDF']);
        Route::post('/email-offer-price/{id}', [OfferPriceController::class, 'email']);

        Route::get('/download-offer-price-pdf-a6/{id}', [OfferPriceController::class, 'downloadPdfA6']);


        Route::post('/view-customers', [OfferPriceController::class, 'viewCustomers']);
        Route::post('/view-products', [OfferPriceController::class, 'viewProducts']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/internal-orders',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-internal-orders', [InternalOrderController::class, 'index']);
        Route::get('/resource-data', [InternalOrderController::class, 'resourceData']);
        Route::post('/add-internal-order', [InternalOrderController::class, 'store']);
        Route::get('/view-internal-order-by-id/{id}', [InternalOrderController::class, 'show'])->name('view-internal-order-by-id');
        Route::post('/edit-internal-order/{id}', [InternalOrderController::class, 'update']);
        Route::delete('/archive-internal-order/{id}', [InternalOrderController::class, 'delete']);
        Route::post('/view-archived-internal-orders', [InternalOrderController::class, 'trashedInternalOrders']);
        Route::post('/restore-internal-order/{id}', [InternalOrderController::class, 'restore']);
        Route::delete('/delete-internal-order/{id}', [InternalOrderController::class, 'forceDelete']);
        Route::get('/download-internal-order-pdf/{id}', [InternalOrderController::class, 'downloadPDF']);

        Route::get('/download-internal-order-pdf-a6/{id}', [InternalOrderController::class, 'downloadPdfA6']);


        Route::post('/view-customers', [InternalOrderController::class, 'viewCustomers']);
        Route::post('/view-products', [InternalOrderController::class, 'viewProducts']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/in-out-storehouses',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-in-out-storehouses', [InOutStorehouseController::class, 'index']);
        Route::get('/resource-data', [InOutStorehouseController::class, 'resourceData']);
        Route::post('/add-in-out-storehouse', [InOutStorehouseController::class, 'store']);
        Route::get('/view-in-out-storehouse-by-id/{id}', [InOutStorehouseController::class, 'show'])->name('view-in-out-storehouse-by-id');
        Route::post('/edit-in-out-storehouse/{id}', [InOutStorehouseController::class, 'update']);
        Route::delete('/archive-in-out-storehouse/{id}', [InOutStorehouseController::class, 'delete']);
        Route::post('/view-archived-in-out-storehouses', [InOutStorehouseController::class, 'trashedInOutStorehouse']);
        Route::post('/restore-in-out-storehouse/{id}', [InOutStorehouseController::class, 'restore']);
        Route::delete('/delete-in-out-storehouse/{id}', [InOutStorehouseController::class, 'forceDelete']);
        Route::get('/download-in-out-storehouse-pdf/{id}', [InOutStorehouseController::class, 'downloadPDF']);

        Route::get('/download-in-out-storehouse-pdf-a6/{id}', [InOutStorehouseController::class, 'downloadPdfA6']);

        Route::post('/export-in-out-storehouse/{id}', [InOutStorehouseController::class, 'export']);

        Route::post('/view-suppliers', [InOutStorehouseController::class, 'viewSuppliers']);
        Route::post('/view-customers', [InOutStorehouseController::class, 'viewCustomers']);
        Route::post('/view-products', [InOutStorehouseController::class, 'viewProducts']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/storehouse-equalities',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-storehouse-equalities', [StorehouseEqualityController::class, 'index']);
        Route::get('/resource-data', [StorehouseEqualityController::class, 'resourceData']);
        Route::post('/add-storehouse-equality', [StorehouseEqualityController::class, 'store']);
        Route::get('/view-storehouse-equality-by-id/{id}', [StorehouseEqualityController::class, 'show'])->name('view-storehouse-equality-by-id');
        Route::post('/edit-storehouse-equality/{id}', [StorehouseEqualityController::class, 'update']);
        Route::delete('/archive-storehouse-equality/{id}', [StorehouseEqualityController::class, 'delete']);
        Route::post('/view-archived-storehouse-equalities', [StorehouseEqualityController::class, 'trashedStorehouseEqualities']);
        Route::post('/restore-storehouse-equality/{id}', [StorehouseEqualityController::class, 'restore']);
        Route::delete('/delete-storehouse-equality/{id}', [StorehouseEqualityController::class, 'forceDelete']);
        Route::post('/export-storehouse-equality/{id}', [StorehouseEqualityController::class, 'export']);
        Route::get('/download-storehouse-equality-pdf/{id}', [StorehouseEqualityController::class, 'downloadPdf']);

        Route::post('/view-products', [StorehouseEqualityController::class, 'viewProducts']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/first-term-invoices',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-first-term-invoices', [FirstTermInvoiceController::class, 'index']);
        Route::get('/resource-data', [FirstTermInvoiceController::class, 'resourceData']);
        Route::post('/add-first-term-invoice', [FirstTermInvoiceController::class, 'store']);
        Route::get('/view-first-term-invoice-by-id/{id}', [FirstTermInvoiceController::class, 'show'])->name('view-first-term-invoice-by-id');
        Route::post('/edit-first-term-invoice/{id}', [FirstTermInvoiceController::class, 'update']);
        Route::delete('/archive-first-term-invoice/{id}', [FirstTermInvoiceController::class, 'delete']);
        Route::post('/view-archived-first-term-invoices', [FirstTermInvoiceController::class, 'trashedInvoices']);
        Route::post('/restore-first-term-invoice/{id}', [FirstTermInvoiceController::class, 'restore']);
        Route::delete('/delete-first-term-invoice/{id}', [FirstTermInvoiceController::class, 'forceDelete']);
        Route::post('/export-first-term-invoice/{id}', [FirstTermInvoiceController::class, 'export']);
        Route::get('/download-first-term-invoice-pdf/{id}', [FirstTermInvoiceController::class, 'downloadPDF']);
        Route::post('/process-excel-products', [FirstTermInvoiceController::class, 'processExcel']);

        Route::post('/view-products', [FirstTermInvoiceController::class, 'viewProducts']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/checking',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-unckecked-data', [CheckingController::class, 'getUncheckedData']);
        Route::get('/view-ckecked-data', [CheckingController::class, 'getCheckedData']);
        Route::get('/check-order/{id}', [CheckingController::class, 'checkOrder']);
        Route::get('/check-in-out-storehouse/{id}', [CheckingController::class, 'checkInOutStorehouse']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/preparing',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-unprepared-internal-orders', [PreparingController::class, 'getUnpreparedInternalOrders']);
        Route::get('/view-prepared-internal-orders', [PreparingController::class, 'getPreparedInternalOrders']);
        Route::post('/prepare-internal-order/{id}', [PreparingController::class, 'prepareInternalOrder']);
    }
);
Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/storehouse-modifications',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-storehouse-modifications', [StorehouseModificationController::class, 'index']);
        Route::get('/resource-data', [StorehouseModificationController::class, 'resourceData']);
        Route::post('/add-storehouse-modification', [StorehouseModificationController::class, 'store']);
        Route::get('/view-storehouse-modification-by-id/{id}', [StorehouseModificationController::class, 'show'])->name('view-storehouse-modification-by-id');
        Route::post('/edit-storehouse-modification/{id}', [StorehouseModificationController::class, 'update']);
        Route::delete('/archive-storehouse-modification/{id}', [StorehouseModificationController::class, 'delete']);
        Route::post('/view-archived-storehouse-modifications', [StorehouseModificationController::class, 'trashedStorehouseModifications']);
        Route::post('/restore-storehouse-modification/{id}', [StorehouseModificationController::class, 'restore']);
        Route::delete('/delete-storehouse-modification/{id}', [StorehouseModificationController::class, 'forceDelete']);

        Route::post('/products-filter', [StorehouseModificationController::class, 'productsFilter']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/partners',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-partners', [PartnersController::class, 'index']);
        Route::get('/resource-data', [PartnersController::class, 'resourceData']);
        Route::post('/add-partner', [PartnersController::class, 'store']);
        Route::get('/view-partner-by-id/{id}', [PartnersController::class, 'show']);
        Route::post('/edit-partner/{id}', [PartnersController::class, 'update']);
        Route::delete('/archive-partner/{id}', [PartnersController::class, 'delete']);
        Route::post('/view-archived-partners', [PartnersController::class, 'trashedPartners']);
        Route::post('/restore-partner/{id}', [PartnersController::class, 'restore']);
        Route::delete('/delete-partner/{id}', [PartnersController::class, 'forceDelete']);
    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/tracking',
        'namespace' => '',
    ],
    function () {
        Route::post('/finished-orders', [TrackingController::class, 'finishedOrders']);
        Route::post('/unfinished-orders', [TrackingController::class, 'unfinishedOrders']);
        Route::post('/deliver-order', [TrackingController::class, 'deliverOrder']);
        Route::post('/finished-internal-orders', [TrackingController::class, 'finishedInternalOrders']);
        Route::post('/unfinished-internal-orders', [TrackingController::class, 'unfinishedInternalOrders']);
    }
);




// End Invoices Section