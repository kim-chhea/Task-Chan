<?php

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Route::get('/__trusted_proxy_probe', function () {
        return response()->json([
            'secure' => request()->isSecure(),
            'url' => url('/up'),
            'ip' => request()->ip(),
        ]);
    });
});

function useTrustedProxyList(?array $proxies): void
{
    config(['trustedproxy.proxies' => $proxies]);
    TrustProxies::flushState();
    TrustProxies::withHeaders(
        Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_HOST
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO
    );
}

/**
 * @param  array<string, string>  $server
 * @return array{secure: bool, url: string, ip: string}
 */
function trustedProxyProbe(string $remoteAddr, array $server = []): array
{
    $response = test()->call('GET', '/__trusted_proxy_probe', server: array_merge([
        'REMOTE_ADDR' => $remoteAddr,
        'HTTPS' => 'off',
    ], $server));

    $response->assertOk();

    /** @var array{secure: bool, url: string, ip: string} $body */
    $body = $response->json();

    return $body;
}

it('trusts X-Forwarded-Proto from a configured proxy', function () {
    useTrustedProxyList(['172.28.0.10']);

    $body = trustedProxyProbe('172.28.0.10', [
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_PORT' => '443',
    ]);

    expect($body['secure'])->toBeTrue()
        ->and($body['url'])->toStartWith('https://');
});

it('ignores X-Forwarded-Proto from an untrusted address', function () {
    useTrustedProxyList(['172.28.0.10']);

    $body = trustedProxyProbe('203.0.113.10', [
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_PORT' => '443',
    ]);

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

        useTrustedProxyList(['172.28.0.10']);

        $body = trustedProxyProbe('172.28.0.10', [
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        expect($body['secure'])->toBeTrue()
            ->and($body['url'])->toStartWith('https://');
    } finally {
        if ($existed && is_string($previous)) {
            $repository->set('TRUSTED_PROXIES', $previous);
        }
    }
});

it('uses X-Forwarded-For from the trusted proxy as the client address', function () {
    useTrustedProxyList(['172.28.0.10']);

    $body = trustedProxyProbe('172.28.0.10', [
        'HTTP_X_FORWARDED_FOR' => '1.2.3.4',
    ]);

    expect($body['ip'])->toBe('1.2.3.4');
});

it('ignores X-Forwarded-For from an untrusted address', function () {
    useTrustedProxyList(['172.28.0.10']);

    $body = trustedProxyProbe('203.0.113.10', [
        'HTTP_X_FORWARDED_FOR' => '1.2.3.4',
    ]);

    expect($body['ip'])->toBe('203.0.113.10');
});

it('reads a cleared proxy list on the next request', function () {
    useTrustedProxyList(['172.28.0.10']);
    config(['trustedproxy.proxies' => null]);

    $body = trustedProxyProbe('172.28.0.10', [
        'HTTP_X_FORWARDED_PROTO' => 'https',
    ]);

    expect($body['secure'])->toBeFalse()
        ->and($body['url'])->toStartWith('http://');
});

it('parses a comma-separated TRUSTED_PROXIES list and drops trust-everything values', function (?string $raw, ?array $expected) {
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
    'remote addr trusts nobody' => ['REMOTE_ADDR', null],
    'ipv4 catch-all trusts nobody' => ['0.0.0.0/0', null],
    'ipv6 catch-all trusts nobody' => ['::/0', null],
    'trust-everything tokens dropped from a list' => ['172.28.0.10, , REMOTE_ADDR, 0.0.0.0/0, ::/0, *, **', ['172.28.0.10']],
    'empty trusts nobody' => ['', null],
    'blank trusts nobody' => ['  ', null],
    'unset trusts nobody' => [null, null],
]);
