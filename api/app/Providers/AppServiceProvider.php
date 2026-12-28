<?php

namespace App\Providers;

use App\Modules\Admissions\Models\AdmissionApplication;
use App\Modules\Admissions\Models\AdmissionAssessment;
use App\Modules\Auth\Services\LogOtpSender;
use App\Modules\Auth\Services\OtpSender;
use App\Modules\Crm\Models\FollowUp;
use App\Modules\Crm\Models\LeadSource;
use App\Modules\Crm\Models\PipelineStage;
use App\Modules\Finance\Gateways\HmacTestGateway;
use App\Support\Auth\JwtGuardResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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

        $this->app->bind(HmacTestGateway::class, fn () => new HmacTestGateway((string) config('preschool.payments.webhook_secret')));
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Models live in app/Modules/<Module>/Models; factories in database/factories.
        Factory::guessFactoryNamesUsing(fn (string $model) => 'Database\\Factories\\'.class_basename($model).'Factory');

        Route::model('stage', PipelineStage::class);
        Route::model('source', LeadSource::class);
        Route::model('followUp', FollowUp::class);
        Route::model('application', AdmissionApplication::class);
        Route::model('assessment', AdmissionAssessment::class);

        Auth::viaRequest('jwt', fn (Request $request) => $this->app->make(JwtGuardResolver::class)($request));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            Limit::perMinute(10)->by('account:'.mb_strtolower((string) $request->input('email')).'|'.$request->input('tenant')),
        ]);

        // Sending codes costs money and can be abused, so it is limited per number as well as per IP.
        RateLimiter::for('otp-request', fn (Request $request) => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            Limit::perMinutes((int) config('preschool.otp.window_minutes'), (int) config('preschool.otp.max_per_window'))
                ->by('phone:'.preg_replace('/\D+/', '', (string) $request->input('phone'))),
        ]);

        // Each code also allows only a few attempts (otp_codes.max_attempts).
        RateLimiter::for('otp-verify', fn (Request $request) => Limit::perMinute(10)->by('ip:'.$request->ip()));

        RateLimiter::for('public-enquiry', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('public-registration', fn (Request $request) => [Limit::perMinute(5)->by($request->ip()), Limit::perHour(30)->by($request->ip())]);
    }
}
