# Musawo deployment guide

This guide installs the Musawo server (Core PHP API + web dashboard + cron jobs) and builds the Flutter app.
It covers two hosting options:

- **A. Shared cPanel hosting** (PHP 8.1+, MySQL/MariaDB, cron, no root access)
- **B. Ubuntu 22.04 / 24.04 VPS** (Nginx + PHP-FPM + MariaDB, root access)

Then: Firebase (push), Africa's Talking (SMS), email, the Flutter release build, and a smoke-test checklist.

Throughout, `musawo.example.com` stands for your domain and `/home/USER/musawo-server` (cPanel) or
`/var/www/musawo-server` (VPS) for the install folder. Replace them with your own values.

---

## 0. Requirements

| Component | Version / requirement |
|---|---|
| PHP | 8.1, 8.2 or 8.3 with extensions `pdo_mysql`, `mbstring`, `curl`, `openssl`, `fileinfo`, `json` (and `sodium` for Argon2id, optional) |
| Database | MySQL 8.0+ or MariaDB 10.6+ (InnoDB, utf8mb4) |
| Composer | 2.x (or upload the `vendor/` folder built on another machine) |
| Web server | Apache with `mod_rewrite` + `mod_headers` (cPanel), or Nginx (VPS) |
| HTTPS | Required in production (secure cookies, HSTS, FCM / app traffic) |
| Cron | Three jobs: every minute, every minute, every 5 minutes |
| Flutter | 3.22+ (Dart 3.4+), Android SDK 34, JDK 17 (to build the app only) |

Folder layout: **only `public/` is web-accessible.** Everything else (`.env`, `includes/`, `api_handlers/`,
`storage/`, `database/`, `vendor/`, `cli/`) must sit outside the web root.

---

## A. Shared cPanel hosting

### A1. Upload the code

1. Create a ZIP of the `musawo-server` folder (or download the release ZIP).
2. cPanel → **File Manager** → open your home folder (`/home/USER`), **not** `public_html`.
3. Upload the ZIP and **Extract** it, so you get `/home/USER/musawo-server/`.

### A2. Point the domain at `public/`

- **Subdomain or addon domain (recommended):** cPanel → **Domains** → *Create A New Domain* (or edit the
  existing one) → uncheck *Share document root* → set **Document Root** to `musawo-server/public`.
- **Main domain whose document root cannot be changed:** move the whole `musawo-server` folder's contents into
  `public_html/`. The `.htaccess` in the project root then forwards every request into `public/` and blocks the
  other folders. This works, but a separate document root is safer.

### A3. Create the database

1. cPanel → **MySQL Databases** → create a database, for example `USER_musawo`.
2. Create a user, for example `USER_musawo`, with a long random password.
3. *Add User To Database* → **ALL PRIVILEGES**.

### A4. Import the schema and seed data

Choose one route:

**Route 1: phpMyAdmin (no terminal needed)**

1. cPanel → **phpMyAdmin** → select `USER_musawo` → **Import**.
2. Import `database/schema.sql` (it also records migration 0001 as applied).
3. Import `database/seed.sql`.
   - For **production without demo data**: open a copy of `seed.sql`, delete everything from the line
     `-- >>> DEMO DATA BELOW` to the end, save it as `seed-production.sql`, and import that file instead.

**Route 2: cPanel Terminal (if your plan has it)**

```bash
cd ~/musawo-server
php cli/migrate.php              # creates every table
php cli/seed.php --no-demo       # production: reference data only
# or: php cli/seed.php           # development / demo: reference + DEMO data
```

### A5. Configure `.env`

1. In File Manager, copy `.env.example` to `.env` (same folder as `composer.json`).
2. Edit `.env`. At minimum:

```ini
APP_ENV=production
APP_URL=https://musawo.example.com
APP_KEY=<64 random hex characters>
JWT_SECRET=<another 64 random hex characters>
DB_HOST=localhost
DB_NAME=USER_musawo
DB_USER=USER_musawo
DB_PASS=<the database password>
CORS_ORIGINS=https://musawo.example.com
CAMPUS_EMERGENCY_NUMBER=+2567XXXXXXXX
```

Generate the two secrets on any machine with PHP: `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`
(run it twice: `APP_KEY` and `JWT_SECRET` must be different). Fill in the Firebase, Africa's Talking and SMTP
sections using sections C, D and E below.

### A6. Install the PHP libraries

The server needs exactly three Composer packages: `firebase/php-jwt`, `phpmailer/phpmailer`, `vlucas/phpdotenv`.

- **With cPanel Terminal:**
  ```bash
  cd ~/musawo-server
  composer install --no-dev --optimize-autoloader
  ```
  If `composer` is not installed: `curl -sS https://getcomposer.org/installer | php` then `php composer.phar install --no-dev --optimize-autoloader`.
- **Without a terminal:** run the same `composer install --no-dev --optimize-autoloader` on your own computer
  (PHP 8.1+), then upload the resulting `vendor/` folder into `/home/USER/musawo-server/vendor/`.

Opening the site before `vendor/` exists shows: *"Musawo is not installed yet: the vendor/ folder is missing."*

### A7. Select PHP 8.1+ and extensions

cPanel → **MultiPHP Manager** → set the domain to PHP 8.1 or newer.
cPanel → **Select PHP Version → Extensions** (CloudLinux) or **MultiPHP INI Editor**: make sure `pdo_mysql`,
`mbstring`, `curl`, `fileinfo` and `openssl` are enabled. Recommended INI values:

```ini
upload_max_filesize = 6M
post_max_size = 8M
max_execution_time = 60
display_errors = Off
```

### A8. Folder permissions

`storage/` must be writable by PHP (logs, uploaded licence documents, the FCM token cache, cron locks):

```bash
chmod 750 ~/musawo-server/storage ~/musawo-server/storage/*
chmod 750 ~/musawo-server/storage/uploads/doctor_docs
chmod 640 ~/musawo-server/.env
```

(In File Manager: right-click → *Change Permissions*.) On cPanel, PHP runs as your user, so 750/640 is enough.

### A9. Create the first Super Admin (production)

Skip this if you imported the DEMO data. Otherwise, in cPanel Terminal:

```bash
php ~/musawo-server/cli/create_super_admin.php
```

No terminal? Import the demo seed once, sign in as `admin@musawo.test`, create your own Super Admin under
**Users**, then suspend the demo accounts (or start again without demo data once you have terminal access).

### A10. Cron jobs (exact lines)

cPanel → **Cron Jobs** → add these three. Use the PHP **CLI** binary of your PHP version. Common paths are
`/usr/local/bin/php` or `/opt/cpanel/ea-php81/root/usr/bin/php` (find yours with `which php` in Terminal,
or ask your host).

| Schedule | Command |
|---|---|
| `* * * * *` (every minute) | `/usr/local/bin/php /home/USER/musawo-server/cli/cron_escalation.php >> /home/USER/musawo-server/storage/logs/cron.log 2>&1` |
| `* * * * *` (every minute) | `/usr/local/bin/php /home/USER/musawo-server/cli/cron_notifications.php >> /home/USER/musawo-server/storage/logs/cron.log 2>&1` |
| `*/5 * * * *` (every 5 minutes) | `/usr/local/bin/php /home/USER/musawo-server/cli/cron_availability.php >> /home/USER/musawo-server/storage/logs/cron.log 2>&1` |

What they do:

- `cron_escalation.php` runs for about 55 seconds and checks pending cases every 5 seconds: it moves a case to the
  next facility when nobody accepted within the timeout, and raises the unassigned alert after the last round.
  (The student app's status poll runs the same check, so escalation continues even if cron is late.)
- `cron_notifications.php` sends the SMS fallback for new-case alerts not opened within 30 seconds, and retries
  failed push / SMS / email deliveries (up to 3 times, after 1, 5 and 15 minutes).
- `cron_availability.php` applies weekly shift start / end, sets silent clinicians to `unknown` after
  `AVAILABILITY_TIMEOUT_HOURS` with a warning push, and once a day purges expired tokens and applies the
  data-retention setting.

Each job takes a lock in `storage/cache/`, so overlapping runs simply skip. Some hosts do not allow jobs more
often than every 5 minutes: escalation then relies mainly on the app's 5-second status poll. Ask the host,
or use a VPS for production.

### A11. SSL

cPanel → **SSL/TLS Status** → *Run AutoSSL* for the domain (free Let's Encrypt / Sectigo certificate).
Then force HTTPS: cPanel → **Domains** → *Force HTTPS Redirect* → on. HSTS is sent automatically once the site
is reached over HTTPS.

### A12. SSE on shared hosting

The live case board uses Server-Sent Events from `/dashboard/sse.php`. Each connection is held for about 25
seconds and then reconnects, so it works within shared-hosting limits. If your host buffers responses (the board
shows *"Live (polling every 5 s)"* instead of *"Live"*), it has fallen back to polling, which is fine. To help
Apache not buffer, make sure `mod_deflate` does not compress `text/event-stream`; the script also sends
`X-Accel-Buffering: no` and padding.

---

## B. Ubuntu 22.04 / 24.04 VPS (Nginx + PHP-FPM + MariaDB)

### B1. Packages

```bash
sudo apt update && sudo apt -y upgrade
sudo apt -y install nginx mariadb-server unzip git curl \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-curl php8.3-xml php8.3-zip php8.3-intl
# Ubuntu 22.04 ships PHP 8.1: use php8.1-* instead of php8.3-* (or add ppa:ondrej/php for 8.3).
php -v
```

Composer:

```bash
curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
sudo php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
```

### B2. Database

```bash
sudo mysql_secure_installation
sudo mariadb <<'SQL'
CREATE DATABASE musawo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'musawo'@'localhost' IDENTIFIED BY 'CHANGE-ME-long-random-password';
GRANT ALL PRIVILEGES ON musawo.* TO 'musawo'@'localhost';
FLUSH PRIVILEGES;
SQL
```

### B3. Code, libraries, configuration

```bash
sudo mkdir -p /var/www && cd /var/www
sudo git clone <your-repository-url> musawo-server     # or unzip the release here
cd /var/www/musawo-server
sudo composer install --no-dev --optimize-autoloader
sudo cp .env.example .env
sudo nano .env        # APP_ENV=production, APP_URL, APP_KEY, JWT_SECRET, DB_*, FCM_*, AT_*, SMTP_*
php cli/migrate.php
php cli/seed.php --no-demo        # production (or: php cli/seed.php for demo data)
php cli/create_super_admin.php
```

### B4. File permissions

```bash
sudo chown -R root:www-data /var/www/musawo-server
sudo find /var/www/musawo-server -type d -exec chmod 750 {} \;
sudo find /var/www/musawo-server -type f -exec chmod 640 {} \;
sudo chown -R www-data:www-data /var/www/musawo-server/storage
sudo chmod -R 770 /var/www/musawo-server/storage
sudo chmod 640 /var/www/musawo-server/.env && sudo chgrp www-data /var/www/musawo-server/.env
```

PHP-FPM (user `www-data`) can read the code and `.env` and write only to `storage/`.

### B5. PHP-FPM settings

`/etc/php/8.3/fpm/conf.d/90-musawo.ini`:

```ini
upload_max_filesize = 6M
post_max_size = 8M
max_execution_time = 60
display_errors = Off
log_errors = On
expose_php = Off
```

In `/etc/php/8.3/fpm/pool.d/www.conf` give room for SSE connections (each open board holds a worker for ~25 s):

```ini
pm = dynamic
pm.max_children = 30
pm.start_servers = 5
pm.min_spare_servers = 5
pm.max_spare_servers = 10
```

```bash
sudo systemctl restart php8.3-fpm
```

### B6. Nginx server block

`/etc/nginx/sites-available/musawo`:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name musawo.example.com;

    root /var/www/musawo-server/public;
    index index.php;
    charset utf-8;
    client_max_body_size 8m;

    # Security headers (dashboard pages also send their own CSP with a script nonce from PHP)
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    server_tokens off;

    # Never serve dotfiles (.env, .git, .htaccess) or backups
    location ~ /\. { deny all; return 404; }
    location ~* \.(sql|log|ini|bak|sh|md|lock)$ { deny all; return 404; }

    # REST API: single front file
    location /api/v1/ {
        try_files $uri /api/v1/index.php$is_args$args;
    }

    # Server-Sent Events: no buffering, long read timeout
    location = /dashboard/sse.php {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_buffering off;
        proxy_buffering off;
        gzip off;
        fastcgi_read_timeout 60s;
        add_header Cache-Control "no-cache";
        add_header X-Accel-Buffering "no";
    }

    location / {
        try_files $uri $uri/ /index.php$is_args$args;
    }

    # No PHP may run from the asset folder
    location ^~ /assets/ {
        location ~ \.php$ { deny all; }
        expires 7d;
        access_log off;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param HTTP_AUTHORIZATION $http_authorization;
        # PHP sends these too; hide its copies so each header appears once
        fastcgi_hide_header X-Content-Type-Options;
        fastcgi_hide_header X-Frame-Options;
        fastcgi_hide_header Referrer-Policy;
        fastcgi_read_timeout 60s;
    }

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml;
}
```

Enable it:

```bash
sudo ln -s /etc/nginx/sites-available/musawo /etc/nginx/sites-enabled/musawo
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

### B7. SSL with Certbot

```bash
sudo apt -y install certbot python3-certbot-nginx
sudo certbot --nginx -d musawo.example.com --redirect -m you@example.com --agree-tos
sudo systemctl status certbot.timer     # renewals run automatically
```

Certbot adds the `listen 443 ssl` block and the HTTP → HTTPS redirect. Add HSTS inside the 443 block:
`add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;` then reload Nginx.

### B8. Crontab

```bash
sudo crontab -u www-data -e
```

```cron
# Musawo
* * * * *   /usr/bin/php /var/www/musawo-server/cli/cron_escalation.php     >> /var/www/musawo-server/storage/logs/cron.log 2>&1
* * * * *   /usr/bin/php /var/www/musawo-server/cli/cron_notifications.php  >> /var/www/musawo-server/storage/logs/cron.log 2>&1
*/5 * * * * /usr/bin/php /var/www/musawo-server/cli/cron_availability.php   >> /var/www/musawo-server/storage/logs/cron.log 2>&1
```

Running as `www-data` keeps file ownership in `storage/` consistent with PHP-FPM.

### B9. Log rotation

`/etc/logrotate.d/musawo`:

```
/var/www/musawo-server/storage/logs/*.log {
    daily
    rotate 30
    compress
    delaycompress
    missingok
    notifempty
    su www-data www-data
    create 0640 www-data www-data
}
```

The application already writes one file per day (`app-YYYY-MM-DD.log`, `php-YYYY-MM-DD.log`, `mail-YYYY-MM-DD.log`);
logrotate compresses and removes old ones and rotates `cron.log`. Test with `sudo logrotate -d /etc/logrotate.d/musawo`.

### B10. Firewall and backups

```bash
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
# Nightly database backup (root crontab):
# 30 2 * * * mysqldump --single-transaction musawo | gzip > /var/backups/musawo-$(date +\%F).sql.gz && find /var/backups -name 'musawo-*.sql.gz' -mtime +14 -delete
```

Back up `storage/uploads/` (licence documents) as well.

---

## C. Firebase setup (push notifications)

1. Go to <https://console.firebase.google.com> → **Add project** → name it `musawo` (Analytics optional).
2. **Add the Android app:** Project overview → Android icon.
   - Package name: `ug.ac.must.musawo` (must equal `applicationId` in `musawo_app/android/app/build.gradle`).
   - Download **`google-services.json`** and put it at `musawo_app/android/app/google-services.json`
     (it is git-ignored; never commit it).
3. **(iOS, later)** Add an iOS app with the bundle ID you choose in Xcode, download `GoogleService-Info.plist`
   into `ios/Runner/`, and upload an **APNs authentication key** under Project settings → Cloud Messaging.
4. **Check the FCM API:** Project settings → **Cloud Messaging** → *Firebase Cloud Messaging API (V1)* must be
   **Enabled** (it is for new projects; if not, enable it in the linked Google Cloud console).
5. **Service account for the server:** Project settings → **Service accounts** → *Generate new private key*.
   This downloads a JSON file.
   - Upload it to the server **outside the web root**, for example
     `/var/www/musawo-server/storage/firebase-service-account.json` (the `storage/` folder is never served).
   - `chmod 640` it (owner your user / group `www-data`).
6. In `.env`:
   ```ini
   FCM_PROJECT_ID=musawo-12345            # "Project ID" under Project settings → General
   FCM_SERVICE_ACCOUNT_PATH=/var/www/musawo-server/storage/firebase-service-account.json
   ```
7. Check: Dashboard → **Settings** shows *Push (FCM)* with a green tick. Sign in on a phone, then verify a clinician
   or change a case status and watch the phone. Failures are listed in the `notification_deliveries` table with
   the FCM response.

The server signs the OAuth2 JWT itself with `firebase/php-jwt`, exchanges it at Google's token endpoint and caches
the access token in `storage/cache/fcm_access_token.json` until shortly before it expires.

---

## D. Africa's Talking setup (SMS fallback)

### D1. Sandbox (testing, free)

1. Create an account at <https://account.africastalking.com>.
2. Open the **Sandbox** app → *Settings* → *API Key* → generate a key.
3. `.env`:
   ```ini
   AT_USERNAME=sandbox
   AT_API_KEY=<sandbox key>
   AT_SENDER_ID=
   SMS_ENABLED=true
   ```
4. Open the simulator (<https://simulator.africastalking.com>), enter a phone number of a test user
   (for example a demo clinician's `+2567000000xx`), and trigger an SMS: register a device-less user, report a case
   and watch the simulator inbox. Sandbox messages never reach real phones.

### D2. Going live

1. In the dashboard create a **live app**; its **username** is the app username (not `sandbox`).
2. Generate a live API key and top up the account (UGX). Put both in `.env` (`AT_USERNAME`, `AT_API_KEY`).
3. **Sender ID:** request an alphanumeric sender ID such as `MUSAWO` (Africa's Talking → SMS → *Sender IDs*). In
   Uganda, approval by the networks can take several working days; until it is approved leave `AT_SENDER_ID` empty
   and messages come from the shared Africa's Talking number.
4. **Shortcode / number for offline reports:** the app's *"Send report by SMS"* opens the phone's SMS app with a
   pre-filled message (category, patient, GPS link) to the number in **Dashboard → Settings → Musawo SMS number**.
   Musawo does **not** parse incoming SMS: set this to a phone or shortcode that is **staffed around the clock**
   (for example the campus emergency desk). A dedicated Africa's Talking shortcode can forward incoming messages
   to an email or webhook; that integration is outside this release.
5. Use **Dashboard → Settings → SMS enabled** as a quick on/off switch (it overrides `SMS_ENABLED`).

---

## E. Email (SMTP)

Any SMTP provider works (cPanel mailbox, Google Workspace, Zoho, Mailgun, Brevo...). `.env`:

```ini
SMTP_HOST=mail.musawo.example.com
SMTP_PORT=587
SMTP_USER=no-reply@musawo.example.com
SMTP_PASS=<mailbox password>
SMTP_ENCRYPTION=tls        # tls (587), ssl (465) or none
SMTP_FROM_EMAIL=no-reply@musawo.example.com
SMTP_FROM_NAME=Musawo
```

Email is used for verification links, password resets, clinician verification results and facility decisions.
When `SMTP_HOST` is empty, messages are written to `storage/logs/mail-YYYY-MM-DD.log` instead (useful in development).
Set SPF and DKIM records for the sending domain so messages do not land in spam.

---

## F. Flutter app: release build

On a development machine with Flutter 3.22+, Android SDK 34 and JDK 17:

```bash
cd musawo_app
flutter create --platforms=android,ios --org ug.ac.must --project-name musawo .   # generates the missing platform files (Gradle wrapper, launcher icons, iOS project); existing files are kept
flutter pub get
flutter analyze
flutter test
```

Firebase: put `google-services.json` in `android/app/` (section C).

Release signing (once):

```bash
keytool -genkey -v -keystore ~/musawo-release.jks -keyalg RSA -keysize 2048 -validity 10000 -alias musawo
cp android/key.properties.example android/key.properties   # then fill in the passwords and the keystore path
```

Build:

```bash
# APK (direct install / sideloading)
flutter build apk --release \
  --dart-define=API_BASE_URL=https://musawo.example.com/api/v1 \
  --dart-define=APP_ENV=prod \
  --dart-define=CAMPUS_EMERGENCY_NUMBER=+2567XXXXXXXX \
  --dart-define=MUSAWO_SMS_NUMBER=+2567XXXXXXXX

# App bundle (Google Play)
flutter build appbundle --release \
  --dart-define=API_BASE_URL=https://musawo.example.com/api/v1 \
  --dart-define=APP_ENV=prod \
  --dart-define=CAMPUS_EMERGENCY_NUMBER=+2567XXXXXXXX \
  --dart-define=MUSAWO_SMS_NUMBER=+2567XXXXXXXX
```

Outputs: `build/app/outputs/flutter-apk/app-release.apk` and `build/app/outputs/bundle/release/app-release.aab`.

Environments:

| Environment | API_BASE_URL | APP_ENV |
|---|---|---|
| dev (emulator, local server) | `http://10.0.2.2:8000/api/v1` | `dev` |
| staging | `https://staging.musawo.example.com/api/v1` | `staging` |
| production | `https://musawo.example.com/api/v1` | `prod` |

The campus and SMS numbers in `--dart-define` are only fallbacks used before the app has reached the server once;
after that the values from Dashboard → Settings are cached on the phone.

On the phone (Android 13+): allow **notifications** when asked. Clinicians on Android 14+ are also asked to allow
**full-screen alerts** so new cases can open over the lock screen. Some phones (Tecno, Infinix, Xiaomi, Samsung) stop
background apps aggressively: in *Settings → Apps → Musawo → Battery*, choose **Unrestricted / No restrictions**.

---

## G. Post-deployment smoke test

Run through this list after every installation or upgrade. Use the DEMO data on a staging server, or create
real test accounts in production and remove them afterwards.

| # | Check | Expected |
|---|---|---|
| 1 | Open `https://musawo.example.com/` | Redirects to the dashboard sign-in over HTTPS |
| 2 | Open `https://musawo.example.com/.env` and `/../includes/db.php` | 403 / 404, never the file |
| 3 | `curl https://musawo.example.com/api/v1/services` | `{"success":true,"data":[...9 services]}` |
| 4 | Dashboard → sign in as the Super Admin | Home with KPI cards and charts |
| 5 | Dashboard → Settings | Green ticks for Push, SMS and Email (whatever you configured); cron "last output" a few minutes old |
| 6 | Register a facility (public page) → approve it as Super Admin | Approval email arrives; facility appears on the map |
| 7 | Sign up a clinician under it (app or dashboard) → verify as its Facility Admin | Clinician gets push + inbox + email |
| 8 | Clinician sets *Available* in the app | Facility marker turns amber (1) / green (2+) in the student map |
| 9 | Student reports a **critical** emergency nearby | Triage *critical*; the clinician gets the full-screen alert with Accept / Decline |
| 10 | Two clinicians press Accept together | One gets the case, the other sees "no longer available" |
| 11 | Report a case and nobody answers | After the timeout it moves to the next facility; after the last round the admins get the unassigned alert and the student sees the emergency numbers |
| 12 | Uninstall the app on a clinician phone, report a case for that facility | SMS fallback arrives; `notification_deliveries` shows `push: failed/skipped` then `sms: sent` |
| 13 | Student tracking screen | Status changes appear within 5 seconds; facility, call button and map shown |
| 14 | Facility Admin A calls `GET /api/v1/cases/{id}` for facility B's case | `404 not_found` |
| 15 | Clinician silent for `AVAILABILITY_TIMEOUT_HOURS` (or set the value to 1 hour for the test) | Status becomes *Unknown*, warning push received |
| 16 | Dashboard live board open while a case is created | Card appears without reload, sound plays, browser notification shows |
| 17 | Reports → Export CSV; Audit log; Settings save | File downloads; actions listed in the audit log; setting persists |
| 18 | `tail storage/logs/php-$(date +%F).log` | No warnings or notices |
| 19 | Turn on Maintenance mode, then off | App and API answer 503 while on; Super Admin can still use the dashboard |
| 20 | Delete or suspend all DEMO accounts in production | `users.is_demo = 1` rows suspended or gone |

---

## H. Upgrades

```bash
cd /var/www/musawo-server
php cli/migrate.php --status     # see pending migrations
git pull                          # or upload the new release over the old files (keep .env and storage/)
composer install --no-dev --optimize-autoloader
php cli/migrate.php               # applies new database/migrations/NNNN_*.sql files
sudo systemctl reload php8.3-fpm
```

Then run the smoke test. Take a database backup before every upgrade.

## I. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| "vendor/ folder is missing" | Run `composer install` (A6 / B3) |
| White page / 500 | Read `storage/logs/php-YYYY-MM-DD.log` and `app-YYYY-MM-DD.log` |
| `APP_KEY must be set` | Fill `APP_KEY` and `JWT_SECRET` (32+ characters each) in `.env` |
| API returns 401 for every request with a valid token (Apache/CGI) | The `Authorization` header is stripped: keep the `RewriteRule .* - [E=HTTP_AUTHORIZATION:...]` lines of `public/.htaccess` |
| Live board says "polling every 5 s" | The host buffers SSE. Works anyway; on Nginx check the `sse.php` location block |
| No pushes | Dashboard → Settings shows FCM red: check `FCM_PROJECT_ID`, the JSON path and file permissions; read `notification_deliveries.provider_response` |
| No SMS in production | `AT_USERNAME` still `sandbox`, no credit, or SMS switched off in Settings |
| Cases never escalate | Cron not running: check `storage/logs/cron.log` timestamps and the PHP CLI path in the cron line |
| Clinicians become *Unknown* too often | The app is being killed in the background: battery setting *Unrestricted* (section F), or raise `AVAILABILITY_TIMEOUT_HOURS` |
