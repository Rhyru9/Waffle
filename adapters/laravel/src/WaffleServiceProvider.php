<?php

namespace Waffle\Laravel;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Waffle\Laravel\Http\Middleware\WaffleFirewall;
use Waffle\Laravel\Support\PanelLang;
use Waffle\Laravel\Http\Middleware\WafflePanelAuth;
use Waffle\Laravel\State\CacheState;
use Waffle\Laravel\State\FailSafeState;
use Waffle\Laravel\State\RedisState;
use Waffle\Laravel\State\StateStore;
use Waffle\Laravel\Support\BanList;
use Waffle\Laravel\Support\Settings;
use Waffle\Laravel\Support\Stats;

final class WaffleServiceProvider extends ServiceProvider
{
    private const ROOT = __DIR__.'/..';

    public function register(): void
    {
        $this->mergeConfigFrom(self::ROOT.'/config/waffle.php', 'waffle');

        $this->app->singleton(Engine::class, fn ($app) => new Engine(
            config('waffle.rules_path') ?: Engine::defaultRulesPath(),
            config('waffle.compiled_path') ?: $app->bootstrapPath('cache/waffle-pack.php'),
            $app->storagePath('framework/waffle-pack.php'),
        ));

        $cache = fn ($app) => $app['cache']->store(config('waffle.storage.cache_store'));
        $db = fn ($app) => $app['db']->connection(config('waffle.storage.connection'));

        $this->app->singleton(Settings::class, fn ($app) => new Settings(fn () => (array) config('waffle'), $cache($app), $db($app)));
        $this->app->singleton(StateStore::class, function ($app) use ($cache) {
            $driver = config('waffle.storage.driver', 'auto');
            if ($driver === 'auto') {
                $driver = config('cache.default') === 'redis' ? 'redis' : 'cache';
            }

            $store = $driver === 'redis'
                ? new RedisState($app['redis']->connection(config('waffle.storage.redis_connection', 'default')))
                : new CacheState($cache($app));

            // Redis/cache yang mati tidak boleh menjatuhkan situs: lihat FailSafeState.
            return new FailSafeState($store);
        });
        $this->app->singleton(BanList::class, function ($app) use ($db) {
            $state = $app[StateStore::class];
            $inner = $state instanceof FailSafeState ? $state->inner() : $state;

            // Store cache database/file/array menyimpan entri kedaluwarsa: tanpa cache "tidak di-ban" per alamat.
            return new BanList($state, $db($app), ! ($inner instanceof CacheState && ! $inner->expiresKeys()));
        });
        $this->app->singleton(Stats::class, function ($app) {
            $state = $app[StateStore::class];
            $inner = $state instanceof FailSafeState ? $state->inner() : $state;

            return new Stats($state, $inner instanceof CacheState && $inner->costlyIncrement() ? Stats::COSTLY_SAMPLE : 1);
        });
        $this->app->singleton(Firewall::class, fn ($app) => new Firewall(
            $app[Engine::class], $app[Settings::class], $app[BanList::class], $app[StateStore::class], $app[Stats::class], $db($app),
        ));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(self::ROOT.'/resources/views', 'waffle');
        $this->loadTranslationsFrom(self::ROOT.'/resources/lang', 'waffle');
        $this->loadMigrationsFrom(self::ROOT.'/database/migrations');

        // Semua halaman panel butuh mode aktif untuk badge di header.
        View::composer('waffle::panel.*', function ($view): void {
            $settings = $this->app->make(Settings::class);
            $view->with('waffleMode', $settings->get('mode'));
            $view->with('waffleBlock', (int) $settings->get('block_threshold', 4));
            // Bahasa panel (id, en, zh, ru): teks, angka, dan tanggal ("5 menit yang lalu" / "5 minutes ago").
            $locale = PanelLang::locale();
            \Illuminate\Support\Carbon::setLocale(PanelLang::carbon($locale));
            $view->with('panelLocale', $locale);
            $view->with('tr', fn (string $key, array $replace = []) => PanelLang::t($key, $replace, $locale));
            $view->with('tc', fn (string $key, int|float $count, array $replace = []) => trans_choice(
                'waffle::panel.'.$key, (int) $count, ['n' => PanelLang::num($count, 0, $locale)] + $replace, $locale,
            ));
            // Teks yang di-escape lalu placeholder-nya diganti markup yang sudah aman (mis. <b>, <code>).
            $view->with('trh', fn (string $key, array $html) => strtr(
                e(PanelLang::t($key, [], $locale)),
                array_combine(array_map(fn ($k) => ':'.$k, array_keys($html)), array_values($html)),
            ));
            $view->with('num', fn (int|float|string|null $value, int $decimals = 0) => PanelLang::num($value, $decimals, $locale));
        });
        // Angka di navigasi samping (hanya layout, sekali per halaman).
        View::composer('waffle::panel.layout', function ($view): void {
            try {
                $db = \Illuminate\Support\Facades\DB::connection(config('waffle.storage.connection'));
                $view->with('waffleNav', [
                    'events' => $db->table('waffle_events')->where('created_at', '>=', now()->subDay())->count(),
                    'bans' => $this->app->make(\Waffle\Laravel\Support\BanList::class)->activeQuery()->count(),
                ]);
            } catch (\Throwable) {
                $view->with('waffleNav', ['events' => null, 'bans' => null]);
            }
        });

        /** @var \Illuminate\Routing\Router $router */
        $router = $this->app->make('router');
        $router->aliasMiddleware('waffle', WaffleFirewall::class);
        $router->aliasMiddleware('waffle.panel.auth', WafflePanelAuth::class);

        if (config('waffle.global_middleware', true)) {
            // Ditambahkan di AKHIR middleware global: setelah TrustProxies, sehingga $request->ip() sudah benar
            // di belakang load balancer, dan sebelum sesi/route sehingga request jahat tidak sampai ke aplikasi.
            $kernel = $this->app->make(Kernel::class);
            if ($kernel instanceof \Illuminate\Foundation\Http\Kernel) {
                $kernel->pushMiddleware(WaffleFirewall::class);
            } else {
                throw new \RuntimeException(
                    'waffle: kernel HTTP tidak mendukung pushMiddleware; set WAFFLE_GLOBAL=false dan pasang middleware "waffle" secara manual.'
                );
            }
        }

        if (! Gate::has('viewWaffle')) {
            // Bawaan: hanya environment local, ATAU lolos Basic auth panel (WAFFLE_AUTH=true).
            // Produksi tanpa WAFFLE_AUTH: tetap definisikan Gate sendiri, mis. $user->isAdmin().
            Gate::define('viewWaffle', function ($user = null) {
                if (config('waffle.panel.auth.enabled')) {
                    return (bool) request()->attributes->get('waffle.panel.authenticated', false);
                }

                return $this->app->environment('local');
            });
        }

        if (config('waffle.panel.enabled', true)) {
            // Auth panel dijalankan LEBIH DULU: request tanpa kredensial tidak boleh memulai sesi/CSRF
            // atau menyentuh middleware host. Setelah auth lolos, middleware host dan Gate berjalan.
            $middleware = array_values(array_filter(
                (array) config('waffle.panel.middleware', ['web']),
                fn ($m) => ! in_array($m, ['waffle.panel.auth', 'can:viewWaffle'], true),
            ));
            $middleware = array_merge(['waffle.panel.auth'], $middleware, ['can:viewWaffle']);

            Route::group([
                'prefix' => trim((string) config('waffle.panel.path', 'waf'), '/'),
                'middleware' => $middleware,
                'as' => 'waffle.',
            ], fn () => $this->loadRoutesFrom(self::ROOT.'/routes/panel.php'));
        }

        // waffle:prune harian lewat scheduler aplikasi (butuh `php artisan schedule:run` dari cron, seperti tugas Laravel
        // lain). Tanpa ini retention_days tidak berlaku sampai developer menjadwalkannya sendiri, dan waffle_events
        // tumbuh tanpa batas. Menjadwalkannya dua kali (juga di routes/console.php) aman: prune idempoten.
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule): void {
            if (config('waffle.storage.auto_prune', true)) {
                $schedule->command('waffle:prune')->daily();
            }
        });
        if ($this->app->runningInConsole()) {
            $this->publishes([self::ROOT.'/config/waffle.php' => config_path('waffle.php')], 'waffle-config');
            $this->publishes([self::ROOT.'/database/migrations' => database_path('migrations')], 'waffle-migrations');
            $this->publishes([self::ROOT.'/resources/lang' => $this->app->langPath('vendor/waffle')], 'waffle-lang');
            $this->commands([
                Console\BanCommand::class,
                Console\UnbanCommand::class,
                Console\PruneCommand::class,
                Console\CacheCommand::class,
                Console\DoctorCommand::class,
                Console\StatusCommand::class,
                Console\HashPasswordCommand::class,
            ]);
        }
    }
}
