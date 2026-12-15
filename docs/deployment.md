# Attendly deployment guide

This guide takes a fresh Linux server to a running Attendly backend. Use it together with `docs/pre-deploy-checklist.md`.

## 1. What the server needs

- PHP 8.4 or newer with the usual Laravel extensions (`pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, `curl`)
- MySQL 8 (the backend runs on MySQL only)
- Composer, Supervisor, cron and a web server (nginx or Apache) serving `backend/public` over HTTPS
- Node.js is only needed to build the frontend, which can live on a separate host such as Vercel

## 2. Backend setup

Run these in the `backend` folder on the server.

```bash
composer install --no-dev --optimize-autoloader
cp ../deploy/backend.env.production.example .env
nano .env                       # fill in every blank value
php artisan key:generate
php artisan migrate --force
php artisan db:seed --class=SettingsSeeder --force
php artisan attendly:create-admin
php artisan config:cache
```

Notes:

- Run only `SettingsSeeder`. The full `DatabaseSeeder` creates a demo admin with a known password.
- Use a new database password. The old one is in git history.
- `FRONTEND_URL` and `CORS_ALLOWED_ORIGINS` must both be the exact frontend address, for example `https://attendly.example.edu`, without a trailing slash.
- After every change to `.env`, run `php artisan config:cache` again.

## 3. Upload limits for selfies

A selfie can be up to 5 MB, so the request must be allowed to be a little larger.

nginx, inside the `server` block:

```nginx
client_max_body_size 6M;
```

`php.ini`:

```ini
upload_max_filesize = 6M
post_max_size = 8M
```

Restart nginx and PHP-FPM afterwards.

## 4. HTTPS

Phone cameras only work on HTTPS pages. Serve both the API and the frontend over HTTPS (for example with a Let's Encrypt certificate from Certbot) and use `https://` addresses in `.env`.

## 5. Scheduler

One cron entry runs every scheduled task: auto-mark absent, the 24-hour reminders, the daily selfie purge and the heartbeats. Open the crontab of the web server user (`sudo crontab -u www-data -e`) and add:

```cron
* * * * * cd /var/www/attendly/backend && php artisan schedule:run >> /dev/null 2>&1
```

Check it with `php artisan schedule:list`. It must list `attendance:mark-absent`, `events:send-reminders`, `attendance:purge-selfies`, `scheduler-heartbeat` and `RecordQueueHeartbeat`.

## 6. Queue worker

Organizer reminder emails are queued, so a worker must always be running. Copy `deploy/attendly-worker.conf` to `/etc/supervisor/conf.d/`, change the path and user to match your server, then:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start attendly-worker:*
```

After every deploy, restart it so it loads the new code: `sudo supervisorctl restart attendly-worker:*`.

## 7. Check the server

```bash
php artisan attendly:preflight
```

It checks the production settings, the database, the migrations, the admin account, and that the scheduler and the queue worker have really run in the last 5 minutes. Run it one minute after the cron entry and the worker are in place. Every line must say `PASS`. A `FAIL` line is followed by what to change.

## 8. Frontend

Build the frontend with the API address set. The build fails on purpose when it is missing.

```bash
cd frontend
VITE_API_BASE_URL=https://api.example.edu/api npm run build
```

On Vercel, set `VITE_API_BASE_URL` in the project environment variables instead. `frontend/vercel.json` already sends every path to `index.html`.

## 9. Selfie retention

Selfies are deleted automatically 90 days after the event. Change the period with `SELFIE_RETENTION_DAYS` in `.env`. The daily 03:00 task `attendance:purge-selfies` deletes the stored selfie images from the database. The attendance records stay. Students see the retention period on the selfie screen.

You can run it by hand at any time: `php artisan attendance:purge-selfies`.

## 10. Backups

`deploy/backup.sh` saves the database, which includes the attendance selfies. `deploy/restore-test.sh` proves a backup can be restored.

```bash
sudo mkdir -p /var/backups/attendly
APP_DIR=/var/www/attendly/backend bash deploy/backup.sh /var/backups/attendly
```

Run it every night from cron, shortly before the selfie purge:

```cron
30 2 * * * APP_DIR=/var/www/attendly/backend bash /var/www/attendly/deploy/backup.sh /var/backups/attendly >> /var/log/attendly-backup.log 2>&1
```

Test a restore once now and then once a month:

```bash
APP_DIR=/var/www/attendly/backend bash deploy/restore-test.sh /var/backups/attendly
```

It loads the newest database backup into a scratch database, prints the row counts of the main tables and removes the scratch database. It never touches the live database. The database user needs permission to create a database; if it does not, run the test with `RESTORE_DB_USER` and `RESTORE_DB_PASSWORD` set to an account that can.

Keep a second copy of `/var/backups/attendly` on another machine or storage service. A backup on the same disk is lost with the disk. Old backups are removed after 14 days (`KEEP_DAYS`), so a selfie deleted by the retention rule can stay in a backup for up to that long.