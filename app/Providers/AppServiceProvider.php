<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;


class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
  public function boot(): void
{
    // Fijar timezone/locale aunque no editemos config/app.php
    config([
        'app.timezone' => 'America/Mexico_City',
        'app.locale'   => 'es',
    ]);

    date_default_timezone_set(config('app.timezone', 'America/Mexico_City'));
    Carbon::setLocale(config('app.locale', 'es'));

    // Alinear la sesión de PostgreSQL al mismo huso horario
    DB::statement("SET TIME ZONE 'America/Mexico_City'");
}

}
