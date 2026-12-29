<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\App\Client\Auth\AuthController;
use App\Http\Controllers\Api\App\Client\Cart\CartController;
use App\Http\Controllers\Api\App\Client\Chat\ChatController;
use App\Http\Controllers\Api\App\Client\Order\OrderController;
use App\Http\Controllers\Api\App\Client\Auth\PasswordController;
use App\Http\Controllers\Api\App\Client\Coupon\CouponController;
use App\Http\Controllers\Api\App\Client\Search\SearchController;
use App\Http\Controllers\Api\App\Client\Contact\ContactController;
use App\Http\Controllers\Api\App\Client\Package\PackageController;
use App\Http\Controllers\Api\App\Client\Product\ProductController;
use App\Http\Controllers\Api\App\Client\Profile\ProfileController;
use App\Http\Controllers\Api\App\Client\Product\FavoriteController;
use App\Http\Controllers\Api\App\Client\Location\LocationController;
use App\Http\Controllers\Api\App\Client\Notification\NotificationController;
use App\Http\Controllers\Api\App\Client\Wallet\WalletController;
use App\Http\Controllers\Api\App\Client\DeferredInvoice\DeferredInvoiceController;

Route::middleware(['set_locale', 'user_type', 'agent-token'])->group(function () {
    Route::controller(AuthController::class)->group(function () {
        Route::post('/login', 'login');
        Route::post('/logout', 'logout')->middleware(['auth:api']);
    });

    Route::controller(AuthController::class)->group(function () {
        Route::group(['prefix' => 'auth'], function () {
            Route::post('/login', 'login')->name('login');
            Route::post('/register', 'register')->name('register');
            Route::post('/send', 'resendOtp')->name('resend.Otp');
            Route::post('/verify', 'verify')->name('verify');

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


    Route::controller(ProductController::class)->group(function () {
        Route::get('home', 'home');
        Route::get('products', 'index');
        Route::get('products/filter', 'filter');
        Route::get('{type}/{id}/show', 'show');
        Route::get('{type}/{id}/rates', 'showRates');
    });



    Route::controller(SearchController::class)->group(function () {
        Route::get('search', 'index');
        Route::delete('search/delete-all', 'delete');
        Route::delete('search/{id}', 'deleteOne');
    });

    Route::controller(FavoriteController::class)->prefix('favorites')->group(function () {
        Route::get('', 'index');
        Route::post('', 'store');
        Route::post('/remove-one', 'removeOne');
        Route::delete('', 'destroy');
    });


    Route::controller(CartController::class)->prefix('cart')->group(function () {
        Route::get('', 'index');
        Route::post('', 'handle');
        Route::patch('/{id}', 'update');
        Route::delete('/{id}', 'destroy');
        Route::delete('', 'clear');
    });

    // A guest may only send a contact. The other contact routes need a login.
    Route::apiResource('contacts', ContactController::class)->only('store');

    Route::group(['middleware' => ['auth:api']], function () {
        Route::post('contacts/reply', [ContactController::class, 'reply'])->name('contacts.reply');
        Route::apiResource('contacts', ContactController::class)->except('store');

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
                Route::delete('', 'delete')->name('profile.delete');
            });
        });

        Route::controller(NotificationController::class)->prefix('notifications')->group(function () {
            Route::get('unread-count', 'unReadCount');
            Route::get('', 'index');
            Route::get('{notification}', 'show');
            Route::delete('', 'destroy');
        });
        Route::controller(PackageController::class)->prefix('package')->group(function () {
            Route::get('', 'show')->withoutMiddleware(['auth:api']);
            Route::post('subscribe', 'subscribe');
        });

        Route::controller(LocationController::class)->prefix('locations')->group(function () {
            Route::patch('{id}/set-default', 'setDefault');
        });
        Route::apiResource('locations', LocationController::class);

        Route::controller(WalletController::class)->prefix('wallet')->group(function () {
            Route::get('', 'index');
        });
        Route::apiResource('coupons', CouponController::class)->only('index');


        Route::apiResource('orders', OrderController::class);
        Route::patch('orders/{id}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
        Route::post('orders/{id}/re-order', [OrderController::class, 'reOrder'])->name('orders.reorder');
        Route::post('orders/rate', [OrderController::class, 'rate']);

        Route::controller(ChatController::class)->prefix('chat')->group(function () {
            Route::get('{id}', 'show')->name('chat.show');
            Route::post('', 'store')->name('chat.store');
        });


        Route::controller(DeferredInvoiceController::class)->prefix('deferred-invoices')->group(function () {
            Route::get('', 'index');
            Route::post('', 'store');
            Route::get('summary', 'summary');
            Route::get('upcoming', 'upcoming');
            Route::get('overdue', 'overdue');
            Route::get('{id}', 'show');
            Route::get('{id}/credits', 'credits');
            Route::post('{id}/identify', 'updateIdentify');
            Route::post('{id}/request-extension', 'requestExtension');
            Route::post('credits/{creditId}/pay', 'payCredit');
        });
    });
});
