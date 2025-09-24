<?php

use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ProjectOrderController;
use Illuminate\Support\Facades\Route;


Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/projects',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-projects', [ProjectController::class, 'index']);
        Route::get('/resource-data', [ProjectController::class, 'resourceData']);
        Route::post('/add-project', [ProjectController::class, 'store']);
        Route::get('/view-project-by-id/{id}', [ProjectController::class, 'show']);
        Route::post('/edit-project/{id}', [ProjectController::class, 'update']);
        Route::post('/evaluate-project/{id}', [ProjectController::class, 'evaluateProject']);
        Route::post('/project-approval/{id}', [ProjectController::class, 'projectApproval']);
        Route::post('/modify-problems', [ProjectController::class, 'modifyProblems']);
        Route::post('/step-completion/{id}', [ProjectController::class, 'stepCompletion']);
        Route::delete('/delete-project/{id}', [ProjectController::class, 'delete']);
    }
);

Route::group(
    [
        'middleware' => ['jwt.verify'],
        'prefix' => '/project-orders',
        'namespace' => '',
    ],
    function () {
        Route::post('/view-project-orders', [ProjectOrderController::class, 'index']);
        Route::get('/resource-data', [ProjectOrderController::class, 'resourceData']);
        Route::post('/add-project-order', [ProjectOrderController::class, 'store']);
        Route::get('/view-project-order-by-id/{id}', [ProjectOrderController::class, 'show'])->name('view-project-order-by-id');
        Route::post('/edit-project-order/{id}', [ProjectOrderController::class, 'update']);
        Route::post('/view-unpriced-project-orders', [ProjectOrderController::class, 'getUnpricedProjectOrders']);
        Route::delete('/archive-project-order/{id}', [ProjectOrderController::class, 'delete']);
        Route::post('/view-archived-project-orders', [ProjectOrderController::class, 'trashedProjectOrders']);
        Route::post('/restore-project-order/{id}', [ProjectOrderController::class, 'restore']);
        Route::delete('/delete-project-order/{id}', [ProjectOrderController::class, 'forceDelete']);
        Route::post('/email-project-order/{id}', [ProjectOrderController::class, 'email']);
        Route::get('/download-project-order-pdf/{id}', [ProjectOrderController::class, 'downloadPDF']);
        Route::get('/download-project-order-pdf-a6/{id}', [ProjectOrderController::class, 'downloadPdfA6']);
        Route::post('/whatsapp-project-order/{id}', [ProjectOrderController::class, 'whatsApp']);

        Route::post('/view-products', [ProjectOrderController::class, 'viewProducts']);
    }
);
