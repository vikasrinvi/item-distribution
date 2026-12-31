<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BuilderController;
use App\Http\Controllers\BulkController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CorrectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataController;
use App\Http\Controllers\DispatchController;
use App\Http\Controllers\FindController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\PriceController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\YearController;
use Illuminate\Support\Facades\Route;

Route::post('language/{language}', [AuthController::class, 'language'])->name('language');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'show'])->name('login');
    Route::post('login', [AuthController::class, 'login']);
});

// Every route names the permission it needs. Items are checked again inside the controllers.
Route::middleware(['auth', 'ready', 'daily.backup'])->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('password', [AuthController::class, 'editPassword'])->name('password.edit');
    Route::put('password', [AuthController::class, 'updatePassword'])->name('password.update');
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::get('find', FindController::class)->name('find');
    Route::get('help', HelpController::class)->name('help');
    // The assistant only reads; each of its tools checks what the user may see
    Route::get('assistant/{chat?}', [ChatController::class, 'show'])->name('chat')->whereNumber('chat');
    Route::post('assistant', [ChatController::class, 'ask'])->name('chat.ask')->middleware('throttle:20,1');
    Route::delete('assistant/{chat}', [ChatController::class, 'destroy'])->name('chat.destroy')->whereNumber('chat');
    Route::get('my-entries', [HomeController::class, 'mine'])->name('mine');

    // Donation: many items in one table. Each kind checks its own permissions.
    Route::get('bulk/{kind}', [BulkController::class, 'show'])->name('bulk.show')->whereIn('kind', array_keys(BulkController::KINDS));
    Route::post('bulk/{kind}', [BulkController::class, 'store'])->name('bulk.store')->whereIn('kind', array_keys(BulkController::KINDS));
    Route::redirect('receipts/grid', '/bulk/add');

    // Photos of entries and of names in the lists; the owner decides who may see and change them
    Route::get('photos/{photo}', [PhotoController::class, 'show'])->name('photos.show')->whereNumber('photo');
    Route::post('photos/{type}/{id}', [PhotoController::class, 'store'])->name('photos.store')->whereNumber('id');
    Route::delete('photos/{photo}', [PhotoController::class, 'destroy'])->name('photos.destroy')->whereNumber('photo');

    // Transactions
    Route::get('receipts', [ReceiptController::class, 'index'])->name('receipts.index')->middleware('can:receipts.view');
    Route::get('receipts/create', [ReceiptController::class, 'create'])->name('receipts.create')->middleware('can:receipts.create');
    Route::post('receipts', [ReceiptController::class, 'store'])->name('receipts.store')->middleware('can:receipts.create');
    Route::get('receipts/{receipt}/edit', [ReceiptController::class, 'edit'])->name('receipts.edit')->whereNumber('receipt')->middleware('can:receipts.cancel');
    Route::put('receipts/{receipt}', [ReceiptController::class, 'update'])->name('receipts.update')->whereNumber('receipt')->middleware('can:receipts.cancel');
    Route::get('receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show')->whereNumber('receipt');
    Route::post('receipts/{receipt}/cancel', [ReceiptController::class, 'cancel'])->name('receipts.cancel')->middleware('can:receipts.cancel');

    Route::get('issues', [IssueController::class, 'index'])->name('issues.index')->middleware('can:issues.view');
    Route::middleware('can:issues.create')->group(function () {
        Route::get('issues/create', [IssueController::class, 'create'])->name('issues.create');
        Route::post('issues', [IssueController::class, 'store'])->name('issues.store');
        Route::get('issues/{issue}/edit', [IssueController::class, 'edit'])->name('issues.edit');
        Route::put('issues/{issue}', [IssueController::class, 'update'])->name('issues.update');
    });
    Route::get('issues/{issue}', [IssueController::class, 'show'])->name('issues.show')->whereNumber('issue');
    Route::get('issues/{issue}/gate-pass', [IssueController::class, 'gatePass'])->name('issues.gatepass');
    Route::middleware('can:issues.approve')->group(function () {
        Route::get('issues/{issue}/correct', [IssueController::class, 'correct'])->name('issues.correct');
        Route::put('issues/{issue}/correct', [IssueController::class, 'saveCorrection'])->name('issues.correct.save');
        Route::post('issues/{issue}/approve', [IssueController::class, 'approve'])->name('issues.approve');
        Route::post('issues/{issue}/reject', [IssueController::class, 'reject'])->name('issues.reject');
        Route::post('issues/{issue}/cancel', [IssueController::class, 'cancel'])->name('issues.cancel');
    });

    Route::get('dispatch', [DispatchController::class, 'index'])->name('dispatch.index')->middleware('can:dispatch.view');
    Route::put('dispatch/{issue}', [DispatchController::class, 'update'])->name('dispatch.update')->middleware('can:dispatch.manage');

    Route::get('stock', [StockController::class, 'index'])->name('stock.index')->middleware('can:stock.view');
    Route::get('stock/available', [StockController::class, 'available'])->name('stock.available')->middleware('can:issues.create');
    Route::get('stock/{item}', [StockController::class, 'show'])->name('stock.show')->whereNumber('item')->middleware('can:reports.view');
    Route::get('corrections', [CorrectionController::class, 'index'])->name('corrections.index')->middleware('can:stock.count');
    Route::post('corrections', [CorrectionController::class, 'store'])->name('corrections.store')->middleware('can:stock.count');
    Route::post('corrections/{correction}/{decision}', [CorrectionController::class, 'decide'])->name('corrections.decide')->whereIn('decision', ['approve', 'reject'])->middleware('can:stock.approve');

    // Master data; MasterController knows which permission each list needs
    Route::get('lists/{type}', [MasterController::class, 'index'])->name('masters.index');
    Route::get('lists/{type}/create', [MasterController::class, 'create'])->name('masters.create');
    Route::post('lists/{type}', [MasterController::class, 'store'])->name('masters.store');
    Route::get('lists/{type}/{id}/edit', [MasterController::class, 'edit'])->name('masters.edit')->whereNumber('id');
    Route::put('lists/{type}/{id}', [MasterController::class, 'update'])->name('masters.update')->whereNumber('id');
    Route::post('lists/{type}/merge', [MasterController::class, 'merge'])->name('masters.merge');
    Route::middleware('can:masters.rates')->group(function () {
        Route::get('prices', [PriceController::class, 'index'])->name('prices.index');
        Route::put('prices', [PriceController::class, 'update'])->name('prices.update');
        Route::get('prices/{item}', [PriceController::class, 'show'])->name('prices.show')->whereNumber('item');
        Route::post('prices/{item}', [PriceController::class, 'store'])->name('prices.store')->whereNumber('item');
        Route::put('prices/{item}/{price}', [PriceController::class, 'change'])->name('prices.change');
        Route::delete('prices/{item}/{price}', [PriceController::class, 'destroy'])->name('prices.destroy');
        Route::get('years', [YearController::class, 'index'])->name('years.index');
        Route::post('years/{year}/close', [YearController::class, 'close'])->name('years.close');
        Route::post('years/{year}/reopen', [YearController::class, 'reopen'])->name('years.reopen');
    });

    // Reports
    Route::middleware('can:reports.view')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::get('report-builder', [BuilderController::class, 'show'])->name('builder');
        Route::get('reports/sheet', [ReportController::class, 'sheet'])->name('reports.sheet');
        Route::get('reports/{name?}', [ReportController::class, 'show'])->name('reports');
    });
    Route::middleware('can:reports.build')->group(function () {
        Route::post('report-builder', [BuilderController::class, 'store'])->name('builder.store');
        Route::delete('report-builder/{report}', [BuilderController::class, 'destroy'])->name('builder.destroy');
    });

    // Import, export, backup
    Route::get('data', [DataController::class, 'index'])->name('data.index');
    Route::middleware('can:data.export')->group(function () {
        Route::get('data/export', [DataController::class, 'export'])->name('data.export');
        Route::get('data/export/sheet', [DataController::class, 'sheet'])->name('data.sheet');
    });
    Route::middleware('can:data.import')->group(function () {
        Route::get('data/template/{type}', [DataController::class, 'template'])->name('data.template');
        Route::post('data/upload', [DataController::class, 'upload'])->name('data.upload');
        Route::get('data/import/{batch}', [DataController::class, 'review'])->name('data.review');
        Route::put('data/import/{batch}', [DataController::class, 'change'])->name('data.change');
        Route::post('data/import/{batch}/confirm', [DataController::class, 'confirm'])->name('data.confirm');
        Route::post('data/import/{batch}/discard', [DataController::class, 'discard'])->name('data.discard');
    });
    Route::middleware('can:data.backup')->group(function () {
        Route::post('backup', [DataController::class, 'backup'])->name('backup.make');
        Route::get('backup/{file}', [DataController::class, 'downloadBackup'])->name('backup.download');
    });

    // Administration
    Route::resource('users', UserController::class)->except('show', 'destroy')->middleware('can:users.manage');
    Route::resource('roles', RoleController::class)->except('show', 'destroy')->middleware('can:roles.manage');
    Route::get('activity', [ActivityController::class, 'index'])->name('activity')->middleware('can:activity.view');
    Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit')->middleware('can:settings.manage');
    Route::put('settings', [SettingController::class, 'update'])->name('settings.update')->middleware('can:settings.manage');
});
