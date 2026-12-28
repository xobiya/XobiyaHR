<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\WorkspaceController;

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

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Authentication
Route::post('/login', [AuthController::class, 'login']);
Route::post('/register', [AuthController::class, 'register']);

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/register', [AuthController::class, 'register']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::middleware('auth:sanctum')->post('/logout', [AuthController::class, 'logout']);

// Dashboard stats & Workspace bootstrap
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/dashboard/stats', [AuthController::class, 'dashboardStats']);
    Route::get('/workspace/bootstrap', [WorkspaceController::class, 'bootstrap']);
    Route::post('/workspace/modules/toggle', [WorkspaceController::class, 'toggleModule']);
    Route::post('/workspace/onboarding', [WorkspaceController::class, 'completeOnboarding']);

    // Inventory module
    Route::apiResources([
        'warehouses' => \App\Http\Controllers\Api\Inventory\WarehouseController::class,
    ]);
});

// Product routes (inventory products)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/inventory/products', function (Request $request) {
        $controller = new \App\Http\Controllers\Api\Inventory\ProductController();
        return $controller->index($request);
    });
    Route::post('/inventory/products', function (Request $request) {
        $controller = new \App\Http\Controllers\Api\Inventory\ProductController();
        return $controller->store($request);
    });
    Route::get('/inventory/products/{product}', function (Request $request, $id) {
        $controller = new \App\Http\Controllers\Api\Inventory\ProductController();
        return $controller->show($request, \App\Models\Product::find($id));
    });
});

// CRM module (authenticated, role- and tenant-scoped)
require __DIR__.'/crm.php';

// Accounting module (authenticated)
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResources([
        'accounts' => \App\Http\Controllers\Api\Accounting\AccountController::class,
        'journals' => \App\Http\Controllers\Api\Accounting\JournalController::class,
        'taxes' => \App\Http\Controllers\Api\Accounting\AccountTaxController::class,
        'payment-terms' => \App\Http\Controllers\Api\Accounting\PaymentTermController::class,
        'currency-rates' => \App\Http\Controllers\Api\Accounting\CurrencyRateController::class,
    ]);
});

// HR module
require __DIR__.'/hr.php';