<?php

use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\PricingSettingsController;
use App\Http\Controllers\Api\QuotationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

Route::prefix('api')->middleware('auth')->group(function () {
    Route::get('catalog/categories', [CatalogController::class, 'categories'])->name('api.catalog.categories');
    Route::get('catalog/services', [CatalogController::class, 'services'])->name('api.catalog.services');
    Route::get('catalog/modalities', [CatalogController::class, 'modalities'])->name('api.catalog.modalities');
    Route::get('catalog/diagnostic-prices', [CatalogController::class, 'diagnosticPrices'])->name('api.catalog.diagnostic-prices');
    Route::get('catalog/pricing-settings', [PricingSettingsController::class, 'index'])->name('api.catalog.pricing-settings');

    Route::middleware('permission:manage categories')->group(function () {
        Route::post('catalog/categories', [CatalogController::class, 'storeCategory'])->name('api.catalog.categories.store');
        Route::patch('catalog/categories/{category}', [CatalogController::class, 'updateCategory'])->name('api.catalog.categories.update');
        Route::delete('catalog/categories/{category}', [CatalogController::class, 'destroyCategory'])->name('api.catalog.categories.destroy');
    });

    Route::middleware('permission:manage services')->group(function () {
        Route::post('catalog/services', [CatalogController::class, 'storeService'])->name('api.catalog.services.store');
        Route::patch('catalog/services/{service}', [CatalogController::class, 'updateService'])->name('api.catalog.services.update');
        Route::delete('catalog/services/{service}', [CatalogController::class, 'destroyService'])->name('api.catalog.services.destroy');
    });

    Route::middleware('permission:manage prices')->group(function () {
        Route::post('catalog/services/{service}/prices', [CatalogController::class, 'storeServicePrice'])->name('api.catalog.services.prices.store');
        Route::post('catalog/diagnostic-prices', [CatalogController::class, 'storeDiagnosticPrice'])->name('api.catalog.diagnostic-prices.store');
        Route::patch('catalog/pricing-settings', [PricingSettingsController::class, 'update'])->name('api.catalog.pricing-settings.update');
    });

    Route::get('quotations', [QuotationController::class, 'index'])->name('api.quotations.index');
    Route::post('quotations/calculate', [QuotationController::class, 'calculate'])->name('api.quotations.calculate');
    Route::post('quotations', [QuotationController::class, 'store'])->name('api.quotations.store');

    Route::get('quotations/{quotation}', [QuotationController::class, 'show'])->can('view', 'quotation')->name('api.quotations.show');
    Route::post('quotations/{quotation}/revise', [QuotationController::class, 'revise'])->can('revise', 'quotation')->name('api.quotations.revise');
    Route::post('quotations/{quotation}/send', [QuotationController::class, 'send'])->can('send', 'quotation')->name('api.quotations.send');
    Route::post('quotations/{quotation}/accept', [QuotationController::class, 'accept'])->can('accept', 'quotation')->name('api.quotations.accept');
    Route::post('quotations/{quotation}/reject', [QuotationController::class, 'reject'])->can('reject', 'quotation')->name('api.quotations.reject');
});

require __DIR__.'/settings.php';
