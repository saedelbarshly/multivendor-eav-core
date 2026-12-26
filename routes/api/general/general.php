<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\General\ExcelController;
use App\Http\Controllers\Api\General\GeneralController;

Route::controller(GeneralController::class)->group(function () {
    Route::get('faqs', 'faqs');
    Route::get('countries', 'countries');
    Route::get('cities', 'cities');
    Route::get('brands', 'brands');
    Route::get('categories', 'categories');
    Route::get('setting', 'setting');
    Route::get('page', 'page');
    Route::get('show-page/{type}', 'showPage');
});


Route::controller(ExcelController::class)->prefix('excel')->group(function () {
    Route::get('products/template', 'template');
});
