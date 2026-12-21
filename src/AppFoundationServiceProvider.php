<?php

namespace TakahiroNago\AppFoundation;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Mail\MailManager;
use Illuminate\Support\ServiceProvider;
use TakahiroNago\AppFoundation\Console\PromoteUserToAdmin;
use TakahiroNago\AppFoundation\Mail\MailPortTransport;
use TakahiroNago\AppFoundation\PersonalInfo\LlmInspectScanner;
use TakahiroNago\AppFoundation\PersonalInfo\PersonalInfoScanner;
use TakahiroNago\AppFoundation\Services\GuestTrialCreditService;

class AppFoundationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/app-foundation.php', 'app-foundation');

        $this->app->bind(GuestTrialCreditService::class, fn (): GuestTrialCreditService => new GuestTrialCreditService(
            (int) config('app-foundation.guest_trial.credit_limit'),
        ));

        $this->app->bindIf(PersonalInfoScanner::class, LlmInspectScanner::class);

        // The "mailport" mail transport. Values set on the mailer take precedence over config/services.php.
        $this->callAfterResolving('mail.manager', function (MailManager $manager): void {
            $manager->extend('mailport', fn (array $config): MailPortTransport => new MailPortTransport(
                $this->app->make(HttpFactory::class),
                (string) ($config['key'] ?? config('services.mailport.key')),
                // Not "url": Laravel reads a mailer's "url" as a DSN that replaces the transport.
                (string) ($config['endpoint'] ?? config('services.mailport.endpoint')),
                (int) ($config['timeout'] ?? config('services.mailport.timeout') ?? 10),
            ));
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([PromoteUserToAdmin::class]);

            $this->publishes([
                __DIR__.'/../config/app-foundation.php' => config_path('app-foundation.php'),
            ], 'app-foundation-config');
        }
    }
}
