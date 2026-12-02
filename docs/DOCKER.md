# Attendly Docker Setup

Runs the whole stack locally with Docker Compose: MySQL 8.4, the Laravel API
(PHP-FPM 8.4 behind nginx), the React frontend (nginx), a queue worker and the
scheduler. MySQL is the only database used.

## Requirements

- Docker Desktop, or Docker Engine with Docker Compose v2
- Git

## First-time setup

From the repository root:

```bash
cp backend/.env.example backend/.env
docker compose up --build -d
```

The `backend/.env` file must exist before the first start, because Compose
mounts it into the containers. On first start the `app` container waits for
MySQL, generates `APP_KEY` if it is empty and runs `php artisan migrate --force`.

Then load the default platform settings once and create an admin account:

```bash
docker compose exec app php artisan db:seed --force
docker compose exec app php artisan attendly:create-admin admin@usjr.edu.ph "Admin Name"
```

The admin command asks for the password at the prompt. Use an address that
ends with the school domain set in `SCHOOL_DOMAIN` in `backend/.env`.

## Services

| Service       | Image / build        | Purpose                                      | Exposed         |
| ------------- | -------------------- | -------------------------------------------- | --------------- |
| `db`          | `mysql:8.4`          | MySQL database (`attendly`)                  | not published   |
| `app`         | `docker/backend.Dockerfile` | PHP-FPM, runs migrations on start     | not published   |
| `backend-web` | `nginx:alpine`       | Serves `backend/public` and passes PHP to `app` | not published |
| `frontend`    | `docker/frontend.Dockerfile` | React build + nginx, proxies `/api` | `8080` -> `80`  |
| `worker`      | backend image        | `php artisan queue:work`                     | not published   |
| `scheduler`   | backend image        | `php artisan schedule:work`                  | not published   |

Open the app at <http://localhost:8080>. The API is available through the
same address under `/api`, and the health endpoint is
<http://localhost:8080/up>.

## Day-to-day commands

```bash
docker compose ps                      # service status and health
docker compose logs -f app             # Laravel and PHP-FPM output
docker compose logs -f worker scheduler
docker compose exec app php artisan attendly:preflight
docker compose exec app php artisan migrate --force
docker compose down                    # stop, keep data
docker compose down -v                 # stop and delete database and storage
```

Laravel logs go to the container output (`LOG_CHANNEL=stderr`), so use
`docker compose logs` instead of reading `storage/logs`.

After changing backend or frontend code, rebuild the images:

```bash
docker compose up --build -d
```

## How requests flow

```
browser -> frontend (nginx :8080) -> backend-web (nginx) -> app (php-fpm :9000)
```

- `frontend` serves the built React app and proxies `/api/` and `/up` to
  `backend-web`, keeping the browser's host and port so signed links work.
- Uploads (selfies) are accepted up to 8 MB at both nginx layers; the API
  itself limits selfies to 5 MB.
- `backend-web` trusts the client address that `frontend` passes along, so
  rate limits and audit logs record the real client.

## Data and storage

- `mysql_data` volume: the MySQL data directory.
- `attendly_storage` volume: Laravel `storage/` (uploads, framework files),
  shared by `app`, `worker`, `scheduler` and, read-only, `backend-web`.

## Configuration

Container settings (database host, URLs, queue, cache and session drivers) are
set in the `app` service `environment` block of `docker-compose.yml` and take
priority over `backend/.env`. The `worker` and `scheduler` services reuse the
same block. Change the database passwords in `docker-compose.yml` before using
this setup anywhere other than your own machine.

To run the backend tests, use a local MySQL database named `attendly_test`
(see `backend/phpunit.xml`); the tests never use SQLite.

## Troubleshooting

- `app` stays `starting` for up to a minute on first start while migrations
  run. Check `docker compose logs app`.
- `backend/.env` appears as a folder: it did not exist when Compose first
  started. Run `docker compose down`, delete that folder, copy
  `backend/.env.example` to `backend/.env` and start again.
- `no such file or directory` for `attendly-entrypoint` on Windows: the script
  was checked out with CRLF line endings. The repository's `.gitattributes`
  keeps `*.sh` on LF; run `git add --renormalize .` and rebuild.
- Port `8080` is already in use: change the `ports` mapping of `frontend`
  and the URLs `APP_URL`, `FRONTEND_URL` and `CORS_ALLOWED_ORIGINS` in
  `docker-compose.yml` to match.