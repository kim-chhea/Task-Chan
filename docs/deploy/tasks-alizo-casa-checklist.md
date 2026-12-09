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
`SANCTUM_STATEFUL_DOMAINS=tasks.alizo.casa` means a visit from the IP does not start a login session.
Leave `SESSION_DOMAIN` empty. That cookie is host-only.
`SESSION_DOMAIN=tasks.alizo.casa` is an equivalent alternative.
Do not set `.alizo.casa`. A leading dot shares the cookie with every alizo.casa subdomain, including the main Alizo site.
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
Leave `SESSION_DOMAIN` empty. Do not write a value after the equals sign.
`SESSION_DOMAIN=tasks.alizo.casa` is an equivalent alternative if you prefer to name the host.
Do not write `.alizo.casa`.
A leading dot shares the cookie with every alizo.casa subdomain, including the main Alizo site.
`TRUSTED_PROXIES` is `172.28.0.10`.
Do not set it to `*`.
Alizo's docker compose file must keep the nginx container at `172.28.0.10`.
If that address changes, put the new address in `TRUSTED_PROXIES`.

```
APP_URL=https://tasks.alizo.casa
FRONTEND_URL=https://tasks.alizo.casa
SESSION_DOMAIN=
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
The deploy default is already `http://127.0.0.1:8080/up`.
Port 80 belongs to Alizo's Docker nginx.
Set the GitHub variable only when you need a different URL.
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

Run the artisan commands as the deploy user, not as root.
Root would own the cache file, and PHP may not be able to read it.
The usual account is `deploy`.
If your prompt is root, switch first:

```bash
sudo -u deploy -H bash
```

Then:

```bash
cd /var/www/taskchan/current/backend
php artisan config:clear && php artisan config:cache
```

Run both commands from that `backend` directory.
`current` is the live release.
`config:cache` freezes the env file as it is right now.
It does not lock one setting forever.
After any later edit to the env file, run those two commands again.

Leave the deploy user's shell if you switched into it.
Reload PHP so the workers read the new cache:

```bash
sudo systemctl reload php8.4-fpm
```

If that name is wrong, find the real one:

```bash
systemctl list-units | grep fpm
```

Use the name that list shows.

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
With an empty `SESSION_DOMAIN`, the cookie is host-only for `tasks.alizo.casa`.
It must not say `.alizo.casa`.

## Roll back

Use the backup name you wrote down.

```bash
cp -a /var/www/taskchan/shared/.env.bak-TIMESTAMP /var/www/taskchan/shared/.env
cd /var/www/taskchan/current/backend
php artisan config:clear && php artisan config:cache
sudo systemctl reload php8.4-fpm
```

Replace `TIMESTAMP` with the real backup name.
Run the artisan commands as the deploy user, not as root.
Reload PHP with the unit name from `systemctl list-units | grep fpm` when it is not `php8.4-fpm`.
Then try the address that worked before the edit.
