<?php

use App\Http\Controllers\Api\V1\Admin\FoodCategoryController;
use App\Http\Controllers\Api\V1\Admin\FoodOrderController as AdminFoodOrderController;
use App\Http\Controllers\Api\V1\Admin\FoodProductController;
use App\Http\Controllers\Api\V1\Admin\MemberController as AdminMemberController;
use App\Http\Controllers\Api\V1\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Api\V1\Admin\PlaystationTypeController;
use App\Http\Controllers\Api\V1\Admin\PointSettingController;
use App\Http\Controllers\Api\V1\Admin\RewardController as AdminRewardController;
use App\Http\Controllers\Api\V1\Admin\StationController as AdminStationController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ComplaintController;
use App\Http\Controllers\Api\V1\FoodOrderController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\RentalController;
use App\Http\Controllers\Api\V1\RewardController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\SessionMemberController;
use App\Http\Controllers\Api\V1\StationController;
use App\Http\Controllers\Webhook\MidtransController;
use Illuminate\Support\Facades\Route;

// Webhook Midtrans: tanpa auth, diamankan oleh verifikasi signature.
Route::post('webhooks/midtrans', MidtransController::class)->middleware('throttle:webhook');

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        // Kasir dan admin
        Route::middleware('role:cashier,admin')->group(function () {
            Route::get('stations', [StationController::class, 'index']);
            Route::get('stations/{station}', [StationController::class, 'show']);

            Route::post('rentals', [RentalController::class, 'store'])->middleware('throttle:staff-write');
            Route::get('rentals/{rental}', [RentalController::class, 'show']);
            Route::post('rentals/{rental}/pay-cash', [RentalController::class, 'payCash'])->middleware('throttle:staff-write');
            Route::post('rentals/{rental}/pay-qris', [RentalController::class, 'payQris'])->middleware('throttle:staff-sensitive');
            Route::get('rentals/{rental}/payment-status', [RentalController::class, 'paymentStatus'])->middleware('throttle:staff-poll');
            Route::post('rentals/{rental}/cancel-qris', [RentalController::class, 'cancelQris'])->middleware('throttle:staff-sensitive');
            Route::post('rentals/{rental}/cancel', [RentalController::class, 'cancel']);

            Route::get('sessions', [SessionController::class, 'index']);
            Route::get('sessions/{session}', [SessionController::class, 'show']);
            Route::get('sessions/{session}/history', [SessionController::class, 'history']);
            Route::post('sessions/{session}/extend', [SessionController::class, 'extend'])->middleware('throttle:staff-write');
            Route::post('sessions/{session}/end', [SessionController::class, 'end']);
            Route::patch('sessions/{session}/member', SessionMemberController::class)->middleware('throttle:staff-write');

            Route::get('members', [MemberController::class, 'index']);
            Route::post('members', [MemberController::class, 'store'])->middleware('throttle:staff-sensitive');
            Route::get('members/{member}', [MemberController::class, 'show']);
            Route::get('members/{member}/points', [MemberController::class, 'points']);
            Route::get('members/{member}/redemptions', [MemberController::class, 'redemptions']);
            Route::post('members/{member}/redeem', [MemberController::class, 'redeem'])->middleware('throttle:staff-sensitive');

            Route::get('rewards', [RewardController::class, 'index']);

            Route::get('complaints', [ComplaintController::class, 'index']);
            Route::get('complaints/{complaint}', [ComplaintController::class, 'show']);
            Route::patch('complaints/{complaint}/status', [ComplaintController::class, 'updateStatus'])->middleware('throttle:staff-write');

            // Antrean pesanan F&B: hanya yang sudah dibayar.
            Route::get('food-orders', [FoodOrderController::class, 'index']);
            Route::get('food-orders/{foodOrder}', [FoodOrderController::class, 'show']);
            Route::patch('food-orders/{foodOrder}/status', [FoodOrderController::class, 'updateStatus'])->middleware('throttle:staff-write');

            // Notifikasi (polling fallback dan riwayat)
            Route::get('notifications', [NotificationController::class, 'index'])->middleware('throttle:staff-poll');
            Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->middleware('throttle:staff-poll');
            Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->middleware('throttle:staff-write');
            Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->middleware('throttle:staff-write');
        });

        // Admin saja
        Route::prefix('admin')->middleware('role:admin')->group(function () {
            Route::get('playstation-types', [PlaystationTypeController::class, 'index']);
            Route::post('playstation-types', [PlaystationTypeController::class, 'store']);
            Route::patch('playstation-types/{playstationType}', [PlaystationTypeController::class, 'update']);
            Route::get('playstation-types/{playstationType}/prices', [PlaystationTypeController::class, 'prices']);
            Route::post('playstation-types/{playstationType}/prices', [PlaystationTypeController::class, 'storePrice']);

            Route::get('stations', [AdminStationController::class, 'index']);
            Route::post('stations', [AdminStationController::class, 'store']);
            Route::get('stations/{station}', [AdminStationController::class, 'show']);
            Route::patch('stations/{station}', [AdminStationController::class, 'update']);
            Route::delete('stations/{station}', [AdminStationController::class, 'destroy']);
            Route::post('stations/{station}/regenerate-qr', [AdminStationController::class, 'regenerateQr']);
            Route::get('stations/{station}/qr', [AdminStationController::class, 'qr']);

            Route::patch('members/{member}', [AdminMemberController::class, 'update']);
            Route::post('members/{member}/adjust-points', [AdminMemberController::class, 'adjustPoints']);

            Route::get('point-settings', [PointSettingController::class, 'index']);
            Route::put('point-settings/{playstationType}', [PointSettingController::class, 'update']);

            Route::get('rewards', [AdminRewardController::class, 'index']);
            Route::post('rewards', [AdminRewardController::class, 'store']);
            Route::patch('rewards/{reward}', [AdminRewardController::class, 'update']);

            Route::get('food-categories', [FoodCategoryController::class, 'index']);
            Route::post('food-categories', [FoodCategoryController::class, 'store']);
            Route::patch('food-categories/{foodCategory}', [FoodCategoryController::class, 'update']);
            Route::delete('food-categories/{foodCategory}', [FoodCategoryController::class, 'destroy']);

            Route::get('food-products', [FoodProductController::class, 'index']);
            Route::post('food-products', [FoodProductController::class, 'store']);
            Route::match(['post', 'patch'], 'food-products/{foodProduct}', [FoodProductController::class, 'update']);
            Route::delete('food-products/{foodProduct}', [FoodProductController::class, 'destroy']);

            Route::get('food-orders', [AdminFoodOrderController::class, 'index']);
            Route::get('food-orders/{foodOrder}', [AdminFoodOrderController::class, 'show']);

            Route::post('notifications', [AdminNotificationController::class, 'store'])->middleware('throttle:staff-write');
        });
    });
});