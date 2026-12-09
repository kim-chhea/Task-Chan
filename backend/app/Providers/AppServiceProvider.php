<?php

namespace App\Providers;

use App\Console\ServeCommand;
use App\Models\CustomField;
use App\Models\FocusSession;
use App\Models\Item;
use App\Models\MasterRecord;
use App\Policies\CustomFieldPolicy;
use App\Policies\FocusSessionPolicy;
use App\Policies\ItemPolicy;
use App\Policies\MasterRecordPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Console\Application as ArtisanApplication;
use Illuminate\Foundation\Console\ServeCommand as FrameworkServeCommand;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->normalizeTrustedProxies();

        // config() still works after `php artisan config:cache`. env() does not.
        // Empty trusts nobody. The header set stays the TrustProxies default:
        // X-Forwarded-For, Host, Port, Proto, Prefix, and the AWS ELB header.
        $proxies = config('trustedproxy.proxies');

        if (is_array($proxies) && $proxies !== []) {
            TrustProxies::at(config('trustedproxy.proxies'));
        } else {
            TrustProxies::flushState();
        }

        // The framework rebinds `serve` while booting the console kernel, after this
        // provider. Swap it back once Artisan starts, before the command is resolved.
        // The request worker is a child process, so php.ini has to be on that command line.
        ArtisanApplication::starting(function () {
            $this->app->singleton(FrameworkServeCommand::class, fn () => new ServeCommand);
        });

        // The API has no password.reset route. The link in the email opens the SPA.
        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            $frontend = rtrim((string) config('app.frontend_url'), '/');
            $email = rawurlencode($notifiable->getEmailForPasswordReset());

            return "{$frontend}/reset-password/{$token}?email={$email}";
        });

        Gate::policy(Item::class, ItemPolicy::class);
        Gate::policy(MasterRecord::class, MasterRecordPolicy::class);
        Gate::policy(CustomField::class, CustomFieldPolicy::class);
        Gate::policy(FocusSession::class, FocusSessionPolicy::class);
    }

    /**
     * Turn the configured proxy value into a list of addresses, or null.
     * '*' and '**' are removed so they cannot mean "trust every client".
     */
    public function normalizeTrustedProxies(): void
    {
        $proxies = config('trustedproxy.proxies');

        if (is_string($proxies)) {
            $proxies = explode(',', $proxies);
        }

        if (! is_array($proxies)) {
            config(['trustedproxy.proxies' => null]);

            return;
        }

        $parsed = [];

        foreach ($proxies as $proxy) {
            if (! is_string($proxy)) {
                continue;
            }

            $proxy = trim($proxy);

            if ($proxy === '' || $proxy === '*' || $proxy === '**') {
                continue;
            }

            $parsed[] = $proxy;
        }

        config(['trustedproxy.proxies' => $parsed === [] ? null : $parsed]);
    }
}
