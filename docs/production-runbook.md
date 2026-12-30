# Production runbook (srvtommy)

Run everything from `/var/www/orange`. Run artisan as `www-data`, never as root, or root-owned
cache files break the app. Set this once per shell; `$A` below means it:

```bash
cd /var/www/orange && A="sudo -u www-data php artisan"
```

## What runs

| Program (supervisor) | Does | Log (`storage/logs/`) |
|---|---|---|
| `orange-octane` | Web + APIs (Octane/RoadRunner on 127.0.0.1:8000) | `octane.log` |
| `orange-reverb` | Live updates, websockets (127.0.0.1:8080) | `reverb.log` |
| `orange-queue` | Wallet callbacks, webhooks, exports | `queue.log` |
| `orange-crash-loop` | Deep Dive rounds | `crash-loop.log` |
| `orange-crash-loop-lucky-duck` | Lucky Duck rounds | `crash-loop-lucky-duck.log` |
| `orange-crash-tick` | Crash multiplier ticks | `crash-tick.log` |

nginx (port 80) serves `public/` files, proxies `/app` to Reverb and everything else to Octane.
App errors from all of them: `storage/logs/laravel.log`.

## Look

```bash
supervisorctl status                              # all RUNNING?
tail -n 100 storage/logs/laravel.log
tail -f storage/logs/laravel.log                  # live (Ctrl+C to stop)
grep "production.ERROR" storage/logs/laravel.log | cut -c1-200 | tail -20
ss -ltnp | grep -E ':(80|8000|8080) '             # nginx, Octane, Reverb listening?
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8000/up   # Octane: 200
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1/up        # via nginx: 200
free -m; df -h /; top                             # memory, disk, CPU
```

Octane workers and how many requests each served:
```bash
./rr workers -c .rr.yaml -o version=3 -o rpc.listen=tcp://127.0.0.1:6001
```

## Load test

GET only: no bets, no wallet calls. Run it on the server, at a quiet time; players share the
same machine.

```bash
php scripts/loadtest.php --player -c 10,50,100 -n 1000 http://127.0.0.1   # player pages + game APIs
php scripts/loadtest.php -c 50 -n 2000 http://127.0.0.1/up                  # one URL
php scripts/loadtest.php -h                                                 # all options
```
Healthy: failed 0%, p99 stays low as "at once" grows. 502s or "no answer": not enough
workers or Octane down. Watch `top` in a second terminal while it runs.

Real bets (slot, dice) as a temporary operator with a stand-in wallet; deleted at the end:
```bash
$A loadtest:bets --concurrency=10,50,100 --bets=1000                 # wallet answers at once
$A loadtest:bets --concurrency=10,50,100 --bets=1000 --wallet-ms=80  # like a real operator's wallet
$A loadtest:bets --cleanup                                           # if a test was killed half-way
```
It ends with "Bets in the database: N (answered as placed: N) ✓" and "Deleted the test data".

## Restart

```bash
supervisorctl restart orange-octane      # web down / 502 / stuck
$A octane:reload                         # gentler: new workers, running requests finish
supervisorctl restart orange-reverb      # live updates not arriving
supervisorctl restart orange-queue       # callbacks/webhooks stuck
supervisorctl restart orange-crash-loop orange-crash-loop-lucky-duck orange-crash-tick   # crash rounds stuck
supervisorctl restart all                # everything
nginx -t && systemctl reload nginx       # after editing nginx config
```

## Deploy

```bash
cd /var/www/orange
git pull
composer install --no-dev --optimize-autoloader
$A migrate --force
$A config:cache
$A octane:reload                         # without this the web keeps the old code
$A queue:restart
supervisorctl restart orange-reverb orange-crash-loop orange-crash-loop-lucky-duck orange-crash-tick
```
One "Pusher error … port 8080" line during a deploy is normal (Reverb restarting).

## When something is wrong

| Symptom | Check | Fix |
|---|---|---|
| 502 Bad Gateway | `supervisorctl status orange-octane`, `octane.log` | `supervisorctl restart orange-octane` |
| Site shows old code | — | `$A config:cache && $A octane:reload` |
| Changed `.env`, no effect | — | `$A config:cache && $A octane:reload && $A queue:restart` |
| Games don't update live | `reverb.log`, `ss -ltnp \| grep 8080` | `supervisorctl restart orange-reverb` |
| "Pusher error … 8080" every minute | Reverb down | as above |
| Crash game frozen on a round | `crash-loop.log`, `crash-tick.log` | restart the crash programs |
| Operator says balance wrong / callbacks missing | `queue.log`, `$A queue:failed` | `$A queue:retry all` |
| Assistant doesn't answer | `grep "assistant\." storage/logs/laravel.log \| tail` | key/model in `.env`, then config:cache + octane:reload |
| "Permission denied" in storage | `ls -l storage/logs` | `chown -R www-data:www-data storage bootstrap/cache` |
| Database / Redis errors | `systemctl status postgresql redis-server`, `redis-cli ping` | `systemctl restart …` |
| Disk full | `df -h /`, `du -sh storage/logs/*` | empty a big log: `: > storage/logs/<file>.log` |

## Roll back Octane to php-fpm

```bash
cp /root/orange.nginx.fpm.bak /etc/nginx/sites-available/orange
systemctl start php8.3-fpm
nginx -t && systemctl reload nginx
```

More detail: [production-octane.md](production-octane.md).
