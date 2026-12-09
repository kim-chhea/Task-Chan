<?php

// Proxy addresses allowed to send X-Forwarded-For, Host, Port, and Proto.
// TrustProxies reads config('trustedproxy.proxies') on each request
// (setTrustedProxyIpAddresses). This file is the only parser. The value is
// baked into the config cache, so it still works after `php artisan config:cache`.
// Run that command again after any .env change. It freezes the file as it is now.
//
// Null trusts nobody. A comma-separated list becomes an array of addresses.
// These tokens are dropped. Each one would trust every client:
// '', '*', '**', 'REMOTE_ADDR', '0.0.0.0/0', '::/0'.
// There is no default of '*'.

$proxies = env('TRUSTED_PROXIES');

if (! is_string($proxies) || trim($proxies) === '') {
    return ['proxies' => null];
}

$rejected = ['*', '**', 'REMOTE_ADDR', '0.0.0.0/0', '::/0'];
$parsed = [];

foreach (explode(',', $proxies) as $proxy) {
    $proxy = trim($proxy);

    if ($proxy === '' || in_array($proxy, $rejected, true)) {
        continue;
    }

    $parsed[] = $proxy;
}

return [
    'proxies' => $parsed === [] ? null : $parsed,
];
