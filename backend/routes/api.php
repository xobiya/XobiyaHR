<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\AuthController;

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

// Dashboard stats
Route::middleware('auth:sanctum')->get('/dashboard/stats', [AuthController::class, 'dashboardStats']);

// Inventory module
Route::apiResources([
    'warehouses' => \App\Http\Controllers\Api\Inventory\WarehouseController::class,
]);

// Product routes (inventory products)
Route::middleware('auth:sanctum')->get('/inventory/products', function (Request $request) {
    $controller = new \App\Http\Controllers\Api\Inventory\ProductController();
    return $controller->index($request);
});

Route::middleware('auth:sanctum')->get('/inventory/products/{product}', function (Request $request, $id) {
    $controller = new \App\Http\Controllers\Api\Inventory\ProductController();
    return $controller->show($request, \App\Models\Product::find($id));
});

// CRM module
Route::apiResources([
    'leads' => \App\Http\Controllers\Api\Crm\CrmLeadController::class,
    'stages' => \App\Http\Controllers\Api\Crm\CrmStageController::class,
    'teams' => \App\Http\Controllers\Api\Crm\CrmTeamController::class,
    'lost-reasons' => \App\Http\Controllers\Api\Crm\CrmLostReasonController::class,
    'recurring-plans' => \App\Http\Controllers\Api\Crm\CrmRecurringPlanController::class,
    'tags' => \App\Http\Controllers\Api\Crm\CrmTagController::class,
    'settings' => \App\Http\Controllers\Api\Crm\CrmSettingController::class,
    'activities' => \App\Http\Controllers\Api\Crm\CrmActivityController::class,
    'scoring-frequencies' => \App\Http\Controllers\Api\Crm\CrmScoringFrequencyController::class,
    'scoring-fields' => \App\Http\Controllers\Api\Crm\CrmScoringFieldController::class,
]);

Route::middleware('auth:sanctum')->prefix('leads/{lead}')->group(function () {
    Route::post('/convert', [\App\Http\Controllers\Api\Crm\CrmLeadController::class, 'convert']);
    Route::post('/mark-won', [\App\Http\Controllers\Api\Crm\CrmLeadController::class, 'markWon']);
    Route::post('/mark-lost', [\App\Http\Controllers\Api\Crm\CrmLeadController::class, 'markLost']);
    Route::post('/restore', [\App\Http\Controllers\Api\Crm\CrmLeadController::class, 'restore']);
});

// Accounting module
Route::apiResources([
    'accounts' => \App\Http\Controllers\Api\Accounting\AccountController::class,
    'journals' => \App\Http\Controllers\Api\Accounting\JournalController::class,
    'taxes' => \App\Http\Controllers\Api\Accounting\AccountTaxController::class,
    'payment-terms' => \App\Http\Controllers\Api\Accounting\PaymentTermController::class,
    'currency-rates' => \App\Http\Controllers\Api\Accounting\CurrencyRateController::class,
]);

// HR module
require __DIR__.'/hr.php';