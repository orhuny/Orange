# Running Orange on Octane (RoadRunner)

Production serves HTTP with Laravel Octane on RoadRunner, behind nginx. Octane boots the app
once per worker and keeps it in memory, instead of booting it again for every request as
php-fpm does. The crash loops, crash tick, queue worker and Reverb are unchanged: they were
already long-running artisan processes.

Measured in a Linux container (PHP 8.3, opcache, 4 workers each side, 600 requests, 8 at a time),
compared with booting the app per request:

| Request | Per-request boot | Octane |
|---|---|---|
| Slot game page | 369 req/s, mean 21.7 ms | 1203 req/s, mean 6.7 ms |
| Admin sign-in page | 262 req/s, mean 30.5 ms | 405 req/s, mean 19.8 ms |

300 concurrent bets from 2 operators and 4 players across 3 games all landed on the right player,
operator, game and wallet, with a matching ledger. Each worker used about 100 MB.

## What the app does for Octane

- `config/octane.php`: RoadRunner by default. `max_execution_time` covers the longest request,
  one admin-assistant reply: `ASSISTANT_TIMEOUT × (ASSISTANT_MAX_RETRIES + 1) + 30` s (210 s by
  default). Override with `OCTANE_MAX_EXECUTION_TIME`.
- `config/permission.php`: `register_octane_reset_listener` is on, so a permission taken away
  from a role takes effect in every worker at once. Otherwise each worker would keep its own
  in-memory copy until it restarted.
- `bootstrap/app.php` trusts `X-Forwarded-For` from the connecting peer (nginx on 127.0.0.1).
  Without it the audit log and sign-in records would show 127.0.0.1 for everyone.
- The player and public game routes have no rate limit at all (routes/api.php).
- Code rules that keep this safe: no request state in `static` properties or singletons (the
  slot models' static caches hold read-only tables), no `exit`/`header()`/superglobals.

## Server: one-time setup

Run these as root in `/var/www/orange`, after deploying the code that adds Octane.

```bash
cd /var/www/orange
php -m | grep -E '^(sockets|pcntl|posix)$'      # all three must be listed
composer install --no-dev --optimize-autoloader
php vendor/bin/rr get-binary -n                # downloads ./rr for this OS
touch .rr.yaml
chown www-data:www-data rr .rr.yaml && chmod 755 rr
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan config:cache
```

Ports: Octane listens on 127.0.0.1:8000, and RoadRunner's control port on 127.0.0.1:6001
(port − 1999). Both must be free. Reverb stays on 8080.

### Supervisor (`/etc/supervisor/conf.d/orange.conf`)

```ini
[program:orange-octane]
command=php /var/www/orange/artisan octane:start --server=roadrunner --host=127.0.0.1 --port=8000 --workers=12 --max-requests=500
directory=/var/www/orange
user=www-data
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=60
stdout_logfile=/var/www/orange/storage/logs/octane.log
redirect_stderr=true
```

Then `supervisorctl reread && supervisorctl update`. Check it: `curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8000/up` should print 200.

`--workers` is how many requests run at the same time. A bet waits on the operator's wallet,
and an assistant reply on the model, so use more workers than CPU cores: about 2–4× the cores,
at about 100 MB of RAM each. srvtommy has 4 cores and 8 GB (6.4 GB free before Octane): 12 workers take
about 1.2 GB. If pages slow down at busy times while `top` shows the CPU is not maxed out, raise it to 16. `--max-requests=500` restarts each worker now and then, so a slow
leak can't grow.

### nginx

nginx keeps serving the static files and hands everything else to Octane, instead of to
php-fpm. Replace the `location ~ \.php$ { fastcgi_pass … }` block and the `try_files` that
ends in `/index.php` with:

```nginx
location / {
    try_files $uri @octane;
}

location @octane {
    proxy_http_version 1.1;
    proxy_set_header Host $http_host;
    proxy_set_header X-Forwarded-For $remote_addr;
    proxy_set_header Connection "";
    proxy_read_timeout 240s;          # longer than Octane's max_execution_time (210 s)
    proxy_pass http://127.0.0.1:8000;
}
```

Keep the existing Reverb websocket location as it is. `X-Forwarded-Proto` from Cloudflare is
passed on unchanged.

**Real visitor IPs behind Cloudflare.** nginx's `$remote_addr` is a Cloudflare edge address
unless nginx is told to read `CF-Connecting-IP` from Cloudflare's ranges. Without that the
audit log shows Cloudflare's addresses (as it did under php-fpm). To use real addresses:

```bash
{ for ip in $(curl -s https://www.cloudflare.com/ips-v4) $(curl -s https://www.cloudflare.com/ips-v6); do
    echo "set_real_ip_from $ip;"; done; echo "real_ip_header CF-Connecting-IP;"; } \
  > /etc/nginx/conf.d/cloudflare-real-ip.conf
```

Then `nginx -t && systemctl reload nginx`. Leave php-fpm running for a day: rolling back is
putting the old `location` back and reloading nginx. After that,
`systemctl disable --now php8.3-fpm`.

## Every deploy

The workers keep the old code in memory until they are reloaded, like opcache without
revalidation. After `git pull`, `composer install`, `migrate` and `config:cache`:

```bash
sudo -u www-data php artisan octane:reload      # graceful: running requests finish first
sudo -u www-data php artisan queue:restart
supervisorctl restart orange-crash-loop orange-crash-loop-lucky-duck orange-crash-tick
```

## Local development

Octane does not run on Windows (no pcntl). Develop with `php artisan serve` as before; run
composer with `--ignore-platform-req=ext-pcntl --ignore-platform-req=ext-posix
--ignore-platform-req=ext-sockets`. To try Octane locally, use Docker or WSL.
