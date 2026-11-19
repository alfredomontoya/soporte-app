<?php

use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\BackupLogController;
use App\Http\Controllers\Api\BackupScheduleController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ChatbotController;
use App\Http\Controllers\Api\ComboController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\CouponController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\MessengerWebhookController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PricingSettingsController;
use App\Http\Controllers\Api\PromotionController;
use App\Http\Controllers\Api\QuickResponseController;
use App\Http\Controllers\Api\QuotationController;
use App\Http\Controllers\Api\ServiceRequestController;
use App\Http\Controllers\Api\TechnicianController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\VisitController;
use App\Http\Controllers\Api\WhatsAppWebhookController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ServiceCatalogController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ServiceCatalogController::class, 'welcome'])->name('home');

Route::get('chat', [ChatbotController::class, 'page'])->name('chat');

Route::get('servicios', [ServiceCatalogController::class, 'index'])->name('services.index');

Route::prefix('api/chat')->middleware('throttle:60,1')->group(function (): void {
    Route::post('/', [ChatbotController::class, 'start'])->name('api.chat.start');
    Route::get('{conversation:public_token}', [ChatbotController::class, 'show'])->name('api.chat.show');
    Route::post('{conversation:public_token}/messages', [ChatbotController::class, 'message'])->name('api.chat.messages');
    Route::post('{conversation:public_token}/human', [ChatbotController::class, 'human'])->name('api.chat.human');
});

Route::prefix('api/webhooks')->middleware('throttle:120,1')->group(function (): void {
    Route::get('whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('api.webhooks.whatsapp.verify');
    Route::post('whatsapp', [WhatsAppWebhookController::class, 'receive'])->name('api.webhooks.whatsapp.receive');
    Route::get('messenger', [MessengerWebhookController::class, 'verify'])->name('api.webhooks.messenger.verify');
    Route::post('messenger', [MessengerWebhookController::class, 'receive'])->name('api.webhooks.messenger.receive');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::middleware('permission:manage users')->group(function (): void {
        Route::inertia('admin/users', 'admin/users/index')->name('admin.users.index');
    });

    Route::middleware('permission:manage customers')->group(function (): void {
        Route::inertia('admin/customers', 'admin/customers/index')->name('admin.customers.index');
    });

    Route::middleware('permission:manage technicians')->group(function (): void {
        Route::inertia('admin/technicians', 'admin/technicians/index')->name('admin.technicians.index');
    });

    Route::middleware('permission:manage branches')->group(function (): void {
        Route::inertia('admin/branches', 'admin/branches/index')->name('admin.branches.index');
    });

    Route::middleware('permission:manage backups')->group(function (): void {
        Route::inertia('admin/backups', 'admin/backups/index')->name('admin.backups.index');
    });

    Route::middleware('permission:manage requests|view assigned requests|view own requests')->group(function (): void {
        Route::inertia('solicitudes', 'requests/index')->name('requests.index');
        Route::inertia('solicitudes/{serviceRequest}', 'requests/show')->name('requests.show');
    });

    Route::middleware('permission:manage requests|view schedule|view assigned requests')->group(function (): void {
        Route::inertia('agenda', 'agenda/index')->name('agenda.index');
    });

    Route::middleware('permission:view conversations|respond assigned conversations')->group(function (): void {
        Route::inertia('bandeja', 'inbox/index')->name('inbox.index');
    });

    Route::inertia('notificaciones', 'notifications/index')->name('notifications.index');
});

Route::prefix('api')->middleware('auth')->group(function () {
    Route::get('catalog/categories', [CatalogController::class, 'categories'])->name('api.catalog.categories');
    Route::get('catalog/services', [CatalogController::class, 'services'])->name('api.catalog.services');
    Route::get('catalog/modalities', [CatalogController::class, 'modalities'])->name('api.catalog.modalities');
    Route::get('catalog/channels', [CatalogController::class, 'channels'])->name('api.catalog.channels');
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

    Route::middleware('permission:manage users')->group(function (): void {
        Route::get('users', [UserController::class, 'index'])->name('api.users.index');
        Route::post('users', [UserController::class, 'store'])->name('api.users.store');
        Route::patch('users/{user}', [UserController::class, 'update'])->name('api.users.update');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('api.users.destroy');
    });

    Route::middleware('permission:manage customers')->group(function (): void {
        Route::get('customers', [CustomerController::class, 'index'])->name('api.customers.index');
        Route::post('customers', [CustomerController::class, 'store'])->name('api.customers.store');
        Route::patch('customers/{customer}', [CustomerController::class, 'update'])->name('api.customers.update');
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('api.customers.destroy');
    });

    Route::middleware('permission:manage technicians')->group(function (): void {
        Route::get('technicians', [TechnicianController::class, 'index'])->name('api.technicians.index');
        Route::post('technicians', [TechnicianController::class, 'store'])->name('api.technicians.store');
        Route::patch('technicians/{technician}', [TechnicianController::class, 'update'])->name('api.technicians.update');
        Route::delete('technicians/{technician}', [TechnicianController::class, 'destroy'])->name('api.technicians.destroy');
    });

    Route::get('branches', [BranchController::class, 'index'])->name('api.branches.index');

    Route::middleware('permission:manage branches')->group(function (): void {
        Route::post('branches', [BranchController::class, 'store'])->name('api.branches.store');
        Route::patch('branches/{branch}', [BranchController::class, 'update'])->name('api.branches.update');
        Route::delete('branches/{branch}', [BranchController::class, 'destroy'])->name('api.branches.destroy');
    });

    Route::middleware('permission:manage backups')->group(function (): void {
        Route::get('backups/summary', [BackupController::class, 'summary'])->name('api.backups.summary');
        Route::get('backups/schedules', [BackupScheduleController::class, 'index'])->name('api.backups.schedules.index');
        Route::post('backups/schedules', [BackupScheduleController::class, 'store'])->name('api.backups.schedules.store');
        Route::patch('backups/schedules/{backupSchedule}', [BackupScheduleController::class, 'update'])->name('api.backups.schedules.update');
        Route::delete('backups/schedules/{backupSchedule}', [BackupScheduleController::class, 'destroy'])->name('api.backups.schedules.destroy');
        Route::get('backups/logs', [BackupLogController::class, 'index'])->name('api.backups.logs.index');
        Route::get('backups', [BackupController::class, 'index'])->name('api.backups.index');
        Route::post('backups', [BackupController::class, 'store'])->name('api.backups.store');
        Route::get('backups/{backupRecord}/download', [BackupController::class, 'download'])->name('api.backups.download');
        Route::delete('backups/{backupRecord}', [BackupController::class, 'destroy'])->name('api.backups.destroy');
    });

    Route::post('backups/{backupRecord}/restore', [BackupController::class, 'restore'])
        ->middleware('permission:restore backups')
        ->name('api.backups.restore');

    Route::get('requests', [ServiceRequestController::class, 'index'])->name('api.requests.index');
    Route::post('requests', [ServiceRequestController::class, 'store'])->name('api.requests.store');
    Route::get('requests/{serviceRequest}', [ServiceRequestController::class, 'show'])->name('api.requests.show');
    Route::post('requests/{serviceRequest}/status', [ServiceRequestController::class, 'changeStatus'])->name('api.requests.status');

    Route::get('visits', [VisitController::class, 'index'])->name('api.visits.index');
    Route::get('scheduling/technicians', [VisitController::class, 'technicians'])->name('api.scheduling.technicians');
    Route::post('requests/{serviceRequest}/visits', [VisitController::class, 'store'])->name('api.requests.visits.store');
    Route::patch('visits/{visit}', [VisitController::class, 'update'])->name('api.visits.update');
    Route::post('visits/{visit}/status', [VisitController::class, 'changeStatus'])->name('api.visits.status');

    Route::middleware('permission:view conversations|respond assigned conversations')->group(function (): void {
        Route::get('conversations/agents', [ConversationController::class, 'agents'])->name('api.conversations.agents');
        Route::get('conversations', [ConversationController::class, 'index'])->name('api.conversations.index');
        Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->name('api.conversations.show');
        Route::post('conversations/{conversation}/accept', [ConversationController::class, 'accept'])->name('api.conversations.accept');
        Route::post('conversations/{conversation}/assign', [ConversationController::class, 'assign'])->name('api.conversations.assign');
        Route::post('conversations/{conversation}/return-to-bot', [ConversationController::class, 'returnToBot'])->name('api.conversations.return-to-bot');
        Route::post('conversations/{conversation}/close', [ConversationController::class, 'close'])->name('api.conversations.close');
        Route::post('conversations/{conversation}/messages', [ConversationController::class, 'message'])->name('api.conversations.messages');
        Route::post('conversations/{conversation}/read', [ConversationController::class, 'markRead'])->name('api.conversations.read');
    });

    Route::get('quick-responses', [QuickResponseController::class, 'index'])->name('api.quick-responses.index');
    Route::post('quick-responses', [QuickResponseController::class, 'store'])->name('api.quick-responses.store');
    Route::patch('quick-responses/{quickResponse}', [QuickResponseController::class, 'update'])->name('api.quick-responses.update');
    Route::delete('quick-responses/{quickResponse}', [QuickResponseController::class, 'destroy'])->name('api.quick-responses.destroy');

    Route::get('notifications', [NotificationController::class, 'index'])->name('api.notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('api.notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('api.notifications.read');

    Route::get('quotations/{quotation}', [QuotationController::class, 'show'])->can('view', 'quotation')->name('api.quotations.show');
    Route::post('quotations/{quotation}/revise', [QuotationController::class, 'revise'])->can('revise', 'quotation')->name('api.quotations.revise');
    Route::post('quotations/{quotation}/send', [QuotationController::class, 'send'])->can('send', 'quotation')->name('api.quotations.send');
    Route::post('quotations/{quotation}/accept', [QuotationController::class, 'accept'])->can('accept', 'quotation')->name('api.quotations.accept');
    Route::post('quotations/{quotation}/reject', [QuotationController::class, 'reject'])->can('reject', 'quotation')->name('api.quotations.reject');
});

require __DIR__.'/settings.php';
