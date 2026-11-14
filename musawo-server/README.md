# Musawo server

**Musawo** ("doctor" in Runyankore / Luganda) connects the community to the doctor. When a student at Mbarara
University of Science and Technology (MUST) has a medical emergency, they report it in the Musawo app. The server
triages the report, finds the nearest suitable facility with a **verified, available** clinician, alerts that
facility's clinicians, and escalates automatically when nobody responds. SMS covers weak connectivity.

This repository is the **Core PHP backend + web dashboard** (no framework, no MVC). The Flutter app is in
`musawo_app/` (see its own README).

| Part | What it is |
|---|---|
| `public/api/v1/index.php` | JSON REST API for the app (single front file + route table) |
| `public/dashboard/` | Web dashboard for Super Admins, Facility Admins and clinicians |
| `includes/` | Shared functions: auth, RBAC, triage, routing, notifications, providers |
| `api_handlers/` | One procedural file per API endpoint group |
| `cli/` | Migrations, seeding, cron jobs, Super Admin creation, dev router |
| `database/` | `schema.sql`, `seed.sql`, numbered migrations |
| `storage/` | Logs, uploaded licence documents, caches (outside the web root) |
| `docs/` | API, deployment, design decisions, triage rules, ERD |
| `postman/` | Postman collection for every endpoint |
| `tests/` | `php tests/run.php` |

## Features

- **Facility registration** (public form with a Leaflet map picker, services, opening hours or 24/7) and approval by the Super Admin
- **Clinician sign-up** under an approved facility, licence document upload, verification by the Facility Admin
- **Availability**: one tap / one click, weekly shifts, automatic expiry to *unknown* without a heartbeat, *busy* during a case
- **Rule-based triage** stored in the database (base score + red flags + severity floors), plus an optional AI suggestion
- **Routing**: nearest open facility offering the service with an available clinician (Haversine in SQL), hospital preference for critical cases
- **Atomic accept** (two clinicians can never take the same case), **automatic escalation** by cron *and* by the student's status poll, **unassigned alert**
- **Notifications**: in-app inbox + FCM push (HTTP v1) + SMS fallback (Africa's Talking) + email, with delivery log and retries
- **Dashboard**: role-aware home with charts, live case board over Server-Sent Events (polling fallback), maps, verification queue with document viewer, reports with CSV export, users, roles and permissions, settings, audit log
- **Security**: PDO prepared statements, Argon2id / bcrypt, CSRF, CSP with nonces, login lockout, rate limits, JWT + rotating refresh tokens, facility scope in every query, uploads outside the web root, privacy consent and data retention

## Requirements

PHP 8.1+ (`pdo_mysql`, `mbstring`, `curl`, `openssl`, `fileinfo`), MySQL 8 or MariaDB 10.6+, Composer 2.
Only three Composer packages are used: `firebase/php-jwt`, `phpmailer/phpmailer`, `vlucas/phpdotenv`.

## Quick start (local development)

```bash
git clone <repository-url> musawo-server && cd musawo-server
composer install

# Database
mysql -u root -p -e "CREATE DATABASE musawo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; \
  CREATE USER 'musawo'@'localhost' IDENTIFIED BY 'musawo-dev'; GRANT ALL ON musawo.* TO 'musawo'@'localhost'; \
  GRANT ALL ON musawo_test.* TO 'musawo'@'localhost';"

# Configuration
cp .env.example .env
#   APP_ENV=development
#   APP_URL=http://127.0.0.1:8000
#   APP_KEY=...      php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
#   JWT_SECRET=...   (run it again: a different value)
#   DB_NAME=musawo  DB_USER=musawo  DB_PASS=musawo-dev

php cli/migrate.php        # create the tables (or import database/schema.sql)
php cli/seed.php           # reference data + DEMO data   (production: php cli/seed.php --no-demo)

# Web server (dashboard + API) with the development router
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8000 -t public cli/dev_router.php
```

Open <http://127.0.0.1:8000> and sign in with a demo account below. The Android emulator reaches the same server at
`http://10.0.2.2:8000/api/v1`.

Without Firebase, Africa's Talking or SMTP configured, everything still works: pushes are logged as *skipped*,
SMS is off, and emails are written to `storage/logs/mail-YYYY-MM-DD.log` (password-reset links can be copied from there).

Run the cron jobs by hand while developing (or add them to your crontab, see `docs/DEPLOYMENT.md`):

```bash
php cli/cron_escalation.php --once
php cli/cron_notifications.php --once
php cli/cron_availability.php
```

## DEMO logins

**These accounts exist only when the DEMO part of `database/seed.sql` was loaded.** All names start with "DEMO",
emails use the reserved `.test` domain and phone numbers are placeholders. With `APP_ENV=production` every demo
account is forced to choose a new password at first sign-in. Never leave them active in production.

| Role | Email | Password | Notes |
|---|---|---|---|
| Super Admin | `admin@musawo.test` | `Demo@Admin2026` | Everything |
| Facility Admin | `fadmin1@musawo.test` | `Demo@Facility2026` | DEMO - Campus Referral Hospital |
| Facility Admin | `fadmin2@musawo.test` | `Demo@Facility2026` | DEMO - Kakoba Health Centre |
| Facility Admin | `fadmin3@musawo.test` | `Demo@Facility2026` | DEMO - Ruharo Community Clinic |
| Facility Admin | `fadmin4@musawo.test` | `Demo@Facility2026` | DEMO - Kihumuro Medical Centre |
| Doctor (verified, available) | `doctor1@musawo.test` | `Demo@Doctor2026` | Campus Referral Hospital, trauma |
| Nurse (verified, available) | `doctor2@musawo.test` | `Demo@Doctor2026` | Campus Referral Hospital |
| Clinical officer (verified, on call) | `doctor3@musawo.test` | `Demo@Doctor2026` | Campus Referral Hospital |
| Midwife (verified, available) | `doctor4@musawo.test` | `Demo@Doctor2026` | Kakoba Health Centre |
| Clinical officer (verified, off duty, has shifts) | `doctor5@musawo.test` | `Demo@Doctor2026` | Kakoba Health Centre, paediatrics |
| Doctor (verified, on call) | `doctor6@musawo.test` | `Demo@Doctor2026` | Ruharo Community Clinic, mental health |
| Doctor (verified, available) | `doctor7@musawo.test` | `Demo@Doctor2026` | Kihumuro Medical Centre, trauma |
| Nurse (verified, unknown) | `doctor8@musawo.test` | `Demo@Doctor2026` | Kihumuro Medical Centre |
| Doctor (pending verification) | `pending1@musawo.test` | `Demo@Doctor2026` | Campus Referral Hospital |
| Nurse (pending verification) | `pending2@musawo.test` | `Demo@Doctor2026` | Ruharo Community Clinic |
| Student | `student1@musawo.test` | `Demo@Student2026` | |
| Student | `student2@musawo.test` | `Demo@Student2026` | |
| Student | `student3@musawo.test` | `Demo@Student2026` | |

Demo availability starts at seed time. Clinicians who never sign in drop to *unknown* after
`AVAILABILITY_TIMEOUT_HOURS` (4 h), exactly like real ones; sign in or set the status again from the dashboard
before a demo.

## Tests

```bash
php tests/run.php            # all PHP tests
php tests/run.php escalation # one file
```

The runner builds a separate database (`TEST_DB_NAME`, default `<DB_NAME>_test`) from `schema.sql` + `seed.sql`
before each test file, so your data is never touched. The DB user needs rights on that database. Covered: triage
scoring, Haversine ranking and the critical hospital preference, the concurrent accept race (real parallel PHP
processes), escalation rounds with concurrent checks, unassigned alerts, availability expiry, RBAC and facility
scope including access to personal health data. App tests: `cd musawo_app && flutter test`.

## Documentation

- [docs/API.md](docs/API.md): every endpoint with real request, response and error examples
- [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md): cPanel and Ubuntu VPS, cron, SSL, Firebase, Africa's Talking, Flutter release, smoke test
- [docs/TRIAGE_RULES.md](docs/TRIAGE_RULES.md): how severity is scored and the default rules (need clinical sign-off)
- [docs/ERD.md](docs/ERD.md): database diagram (Mermaid)
- [docs/DECISIONS.md](docs/DECISIONS.md): design decisions where the specification was open
- [docs/PRIVACY.md](docs/PRIVACY.md): personal data handled, who can see it, retention
- [postman/Musawo.postman_collection.json](postman/Musawo.postman_collection.json): import into Postman, run *POST /auth/login* first
- [toDo.md](toDo.md): the build tracker against the specification

## Before go-live

1. Have qualified clinicians review and sign off `docs/TRIAGE_RULES.md`.
2. Replace the placeholder campus emergency number and Musawo SMS number (Dashboard → Settings).
3. Load reference data only (`php cli/seed.php --no-demo`), create the real Super Admin, and keep `APP_ENV=production`.
4. Configure Firebase, Africa's Talking (live) and SMTP, then run the smoke test in `docs/DEPLOYMENT.md`.
