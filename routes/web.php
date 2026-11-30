<?php

use App\Http\Controllers\SaleController;
use App\Livewire\Pages\Branches\BranchList;
use App\Livewire\Pages\Customers\CustomerList;
use App\Livewire\Pages\Customers\CustomerView;
use App\Livewire\Pages\Dashboard;
use App\Livewire\Pages\Medicines\ManufacturerList;
use App\Livewire\Pages\Medicines\MedicineCreate;
use App\Livewire\Pages\Medicines\MedicineEdit;
use App\Livewire\Pages\Medicines\MedicineFormList;
use App\Livewire\Pages\Medicines\MedicineList;
use App\Livewire\Pages\Medicines\MedicineView;
use App\Livewire\Pages\Medicines\TaxList;
use App\Livewire\Pages\Purchase\PurchaseCreate;
use App\Livewire\Pages\Purchase\PurchaseEdit;
use App\Livewire\Pages\Purchase\PurchaseList;
use App\Livewire\Pages\Purchase\PurchaseView;
use App\Livewire\Pages\Roles\PermissionList;
use App\Livewire\Pages\Roles\RoleList;
use App\Livewire\Pages\Sales\PosTerminal;
use App\Livewire\Pages\Sales\SaleList;
use App\Livewire\Pages\Sales\SaleView;
use App\Livewire\Pages\Settings\SiteSettings;
use App\Livewire\Pages\Supplier\SupplierList;
use App\Livewire\Pages\Users\UserList;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;

require __DIR__.'/auth.php';

Route::get('/', fn () => redirect()->route('login'));

Route::middleware(['auth', 'verified'])->group(function () {

    // 🧭 Dashboard
    Route::get('dashboard', Dashboard::class)
        // ->middleware('can:view dashboard')
        ->name('dashboard');

    // 👤 Profile
    Route::view('profile', 'pages.profile')
        ->name('profile');

    // 👥 User Management
    Route::prefix('users')->group(function () {
        Route::get('/', UserList::class)
            ->middleware('can:manage-users')
            ->name('users');
    });

    // 🧩 Role & Permission Management
    Route::prefix('roles')->group(function () {
        Route::get('/', RoleList::class)
            ->middleware('can:manage-roles-permission')
            ->name('roles');
    });

    Route::prefix('permissions')->group(function () {
        Route::get('/', PermissionList::class)
            ->middleware('can:manage-roles-permission')
            ->name('permissions');
    });

    // ⚙️ Settings
    Route::prefix('settings')->group(function () {
        Route::get('/site', SiteSettings::class)
            ->middleware('can:manage-settings')
            ->name('settings.site');
    });

    // 🏬 Branches
    Route::prefix('branches')->group(function () {
        Route::get('/', BranchList::class)
            ->middleware('can:manage-branches')
            ->name('branches');
    });

    // 🤝 Customers
    Route::prefix('customers')->group(function () {
        Route::get('/', CustomerList::class)
            ->middleware('can:manage-customers')
            ->name('customers');

        Route::get('/view/{customer}', CustomerView::class)
            ->middleware('can:manage-customers')
            ->name('customers.view');
    });

    // 🛒 POS & Sales
    Route::get('/pos', PosTerminal::class)
        ->middleware('can:manage-pos')
        ->name('pos');

    Route::prefix('sales')->group(function () {
        Route::get('/', SaleList::class)
            ->middleware('can:manage-sales')
            ->name('sales');
        Route::get('/{sale}/receipt', [SaleController::class, 'receipt'])
            ->middleware('can:print-receipts')
            ->name('sales.receipt');
        Route::get('/view/{sale}', SaleView::class)
            ->middleware('can:manage-sales')
            ->name('sales.view');
    });

    // 💊 Medicines
    Route::prefix('medicines')->group(function () {

        // Medicine core routes
        Route::get('/list', MedicineList::class)->middleware('can:manage-medicines')->name('medicines.list');
        Route::get('/create', MedicineCreate::class)->middleware('can:manage-medicines')->name('medicines.create');
        Route::get('/edit/{medicine}', MedicineEdit::class)->middleware('can:manage-medicines')->name('medicines.edit');
        Route::get('/view/{medicine}', MedicineView::class)->middleware('can:manage-medicines')->name('medicines.view');

        // Medicine submodules
        Route::get('/manufacturers', ManufacturerList::class)->middleware('can:manage-manufacturers')->name('medicines.manufacturers');
        Route::get('/forms', MedicineFormList::class)->middleware('can:manage-settings')->name('medicines.forms');
        Route::get('/taxes', TaxList::class)->middleware('can:manage-settings')->name('medicines.taxes');
        Route::get('/suppliers', SupplierList::class)->middleware('can:manage-suppliers')->name('medicines.suppliers');

        // Purchases
        Route::prefix('purchases')->middleware('can:manage-purchases')->group(function () {
            Route::get('/list', PurchaseList::class)->name('medicines.purchases.list');
            Route::get('/create', PurchaseCreate::class)->name('medicines.purchases.create');
            Route::get('/view/{purchase}', PurchaseView::class)->name('medicines.purchases.view');
            Route::get('/edit/{purchase}', PurchaseEdit::class)->name('medicines.purchases.edit');
        });
    });
});

Route::get('/lang/{locale}', function ($locale) {
    Session::put('locale', $locale);

    return redirect()->back();
});
