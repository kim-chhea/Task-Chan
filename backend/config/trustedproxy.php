<?php

// Proxy addresses allowed to send X-Forwarded-* headers.
// AppServiceProvider calls TrustProxies::at(config('trustedproxy.proxies'))
// when this list is non-empty. The middleware also reads this key on the
// request when that list was not set. Either way the value comes from
// config(), so it still works after `php artisan config:cache`.
//
// Null trusts nobody. A comma-separated list becomes an array of addresses.
// '*' and '**' are dropped. They would trust a spoofed X-Forwarded-For from
// any client. There is no default of '*'.

$proxies = env('TRUSTED_PROXIES');

if (! is_string($proxies) || trim($proxies) === '') {
    return ['proxies' => null];
}

$parsed = [];

foreach (explode(',', $proxies) as $proxy) {
    $proxy = trim($proxy);

    if ($proxy === '' || $proxy === '*' || $proxy === '**') {
        continue;
    }

    $parsed[] = $proxy;
}

return [
    'proxies' => $parsed === [] ? null : $parsed,
];
