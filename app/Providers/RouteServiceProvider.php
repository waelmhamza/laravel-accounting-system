<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * المسار الافتراضي عند تسجيل الدخول بنجاح.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * تهيئة أي خدمات التوجيه.
     *
     * @return void
     */
    public function boot(): void
    {
        // إعداد محددات المعدل (Rate Limiting) لطلبات API
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // تعريف مسارات التطبيق
        $this->routes(function () {
            // تحميل مسارات الـ API
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/products_section.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/invoices_section.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/bonds_section.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/reports_section.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/services_section.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/stats_section.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/basics_section.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/projects_section.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
