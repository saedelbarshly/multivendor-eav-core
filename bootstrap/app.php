<?php


use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\AgentTokenMiddleware;
use App\Http\Middleware\GzipMiddleware;
use App\Http\Middleware\PermissionMiddleware;
use App\Http\Middleware\ProductOwnerMiddleware;
use App\Http\Middleware\RouteUserTypeMiddleware;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetUserTypeMiddleware;
use App\Http\Middleware\SubscriptionMiddleware;
use App\Http\Middleware\VendorMiddleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        using: function () {
            Route::group([
                'prefix'        => 'api',
                'namespace'     => 'App\Http\Controllers\Api',
                'middleware'    => ['api', 'set_locale', 'cors'],
            ], function () {
                Route::prefix('general')->group(base_path('routes/api/general/general.php'));
                // No name prefix here: the permissions table stores these route names
                Route::prefix('dashboard/admin')->group(base_path('routes/api/dashboard/admin.php'));
                Route::prefix('dashboard/vendor')->name('vendor.')->group(base_path('routes/api/dashboard/vendor.php'));
                Route::prefix('app/client')->name('client.')->group(base_path('routes/api/app/client.php'));
                Route::prefix('app/driver')->name('driver.')->group(base_path('routes/api/app/driver.php'));
            });
        },
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // An API has no login page to send guests to. They get the 401 below.
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->append([
            SetLocale::class,
            HandleCors::class,
        ]);
        $middleware->alias([
            'set_locale'            => SetLocale::class,
            'cors'                  => HandleCors::class,
            'admin'                 => AdminMiddleware::class,
            'vendor'                => VendorMiddleware::class,
            'permission'            => PermissionMiddleware::class,
            'route_user_type'       => RouteUserTypeMiddleware::class,
            'agent-token'           => AgentTokenMiddleware::class,
            'gzip'                  => GzipMiddleware::class,
            'user_type'             => SetUserTypeMiddleware::class,
            'subscription'          => SubscriptionMiddleware::class,
            'product_owner'         => ProductOwnerMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $e, Request $request) {
            # Handle web HTTP exceptions
            if ($e instanceof HttpException && !$request->wantsJson()) {
                return match ($e->getStatusCode()) {
                    Response::HTTP_FORBIDDEN    => response()->view('errors.404', [], 403),
                    default                     => response()->view('errors.404', [], 404),
                };
            }

            # Handle Throttle exceptions
            if ($e instanceof \Illuminate\Http\Exceptions\ThrottleRequestsException) {
                return json(__('Too many requests, please try again after a while!'), status: 'fail', headerStatus: 429);
            }

            # Handle API HTTP exceptions
            if ($e instanceof HttpException && $request->wantsJson()) {
                return match ($e->getStatusCode()) {
                    Response::HTTP_FORBIDDEN    => json(__('You are not authorized to make this action'), status: 'fail', headerStatus: 403),
                    default                     => json($e->getMessage(), status: 'fail', headerStatus: 404),
                };
            }

            # Model not found (web)
            if ($e instanceof ModelNotFoundException && auth('api')->check() && in_array(auth('api')->user()->user_type, ['super_admin']) && !$request->ajax() && !$request->wantsJson()) {
                return response()->view('errors.404', [], 404);
            }

            # Model not found (API)
            if ($e instanceof ModelNotFoundException && $request->wantsJson()) {
                return json(__('Data not found'), status: 'fail', headerStatus: 404);
            }

            # Unauthenticated (API)
            if ($e instanceof AuthenticationException && ($request->wantsJson() || $request->is('api/*'))) {
                return json(__('Unauthenticated, you have to login first'), status: 'fail', headerStatus: 401);
            }

            # fallback: return null to let Laravel handle
            return null;
        });

        $exceptions->report(function (Throwable $e) {
            if (app()->isProduction()) {
                try {
                    Log::channel('slack')->error('🚨 Server Error Detected', [
                        'app'       => config('app.name'),
                        'message'   => $e->getMessage(),
                        'file'      => $e->getFile(),
                        'line'      => $e->getLine(),
                        'url'       => request()->fullUrl(),
                        'method'    => request()->method(),
                        'ip'        => request()->ip(),
                        'user'      => auth('api')->check() ? ['id' => auth('api')->user()->id, 'name' => auth('api')->user()->name, 'phone' => auth('api')->user()->phone] : 'guest',
                        'input'     => request()->except(['password', 'password_confirmation', 'current_password']),
                    ]);
                } catch (\Throwable $e) {
                    Log::error('Failed to send error to Slack: ' . $e->getMessage());
                }
            }
        });
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('attachment:clean')->withoutOverlapping()->dailyAt('00:00');
        $schedule->command('notifications:delete')->withoutOverlapping()->dailyAt('00:00');
        if (class_exists(\Laravel\Telescope\Telescope::class)) {
            $schedule->command('telescope:prune')->withoutOverlapping()->everySixHours();
        }
        $schedule->command('subscription:check-expired')->withoutOverlapping()->dailyAt('00:00');
        $schedule->command('inventory:check-expired')->withoutOverlapping()->dailyAt('00:00');
        $schedule->command('inventory:check-client-credit')->withoutOverlapping()->dailyAt('00:00');
    })
    ->create();
