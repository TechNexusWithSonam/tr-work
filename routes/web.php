<?php

use App\Http\Controllers\CsvUploadController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\SubjectConfigController;
use App\Http\Controllers\TRGeneratorController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn() => redirect()->route('upload.index'));

// CSV Upload
Route::get('/upload',  [CsvUploadController::class, 'index'])->name('upload.index');
Route::post('/upload', [CsvUploadController::class, 'upload'])->name('upload.store');

// Results
Route::get('/results', [ResultController::class, 'index'])->name('results.index');

// Subject configuration
Route::get('/subjects/config',   [SubjectConfigController::class, 'index'])->name('subjects.config');
Route::post('/subjects/config',  [SubjectConfigController::class, 'bulkUpdate'])->name('subjects.bulk-update');
Route::post('/course/policy',    [SubjectConfigController::class, 'updateCoursePolicy'])->name('course.update-policy');

// TR Generator
Route::get('/trgen',  [TRGeneratorController::class, 'index'])->name('trgen.index');
Route::post('/trgen', [TRGeneratorController::class, 'generate'])->name('trgen.generate');
