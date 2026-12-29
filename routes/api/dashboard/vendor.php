<?php

use App\Http\Controllers\Api\Dashboard\Vendor\Auth\AuthController;
use App\Http\Controllers\Api\Dashboard\Vendor\Auth\PasswordController;
use App\Http\Controllers\Api\Dashboard\Vendor\Contact\ContactController;
use App\Http\Controllers\Api\Dashboard\Vendor\DeferredInvoice\DeferredInvoiceController;
use App\Http\Controllers\Api\Dashboard\Vendor\Home\HomeController;
use App\Http\Controllers\Api\Dashboard\Vendor\Notification\NotificationController;
use App\Http\Controllers\Api\Dashboard\Vendor\Offer\OfferController;
use App\Http\Controllers\Api\Dashboard\Vendor\Order\OrderController;
use App\Http\Controllers\Api\Dashboard\Vendor\Order\ReturnController;
use App\Http\Controllers\Api\Dashboard\Vendor\Product\ProductController;
use App\Http\Controllers\Api\Dashboard\Vendor\Product\VariantController;
use App\Http\Controllers\Api\Dashboard\Vendor\Profile\ProfileController;
use App\Http\Controllers\Api\Dashboard\Vendor\UpdateRequest\ProfileUpdateRequestController;
use App\Http\Controllers\Api\Dashboard\Vendor\Wallet\WalletController;
use App\Http\Controllers\Api\Dashboard\Vendor\Wallet\WithdrawalController;
use App\Http\Controllers\Api\General\GeneralController;
use Illuminate\Support\Facades\Route;

Route::middleware(['set_locale', 'user_type'])->group(function () {
    Route::controller(AuthController::class)->group(function () {
        Route::post('/login', 'login');
        Route::post('/logout', 'logout')->middleware(['auth:api']);
    });

    Route::controller(PasswordController::class)->prefix('password')->group(function () {
        Route::post('/reset', 'reset');
        Route::post('/forget', 'forget');
        Route::post('/verify', 'verify');
    });

    Route::group(['middleware' => ['auth:api', 'vendor']], function () {

        Route::controller(ProfileController::class)->group(function () {
            Route::put('password/change', 'updatePassword');
            Route::prefix('profile')->group(function () {
                Route::get('/', 'show');
                Route::get('/permissions', 'getMyPermissions');
                Route::put('/', 'update');
                Route::patch('/language/switch/{locale}', 'updateLocale')
                    ->name('profile.update.locale');
                Route::post('send/otp', 'sendOtp');
                Route::post('update/auth', 'updateAuth');
                Route::patch('notification/switch', 'switchNotification');

                // Location management routes
                Route::get('locations', 'getLocations')->name('profile.locations.index');
                Route::post('location', 'updateOrCreateLocation')->name('profile.location.store');
                Route::patch('location/{location}/set-default', 'setDefaultLocation')->name('profile.location.set-default');
                Route::delete('location/{location}', 'deleteLocation')->name('profile.location.delete');

                // Bank management routes
                Route::get('banks', 'getBanks')->name('profile.banks.index');
                Route::post('bank', 'updateOrCreateBank')->name('profile.bank.store');
                Route::patch('bank/{bank}/set-default', 'setDefaultBank')->name('profile.bank.set-default');
                Route::delete('bank/{bank}', 'deleteBank')->name('profile.bank.delete');

                // Vendor settings routes
                Route::post('categories', 'chooseCategories')->name('profile.categories.choose');
                Route::post('billing-type', 'chooseBillingType')->name('profile.billing-type.choose');
                Route::post('delivery-type', 'chooseDeliveryType')->name('profile.delivery-type.choose');

                // Subscription route
                Route::post('subscribe', 'subscribe')->name('profile.subscribe');
            });
        });

        Route::get('notifications/unread-count', [NotificationController::class, 'unReadCount']);
        Route::apiResource('notifications', NotificationController::class);

        Route::post('contacts/reply', [ContactController::class, 'reply'])->name('contacts.reply');
        Route::apiResource('contacts', ContactController::class);

        Route::controller(GeneralController::class)->group(function () {
            Route::get('features', 'features');
            Route::get('features/{feature}', 'feature');
            Route::get('features/{feature}/values', 'values');
        });

        Route::middleware(['subscription', 'product_owner'])->group(function () {
            Route::controller(ProductController::class)->group(function () {
                Route::patch('products/{product}/toggle-active', 'toggleActive')->name('products.toggle-active');
                Route::patch('products/{product}/toggle-return', 'toggleReturn')->name('products.toggle-return');
                Route::patch('products/{product}/toggle-exchange', 'toggleExchange')->name('products.toggle-exchange');
                Route::patch('products/{product}/toggle-recommended', 'toggleRecommended')->name('products.toggle-recommended');
                Route::post('products/{product}/price', 'price')->name('products.price');
                Route::post('products/{product}/offer', 'offer')->name('products.offer');
                Route::patch('products/{product}/offer/{offer}/deactive', 'deactiveOffer')->name('products.offer-deactive');
                Route::post('products/{product}/inventory', 'inventory')->name('products.inventory');
                Route::get('products/{product}/ratings', 'rates')->name('products.ratings');
                Route::get('products/statistics/{product}', 'productStatistics')->name('products.statistics');
                Route::get('products/without-pagination', 'getWithoutPagination');

                Route::get('products/{model}/{id}/get-prices', 'getPrices');
                Route::get('products/{model}/{id}/get-offers', 'getOffers');
                Route::get('products/{model}/{id}/get-inventories', 'getInventories');
                Route::get('products/{model}/{id}/get-inventory-movements', 'getInventoryMovements');
                Route::apiResource('products', ProductController::class);
            });

            Route::prefix('products/{product}')->controller(VariantController::class)->group(function () {
                Route::get('/variants', 'index')->name('variants.index');
                Route::post('/variants', 'store')->name('variants.store');
                Route::get('/variants/{variant}', 'show')->name('variants.show');
                Route::put('/variants/{variant}', 'update')->name('variants.update');
                Route::delete('/variants/{variant}', 'destroy')->name('variants.destroy');

                Route::patch('/variants/{variant}/toggle-active', 'toggleActive')->name('variants.toggle-active');

                Route::post('/variants/{variant}/price', 'price')->name('variants.price');
                Route::post('/variants/{variant}/offer', 'offer')->name('variants.offer');
                Route::post('/variants/{variant}/inventory', 'inventory')->name('variants.inventory');
            });
        });


        Route::apiResource('withdrawals', WithdrawalController::class);
        Route::apiResource('wallet', WalletController::class);
        Route::get('orders/without-pagination', [OrderController::class, 'all'])->name('orders.all');
        Route::patch('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
        Route::patch('orders/{order}/process', [OrderController::class, 'process'])->name('orders.process');
        Route::patch('orders/{order}/deliver', [OrderController::class, 'deliver'])->name('orders.deliver');
        Route::apiResource('orders', OrderController::class);
        Route::get('returns/without-pagination', [ReturnController::class, 'all']);
        Route::apiResource('returns', ReturnController::class);

        Route::controller(ProfileUpdateRequestController::class)
            ->prefix('profile-update-requests')->group(function () {
                Route::get('', 'index')->name('profile-update-requests.index');
                Route::post('', 'store')->name('profile-update-requests.store');
                Route::get('{id}', 'show')->name('profile-update-requests.show');
                Route::delete('{id}', 'destroy')->name('profile-update-requests.destroy');
            });

        Route::controller(OfferController::class)->prefix('offers')->group(function () {
            Route::get('', 'index')->name('offers.index');
            Route::get('statistics', 'statistics')->name('offers.statistics');
            Route::get('{id}', 'show')->name('offers.show');
            Route::post('{id}/toggle-active', 'toggleActive')->name('offers.toggle-active');
            Route::post('{id}/deactivate', 'deactivate')->name('offers.deactivate');
        });

        Route::controller(HomeController::class)->prefix('home')->group(function () {
            Route::get('navbar', 'navbar');
            Route::get('new-orders', 'newOrders');
            Route::get('best-selling', 'bestSelling');
            Route::get('rate', 'rate');
            Route::get('transactions', 'transactions');
            Route::get('cash-flow', 'cashFlow');
        });

        Route::controller(DeferredInvoiceController::class)->prefix('deferred-invoices')->group(function () {
            Route::get('', 'index')->name('deferred-invoices.index');
            Route::get('{id}', 'show')->name('deferred-invoices.show');
            Route::get('{id}/credits', 'credits')->name('deferred-invoices.credits');
            Route::post('{id}/add-credit', 'addCredit')->name('deferred-invoices.add-credit');
            Route::patch('credits/{creditId}/toggle-active', 'toggleActive')->name('deferred-invoices.credits.toggle-active');
        });
    });
});
