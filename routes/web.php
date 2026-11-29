<?php

use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\ReportExportController;
use App\Http\Controllers\Guest\ComplaintController as GuestComplaintController;
use App\Http\Controllers\Guest\FoodController as GuestFoodController;
use App\Http\Controllers\Guest\MemberController as GuestMemberController;
use App\Http\Controllers\Guest\StationController as GuestStationController;
use App\Livewire\Admin\Complaints\Index as ComplaintsIndex;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Employees\Index as EmployeesIndex;
use App\Livewire\Admin\FoodCategories\Index as FoodCategoriesIndex;
use App\Livewire\Admin\FoodProducts\Index as FoodProductsIndex;
use App\Livewire\Admin\LoyaltySettings\Index as LoyaltySettingsIndex;
use App\Livewire\Admin\Members\Index as MembersIndex;
use App\Livewire\Admin\Members\Show as MembersShow;
use App\Livewire\Admin\Orders\Index as OrdersIndex;
use App\Livewire\Admin\Payments\Index as PaymentsIndex;
use App\Livewire\Admin\PlaystationTypes\Index as PlaystationTypesIndex;
use App\Livewire\Admin\RentalPricing\Index as RentalPricingIndex;
use App\Livewire\Admin\RentalTransactions\Index as RentalTransactionsIndex;
use App\Livewire\Admin\Reports\Index as ReportsIndex;
use App\Livewire\Admin\Rewards\Index as RewardsIndex;
use App\Livewire\Admin\Settings\Index as SettingsIndex;
use App\Livewire\Admin\Stations\Index as StationsIndex;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

// ------------------------------------------------------------------ Admin dashboard
Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [AdminAuthController::class, 'showLogin'])->name('login');
        Route::post('login', [AdminAuthController::class, 'login'])->name('login.submit');
    });

    Route::middleware(['auth', 'role:admin'])->group(function () {
        Route::post('logout', [AdminAuthController::class, 'logout'])->name('logout');

        Route::get('/', Dashboard::class)->name('dashboard');
        Route::get('stations', StationsIndex::class)->name('stations');
        Route::get('playstation-types', PlaystationTypesIndex::class)->name('playstation-types');
        Route::get('rental-pricing', RentalPricingIndex::class)->name('rental-pricing');

        Route::get('members', MembersIndex::class)->name('members');
        Route::get('members/{member}', MembersShow::class)->whereNumber('member')->name('members.show');
        Route::get('employees', EmployeesIndex::class)->name('employees');
        Route::get('loyalty-settings', LoyaltySettingsIndex::class)->name('loyalty-settings');
        Route::get('rewards', RewardsIndex::class)->name('rewards');

        Route::get('food-categories', FoodCategoriesIndex::class)->name('food-categories');
        Route::get('food-products', FoodProductsIndex::class)->name('food-products');
        Route::get('orders', OrdersIndex::class)->name('orders');

        Route::get('rental-transactions', RentalTransactionsIndex::class)->name('rental-transactions');
        Route::get('payments', PaymentsIndex::class)->name('payments');
        Route::get('complaints', ComplaintsIndex::class)->name('complaints');

        Route::get('reports', ReportsIndex::class)->name('reports');
        Route::get('reports/export/{kind}', ReportExportController::class)
            ->middleware('throttle:admin-export')->name('reports.export');
        Route::get('settings', SettingsIndex::class)->name('settings');
    });
});

// ------------------------------------------------------------------ Guest QR (JSON)
Route::prefix('guest/api')->group(function () {
    Route::middleware('throttle:guest-read')->group(function () {
        Route::get('station/{token}', [GuestStationController::class, 'show']);
        Route::get('station/{token}/menu', [GuestFoodController::class, 'menu']);
        Route::get('complaint-categories', [GuestComplaintController::class, 'categories']);
    });

    Route::post('station/{token}/members', [GuestMemberController::class, 'store'])
        ->middleware('throttle:guest-register');

    Route::post('station/{token}/complaints', [GuestComplaintController::class, 'store'])
        ->middleware('throttle:guest-complaint');

    Route::get('complaints/{code}', [GuestComplaintController::class, 'show'])
        ->middleware('throttle:guest-complaint-status');

    Route::post('station/{token}/orders', [GuestFoodController::class, 'store'])
        ->middleware('throttle:guest-order');

    Route::get('orders/{code}/status', [GuestFoodController::class, 'status'])
        ->middleware('throttle:guest-order-status');

    Route::post('orders/{code}/cancel', [GuestFoodController::class, 'cancel'])
        ->middleware('throttle:guest-order');
});