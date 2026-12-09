<?php

use App\Providers\AppServiceProvider;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Route::get('/__trusted_proxy_probe', function () {
        return response()->json([
            'secure' => request()->isSecure(),
            'url' => url('/up'),
        ]);
    });
});

/**
 * @return array{secure: bool, url: string}
 */
function trustedProxyProbe(string $remoteAddr): array
{
    $response = test()->call('GET', '/__trusted_proxy_probe', server: [
        'REMOTE_ADDR' => $remoteAddr,
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_PORT' => '443',
        'HTTPS' => 'off',
    ]);

    $response->assertOk();

    /** @var array{secure: bool, url: string} $body */
    $body = $response->json();

    return $body;
}

it('trusts X-Forwarded-Proto from a configured proxy', function () {
    config(['trustedproxy.proxies' => ['172.28.0.10']]);
    TrustProxies::flushState();

    $body = trustedProxyProbe('172.28.0.10');

    expect($body['secure'])->toBeTrue()
        ->and($body['url'])->toStartWith('https://');
});

it('ignores X-Forwarded-Proto from an untrusted address', function () {
    config(['trustedproxy.proxies' => ['172.28.0.10']]);
    TrustProxies::flushState();

    $body = trustedProxyProbe('203.0.113.10');

    expect($body['secure'])->toBeFalse()
        ->and($body['url'])->toStartWith('http://');
});

it('reads the proxy list from config when TRUSTED_PROXIES is unset', function () {
    $repository = Env::getRepository();
    $existed = $repository->has('TRUSTED_PROXIES');
    $previous = $existed ? $repository->get('TRUSTED_PROXIES') : null;
    $repository->clear('TRUSTED_PROXIES');

    try {
        expect(env('TRUSTED_PROXIES'))->toBeNull();

        config(['trustedproxy.proxies' => ['172.28.0.10']]);
        TrustProxies::flushState();

        $body = trustedProxyProbe('172.28.0.10');

        expect($body['secure'])->toBeTrue()
            ->and($body['url'])->toStartWith('https://');
    } finally {
        if ($existed && is_string($previous)) {
            $repository->set('TRUSTED_PROXIES', $previous);
        }
    }
});

it('keeps the proxy list captured at boot after config is cleared', function () {
    config(['trustedproxy.proxies' => ['172.28.0.10']]);

    (new AppServiceProvider(app()))->boot();

    config(['trustedproxy.proxies' => null]);

    // One request per test. The next request URL is built with url(), which
    // would copy this request's https scheme and look secure before TrustProxies runs.
    $trusted = trustedProxyProbe('172.28.0.10');

    expect($trusted['secure'])->toBeTrue()
        ->and($trusted['url'])->toStartWith('https://');
});

it('does not trust other clients when boot captured the proxy list', function () {
    config(['trustedproxy.proxies' => ['172.28.0.10']]);

    (new AppServiceProvider(app()))->boot();

    config(['trustedproxy.proxies' => null]);

    $untrusted = trustedProxyProbe('203.0.113.10');

    expect($untrusted['secure'])->toBeFalse()
        ->and($untrusted['url'])->toStartWith('http://');
});

it('parses a comma-separated TRUSTED_PROXIES list and never trusts a wildcard', function (?string $raw, ?array $expected) {
    $repository = Env::getRepository();
    $existed = $repository->has('TRUSTED_PROXIES');
    $previous = $existed ? $repository->get('TRUSTED_PROXIES') : null;

    if ($raw === null) {
        $repository->clear('TRUSTED_PROXIES');
    } else {
        $repository->set('TRUSTED_PROXIES', $raw);
    }

    try {
        $config = include config_path('trustedproxy.php');

        expect($config['proxies'])->toBe($expected);
    } finally {
        if ($existed && is_string($previous)) {
            $repository->set('TRUSTED_PROXIES', $previous);
        } else {
            $repository->clear('TRUSTED_PROXIES');
        }
    }
})->with([
    'two addresses' => ['172.28.0.10, 10.0.0.2', ['172.28.0.10', '10.0.0.2']],
    'wildcard dropped from a list' => ['172.28.0.10, *', ['172.28.0.10']],
    'star trusts nobody' => ['*', null],
    'double star trusts nobody' => ['**', null],
    'empty trusts nobody' => ['', null],
    'blank trusts nobody' => ['  ', null],
    'unset trusts nobody' => [null, null],
]);

it('does not treat a wildcard config value as trust-all', function () {
    config(['trustedproxy.proxies' => '*']);

    (new AppServiceProvider(app()))->normalizeTrustedProxies();
    TrustProxies::flushState();

    expect(config('trustedproxy.proxies'))->toBeNull();

    $body = trustedProxyProbe('203.0.113.10');

    expect($body['secure'])->toBeFalse()
        ->and($body['url'])->toStartWith('http://');
});
