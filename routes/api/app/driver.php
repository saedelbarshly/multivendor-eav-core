<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\App\Driver\Auth\AuthController;
use App\Http\Controllers\Api\App\Driver\Cash\CashController;
use App\Http\Controllers\Api\App\Driver\Chat\ChatController;
use App\Http\Controllers\Api\App\Driver\Order\OrderController;
use App\Http\Controllers\Api\App\Driver\Order\ReturnController;
use App\Http\Controllers\Api\App\Driver\Auth\PasswordController;
use App\Http\Controllers\Api\App\Driver\Contact\ContactController;
use App\Http\Controllers\Api\App\Driver\Profile\ProfileController;
use App\Http\Controllers\Api\App\Driver\Location\LocationController;
use App\Http\Controllers\Api\App\Driver\Notification\NotificationController;
use App\Http\Controllers\Api\App\Driver\Wallet\WalletController;
use App\Http\Controllers\Api\App\Driver\Wallet\WithdrawalController;

Route::middleware(['set_locale', 'user_type', 'agent-token'])->group(function () {

    Route::controller(AuthController::class)->group(function () {
        Route::group(['prefix' => 'auth'], function () {
            Route::post('/login', 'login')->name('login');
            Route::post('/register/credentials', 'credentials')->name('register');
            Route::post('/register/document', 'document')->name('register.document');
            Route::post('/register/send-otp', 'resendOtp')->name('resend.Otp');
            Route::post('/register/verify', 'verify')->name('verify');

            Route::group(['middleware' => ['auth:api']], function () {
                Route::post('logout', 'logout')->name('logout');
                Route::post('/token/refresh', 'refreshToken')->name('refresh.token');
            });
        });
    });

    Route::controller(PasswordController::class)->prefix('password')->group(function () {
        Route::post('/reset', 'reset')->name('reset');
        Route::post('/forget', 'forget')->name('forget');
        Route::post('/verify', 'verify')->name('password.verify');
    });

    Route::group(['middleware' => ['auth:api']], function () {
        Route::controller(ProfileController::class)->group(function () {
            Route::put('password/change', 'updatePassword')->name('profile.update.password');
            Route::prefix('profile')->group(function () {
                Route::get('/', 'show')->name('profile.show');
                Route::put('/', 'update')->name('profile.update');
                Route::patch('/language/switch/{locale}', 'updateLocale')
                    // ->whereIn('locale', config('translatable.locales'))
                    ->name('profile.update.locale');
                Route::post('send/otp', 'sendOtp')->name('profile.send.otp');
                Route::post('update/auth', 'updateAuth')->name('profile.update.auth');
                Route::patch('notification/switch', 'switchNotification')->name('profile.notification.switch');
                Route::post('location', 'updateOrCreateLocation')->name('profile.location.update-or-create');
                Route::post('bank', 'updateOrCreateBank')->name('profile.bank.update-or-create');
                Route::put('document', 'updateDocument')->name('profile.document.update');
                Route::delete('', 'delete')->name('profile.delete');
            });
        });

        Route::controller(NotificationController::class)->prefix('notifications')->group(function () {
            Route::get('unread-count', 'unReadCount');
            Route::get('', 'index');
            Route::get('{notification}', 'show');
            Route::delete('', 'destroy');
        });

        Route::controller(LocationController::class)->prefix('locations')->group(function () {
            Route::patch('{id}/set-default', 'setDefault');
        });
        Route::apiResource('locations', LocationController::class);

        Route::controller(WalletController::class)->prefix('wallet')->group(function () {
            Route::get('', 'index');
        });

        Route::get('cash', [CashController::class, 'index'])->name('cash.index');

        Route::controller(WithdrawalController::class)->prefix('withdrawals')->group(function () {
            Route::get('', 'index')->name('withdrawals.index');
            Route::post('', 'store')->name('withdrawals.store');
            Route::get('{id}', 'show')->name('withdrawals.show');
        });

        Route::post('contacts/reply', [ContactController::class, 'reply'])->name('contacts.reply');
        Route::apiResource('contacts', ContactController::class);

        Route::apiResource('orders', OrderController::class);
        Route::get('my-orders', [OrderController::class, 'myOrder'])->name('orders.my.history');
        Route::get('orders/active/current', [OrderController::class, 'myActiveOrder'])->name('orders.active');
        Route::patch('orders/{id}', [OrderController::class, 'update'])->name('orders.update.status');
        Route::patch('orders/{id}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
        Route::post('orders/{id}/re-order', [OrderController::class, 'reOrder'])->name('orders.reorder');
        Route::post('orders/rate', [OrderController::class, 'rate']);

        Route::controller(ChatController::class)->prefix('chat')->group(function () {
            Route::get('{id}', 'show')->name('chat.show');
            Route::post('', 'store')->name('chat.store');
        });
    });
});
