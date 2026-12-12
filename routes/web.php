<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BalanceController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderCreationController;
use App\Http\Controllers\OrderItemProductionController;
use App\Http\Controllers\OrderScheduleController;
use App\Http\Controllers\OrderStatusController;
use App\Http\Controllers\OrderWorkspaceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentDueDateController;
use App\Http\Controllers\PaymentReceiptController;
use App\Http\Controllers\ProductionBoardController;
use App\Http\Controllers\StaffController;
use App\Models\Customer;
use Illuminate\Support\Facades\Route;

Route::redirect('/login', '/')->name('home');

Route::middleware('auth')->group(function (): void {
    Route::view('/account/password', 'auth.password')->name('account.password');
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('can:view-audit-logs')->name('audit-logs.index');
    Route::get('/staff', [StaffController::class, 'index'])->middleware('can:manage-staff')->name('staff.index');
    Route::post('/staff', [StaffController::class, 'store'])->middleware('can:manage-staff')->name('staff.store');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/production', ProductionBoardController::class)->name('production.index');
    Route::resource('clients', ClientController::class)->only(['index', 'store', 'update', 'destroy'])->whereNumber('client')
        ->middlewareFor('index', 'can:viewAny,'.Customer::class)
        ->middlewareFor('store', 'can:create,'.Customer::class)
        ->middlewareFor('update', 'can:update,client')
        ->middlewareFor('destroy', 'can:delete,client');
    Route::post('/orders/{order}/schedule', OrderScheduleController::class)->whereNumber('order')->name('orders.schedule.update');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.workspace.index');
    Route::get('/orders/clients', [OrderWorkspaceController::class, 'clients'])->can('viewAny', Customer::class)->name('orders.workspace.clients');
    Route::post('/orders/workspace', [OrderWorkspaceController::class, 'store'])->name('orders.workspace.store');
    Route::get('/orders/classic', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/create', [OrderCreationController::class, 'create'])->name('orders.create');
    Route::get('/orders/create/customer/{type}', [OrderCreationController::class, 'customer'])->whereIn('type', ['existing', 'new'])->name('orders.creation.customer');
    Route::post('/orders/create/customer', [OrderCreationController::class, 'selectCustomer'])->name('orders.creation.select-customer');
    Route::get('/orders/create/details', [OrderCreationController::class, 'details'])->name('orders.creation.details');
    Route::post('/orders/create/back', [OrderCreationController::class, 'back'])->name('orders.creation.back');
    Route::post('/orders/create/cancel', [OrderCreationController::class, 'cancel'])->name('orders.creation.cancel');
    Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
    Route::get('/balances', BalanceController::class)->name('balances.index');
    Route::get('/exports', [DataExportController::class, 'index'])->middleware('can:export-data')->name('exports.index');
    Route::post('/exports/{type}', [DataExportController::class, 'download'])->whereIn('type', ['clients', 'orders'])->middleware('can:export-data')->name('exports.download');
    Route::post('/orders/{order}/payment-due-date', PaymentDueDateController::class)->whereNumber('order')->name('orders.payment-due-date.update');
    Route::post('/orders/{order}/status', OrderStatusController::class)->whereNumber('order')->name('orders.status.update');
    Route::post('/orders/{order}/items/{item}/production', OrderItemProductionController::class)->scopeBindings()->whereNumber(['order', 'item'])->name('orders.items.production.update');
    Route::get('/orders/{order}/payments', [PaymentController::class, 'index'])->whereNumber('order')->name('orders.payments.index');
    Route::get('/orders/{order}/payments/create', [PaymentController::class, 'create'])->whereNumber('order')->name('orders.payments.create');
    Route::post('/orders/{order}/payments', [PaymentController::class, 'store'])->whereNumber('order')->name('orders.payments.store');
    Route::get('/orders/{order}/payments/{payment}/receipt', [PaymentReceiptController::class, 'show'])->whereNumber(['order', 'payment'])->name('orders.payments.receipt');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
    Route::delete('/orders/{order}', [OrderController::class, 'destroy'])->whereNumber('order')->name('orders.destroy');
});
