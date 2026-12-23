<?php

namespace App\Providers;

use App\Modules\Auth\Services\LogOtpSender;
use App\Modules\Auth\Services\OtpSender;
use App\Support\Auth\JwtGuardResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One tenant context per request (and per job when running under Octane or Horizon).
        $this->app->scoped(TenantContext::class);

        $this->app->bind(OtpSender::class, fn () => match (config('preschool.otp.driver')) {
            'log' => new LogOtpSender,
            default => throw new \RuntimeException('No OTP sender configured for driver '.config('preschool.otp.driver').'.'),
        });
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Models live in app/Modules/<Module>/Models; factories in database/factories.
        Factory::guessFactoryNamesUsing(fn (string $model) => 'Database\\Factories\\'.class_basename($model).'Factory');

        Auth::viaRequest('jwt', fn (Request $request) => $this->app->make(JwtGuardResolver::class)($request));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('account:'.mb_strtolower((string) $request->input('email')).'|'.$request->input('tenant')),
        ]);

        RateLimiter::for('otp', fn (Request $request) => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            Limit::perMinutes(15, 5)->by('phone:'.$request->input('phone')),
        ]);

        RateLimiter::for('public-enquiry', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
