<?php

use App\Http\Controllers\HrComplianceController;
use App\Http\Controllers\InvoicePrintController;
use App\Http\Controllers\MusterSheetController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth'])->group(function () {

    Route::get(
        '/invoices/{invoice}/print',
        InvoicePrintController::class
    )->name('invoices.print');

    Route::get('/muster-sheet/print', [MusterSheetController::class, 'print'])
        ->name('muster-sheet.print');

    Route::get('/muster-sheet/export', [MusterSheetController::class, 'export'])
        ->name('muster-sheet.export');

    Route::get('/hr-compliance/export', [HrComplianceController::class, 'export'])
        ->name('hr-compliance.export');

    Route::get('/hr-compliance/print', [HrComplianceController::class, 'print'])
        ->name('hr-compliance.print');

});