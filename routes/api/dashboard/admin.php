<?php

use App\Http\Controllers\Api\Dashboard\Admin\Auditing\AuditingController;
use App\Http\Controllers\Api\Dashboard\Admin\Auth\AuthController;
use App\Http\Controllers\Api\Dashboard\Admin\Auth\PasswordController;
use App\Http\Controllers\Api\Dashboard\Admin\Brand\BrandController;
use App\Http\Controllers\Api\Dashboard\Admin\Category\CategoryController;
use App\Http\Controllers\Api\Dashboard\Admin\City\CityController;
use App\Http\Controllers\Api\Dashboard\Admin\Contact\ContactController;
use App\Http\Controllers\Api\Dashboard\Admin\Country\CountryController;
use App\Http\Controllers\Api\Dashboard\Admin\Coupon\CouponController;
use App\Http\Controllers\Api\Dashboard\Admin\DeferredInvoice\DeferredInvoiceController;
use App\Http\Controllers\Api\Dashboard\Admin\DriverCash\DriverCashController;
use App\Http\Controllers\Api\Dashboard\Admin\Faq\FaqController;
use App\Http\Controllers\Api\Dashboard\Admin\Feature\FeatureController;
use App\Http\Controllers\Api\Dashboard\Admin\Home\HomeController;
use App\Http\Controllers\Api\Dashboard\Admin\Notification\NotificationController;
use App\Http\Controllers\Api\Dashboard\Admin\Notification\SentNotificationController;
use App\Http\Controllers\Api\Dashboard\Admin\Offer\OfferController;
use App\Http\Controllers\Api\Dashboard\Admin\Order\OrderController;
use App\Http\Controllers\Api\Dashboard\Admin\Order\ReturnController;
use App\Http\Controllers\Api\Dashboard\Admin\Subscriptions\SubscriptionsController;
use App\Http\Controllers\Api\Dashboard\Admin\Page\PageController;
use App\Http\Controllers\Api\Dashboard\Admin\Payment\PaymentController;
use App\Http\Controllers\Api\Dashboard\Admin\Permission\PermissionController;
use App\Http\Controllers\Api\Dashboard\Admin\Product\ProductController;
use App\Http\Controllers\Api\Dashboard\Admin\Product\VariantController;
use App\Http\Controllers\Api\Dashboard\Admin\Profile\ProfileController;
use App\Http\Controllers\Api\Dashboard\Admin\Rate\RatingController;
use App\Http\Controllers\Api\Dashboard\Admin\Role\RoleController;
use App\Http\Controllers\Api\Dashboard\Admin\Setting\SettingController;
use App\Http\Controllers\Api\Dashboard\Admin\Slider\SliderController;
use App\Http\Controllers\Api\Dashboard\Admin\User\ClientController;
use App\Http\Controllers\Api\Dashboard\Admin\User\DriverController;
use App\Http\Controllers\Api\Dashboard\Admin\User\ProfileUpdateRequestController;
use App\Http\Controllers\Api\Dashboard\Admin\User\SupervisorController;
use App\Http\Controllers\Api\Dashboard\Admin\User\VendorController;
use App\Http\Controllers\Api\Dashboard\Admin\Wallet\WalletController;
use App\Http\Controllers\Api\Dashboard\Admin\Wallet\WithdrawalController;
use App\Http\Controllers\Api\General\ExcelController;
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

    // A supervisor needs the permission with the name of the route. Routes without a
    // name are open to every supervisor, unless they ask for a permission themselves.
    Route::group(['middleware' => ['auth:api', 'admin', 'permission', 'route_user_type']], function () {
        Route::controller(ProfileController::class)->group(function () {
            Route::put('password/change', 'updatePassword');
            Route::prefix('profile')->group(function () {
                Route::get('/', 'show');
                Route::get('/permissions', 'getMyPermissions');
                Route::put('/', 'update');
                Route::patch('/language/switch/{locale}', 'updateLocale');
                Route::post('send/otp', 'sendOtp');
                Route::post('update/auth', 'updateAuth');
                Route::patch('notification/switch', 'switchNotification');
            });
        });

        Route::get('notifications/unread-count', [NotificationController::class, 'unReadCount']);
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications', [NotificationController::class, 'store']);
        Route::delete('notifications', [NotificationController::class, 'destroy']);

        Route::get('sender-notifications/users', [SentNotificationController::class, 'users'])->middleware('permission:sender-notifications.store');
        Route::apiResource('sender-notifications', SentNotificationController::class);


        Route::get('countries/list', [CountryController::class, 'getWithoutPagination']);
        Route::patch('countries/{country}/toggle-active', [CountryController::class, 'toggleActive'])->name('countries.toggle-active');
        Route::apiResource('countries', CountryController::class);

        Route::get('cities/list', [CityController::class, 'getWithoutPagination']);
        Route::patch('cities/{city}/toggle-active', [CityController::class, 'toggleActive'])->name('cities.toggle-active');
        Route::apiResource('cities', CityController::class);

        Route::get('pages/list', [PageController::class, 'getWithoutPagination']);
        Route::patch('pages/{page}/toggle-active', [PageController::class, 'toggleActive'])->name('pages.toggle-active');
        Route::apiResource('pages', PageController::class)->only('index','show','update');

        Route::get('faqs/list', [FaqController::class, 'getWithoutPagination']);
        Route::patch('faqs/{faq}/toggle-active', [FaqController::class, 'toggleActive'])->name('faqs.toggle-active');
        Route::apiResource('faqs', FaqController::class);

        Route::patch('sliders/{slider}/toggle-active', [SliderController::class, 'toggleActive'])->name('sliders.toggle-active');
        Route::apiResource('sliders', SliderController::class);

        Route::apiResource('settings', SettingController::class)->only(['index', 'store']);

        Route::patch('categories/{category}/toggle-active', [CategoryController::class, 'toggleActive'])->name('categories.toggle-active');
        Route::patch('categories/{category}/toggle-returnable', [CategoryController::class, 'toggleReturnable'])->name('categories.toggle-returnable');
        Route::patch('categories/{category}/toggle-taxable', [CategoryController::class, 'toggleTaxable'])->name('categories.toggle-taxable');
        Route::get('categories/list', [CategoryController::class, 'getWithoutPagination']);
        Route::apiResource('categories', CategoryController::class);

        Route::patch('brands/{brand}/toggle-active', [BrandController::class, 'toggleActive'])->name('brands.toggle-active');
        Route::get('brands/list', [BrandController::class, 'getWithoutPagination']);
        Route::apiResource('brands', BrandController::class);

        Route::patch('supervisors/{supervisor}/toggle/{field}', [SupervisorController::class, 'toggle'])->name('supervisors.toggle');
        Route::apiResource('supervisors', SupervisorController::class);

        Route::get('vendors/all', [VendorController::class, 'all'])->name('vendors.all');
        Route::patch('vendors/{vendor}/toggle/{field}', [VendorController::class, 'toggle'])->name('vendors.toggle');
        Route::get('vendors/{vendor}/statistics', [VendorController::class, 'statistics'])->name('vendors.statistics');
        Route::get('vendors/{vendor}/subcategories', [VendorController::class, 'subcategories'])->name('vendors.subcategories');
        Route::put('vendors/{vendor}/profile', [VendorController::class, 'updateProfile'])->name('vendors.update-profile');
        Route::apiResource('vendors', VendorController::class);

        Route::patch('clients/{client}/toggle/{field}', [ClientController::class, 'toggle'])->name('clients.toggle');
        Route::apiResource('clients', ClientController::class);

        Route::post('drivers/{driver}/accept', [DriverController::class, 'accept'])->name('drivers.accept');
        Route::post('drivers/{driver}/reject', [DriverController::class, 'reject'])->name('drivers.reject');
        Route::patch('drivers/{driver}/toggle/{field}', [DriverController::class, 'toggle'])->name('drivers.toggle');
        Route::get('drivers/{driver}/statistics', [DriverController::class, 'statistics'])->name('drivers.statistics');
        Route::apiResource('drivers', DriverController::class);

        Route::get('roles/list', [RoleController::class, 'list']);
        Route::apiResource('roles', RoleController::class);
        Route::get('permissions/list', [PermissionController::class, 'list']);
        Route::get('permissions/sidebar', [PermissionController::class, 'sideBarPermissions']);
        Route::apiResource('permissions', PermissionController::class);

        Route::post('contacts/reply', [ContactController::class, 'reply'])->name('contacts.reply');
        Route::delete('contacts/{id}/force-delete', [ContactController::class, 'forceDelete'])->name('contacts.force-delete');
        Route::patch('contacts/{id}/update-status', [ContactController::class, 'updateStatus'])->name('contacts.update-status');
        Route::patch('contacts/{id}/update-priority', [ContactController::class, 'updatePriority'])->name('contacts.update-priority');
        Route::apiResource('contacts', ContactController::class);

        Route::patch('coupons/{coupon}/toggle-active', [CouponController::class, 'toggleActive'])->name('coupons.toggle-active');
        Route::post('coupons/{coupon}/duplicate', [CouponController::class, 'duplicate'])->name('coupons.duplicate');
        Route::apiResource('coupons', CouponController::class);
        Route::controller(SubscriptionsController::class)->prefix('subscriptions')->group(function () {
            Route::get('', 'index')->name('subscriptions.index');
            Route::get('active', 'activeSubscriptions')->name('subscriptions.active');
            Route::get('{subscriptionId}/payments', 'subscriptionPayments')->name('subscriptions.payments');
        });

        Route::apiResource('features', FeatureController::class);

        Route::controller(ProductController::class)->group(function () {
            Route::patch('products/{product}/toggle-active', 'toggleActive')->name('products.toggle-active');
            Route::patch('products/{product}/toggle-return', 'toggleReturn')->name('products.toggle-return');
            Route::patch('products/{product}/toggle-exchange', 'toggleExchange')->name('products.toggle-exchange');
            Route::patch('products/{product}/toggle-recommended', 'toggleRecommended')->name('products.toggle-recommended');
            Route::post('products/{product}/price', 'price')->name('products.price');
            Route::post('products/{product}/inventory', 'inventory')->name('products.inventory');
            Route::post('products/{product}/offer', 'offer')->name('products.offer');
            Route::patch('products/{product}/offer/{offer}/deactive', 'deactiveOffer')->name('products.offer-deactive');
            Route::get('products/without-pagination', 'getWithoutPagination');

            Route::get('products/{model}/{id}/get-prices', 'getPrices')->middleware('permission:products.show');
            Route::get('products/{model}/{id}/get-offers', 'getOffers')->middleware('permission:products.show');
            Route::get('products/{model}/{id}/get-inventories', 'getInventories')->middleware('permission:products.show');
            Route::get('products/{model}/{id}/get-inventory-movements', 'getInventoryMovements')->middleware('permission:products.show');

            Route::get('products/statistics/{product}', 'productStatistics')->name('products.product-statistics');
            Route::get('products/statistics', 'allProductsStatistics')->name('products.statistics');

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

        Route::controller(ExcelController::class)->prefix('excel')->group(function () {
            Route::get('products/template', 'template');
            Route::post('products/import', 'import')->middleware('permission:products.store');
        });


        Route::controller(AuditingController::class)->prefix('activities')->group(function () {
            Route::get('', 'index')->name('activities.index');
            Route::get('models', 'getModel')->middleware('permission:activities.index');
            Route::get('show/{id}', 'show')->name('activities.show');
            Route::delete('delete/{id}', 'delete')->name('activities.destroy');
        });

        Route::apiResource('withdrawals', WithdrawalController::class);
        Route::get('wallets/user/{userId}', [WalletController::class, 'showByUser'])->name('wallets.show-by-user');
        Route::post('wallets/transaction', [WalletController::class, 'createTransaction'])->name('wallets.create-transaction');
        Route::apiResource('wallets', WalletController::class);

        Route::controller(DriverCashController::class)->prefix('driver-cash')->group(function () {
            Route::get('', 'index')->name('driver-cash.index');
            Route::get('{driver}', 'show')->name('driver-cash.show');
            Route::post('{driver}/handover', 'handover')->name('driver-cash.handover');
        });

        Route::apiResource('ratings', RatingController::class);
        Route::get('orders/without-pagination', [OrderController::class, 'all'])->middleware('permission:orders.index');
        Route::patch('orders/{order}/cancel-sub-order', [OrderController::class, 'cancelSubOrder'])->name('orders.cancel-sub-order');
        Route::get('orders/{order}/show-sub-order', [OrderController::class, 'showSubOrder'])->name('orders.show-sub-order');
        Route::apiResource('orders', OrderController::class);

        Route::get('returns/without-pagination', [ReturnController::class, 'all'])->middleware('permission:returns.index');
        Route::put('returns/{id}/approve', [ReturnController::class, 'approve'])->name('returns.approve');
        Route::apiResource('returns', ReturnController::class);

        Route::controller(ProfileUpdateRequestController::class)
            ->prefix('profile-update-requests')->group(function () {
            Route::get('', 'index')->name('profile-update-requests.index');
            Route::get('{id}', 'show')->name('profile-update-requests.show');
            Route::post('{id}/approve', 'approve')->name('profile-update-requests.approve');
            Route::post('{id}/reject', 'reject')->name('profile-update-requests.reject');
            Route::delete('{id}', 'destroy')->name('profile-update-requests.destroy');
        });

        Route::controller(OfferController::class)->prefix('offers')->group(function () {
            Route::get('', 'index')->name('offers.index');
            Route::get('statistics', 'statistics')->name('offers.statistics');
            Route::get('{id}', 'show')->name('offers.show');
            Route::post('{id}/toggle-active', 'toggleActive')->name('offers.toggle-active');
            Route::post('{id}/deactivate', 'deactivate')->name('offers.deactivate');
        });

        Route::controller(PaymentController::class)->prefix('payments')->group(function () {
            Route::get('', 'index')->name('payments.index');
            Route::get('statistics', 'statistics')->middleware('permission:payments.index');
        });
        Route::controller(HomeController::class)->prefix('home')->group(function () {
            Route::get('client', 'client');
            Route::get('driver', 'driver');
            Route::get('vendor', 'vendor');
            Route::get('subscription', 'subscription');
            Route::get('coupons', 'coupons');
            Route::get('transactions', 'transactions');
            Route::get('cash-flow', 'cashFlow');
            Route::get('orders', 'orders');
            Route::get('contacts', 'contacts');
            Route::get('returns', 'returnOrders');
        });

        Route::controller(DeferredInvoiceController::class)->prefix('deferred-invoices')->group(function () {
            Route::get('', 'index')->name('deferred-invoices.index');
            Route::get('{id}', 'show')->name('deferred-invoices.show');
            Route::get('{id}/credits', 'credits')->name('deferred-invoices.credits');
            Route::post('{id}/accept', 'accept')->name('deferred-invoices.accept');
            Route::post('{id}/reject', 'reject')->name('deferred-invoices.reject');
        });
    });
});
