<?php

use App\Http\Controllers\CsvUploadController;
use App\Http\Controllers\ResultController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn() => redirect()->route('upload.index'));

Route::get('/upload',  [CsvUploadController::class, 'index'])->name('upload.index');
Route::post('/upload', [CsvUploadController::class, 'upload'])->name('upload.store');

Route::get('/results', [ResultController::class, 'index'])->name('results.index');
