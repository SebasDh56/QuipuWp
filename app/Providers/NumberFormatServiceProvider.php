<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Number;

class NumberFormatServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Parchear el método Number::format() para evitar el error de intl
        if (!extension_loaded('intl')) {
            Number::macro('format', function ($number, $precision = 0, $locale = null, $maxPrecision = null) {
                // Fallback simple sin intl
                $precision = $maxPrecision !== null ? min($precision, $maxPrecision) : $precision;
                return number_format($number, $precision);
            });
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Forzar la verificación de intl en cada solicitud
        if (extension_loaded('intl')) {
            // Si intl está disponible, asegurarnos de que funcione correctamente
            try {
                Number::format(123456);
            } catch (\Exception $e) {
                // Si falla, parchear con fallback
                Number::macro('format', function ($number, $precision = 0, $locale = null, $maxPrecision = null) {
                    $precision = $maxPrecision !== null ? min($precision, $maxPrecision) : $precision;
                    return number_format($number, $precision);
                });
            }
        }
    }
}
