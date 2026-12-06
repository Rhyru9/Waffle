<?php

namespace Wafer\Laravel;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Wafer\Laravel\Http\Middleware\WaferFirewall;
use Wafer\Laravel\Http\Middleware\WaferPanelAuth;
use Wafer\Laravel\State\CacheState;
use Wafer\Laravel\State\RedisState;
use Wafer\Laravel\State\StateStore;
use Wafer\Laravel\Support\BanList;
use Wafer\Laravel\Support\Settings;
use Wafer\Laravel\Support\Stats;

final class WaferServiceProvider extends ServiceProvider
{
    private const ROOT = __DIR__.'/..';

    public function register(): void
    {
        $this->mergeConfigFrom(self::ROOT.'/config/wafer.php', 'wafer');

        $this->app->singleton(Engine::class, fn ($app) => new Engine(
            config('wafer.rules_path') ?: Engine::defaultRulesPath(),
            config('wafer.compiled_path') ?: $app->bootstrapPath('cache/wafer-pack.php'),
        ));

        $cache = fn ($app) => $app['cache']->store(config('wafer.storage.cache_store'));
        $db = fn ($app) => $app['db']->connection(config('wafer.storage.connection'));

        $this->app->singleton(Settings::class, fn ($app) => new Settings(fn () => (array) config('wafer'), $cache($app), $db($app)));
        $this->app->singleton(StateStore::class, function ($app) use ($cache) {
            $driver = config('wafer.storage.driver', 'auto');
            if ($driver === 'auto') {
                $driver = config('cache.default') === 'redis' ? 'redis' : 'cache';
            }

            return $driver === 'redis'
                ? new RedisState($app['redis']->connection(config('wafer.storage.redis_connection', 'default')))
                : new CacheState($cache($app));
        });
        $this->app->singleton(BanList::class, fn ($app) => new BanList($app[StateStore::class], $db($app)));
        $this->app->singleton(Stats::class, fn ($app) => new Stats($app[StateStore::class]));
        $this->app->singleton(Firewall::class, fn ($app) => new Firewall(
            $app[Engine::class], $app[Settings::class], $app[BanList::class], $app[StateStore::class], $app[Stats::class], $db($app),
        ));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(self::ROOT.'/resources/views', 'wafer');
        $this->loadMigrationsFrom(self::ROOT.'/database/migrations');

        // Semua halaman panel butuh mode aktif untuk badge di header.
        View::composer('wafer::panel.*', function ($view): void {
            $view->with('waferMode', $this->app->make(Settings::class)->get('mode'));
        });

        /** @var \Illuminate\Routing\Router $router */
        $router = $this->app->make('router');
        $router->aliasMiddleware('wafer', WaferFirewall::class);
        $router->aliasMiddleware('wafer.panel.auth', WaferPanelAuth::class);

        if (config('wafer.global_middleware', true)) {
            // Ditambahkan di AKHIR middleware global: setelah TrustProxies, sehingga $request->ip() sudah benar
            // di belakang load balancer, dan sebelum sesi/route sehingga request jahat tidak sampai ke aplikasi.
            $kernel = $this->app->make(Kernel::class);
            if ($kernel instanceof \Illuminate\Foundation\Http\Kernel) {
                $kernel->pushMiddleware(WaferFirewall::class);
            } else {
                throw new \RuntimeException(
                    'wafer: kernel HTTP tidak mendukung pushMiddleware; set WAFER_GLOBAL=false dan pasang middleware "wafer" secara manual.'
                );
            }
        }

        if (! Gate::has('viewWafer')) {
            // Bawaan: hanya environment local, ATAU lolos Basic auth panel (WAFER_AUTH=true).
            // Produksi tanpa WAFER_AUTH: tetap definisikan Gate sendiri, mis. $user->isAdmin().
            Gate::define('viewWafer', function ($user = null) {
                if (config('wafer.panel.auth.enabled')) {
                    return (bool) request()->attributes->get('wafer.panel.authenticated', false);
                }

                return $this->app->environment('local');
            });
        }

        if (config('wafer.panel.enabled', true)) {
            // Auth panel dijalankan LEBIH DULU: request tanpa kredensial tidak boleh memulai sesi/CSRF
            // atau menyentuh middleware host. Setelah auth lolos, middleware host dan Gate berjalan.
            $middleware = array_values(array_filter(
                (array) config('wafer.panel.middleware', ['web']),
                fn ($m) => ! in_array($m, ['wafer.panel.auth', 'can:viewWafer'], true),
            ));
            $middleware = array_merge(['wafer.panel.auth'], $middleware, ['can:viewWafer']);

            Route::group([
                'prefix' => trim((string) config('wafer.panel.path', 'waf'), '/'),
                'middleware' => $middleware,
                'as' => 'wafer.',
            ], fn () => $this->loadRoutesFrom(self::ROOT.'/routes/panel.php'));
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([self::ROOT.'/config/wafer.php' => config_path('wafer.php')], 'wafer-config');
            $this->publishes([self::ROOT.'/database/migrations' => database_path('migrations')], 'wafer-migrations');
            $this->commands([
                Console\BanCommand::class,
                Console\UnbanCommand::class,
                Console\PruneCommand::class,
                Console\CacheCommand::class,
                Console\StatusCommand::class,
                Console\HashPasswordCommand::class,
            ]);
        }
    }
}
