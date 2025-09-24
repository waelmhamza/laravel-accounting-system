<?php

use App\Http\Controllers\Api\ArtPresentationController;
use App\Http\Controllers\Api\BankController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CityController;
use App\Http\Controllers\Api\CurrencyController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\CustomsDataController;
use App\Http\Controllers\Api\PriceController;
use App\Http\Controllers\Api\PriceTypesController;
use App\Http\Controllers\Api\ProductsGroupController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\StatementController;
use App\Http\Controllers\Api\UnitController;
use Illuminate\Support\Facades\Route;

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/roles',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-roles', [RoleController::class, 'index']);
        Route::get('/resource-data', [RoleController::class, 'permissions']);
        Route::post('/add-role', [RoleController::class, 'store']);
        Route::get('/view-role-by-id/{id}', [RoleController::class, 'show']);
        Route::post('/edit-role/{id}', [RoleController::class, 'update']);
        Route::delete('/delete-role/{id}', [RoleController::class, 'delete']);
    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/categories',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-categories', [CategoryController::class, 'index']);
        Route::get('/resource-data', [CategoryController::class, 'resourceData']);
        Route::post('/add-category', [CategoryController::class, 'store']);
        Route::get('/view-category-by-id/{id}', [CategoryController::class, 'show']);
        Route::post('/edit-category/{id}', [CategoryController::class, 'update']);
        Route::delete('/archive-category/{id}', [CategoryController::class, 'delete']);
        Route::post('/view-archived-categories', [CategoryController::class, 'trashedCategories']);
        Route::post('/restore-category/{id}', [CategoryController::class, 'restore']);
        Route::delete('/delete-category/{id}', [CategoryController::class, 'forceDelete']);
        Route::post('/export-categories', [CategoryController::class, 'export']);
        Route::post('/import-categories', [CategoryController::class, 'import']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/products',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-products', [ProductController::class, 'index']);
        Route::post('/view-under-min-quantity-products', [ProductController::class, 'viewUnderMinQtyProducts']);
        Route::get('/resource-data', [ProductController::class, 'resourceData']);
        Route::post('/add-product', [ProductController::class, 'store']);
        Route::get('/view-product-by-id/{id}', [ProductController::class, 'show']);
        Route::post('/edit-product/{id}', [ProductController::class, 'update']);
        Route::delete('/archive-product/{id}', [ProductController::class, 'delete']);
        Route::post('/view-archived-products', [ProductController::class, 'trashedProducts']);
        Route::post('/restore-product/{id}', [ProductController::class, 'restore']);
        Route::delete('/delete-product/{id}', [ProductController::class, 'forceDelete']);
        Route::post('/export-products', [ProductController::class, 'export']);
        Route::post('/import-products', [ProductController::class, 'import']);

        Route::get('/download-product-pdf/{id}', [ProductController::class, 'downloadPdf']);
    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/prices',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-prices', [PriceController::class, 'index']);
        Route::get('/resource-data', [PriceController::class, 'resourceData']);
        Route::get('/view-price-by-id/{id}', [PriceController::class, 'show']);
        Route::post('/edit-price', [PriceController::class, 'update']);
        Route::post('/edit-one-price/{id}', [PriceController::class, 'updateOnePrice']);
        Route::post('/edit-category-prices', [PriceController::class, 'updateCategoryPrices']);
        Route::post('/export-prices', [PriceController::class, 'export']);
        Route::post('/import-prices', [PriceController::class, 'import']);
    }
);


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/price-types',
        'namespace' => '',
    ],
    function () {
        Route::get('/view-price-types', [PriceTypesController::class, 'index']);
        Route::post('/add-price-type', [PriceTypesController::class, 'store']);
        Route::get('/view-price-type-by-id/{id}', [PriceTypesController::class, 'show']);
        Route::post('/edit-price-type/{id}', [PriceTypesController::class, 'update']);
        Route::delete('/delete-price-type/{id}', [PriceTypesController::class, 'delete']);
    }
);
Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/customsdata',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-customs-data', [CustomsDataController::class, 'index']);
        Route::get('/resource-data', [CustomsDataController::class, 'resourceData']);
        Route::post('/add-customs-data', [CustomsDataController::class, 'store']);
        Route::get('/view-customs-data-by-id/{id}', [CustomsDataController::class, 'show']);
        Route::post('/edit-customs-data/{id}', [CustomsDataController::class, 'update']);
        Route::delete('/archive-customs-data/{id}', [CustomsDataController::class, 'delete']);
        Route::post('/view-archived-customs-data', [CustomsDataController::class, 'trashedCustomsData']);
        Route::post('/restore-customs-data/{id}', [CustomsDataController::class, 'restore']);
        Route::delete('/delete-customs-data/{id}', [CustomsDataController::class, 'forceDelete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/artpresentations',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-art-presentations', [ArtPresentationController::class, 'index']);
        Route::get('/resource-data', [ArtPresentationController::class, 'resourceData']);
        Route::post('/add-art-presentation', [ArtPresentationController::class, 'store']);
        Route::get('/view-art-presentation-by-id/{id}', [ArtPresentationController::class, 'show']);
        Route::post('/edit-art-presentation/{id}', [ArtPresentationController::class, 'update']);
        Route::delete('/archive-art-presentation/{id}', [ArtPresentationController::class, 'delete']);
        Route::post('/view-archived-art-presentation', [ArtPresentationController::class, 'trashedCustomsData']);
        Route::post('/restore-art-presentation/{id}', [ArtPresentationController::class, 'restore']);
        Route::delete('/delete-art-presentation/{id}', [ArtPresentationController::class, 'forceDelete']);
    }
);



Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/products-groups',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-products-groups', [ProductsGroupController::class, 'index']);
        Route::get('/resource-data', [ProductsGroupController::class, 'resourceData']);
        Route::post('/add-products-group', [ProductsGroupController::class, 'store']);
        Route::get('/view-products-group-by-id/{id}', [ProductsGroupController::class, 'show']);
        Route::post('/edit-products-group/{id}', [ProductsGroupController::class, 'update']);
        Route::delete('/delete-products-group/{id}', [ProductsGroupController::class, 'delete']);

        Route::post('/view-products', [ProductsGroupController::class, 'viewProducts']);

    }
);



// End Products Section