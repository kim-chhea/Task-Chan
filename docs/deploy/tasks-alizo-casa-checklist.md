# Checklist for tasks.alizo.casa

This is for Kim-chhea.
You edit the env file on the server yourself.
Do not paste the file into chat.
Do not paste passwords, `APP_KEY`, or database passwords into chat.

The public site is `https://tasks.alizo.casa`.
One host serves the site and `/api`.
Docker nginx at `172.28.0.10` terminates TLS.
It sends plain HTTP to nginx on this machine, port 8080.

## Wait until HTTPS already works

Leave the current env file alone until both of these are true.

1. DNS for `tasks.alizo.casa` points at this server.
2. This command prints a page that contains `Application up`:

```bash
curl -fsS https://tasks.alizo.casa/up
```

If you change the env file first, login on the IP address stops working before HTTPS login works.

## What still works on port 8080 after you switch

`http://SERVER-IP:8080/up` can still return `Application up`.
Replace `SERVER-IP` with the machine's address.
That check does not use a login cookie.
The site files can still download on port 8080.

Login on `http://SERVER-IP:8080` will not work after the switch.
`SESSION_SECURE_COOKIE=true` makes the browser refuse the cookie on plain HTTP.
`SESSION_DOMAIN=tasks.alizo.casa` makes the cookie belong to that host, so the IP does not get it.
Sign in on `https://tasks.alizo.casa` instead.

## Back up the file

The file is `/var/www/taskchan/shared/.env`.

```bash
cp -a /var/www/taskchan/shared/.env /var/www/taskchan/shared/.env.bak-$(date -u +%Y%m%dT%H%M%SZ)
```

Keep that backup until you know login works.
Write down the backup file name.

## Edit with nano

```bash
nano /var/www/taskchan/shared/.env
```

Set these lines.
If a line is missing, add it.
`SESSION_DOMAIN` is `tasks.alizo.casa`.
Do not write `.alizo.casa`.
Do not put a dot in front of the name.
`TRUSTED_PROXIES` is `172.28.0.10`.
Do not set it to `*`.

```
APP_URL=https://tasks.alizo.casa
FRONTEND_URL=https://tasks.alizo.casa
SESSION_DOMAIN=tasks.alizo.casa
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=tasks.alizo.casa
CORS_ALLOWED_ORIGINS=https://tasks.alizo.casa
TRUSTED_PROXIES=172.28.0.10
CSP_CONNECT_SRC=
```

`CSP_CONNECT_SRC` stays empty.
The site and the API are the same host.

`VITE_API_URL` is not a line in this file.
The frontend build reads it.
Leave it empty.
You do not need a new frontend build when it was already empty.
Build again only if you change `VITE_API_URL` or `CSP_CONNECT_SRC`.

`HEALTHCHECK_URL` is not a line in this file.
Laravel does not read it.
GitHub Actions reads it.
The value for this server is `http://127.0.0.1:8080/up`.
If that GitHub variable is empty, deploys check port 80 (`http://127.0.0.1/up`).
Ask the person who manages GitHub variables to set it.
Do not put secrets in that variable.

In nano, save with Ctrl+O, then Enter.
Leave nano with Ctrl+X.

You do not edit nginx.
That file belongs to DevOps.
If login on `https://tasks.alizo.casa` jumps to an `http://` address, tell them.
Host nginx on port 8080 must keep the `X-Forwarded-Proto` header from the Docker proxy.
It must not replace that header with `$scheme`.
On port 8080, `$scheme` is `http`.

## Apply the config

```bash
cd /var/www/taskchan/current/backend
php artisan config:clear && php artisan config:cache
```

Run both commands from that `backend` directory.
`current` is the live release.
`config:cache` is what makes `TRUSTED_PROXIES` stick.
The app reads it from `config/trustedproxy.php`.

## Check

```bash
curl -fsS https://tasks.alizo.casa/up
```

The output contains `Application up`.

```bash
curl -I https://tasks.alizo.casa/up
```

The first line is `HTTP/2 200` or `HTTP/1.1 200`.

Open `https://tasks.alizo.casa` in a browser and log in.
Open the browser's cookie list.
The session cookie is named `task-chan-session` when `APP_NAME` is `Task-Chan`.
It shows the Secure flag.
`XSRF-TOKEN` shows the Secure flag too.
The domain is `tasks.alizo.casa`.

## Roll back

Use the backup name you wrote down.

```bash
cp -a /var/www/taskchan/shared/.env.bak-TIMESTAMP /var/www/taskchan/shared/.env
cd /var/www/taskchan/current/backend
php artisan config:clear && php artisan config:cache
```

Replace `TIMESTAMP` with the real backup name.
Then try the address that worked before the edit.
