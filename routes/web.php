<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryDocumentController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PhysicalInventoryController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalesController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

Route::get('/ping', function () {
    return response('OK', 200);
});

Route::get('/pos-manifest.webmanifest', [PwaController::class, 'manifest'])->name('pos.manifest');
Route::get('/sw.js', [PwaController::class, 'serviceWorker'])->name('pos.serviceWorker');
Route::get('/pos-service-worker.js', [PwaController::class, 'serviceWorker']);

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::middleware('role:pos,sales')->prefix('pos')->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('pos.index');
        Route::post('/checkout', [PosController::class, 'checkout'])->name('pos.checkout');
        Route::get('/register/status', [RegisterController::class, 'status'])->name('pos.register.status');
        Route::post('/register/open', [RegisterController::class, 'open'])->name('pos.register.open');
        Route::post('/register/close', [RegisterController::class, 'close'])->name('pos.register.close');
        Route::get('/products/feed', [PosController::class, 'productsFeed'])->name('pos.products.feed');
        Route::get('/reports/daily/{mode}', [ReportController::class, 'daily'])
            ->where('mode', 'stream|download')->name('pos.report.daily');
        Route::get('/reports/receipt/{sale}/{mode}', [ReportController::class, 'receipt'])
            ->where('mode', 'stream|download')->name('pos.report.receipt');
    });

    Route::middleware('role:inventory')->prefix('inventory')->group(function () {
        Route::get('/', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/physical', [PhysicalInventoryController::class, 'index'])->name('inventory.physical.index');
        Route::post('/physical/apply-all', [PhysicalInventoryController::class, 'applyAll'])->name('inventory.physical.apply-all');
        Route::post('/physical/{product}/apply', [PhysicalInventoryController::class, 'apply'])
            ->whereNumber('product')->name('inventory.physical.apply');
        Route::get('/physical/{product}/history', [PhysicalInventoryController::class, 'history'])
            ->whereNumber('product')->name('inventory.physical.history');

        Route::get('/receipts', [InventoryDocumentController::class, 'index'])
            ->defaults('type', 'receipt')->name('inventory.receipts.index');
        Route::get('/receipts/create', [InventoryDocumentController::class, 'create'])
            ->defaults('type', 'receipt')->name('inventory.receipts.create');
        Route::post('/receipts', [InventoryDocumentController::class, 'store'])
            ->defaults('type', 'receipt')->name('inventory.receipts.store');
        Route::get('/receipts/{document}', [InventoryDocumentController::class, 'show'])
            ->defaults('type', 'receipt')->whereNumber('document')->name('inventory.receipts.show');
        Route::put('/receipts/{document}', [InventoryDocumentController::class, 'update'])
            ->defaults('type', 'receipt')->whereNumber('document')->name('inventory.receipts.update');

        Route::get('/deliveries', [InventoryDocumentController::class, 'index'])
            ->defaults('type', 'delivery')->name('inventory.deliveries.index');
        Route::get('/deliveries/create', [InventoryDocumentController::class, 'create'])
            ->defaults('type', 'delivery')->name('inventory.deliveries.create');
        Route::post('/deliveries', [InventoryDocumentController::class, 'store'])
            ->defaults('type', 'delivery')->name('inventory.deliveries.store');
        Route::get('/deliveries/{document}', [InventoryDocumentController::class, 'show'])
            ->defaults('type', 'delivery')->whereNumber('document')->name('inventory.deliveries.show');
        Route::put('/deliveries/{document}', [InventoryDocumentController::class, 'update'])
            ->defaults('type', 'delivery')->whereNumber('document')->name('inventory.deliveries.update');

        Route::get('/products/list', [InventoryController::class, 'list'])->name('inventory.products.list');
        Route::get('/products/import/template', [InventoryController::class, 'importTemplate'])->name('inventory.products.import.template');
        Route::post('/products/import', [InventoryController::class, 'import'])->name('inventory.products.import');
        Route::post('/products', [InventoryController::class, 'store'])->name('inventory.products.store');
        Route::put('/products/{product}', [InventoryController::class, 'update'])->name('inventory.products.update');
        Route::patch('/products/{product}/stock', [InventoryController::class, 'restock'])->name('inventory.products.restock');
        Route::delete('/products/{product}', [InventoryController::class, 'destroy'])->name('inventory.products.destroy');
        Route::get('/reports/stock/{mode}', [ReportController::class, 'stock'])
            ->where('mode', 'stream|download')->name('inventory.report.stock');
    });

    Route::middleware('role:sales,pos')->prefix('sales')->group(function () {
        Route::get('/', [SalesController::class, 'index'])->name('sales.index');
        Route::get('/reports/transactions/{mode}', [ReportController::class, 'transactions'])
            ->where('mode', 'stream|download|print')->name('sales.report.transactions');
        Route::get('/reports/daily/{mode}', [ReportController::class, 'dailySales'])
            ->where('mode', 'stream|download|print')->name('sales.report.daily');
        Route::get('/reports/receipt/{sale}/{mode}', [ReportController::class, 'receipt'])
            ->where('mode', 'stream|download|print')->name('sales.report.receipt');
        Route::get('/{sale}', [SalesController::class, 'show'])->name('sales.show');
    });

    Route::middleware('role:sales,pos')->prefix('orders')->group(function () {
        Route::get('/', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/data', [OrderController::class, 'orders'])->name('orders.data');
        Route::post('/refunds', [OrderController::class, 'refund'])->name('orders.refund');
    });

    Route::middleware('role:inventory,sales')->prefix('expenses')->group(function () {
        Route::get('/', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('/', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::delete('/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
    });
});
