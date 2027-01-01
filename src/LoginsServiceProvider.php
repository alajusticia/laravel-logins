<?php

namespace ALajusticia\Logins;

use ALajusticia\Logins\Commands\Install;
use ALajusticia\Logins\Commands\Publish;
use ALajusticia\Logins\Events\LoggedIn;
use ALajusticia\Logins\Listeners\SanctumEventSubscriber;
use ALajusticia\Logins\Listeners\SessionEventSubscriber;
use ALajusticia\Logins\Support\SanctumForeignKey;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\ServiceProvider;
use ReflectionMethod;

class LoginsServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Merge default config
        $this->mergeConfigFrom(
            __DIR__.'/../config/logins.php', 'logins'
        );

        // Register commands
        $this->commands([
            Install::class,
            Publish::class,
        ]);

        $this->app->singleton(CurrentLogin::class, function (Application $app) {
            return new CurrentLogin();
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Allow publishing config
        $this->publishes([
            __DIR__.'/../config/logins.php' => config_path('logins.php'),
        ], 'logins-config');

        // Load migrations
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // The foreign key deleting the login of a Sanctum token with the token, so it runs with
        // `php artisan migrate` like the other migrations, not only through `logins:install`
        if (Helpers::sanctumIsInstalled()) {
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations/sanctum');

            // The application may create the tokens table after the package's migration ran
            Event::listen(function (MigrationsEnded $event) {
                if ($event->method === 'up') {
                    SanctumForeignKey::ensure();
                }
            });
        }

        // Configure our authentication guard
        $this->configureGuard();

        // Register custom Eloquent user provider
        Auth::provider('logins', function (Application $app, array $config) {
            return new LoginsUserProvider($app['hash'], $config['model']);
        });

        // Register event listeners
        Event::subscribe(SessionEventSubscriber::class);
        if (Config::get('logins.sanctum_token_tracking')) {
            Event::subscribe(SanctumEventSubscriber::class);
        }
        if ($notificationClass = Config::get('logins.new_login_notification')) {
            Event::listen(function (LoggedIn $event) use ($notificationClass) {
                if (Logins::notificationsEnabled() && $event->authenticatable->notifyLogins) {
                    $event->authenticatable->notify(new $notificationClass($event->context->toArray()));
                }
            });
        }

        // Register Blade directives
        Blade::if('logins', function () {
            $user = Request::user();

            return is_object($user) && method_exists($user, 'logins');
        });

        $this->registerRoutes();

        // Load translations
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'logins');

        // Allow publishing translations
        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/logins'),
        ], 'logins-lang');
    }

    /**
     * Configure our authentication guard.
     */
    protected function configureGuard(): void
    {
        Auth::extend('logins', function (Application $app, string $name, array $config) {
            $provider = $app['auth']->createUserProvider($config['provider'] ?? null);

            // These options were added to the guard of Laravel over time: only pass the ones it supports
            $options = array_intersect_key([
                'rehashOnLogin' => $app['config']->get('hashing.rehash_on_login', true),
                'timeboxDuration' => $app['config']->get('auth.timebox_duration', 200000),
                'hashKey' => $app['config']->get('app.key'),
            ], array_flip(array_column((new ReflectionMethod(SessionGuard::class, '__construct'))->getParameters(), 'name')));

            $guard = new LoginsSessionGuard($name, $provider, $app['session.store'], ...$options);

            $guard->setCookieJar($app['cookie']);
            $guard->setDispatcher($app['events']);
            $guard->setRequest($app->refresh('request', $guard, 'setRequest'));

            if (isset($config['remember'])) {
                $guard->setRememberDuration($config['remember']);
            }

            return $guard;
        });
    }

    /**
     * Register the package-managed routes when explicitly enabled by the host app.
     */
    protected function registerRoutes(): void
    {
        $this->app->booted(function () {
            if (! Logins::shouldRegisterRoutes()) {
                return;
            }

            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        });
    }
}
