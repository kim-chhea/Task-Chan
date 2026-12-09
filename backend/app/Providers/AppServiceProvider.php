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
use Illuminate\Http\Request;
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
        // Host nginx forwards these four. Prefix and the AWS ELB header stay untrusted.
        // The proxy list itself is config('trustedproxy.proxies'). TrustProxies reads
        // that on each request, so this boot method does not call TrustProxies::at().
        TrustProxies::withHeaders(
            Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO
        );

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
}
