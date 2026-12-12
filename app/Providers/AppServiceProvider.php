<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        $appUrl = (string) config('app.url', '');

        if (!app()->runningInConsole() && app()->environment('production') && str_starts_with($appUrl, 'https://')) {
            URL::forceScheme('https');
        }
        // Laravel 9 conditional attribute directives, used across the views but
        // missing in Laravel 8 (they were printed as literal text).
        foreach (['selected', 'checked', 'disabled'] as $attribute) {
            Blade::directive($attribute, fn ($condition) => trim((string) $condition) === ''
                ? '@'.$attribute
                : "<?php if ({$condition}): echo '{$attribute}'; endif; ?>");
        }

        $spatieAliases = [
            'Spatie\\Permission\\Middlewares\\RoleMiddleware' => 'Spatie\\Permission\\Middleware\\RoleMiddleware',
            'Spatie\\Permission\\Middlewares\\PermissionMiddleware' => 'Spatie\\Permission\\Middleware\\PermissionMiddleware',
            'Spatie\\Permission\\Middlewares\\RoleOrPermissionMiddleware' => 'Spatie\\Permission\\Middleware\\RoleOrPermissionMiddleware',
        ];

        foreach ($spatieAliases as $expected => $actual) {
            if (!class_exists($expected) && class_exists($actual)) {
                class_alias($actual, $expected);
            }
        }

    }
}
