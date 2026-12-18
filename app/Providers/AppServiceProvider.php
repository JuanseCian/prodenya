<?php

namespace App\Providers;

use App\Notifications\Channels\ResilientBroadcastChannel;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Channels\BroadcastChannel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(BroadcastChannel::class, ResilientBroadcastChannel::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::useHotFile(storage_path('framework/vite.hot'));

        $this->configureDefaults();
        $this->configureRateLimiting();
    }

    /**
     * Límites propios por ruta: un throttle sin nombre comparte el contador del usuario con
     * otras rutas (por ejemplo, el cambio de contraseña, limitado a 6 por minuto).
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('coincidencias-legajo', fn (Request $request): Limit => Limit::perMinute(60)
            ->by('coincidencias-legajo|'.($request->user()?->id ?: $request->ip())));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
