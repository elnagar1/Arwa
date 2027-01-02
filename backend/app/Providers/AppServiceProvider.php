<?php

namespace App\Providers;

use App\Support\Phone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        // Guesses are counted per number, so classmates on the school's network don't block each other.
        RateLimiter::for('student-login', fn (Request $request) => [
            Limit::perMinute(5)->by('student-login:'.$request->ip().':'.json_encode(Phone::normalize($request->input('phone')))),
            Limit::perMinute(100)->by('student-login:'.$request->ip()),
        ]);
    }
}
