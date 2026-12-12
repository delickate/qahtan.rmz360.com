<?php

use App\Http\Controllers\ErpController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ErpController::class, 'index'])->name('erp');
Route::post('/rpc', [ErpController::class, 'rpc'])->middleware('throttle:600,1')->name('erp.rpc');
Route::get('/pic', [ErpController::class, 'picture'])->name('erp.pic');
Route::post('/upload', [ErpController::class, 'upload'])->name('erp.upload');
Route::post('/export', [ErpController::class, 'export'])->name('erp.export');
Route::get('/backup', [ErpController::class, 'backup'])->name('erp.backup');
Route::get('/import-template/{kind}', [ErpController::class, 'importTemplate'])->where('kind', '[a-z_]+')->name('erp.template');
