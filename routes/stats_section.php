<?php

use App\Http\Controllers\Api\StatsController;
use Illuminate\Support\Facades\Route;


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/stats',
        'namespace' => '',
    ],
    function () {
        Route::post('/most-sold-products', [StatsController::class, 'mostSoldProducts']);
        Route::post('/top-customers', [StatsController::class, 'topCustomers']);
        Route::post('/top-cities', [StatsController::class, 'topCities']);
        Route::post('/capital-recycling', [StatsController::class, 'capitalRecycling']);

        Route::get('/resource-data', [StatsController::class, 'resourceData']);
    }
);