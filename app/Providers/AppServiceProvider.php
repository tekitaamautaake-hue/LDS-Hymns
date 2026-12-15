<?php

namespace App\Providers;

use App\Models\Message;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // "Send a message": a few per minute and a few dozen per day per address.
        RateLimiter::for('messages', fn (Request $request) => [
            Limit::perMinute(3)->by('m:'.$request->ip()),
            Limit::perDay(30)->by('d:'.$request->ip()),
        ]);

        // Catalog sync: generous, but stops runaway loops.
        RateLimiter::for('catalog', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        // Plain pagination links styled by public/css/admin.css (no CSS framework).
        Paginator::defaultView('pagination.plain');

        // Unread count for the sidebar badge on every admin page.
        View::composer('layouts.admin', function ($view) {
            $view->with('unreadMessages', Message::whereNull('read_at')->count());
        });
    }
}
