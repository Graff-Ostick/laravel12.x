<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ImportController;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/import', [ImportController::class, 'showForm'])->name('import.form');
Route::post('/import', [ImportController::class, 'handleUpload'])->name('import.handle');
Route::get('/import-status/{jobId}', [ImportController::class, 'checkStatus'])->name('import.status');