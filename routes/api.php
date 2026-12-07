<?php

use App\Http\Controllers\BillController;
use App\Http\Controllers\BomController;
use App\Http\Controllers\ManufacturingOrderController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\VendorController;
use Illuminate\Support\Facades\Route;

Route::apiResource('products', ProductController::class);
Route::apiResource('materials', MaterialController::class);
Route::apiResource('vendors', VendorController::class);
Route::apiResource('boms', BomController::class);
Route::apiResource('manufacturing-orders', ManufacturingOrderController::class);
Route::apiResource('purchase-orders', PurchaseOrderController::class);
Route::post('purchase-orders/{id}/receive', [PurchaseOrderController::class, 'receive']);

Route::post('bills/{id}/post', [BillController::class, 'post']);
Route::post('bills/{id}/payments', [BillController::class, 'payments']);
Route::apiResource('bills', BillController::class);
