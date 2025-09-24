<?php

use App\Http\Controllers\Api\BankController;
use App\Http\Controllers\Api\BoxController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\CityController;
use App\Http\Controllers\Api\CompanySettingController;
use App\Http\Controllers\Api\CurrencyController;
use App\Http\Controllers\Api\DatabaseController;
use App\Http\Controllers\Api\EnvController;
use App\Http\Controllers\Api\ExchangeController;
use App\Http\Controllers\Api\GuideController;
use App\Http\Controllers\Api\HomePageController;
use App\Http\Controllers\Api\MoneyTransfersCompanyController;
use App\Http\Controllers\Api\PdfFormA6Controller;
use App\Http\Controllers\Api\PdfFormController;
use App\Http\Controllers\Api\StatementController;
use App\Http\Controllers\Api\StockExchangeController;
use App\Http\Controllers\Api\StorehouseController;
use App\Http\Controllers\Api\UnitController;
use Illuminate\Support\Facades\Route;




Route::group(
    [
        'prefix' => '/database',
    ],
    function () {
        Route::get('/check', [DatabaseController::class, 'check']);
        Route::post('/set-connection', [DatabaseController::class, 'setConnection']);
        Route::post('/run-migrations-batch', [DatabaseController::class, 'runMigrationsBatch']);
        Route::post('/seed', [DatabaseController::class, 'seedDatabase']);
        Route::get('/export', [DatabaseController::class, 'export'])->middleware('jwt.verify');
        Route::post('/import', [DatabaseController::class, 'import'])->middleware('jwt.verify');
        Route::get('/empty-tables', [DatabaseController::class, 'emptyTables'])->middleware('jwt.verify');

    }
);

Route::group(
    [
        'prefix' => '/company',
    ],
    function () {
        Route::get('/check-settings', [CompanySettingController::class, 'check']);
        Route::get('/get-name-logos', [CompanySettingController::class, 'getNameAndLogos']);
        Route::post('/add-settings', [CompanySettingController::class, 'store']);
        Route::get('/get-settings', [CompanySettingController::class, 'index'])
        ->middleware('jwt.verify');
        Route::post('/edit-settings', [CompanySettingController::class, 'update'])
        ->middleware('jwt.verify');
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/home-page',
        'namespace' => '',
    ],
    function () {
        Route::post('/get-sales', [HomePageController::class, 'getSales']);
        Route::post('/get-exchanges-and-stock-exchange', [HomePageController::class, 'getExchangesAndStockExchange']);
        Route::post('/get-customer-balance', [HomePageController::class, 'getCustomerBalance']);
        Route::post('/get-boxes-balance', [HomePageController::class, 'getBoxesBalance']);
        Route::get('/get-money-transfers', [HomePageController::class, 'getMoneyTransfers']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/env',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-env', [EnvController::class, 'index']);
        Route::post('/update-env', [EnvController::class, 'update']);
    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/banks',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-banks', [BankController::class, 'index']);
        Route::post('/add-bank', [BankController::class, 'store']);
        Route::get('/view-bank-by-id/{id}', [BankController::class, 'show']);
        Route::post('/edit-bank/{id}', [BankController::class, 'update']);
        Route::delete('/delete-bank/{id}', [BankController::class, 'delete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/cities',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-cities', [CityController::class, 'index']);
        Route::post('/add-city', [CityController::class, 'store']);
        Route::get('/view-city-by-id/{id}', [CityController::class, 'show']);
        Route::post('/edit-city/{id}', [CityController::class, 'update']);
        Route::delete('/delete-city/{id}', [CityController::class, 'delete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/units',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-units', [UnitController::class, 'index']);
        Route::post('/add-unit', [UnitController::class, 'store']);
        Route::get('/view-unit-by-id/{id}', [UnitController::class, 'show']);
        Route::post('/edit-unit/{id}', [UnitController::class, 'update']);
        Route::delete('/delete-unit/{id}', [UnitController::class, 'delete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/currencies',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-currencies', [CurrencyController::class, 'index']);
        Route::post('/add-currency', [CurrencyController::class, 'store']);
        Route::get('/view-currency-by-id/{id}', [CurrencyController::class, 'show']);
        Route::post('/edit-currency/{id}', [CurrencyController::class, 'update']);
        Route::delete('/delete-currency/{id}', [CurrencyController::class, 'delete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/statements',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-statements', [StatementController::class, 'index']);
        Route::post('/add-statement', [StatementController::class, 'store']);
        Route::get('/view-statement-by-id/{id}', [StatementController::class, 'show']);
        Route::post('/edit-statement/{id}', [StatementController::class, 'update']);
        Route::delete('/delete-statement/{id}', [StatementController::class, 'delete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/storehouses',
        'namespace' => '',
    ],
    function () {

        Route::get('/view-storehouses', [StorehouseController::class, 'index']);
        Route::post('/add-storehouse', [StorehouseController::class, 'store']);
        Route::get('/view-storehouse-by-id/{id}', [StorehouseController::class, 'show']);
        Route::post('/edit-storehouse/{id}', [StorehouseController::class, 'update']);
        Route::delete('/delete-storehouse/{id}', [StorehouseController::class, 'delete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/boxes',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-boxes', [BoxController::class, 'index']);
        Route::get('/resource-data', [BoxController::class, 'resourceData']);
        Route::post('/add-box', [BoxController::class, 'store']);
        Route::get('/view-box-by-id/{id}', [BoxController::class, 'show']);
        Route::post('/edit-box/{id}', [BoxController::class, 'update']);
        Route::delete('/delete-box/{id}', [BoxController::class, 'delete']);
    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/exchanges',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-exchanges', [ExchangeController::class, 'index']);
        Route::get('/resource-data', [ExchangeController::class, 'resourceData']);
        Route::post('/add-exchange', [ExchangeController::class, 'store']);
        Route::get('/view-exchange-by-id/{id}', [ExchangeController::class, 'show']);
        Route::post('/edit-exchange/{id}', [ExchangeController::class, 'update']);
        Route::delete('/archive-exchange/{id}', [ExchangeController::class, 'delete']);
        Route::get('/view-archived-exchanges', [ExchangeController::class, 'trashedExchanges']);
        Route::post('/restore-exchange/{id}', [ExchangeController::class, 'restore']);
        Route::delete('/delete-exchange/{id}', [ExchangeController::class, 'forceDelete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/stockexchanges',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-stock-exchanges', [StockExchangeController::class, 'index']);
        Route::post('/add-stock-exchange', [StockExchangeController::class, 'store']);
        Route::get('/view-stock-exchange-by-id/{id}', [StockExchangeController::class, 'show']);
        Route::post('/edit-stock-exchange/{id}', [StockExchangeController::class, 'update']);
        Route::delete('/archive-stock-exchange/{id}', [StockExchangeController::class, 'delete']);
        Route::get('/view-archived-stock-exchanges', [StockExchangeController::class, 'trashedStockExchanges']);
        Route::post('/restore-stock-exchange/{id}', [StockExchangeController::class, 'restore']);
        Route::delete('/delete-stock-exchange/{id}', [StockExchangeController::class, 'forceDelete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/guides',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-guides', [GuideController::class, 'index']);
        Route::get('/resource-data', [GuideController::class, 'resourceData']);
        Route::post('/add-guide', [GuideController::class, 'store']);
        Route::get('/view-guide-by-id/{id}', [GuideController::class, 'show']);
        Route::post('/edit-guide/{id}', [GuideController::class, 'update']);
        Route::delete('/archive-guide/{id}', [GuideController::class, 'delete']);
        Route::post('/view-archived-guides', [GuideController::class, 'trashedGuides']);
        Route::post('/restore-guide/{id}', [GuideController::class, 'restore']);
        Route::delete('/delete-guide/{id}', [GuideController::class, 'forceDelete']);
        Route::post('/export-guides', [GuideController::class, 'export']);
        Route::post('/import-guides', [GuideController::class, 'import']);
    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/pdf-forms',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-pdf-forms', [PdfFormController::class, 'index']);
        Route::get('/resource-data', [PdfFormController::class, 'resourceData']);
        Route::post('/edit-pdf-forms', [PdfFormController::class, 'update']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/money_transfers_companies',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-money_transfers_companies', [MoneyTransfersCompanyController::class, 'index']);
        Route::post('/add-money_transfers_company', [MoneyTransfersCompanyController::class, 'store']);
        Route::get('/view-money_transfers_company-by-id/{id}', [MoneyTransfersCompanyController::class, 'show']);
        Route::post('/edit-money_transfers_company/{id}', [MoneyTransfersCompanyController::class, 'update']);
        Route::delete('/delete-money_transfers_company/{id}', [MoneyTransfersCompanyController::class, 'delete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/pdf-forms-a6',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-pdf-forms-a6', [PdfFormA6Controller::class, 'index']);
        Route::get('/resource-data', [PdfFormA6Controller::class, 'resourceData']);
        Route::post('/edit-pdf-forms-a6', [PdfFormA6Controller::class, 'update']);
    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/branches',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-branches', [BranchController::class, 'index']);
        Route::get('/resource-data', [BranchController::class, 'resourceData']);
        Route::post('/add-branch', [BranchController::class, 'store']);
        Route::post('/edit-branch/{id}', [BranchController::class, 'update']);
        Route::delete('/delete-branch/{id}', [BranchController::class, 'delete']);
    }
);
