<?php

use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ComboController;
use App\Http\Controllers\Api\CouponController;
use App\Http\Controllers\Api\PricingSettingsController;
use App\Http\Controllers\Api\PromotionController;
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

    Route::get('promotions', [PromotionController::class, 'index'])
        ->middleware('permission:view promotions|manage promotions')
        ->name('api.promotions.index');
    Route::get('combos', [ComboController::class, 'index'])->name('api.combos.index');

    Route::middleware('permission:manage promotions')->group(function (): void {
        Route::post('promotions', [PromotionController::class, 'store'])->name('api.promotions.store');
        Route::patch('promotions/{promotion}', [PromotionController::class, 'update'])->name('api.promotions.update');
        Route::delete('promotions/{promotion}', [PromotionController::class, 'destroy'])->name('api.promotions.destroy');

        Route::get('coupons', [CouponController::class, 'index'])->name('api.coupons.index');
        Route::post('coupons', [CouponController::class, 'store'])->name('api.coupons.store');
        Route::patch('coupons/{coupon}', [CouponController::class, 'update'])->name('api.coupons.update');
        Route::delete('coupons/{coupon}', [CouponController::class, 'destroy'])->name('api.coupons.destroy');
    });

    Route::middleware('permission:manage combos')->group(function (): void {
        Route::post('combos', [ComboController::class, 'store'])->name('api.combos.store');
        Route::patch('combos/{combo}', [ComboController::class, 'update'])->name('api.combos.update');
        Route::delete('combos/{combo}', [ComboController::class, 'destroy'])->name('api.combos.destroy');
    });

    Route::get('quotations/{quotation}', [QuotationController::class, 'show'])->can('view', 'quotation')->name('api.quotations.show');
    Route::post('quotations/{quotation}/revise', [QuotationController::class, 'revise'])->can('revise', 'quotation')->name('api.quotations.revise');
    Route::post('quotations/{quotation}/send', [QuotationController::class, 'send'])->can('send', 'quotation')->name('api.quotations.send');
    Route::post('quotations/{quotation}/accept', [QuotationController::class, 'accept'])->can('accept', 'quotation')->name('api.quotations.accept');
    Route::post('quotations/{quotation}/reject', [QuotationController::class, 'reject'])->can('reject', 'quotation')->name('api.quotations.reject');
});

require __DIR__.'/settings.php';
