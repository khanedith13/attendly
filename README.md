# Attendly: Event Registration and Attendance System

Attendly is a web-based campus event platform for publishing events, registering
students, and recording attendance in and out with QR codes and selfies. It has
separate workspaces for **Students**, **Organizers** and **Admins**.

## Contents

- [Features](#features)
- [Technology stack](#technology-stack)
- [Architecture](#architecture)
- [Repository layout](#repository-layout)
- [Database](#database)
- [Local setup](#local-setup)
- [Docker](#docker)
- [Configuration](#configuration)
- [Scheduled and background tasks](#scheduled-and-background-tasks)
- [Tests and code quality](#tests-and-code-quality)
- [Deployment](#deployment)
- [Security and privacy](#security-and-privacy)
- [Not included](#not-included)
- [Project documentation](#project-documentation)

## Features

### Accounts

- Students and organizers sign up with a school email address (`@usjr.edu.ph`
  by default). Admin accounts cannot be created through sign-up.
- The email address must be verified before the first login.
- Organizer accounts start as **pending** until an admin approves them. Pending
  organizers can save drafts but cannot publish.
- Password reset by email. A reset signs the account out everywhere.
- Optional emailed 6-digit login code for admins (off by default).
- In-app notification bell for each role.

### Students

- Browse events, register, and cancel a registration before the event starts.
- View registrations and tickets.
- Receive a confirmation email on registration (when the organizer enables it).
- Attendance in and out by scanning the event's QR codes, with a selfie each
  time, followed by an on-screen receipt.
- Maintain student ID, course and year level, notification preferences and
  password.

### Guest attendance (no login)

Opening a QR link while logged out shows a form for student ID, name, email,
course and year level, plus a selfie. The details must match the profile of a
student who is registered for that event.

### Organizers

- Dashboard with event, registration and attendance summaries.
- Create, edit, publish and cancel events (categories: Technology, Leadership,
  Career, Community).
- Separate Attendance In and Attendance Out QR codes per event, which can be
  refreshed and downloaded.
- Attendee list with attendance selfies, registration list and CSV export.
- Send a reminder message by email to registered students.
- Organization profile and notification preferences.

### Admins

- Dashboard and review queue.
- Add and update users; approve, reject, suspend and reactivate organizers.
- Approve or flag events.
- Platform-wide attendance records and audit log.
- CSV export of admin lists and reports.
- Settings: school domain, event approval, organizer sign-up, late grace period,
  automatic absence marking, session timeout, admin two-factor and email alerts.

### Rules worth knowing

| Rule | Behaviour |
| --- | --- |
| Capacity | Registration is refused when the event is full. |
| Registration window | Closes when the event starts. |
| Attendance in | Only during the event's scheduled time. |
| Late | Checked in more than 15 minutes after the start (configurable). |
| Absent | Set automatically after the event for students who never checked in. |
| One session at a time | A student must check out before checking in elsewhere. |
| Event approval | Off by default. When on, published events wait for an admin. |
| Flagged events | Hidden from students, and attendance is blocked. |
| Session timeout | 60 minutes of inactivity (configurable). Logins last 1 day, or 30 days with "remember me". |

## Technology stack

| Layer | Technology |
| --- | --- |
| Frontend | React 19, React Router 7, Axios, plain CSS |
| Frontend build | Vite 8 |
| QR codes | `qrcode.react` (generate), `@zxing/browser` (scan) |
| Backend | PHP 8.4, Laravel 13 (JSON API only) |
| Authentication | Laravel Sanctum bearer tokens |
| Database | MySQL 8 (the only supported database) |
| Queue, cache, sessions | Database drivers |
| Containers | Docker Compose with nginx and PHP-FPM |

## Architecture

```text
Browser
  |
  v
React single-page app  (Vite dev server, static host or nginx)
  |
  |  JSON over HTTP, /api/...
  v
Laravel API  -->  MySQL
  |                 ^
  |                 |
  +-- scheduler and queue worker
  +-- mail server (verification, reset, login code, confirmations, reminders, alerts)
```

The backend separates controllers, form requests (validation), middleware
(role and account status) and services (registration, attendance, reminders,
absence marking and settings).

## Repository layout

```text
backend/     Laravel API (app, routes, database, tests)
frontend/    React application
docker/      Dockerfiles and nginx configuration
deploy/      Production env template, worker config, backup scripts
docs/        Requirements, design, database and deployment documents
docker-compose.yml
start-attendly.bat
```

## Database

Application tables:

| Table | Holds |
| --- | --- |
| `users` | Accounts, role, status, student ID, course, year level, preferences |
| `event_organizers` | Organization profile, one per organizer user |
| `events` | Schedule, venue, capacity, status, review status, the two QR tokens |
| `registrations` | One per student and event, `registered` or `cancelled` |
| `attendances` | One per registration: time in/out, `present`, `late` or `absent` |
| `attendance_selfies` | The check-in and check-out selfie images of an attendance, stored in the database (one per direction) |
| `settings` | Platform settings as key/value pairs |
| `audit_logs` | Actor, action, target, result and IP address |

```text
users 1--0..1 event_organizers 1--* events 1--* registrations 1--0..1 attendances
users 1--* registrations
users 1--* audit_logs
```

Laravel also creates its own tables for tokens, password resets, cache,
sessions and queued jobs. The migrations in `backend/database/migrations` are
the source of truth.

## Local setup

### Requirements

- PHP 8.4.1 or newer, with the usual Laravel extensions including `pdo_mysql`
- Composer
- Node.js 20.19+ or 22.13+, with npm
- MySQL 8
- Git

### 1. Clone

```bash
git clone https://github.com/khanedith13/attendly.git
cd attendly
```

### 2. Create the database

```sql
CREATE DATABASE attendly;
```

### 3. Backend

```bash
cd backend
composer install
cp .env.example .env          # Windows Command Prompt: copy .env.example .env
php artisan key:generate
```

Set the `DB_*` values in `.env`, then:

```bash
php artisan migrate
php artisan db:seed           # default settings only, no accounts or events
php artisan attendly:create-admin you@usjr.edu.ph "Your Name"
php artisan serve
```

The admin command asks for a password of at least 12 characters. The project
ships no demo accounts or default passwords.

### 4. Frontend

In a second terminal:

```bash
cd frontend
npm install
cp .env.example .env.local    # API address: http://127.0.0.1:8000/api
npm run dev
```

Open <http://localhost:5173>.

### 5. Background processes

In two more terminals, from `backend`:

```bash
php artisan queue:work        # delivers organizer reminders
php artisan schedule:work     # absences, automatic reminders, selfie purge
```

### Email during development

`MAIL_MAILER=log` is the default, so no email is sent. Verification links, reset
links and login codes are written to `backend/storage/logs/laravel.log`. Open
the verification link from there before logging in with a new account.

### Scanning from a phone

Browsers allow camera access only on HTTPS pages (or `localhost`). QR codes
point to the address the organizer is using, so codes generated on `localhost`
do not work on another device.

### Windows shortcut

After the setup above, `start-attendly.bat` starts the backend and frontend
servers, opens the project in VS Code and opens the Chrome profile picker. It
does not start MySQL, the queue worker or the scheduler.

## Docker

Runs MySQL, the API, the frontend, a queue worker and the scheduler.

```bash
cp backend/.env.example backend/.env
docker compose up --build -d
docker compose exec app php artisan db:seed --force
docker compose exec app php artisan attendly:create-admin admin@usjr.edu.ph "Admin Name"
```

Open <http://localhost:8080>. See [docs/DOCKER.md](docs/DOCKER.md).

## Configuration

`backend/.env` (see `.env.example`):

| Variable | Purpose |
| --- | --- |
| `APP_URL` | Backend address |
| `FRONTEND_URL` | Frontend address, used in email links |
| `CORS_ALLOWED_ORIGINS` | Origins allowed to call the API |
| `SCHOOL_DOMAIN` | Initial allowed email domain; set it before seeding |
| `SELFIE_RETENTION_DAYS` | Days selfies are kept after an event (default 90) |
| `APP_TIMEZONE` | Timezone for event times (default `Asia/Manila`) |
| `DB_*` | MySQL connection |
| `MAIL_*` | Outgoing email |

`frontend/.env.local`:

| Variable | Purpose |
| --- | --- |
| `VITE_API_BASE_URL` | API address including `/api`; required for production builds |

Never commit `.env` files or secrets.

## Scheduled and background tasks

| Task | When | Effect |
| --- | --- | --- |
| `attendance:mark-absent` | Every 5 minutes | Marks no-shows of ended events |
| `events:send-reminders` | Every 5 minutes | Emails students about events starting within 24 hours |
| `attendance:purge-selfies` | Daily at 03:00 | Deletes selfies past the retention period |
| Heartbeats | Every minute | Lets the preflight check confirm the scheduler and worker run |

## Tests and code quality

Backend tests use a MySQL database named `attendly_test`. Create it first; the
connection settings are in `backend/phpunit.xml`.

```bash
cd backend
php artisan test
```

Frontend:

```bash
cd frontend
npm run lint
npm run format:check
npm run build                 # needs VITE_API_BASE_URL
```

## Deployment

The backend runs on a Linux server with HTTPS, cron and a supervised queue
worker. The frontend is a static build that can be hosted separately, for
example on Vercel.

- [Deployment guide](docs/deployment.md)
- [Pre-deployment checklist](docs/pre-deploy-checklist.md)

On the server, `php artisan attendly:preflight` checks the production settings.

## Security and privacy

- Role and account-status checks are enforced by the API.
- Login, sign-up, password reset, verification, guest attendance and organizer
  reminders are rate limited.
- Suspended accounts cannot log in or record attendance.
- Selfies are stored in the database, served through access-controlled or signed
  links, and deleted after the retention period. Attendance records remain.
- Account activity and administrative actions are written to the audit log.

## Not included

- Waiting list for full events
- Saving a profile picture (the upload control only previews it)
- Demo data

## Project documentation

These are in `docs/`. The requirements, design and planning documents predate
parts of the current code.

| File | Contents |
| --- | --- |
| `attendly_SRS.docx` | Software requirements specification |
| `Attendly_High_Level_Design.docx` | High-level design |
| `Attendly_Low_Level_Design.docx` | Low-level design |
| `Attendly_Web Architecture.png` | Architecture diagram |
| `Attendly_WBS.xlsx` | Work breakdown structure |
| `Attendly_Figma.zip` | UI design export |
| `database/schema-decisions.md` | Database decisions |
| `database/Updated Attendly SQL.sql` | SQL schema |
| `Updated Attendly ERD.mwb` | MySQL Workbench ERD |
| `DOCKER.md`, `deployment.md`, `pre-deploy-checklist.md` | Running and deploying |

No `LICENSE` file is included.
