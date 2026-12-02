<?php

namespace App\Providers;

use App\Contracts\PolicyValidatorInterface;
use App\Services\SoapPolicyValidator;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PolicyValidatorInterface::class, function () {
            $wsdlPath = (string) config('services.soap_policy_validator.wsdl_path', public_path('soap/service.wsdl'));
            $location = (string) (config('services.soap_policy_validator.location') ?: url('/soap/server.php'));
            $timeout = (int) config('services.soap_policy_validator.timeout', 3);

            return new SoapPolicyValidator($wsdlPath, $location, $timeout);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }
        Vite::prefetch(concurrency: 3);
    }
}
