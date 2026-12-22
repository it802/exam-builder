<?php

use App\Http\Controllers\BrandingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\QuestionController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');

// ملفات PDF المصدر
Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
Route::get('documents/{document}/file', [DocumentController::class, 'file'])->name('documents.file');
Route::post('documents/{document}/extract', [DocumentController::class, 'extract'])->name('documents.extract');
Route::get('documents/{document}/extract-status', [DocumentController::class, 'extractStatus'])->name('documents.extract-status');
Route::put('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

// بنك الأسئلة
Route::delete('questions/bulk', [QuestionController::class, 'bulkDestroy'])->name('questions.bulk-destroy');
Route::post('questions/{question}/figure', [QuestionController::class, 'storeFigure'])->name('questions.figure.store');
Route::delete('questions/{question}/figure', [QuestionController::class, 'destroyFigure'])->name('questions.figure.destroy');
Route::post('questions/{question}/figure-table', [QuestionController::class, 'storeFigureTable'])->name('questions.figure-table.store');
Route::delete('questions/{question}/figure-table', [QuestionController::class, 'destroyFigureTable'])->name('questions.figure-table.destroy');
Route::resource('questions', QuestionController::class)->except('show');

// الامتحانات
Route::post('exams/add-questions', [ExamController::class, 'addQuestions'])->name('exams.add-questions');
Route::get('exams/{exam}/pdf', [ExamController::class, 'pdf'])->name('exams.pdf');
Route::post('exams/{exam}/duplicate', [ExamController::class, 'duplicate'])->name('exams.duplicate');
Route::delete('exams/{exam}/questions/{question}', [ExamController::class, 'removeQuestion'])->name('exams.remove-question');
Route::resource('exams', ExamController::class)->only(['index', 'store', 'edit', 'update', 'destroy']);

// تنسيق المذكرات والملخصات
Route::get('notes', [NoteController::class, 'index'])->name('notes.index');
Route::post('notes', [NoteController::class, 'store'])->name('notes.store');
Route::get('notes/{note}', [NoteController::class, 'show'])->name('notes.show');
Route::get('notes/{note}/file', [NoteController::class, 'file'])->name('notes.file');
Route::get('notes/{note}/pdf', [NoteController::class, 'pdf'])->name('notes.pdf');
Route::post('notes/{note}/format', [NoteController::class, 'format'])->name('notes.format');
Route::get('notes/{note}/status', [NoteController::class, 'status'])->name('notes.status');
Route::put('notes/{note}', [NoteController::class, 'update'])->name('notes.update');
Route::post('notes/{note}/toggle', [NoteController::class, 'toggle'])->name('notes.toggle');
Route::post('notes/{note}/move', [NoteController::class, 'move'])->name('notes.move');
Route::post('notes/{note}/images/{block}', [NoteController::class, 'image'])->whereNumber('block')->name('notes.image');
Route::delete('notes/{note}', [NoteController::class, 'destroy'])->name('notes.destroy');

// الهوية
Route::get('branding', [BrandingController::class, 'edit'])->name('branding.edit');
Route::post('branding', [BrandingController::class, 'update'])->name('branding.update');
