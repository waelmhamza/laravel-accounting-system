<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
//     return $request->user();
// });

Route::group([
    'middleware' => 'api',
    'prefix' => 'auth',
    'namespace' => ''
], function ($router) {

    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/refresh', [AuthController::class, 'refresh']);
    Route::post('/user-profile', [AuthController::class, 'userProfile']);

    Route::get('/view-users', [AuthController::class, 'index']);
    Route::get('/resource-data', [AuthController::class, 'resourceData']);
    Route::get('/view-user-by-id/{id}', [AuthController::class, 'show']);
    Route::post('/edit-user/{id}', [AuthController::class, 'update']);
    Route::put('/switch-availability', [AuthController::class, 'switchAvailability']);
    Route::delete('/archive-user/{id}', [AuthController::class, 'delete']);
    Route::get('/view-archived-users', [AuthController::class, 'trashedUser']);
    Route::post('/restore-user/{id}', [AuthController::class, 'restore']);
    Route::delete('/delete-user/{id}', [AuthController::class, 'forceDelete']);
    Route::post('/forgetPassword/{id}', [AuthController::class, 'forgetPassword']);

    Route::get('/get-user-notifications', [AuthController::class, 'getUserNotifications']);
    Route::get('/get-unread-notifications', [AuthController::class, 'getUnreadNotifications']);
    Route::get('/update-unread-to-read-notification/{id}', [AuthController::class, 'updateUnreadToReadNotification']);
    Route::get('/update-unread-to-read-notifications', [AuthController::class, 'updateUnreadToReadNotifications']);


});