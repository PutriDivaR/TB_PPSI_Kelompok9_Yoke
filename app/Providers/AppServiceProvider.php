<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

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
        RateLimiter::for('login', function (Request $request): array {
            $email = strtolower(trim((string) $request->input('email')));
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by('login:'.sha1($ip.'|'.$email)),
                Limit::perMinute(30)->by('login-ip:'.$ip),
            ];
        });

        View::share('tanggalEpo', function ($tanggal, $format = 'd F Y') {
            return $tanggal
                ? Carbon::parse($tanggal)->locale('id')->translatedFormat($format)
                : '-';
        });
    }
}
