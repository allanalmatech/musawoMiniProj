# Musawo build tracker (toDo.md)

Single checklist for the whole Musawo build. Every item comes from `musawo-build-prompt.md`; the section it comes from is shown as (§n). Nothing in the prompt is left out: if a feature is not listed here, that is a bug in this file and it gets added.

**Rules for this file**

- `[x]` = built **and** checked (ran it, tested it, or opened it). `[ ]` = not done. `[~]` = partly done, with a note saying what is missing.
- A box is ticked only at the end of the phase that delivers it, after the check.
- Decisions that fill gaps in the prompt go in `docs/DECISIONS.md`, and the item here links to the decision number.
- Last updated: 2026-11-14, all nine phases built. Server: 111 PHP tests, API (78) and dashboard (105) HTTP walkthroughs, 34 headless-Chrome checks of the dashboard JavaScript, Apache 2.4 + Nginx 1.24 checks. App: written, not compiled here.

## Progress

| Section | Done | Total |
|---|---|---|
| Phase 1: Database | 42 | 45 |
| Phase 2: Backend core | 43 | 43 |
| Phase 3: Domain logic | 54 | 54 |
| Phase 4: REST API `/api/v1` | 49 | 49 |
| Phase 5: Cron and CLI | 13 | 13 |
| Phase 6: Web dashboard | 63 | 63 |
| Phase 7: Flutter app | 0 | 63 |
| Phase 8: Docs and tooling | 12 | 13 |
| Phase 9: Tests | 6 | 10 |
| Security checklist | 11 | 11 |
| Acceptance checklist | 11 | 15 |
| Still to do on a developer machine | 0 | 5 |
| Needed from Dax | 0 | 8 |
| **All items** | **304** | **392** |

---

## Phase 1: Database (§5, §12.1)

### Files
- [x] `database/schema.sql`: InnoDB, utf8mb4, foreign keys (§5)
- [x] Indexes on every FK and on status, facility_id, created_at, lat/lng columns (§5)
- [x] `database/migrations/` with numbered SQL files (`0001_initial_schema.sql`) (§5)
- [x] `database/seed.sql` with reference data and clearly labelled DEMO data (§5)
- [x] `docs/ERD.md` with a Mermaid ERD (§6, §12.1)
- [x] `docs/TRIAGE_RULES.md` documenting the default rules (§5, §12.1)
- [x] `docs/DECISIONS.md` started (D1 to D25) (§0.3)

### Required tables (§5)
- [x] `users` (id, full_name, unique email, unique E.164 phone, password_hash, status, email_verified_at, last_seen_at, created_at, updated_at)
- [x] `student_profiles` (student_reg_no, emergency_contact_name, emergency_contact_phone, consent)
- [x] `roles`, `permissions`, `role_permissions`, `user_roles`
- [x] `facilities`, `facility_services`, `facility_hours`, `services`
- [x] `doctor_profiles` (user_id, facility_id, cadre, specialty_service_id, licence_number, verification_status, verified_by, verified_at, rejection_reason)
- [x] `doctor_documents`, `doctor_shifts`
- [x] `availability_status`, `availability_logs`
- [x] `triage_categories`, `triage_questions`, `triage_rules`
- [x] `emergency_cases` (case_ref, student_id, patient_type, category_id, description, lat, lng, severity, required_service_id, triage_explanation JSON, ai_suggestion JSON, status, current_facility_id, assigned_doctor_id, escalation_round, created_at, assigned_at, closed_at)
- [x] `case_answers`
- [x] `case_assignments` (case_id, facility_id, doctor_id, round, notified_at, response, responded_at, decline_reason)
- [x] `case_events`
- [x] `notifications`, `notification_deliveries`, `device_tokens`
- [x] `api_tokens` (refresh tokens), `password_resets`, `email_verifications`
- [x] `audit_logs`, `settings`, `login_attempts`
- [x] `migrations` table for the CLI runner
- [x] Extra tables recorded in DECISIONS: `facility_admins` (D2), `case_ref_counters` (D3), `rate_limits` (D4)

### Seed data (§5, §3)
- [x] 4 roles: super_admin, facility_admin, doctor, student
- [x] All 24 required permissions, plus 4 documented extras (D8, D26)
- [x] `role_permissions` for every role
- [x] 9 services: general, maternity, trauma, paediatrics, mental health, dental, lab, pharmacy, ambulance
- [x] 12 triage categories (§4.4 list), 3 to 5 yes/no questions each, base + red-flag rules
- [x] Default settings: seeded rows for settings with no `.env` variable; the rest resolve from `.env` or built-in defaults (D25)
- [x] DEMO: 1 Super Admin
- [x] DEMO: 4 facilities around Mbarara, names prefixed "DEMO", realistic coordinates
- [x] DEMO: 1 Facility Admin per facility
- [x] DEMO: 8 verified doctors spread across facilities with mixed availability
- [x] DEMO: 2 pending doctors
- [x] DEMO: 3 students
- [x] Demo accounts flagged `must_change_password` (enforcement is in Phases 2, 4 and 6)

### Phase 1 checks and follow-ups
- [x] Tables added later: `rate_limits` used, `migrations` written by both import routes (D5)
- [x] Re-imported after the Phase 2 seed change (new permission, settings split)
- [x] Schema + seed import cleanly on MariaDB 10.11
- [x] `schema.sql` and migration 0001 produce identical structures
- [x] All demo password hashes verify with PHP `password_verify`
- [ ] Import test on MySQL 8 (not available in my build environment)
- [ ] Clinical review and sign-off of the triage rules by qualified medical staff (owner: Dax)
- [ ] Replace placeholder `campus_emergency_number`, `national_emergency_number`, `musawo_sms_number` with confirmed real numbers (owner: Dax)

---

## Phase 2: Backend core (§6, §10, §12.2)

### `includes/bootstrap.php`
- [x] Loads `.env` with `vlucas/phpdotenv`
- [x] Timezone `Africa/Kampala` (from `TIMEZONE`)
- [x] Error handling: `error_reporting(E_ALL)`, `display_errors` off in production, errors logged to `storage/logs/` (§10)
- [x] Session setup: secure, HttpOnly, SameSite=Lax cookies (§8)
- [x] Maintenance mode check (§8 settings)

### `includes/db.php`
- [x] PDO singleton `db()`, prepared statements only, exceptions on, emulation off (§2, §10)
- [x] Sets session `time_zone` on connect (D20)

### `includes/helpers.php`
- [x] `e()` output-escaping helper (§10)
- [x] `setting()` getter: `settings` table overrides `.env` (D25)
- [x] Shared helpers (redirects, flash messages, dates, case_ref generator using `case_ref_counters`)

### `includes/auth.php`: session auth for the dashboard (§8, §10)
- [x] Login with `password_verify`, `session_regenerate_id` on login
- [x] `password_hash` with Argon2id if available, else bcrypt; rehash on login (§10, D10)
- [x] 30-minute idle timeout
- [x] Login lockout after repeated failures (`login_attempts`, `users.locked_until`)
- [x] Generic error messages for auth failures
- [x] Forced password change for flagged accounts when `APP_ENV=production` (§5)
- [x] Logout destroys the session

### `includes/auth.php`: JWT auth for the API (§7)
- [x] Old access tokens stop working after a password change (D29)
- [x] Access token, 15 minutes, signed with `firebase/php-jwt` (`JWT_SECRET`, `JWT_TTL`)
- [x] Rotating refresh token, 30 days, stored hashed in `api_tokens` (`REFRESH_TTL`)
- [x] Refresh-token reuse detection revokes the token family (D18)
- [x] `Authorization: Bearer <token>` parsing and user loading
- [x] Suspended users are rejected; `pending` users can sign in but only reach the status screen (D34)

### `includes/rbac.php` (§3)
- [x] RBAC read from the database; no hard-coded role-name checks in pages
- [x] `can('perm.key')`
- [x] `require_permission('perm.key')` for dashboard pages and API handlers
- [x] Scope helpers: current user's `facility_id` (Facility Admin via `facility_admins`, Doctor via `doctor_profiles`)
- [x] Scope enforced inside queries, not only in the UI (`scope_where()`, `require_facility_access()`)
- [x] Case access rules: who may open a case and who may read the description (`case_access()`, D32)
- [x] Verified-doctor gate (`require_verified_doctor()`)

### Other core includes
- [x] `csrf.php`: token generation and verification for every POST form (§8, §10)
- [x] `validation.php`: required, email, E.164 phone, lengths, enums, lat/lng, field-level errors
- [x] `response.php`: `json_ok()` / `json_error()` with the envelope `{success, data, error{code, message, fields}}` (§7)
- [x] `rate_limit.php`: login 5/min per IP+email (§7)
- [x] `rate_limit.php`: case creation 3 per 10 min per student (§7)
- [x] `rate_limit.php`: global 120/min per token (§7)
- [x] `audit.php`: `audit_log()` writing to `audit_logs` (§8)
- [x] `upload.php`: MIME allow-list (PDF/JPG/PNG) checked with `finfo`, 5 MB limit, random filenames, stored in `storage/uploads/doctor_docs/` outside the web root (§4.2, §10)
- [x] `geo.php`: Haversine in PHP and as a reusable SQL expression (§4.5)
- [x] CORS restricted to `CORS_ORIGINS` (§10)
- [x] `storage/` folders: `logs/`, `uploads/doctor_docs/`, `cache/` (§6)
- [x] Password reset tokens (60 min, single use) and email verification tokens (48 h), stored hashed
- [x] Uncaught errors: logged, generic message in production, JSON on the API

---

## Phase 3: Domain logic (§4, §12.3)

### Triage: `includes/triage.php` (§4.4)
- [x] Rule-based scoring from `triage_rules` (category base score + weight per red flag)
- [x] Outputs `severity` (critical, urgent, moderate, low)
- [x] Outputs `required_service`
- [x] Outputs `triage_explanation` (human-readable list of rules that fired)
- [x] Severity floors and service overrides applied (D13)
- [x] Saves answers to `case_answers`

### AI hook: `includes/ai_triage.php` (§4.4)
- [x] Runs only if `AI_TRIAGE_ENABLED=true` and an API key is set
- [x] Sends the anonymised description to a configurable HTTP LLM endpoint (`AI_API_URL`, `AI_API_KEY`, `AI_MODEL`)
- [x] Used only to suggest category and severity; rule-based output stays authoritative
- [x] Suggestion stored separately in `ai_suggestion`
- [x] 5 s timeout; on failure the system silently continues with rule-based triage

### Routing: `includes/routing.php` (§4.5)
- [x] Candidate facilities: `approved`
- [x] Candidate facilities: `emergency_unit_open = 1`
- [x] Candidate facilities: currently open (weekday hours or 24/7 flag)
- [x] Candidate facilities: offer `required_service`, falling back to `general` if none
- [x] Candidate facilities: at least 1 verified doctor who is `available` or `on_call`
- [x] Ranking by Haversine distance computed in SQL
- [x] Critical tie-break: prefer hospitals over clinics within `CRITICAL_HOSPITAL_PREFERENCE_KM` (default 3)
- [x] Top facility chosen; all eligible doctors there notified at once (available first, then on_call)
- [x] `case_assignments` row per notified doctor
- [x] Atomic accept: `UPDATE ... WHERE status='pending'` + row-count check inside a transaction
- [x] Accept sets the doctor to `busy`; closing the case restores the previous status (§4.3)
- [x] Decline with optional reason; moves on immediately once every notified doctor at that facility has declined
- [x] Escalation after `ESCALATION_TIMEOUT_SECONDS` (default 90) to the next ranked facility
- [x] Critical cases escalate after `CRITICAL_ESCALATION_TIMEOUT_SECONDS` (60)
- [x] Escalation callable from cron and from the status-poll endpoint (same function, safe to run concurrently)
- [x] Stops after `MAX_ESCALATION_ROUNDS` (default 4) and marks the case `unassigned_alert`
- [x] `unassigned_alert` notifies the Super Admin and all Facility Admins in range
- [x] `unassigned_alert` gives the student the emergency phone numbers
- [x] Case statuses: `pending` → `assigned` → `en_route` / `patient_arrived` → `in_treatment` → `closed`
- [x] `cancelled` (student cancels before assignment) and `unassigned_alert`
- [x] Every transition stored in `case_events` with actor and timestamp
- [x] Manual reassignment by an admin (`case.reassign`)
- [x] Unverified, suspended or rejected doctors never receive cases (§4.2)

### Availability logic (§4.3)
- [x] Statuses: `available`, `on_call`, `busy`, `off_duty`, `unknown`
- [x] Set-status function used by app and dashboard, recording manual overrides
- [x] Heartbeat function updating `last_heartbeat_at` / `last_seen_at`
- [x] Every status change logged in `availability_logs`
- [x] Facility-level fields: `emergency_unit_open`, `beds_available`, `ambulance_available`

### Notifications: `includes/notify.php` (§4.6)
- [x] Single function `notify(user_id, type, title, body, data[], channels[])`
- [x] Always writes to `notifications` (inbox is the source of truth)
- [x] FCM push to all active device tokens of the user
- [x] Removes tokens FCM reports as invalid
- [x] SMS when the channel list includes `sms`
- [x] SMS automatically when the push fails
- [x] SMS for `case_new` to a doctor if not opened within 30 s (`delivered_at` / `read_at`)
- [x] Email for account events (verification result, password reset, facility approval)
- [x] Every attempt logged in `notification_deliveries` (channel, status, provider response, attempt number)
- [x] All 11 types: `case_new`, `case_escalated`, `case_assigned`, `case_status_update`, `case_cancelled`, `doctor_verified`, `doctor_rejected`, `facility_approved`, `facility_rejected`, `availability_expiry_warning`, `unassigned_alert`

### Providers
- [x] `fcm.php`: FCM HTTP v1 API with a service-account JSON (§2)
- [x] `fcm.php`: OAuth2 JWT signed with `firebase/php-jwt`, access token cached in `storage/cache/`
- [x] `fcm.php`: high-priority data payload for `case_new` (channel `case_alerts`)
- [x] `sms.php`: Africa's Talking SMS API, sandbox mode supported, `SMS_ENABLED` switch (§2)
- [x] `mailer.php`: PHPMailer over SMTP with templates for verification, reset, facility and doctor decisions (§2)

---

## Phase 4: REST API `/api/v1` (§7, §12.4)

### Front controller and rules
- [x] `public/api/v1/index.php`: single front file with an array route table (METHOD + path → handler in `/api_handlers`)
- [x] JSON only, standard envelope on success and error
- [x] JWT auth on protected routes
- [x] Permission check and facility scope check on every endpoint
- [x] Rate limits applied (login, case creation, global)
- [x] Pagination on list endpoints (`?page=&per_page=`)
- [x] CORS headers and OPTIONS handling
- [x] Maintenance mode returns 503

### Auth and account (`api_handlers/auth.php`, `profile.php`, `devices.php`)
- [x] `POST /auth/register/student` with privacy notice consent (§10)
- [x] Verification email sent at registration (login is not blocked by it, D30)
- [x] `POST /auth/register/doctor` (multipart, optional licence document)
- [x] `POST /auth/login` → tokens + user + roles + permissions
- [x] `POST /auth/refresh`
- [x] `POST /auth/logout`
- [x] `POST /auth/forgot-password`
- [x] `POST /auth/reset-password`
- [x] `GET /me`
- [x] `PUT /me` (profile, emergency contact)
- [x] `POST /me/change-password`
- [x] `POST /devices` (register FCM token, platform)
- [x] `DELETE /devices/{token}`
- [x] `POST /heartbeat`

### Facilities and services (`facilities.php`)
- [x] `GET /facilities?lat=&lng=&service=&radius_km=` (public map data, doctor counts only, never names)
- [x] `GET /facilities/{id}`
- [x] `GET /facilities/approved-list` (doctor sign-up dropdown)
- [x] `GET /services`

### Triage and cases (`triage.php`, `cases.php`)
- [x] `GET /triage/categories` (with questions)
- [x] `POST /cases` (student creates; returns triage + matched facility)
- [x] `GET /cases/mine`
- [x] `GET /cases/{id}` (student owner or assigned doctor)
- [x] `POST /cases/{id}/cancel`
- [x] `GET /cases/{id}/status` (lightweight poll; also triggers the escalation check)
- [x] Critical cases return the matched facility's emergency phone and the campus emergency number (§4.4.3)

### Doctor (`doctors.php`, `availability.php`)
- [x] `GET /doctor/availability`
- [x] `PUT /doctor/availability`
- [x] `GET /doctor/shifts`
- [x] `PUT /doctor/shifts`
- [x] `GET /doctor/cases?status=` (incoming + active + history)
- [x] `POST /doctor/cases/{id}/accept`
- [x] `POST /doctor/cases/{id}/decline`
- [x] `POST /doctor/cases/{id}/status` (en_route, patient_arrived, in_treatment, closed + notes)
- [x] Pending or unverified doctors are blocked from doctor endpoints (§4.2)

### Notifications (`notifications.php`)
- [x] `GET /notifications`
- [x] `POST /notifications/{id}/read`
- [x] `POST /notifications/read-all`
- [x] `GET /notifications/unread-count`

### Privacy in the API (§4.7, §10)
- [x] Doctor personal location and personal phone never exposed to students
- [x] Case description visible only to the assigned doctor, their facility admin and the super admin
- [x] Access to case details written to the audit log

---

## Phase 5: Cron and CLI (§2, §6, §12.5)

- [x] `cli/migrate.php`: runs numbered migrations, tracks them in `migrations`
- [x] `cli/seed.php`: runs `seed.sql`, with `--no-demo` (D7)
- [x] `cli/create_super_admin.php`
- [x] `cli/cron_escalation.php` (every minute): escalation and `unassigned_alert`
- [x] `cli/cron_availability.php` (every 5 minutes): auto-expiry to `unknown` after `AVAILABILITY_TIMEOUT_HOURS` (default 4) with no heartbeat
- [x] `cron_availability.php`: push asking the doctor to confirm (`availability_expiry_warning`)
- [x] `cron_availability.php`: sets `available` / `off_duty` at shift boundaries from `doctor_shifts`
- [x] `cron_availability.php`: respects a manual override made within the current shift
- [x] `cli/cron_notifications.php` (every minute): retries failed deliveries up to 3 times with backoff
- [x] `cron_notifications.php`: 30-second SMS fallback for unopened `case_new` alerts
- [x] Data-retention job using the retention setting (§10)
- [x] Housekeeping: purge expired tokens, old `rate_limits` and `login_attempts` rows
- [x] Cron scripts refuse to run from the web and use a lock so runs do not overlap

---

## Phase 6: Web dashboard (§8, §4, §12.6)

### Shell
- [x] `public/index.php` redirects to dashboard/login
- [x] `public/.htaccess` (tested on Apache 2.4 with document root `public/` and with the project-root fallback): security headers (CSP, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, HSTS on HTTPS), deny dotfiles, route `/api/*` (§10)
- [x] `.env` never web-accessible (§10)
- [x] Project-root `.htaccess` fallback for cPanel accounts where the document root cannot be changed
- [x] `includes/layout/header.php`, `sidebar.php`, `footer.php`
- [x] Sidebar shows only items the user has permission for
- [x] Bootstrap 5 + vanilla JS + Leaflet + Chart.js from CDN (§2)
- [x] Responsive on a phone browser; medical green/teal primary colour; Musawo name and text logo
- [x] `assets/css`, `assets/js`, `assets/img`; the board's alert sound is generated with the Web Audio API (D55)
- [x] `e()` used in every view; CSRF token on every POST form

### Auth pages
- [x] `login.php` (session auth, lockout, generic errors, audit)
- [x] `logout.php`
- [x] `forgot-password.php` (email with reset link)
- [x] `reset-password.php`
- [x] `verify-email.php` (landing page for the email verification link)
- [x] Forced password change screen in production (§5)
- [x] `profile.php` (own details, change password)

### Home `index.php`
- [x] Role-aware KPI card: active cases
- [x] KPI card: average response time
- [x] KPI card: available doctors
- [x] KPI card: pending verifications
- [x] KPI card: unassigned alerts
- [x] Chart: cases per day for 30 days
- [x] Chart: cases by severity
- [x] Chart: response time trend

### Facilities (§4.1)
- [x] `facilities/register.php` (public): name, type, licence number, district, address
- [x] Register: GPS lat/lng picked on a Leaflet map, with manual entry fallback
- [x] Register: emergency phone, email, services multi-select
- [x] Register: opening hours per weekday or a 24/7 flag
- [x] Register: creates the first Facility Admin account; status starts `pending`
- [x] `facilities/list.php`
- [x] `facilities/view.php`
- [x] `facilities/edit.php` (profile and capacity: `emergency_unit_open`, `beds_available`, `ambulance_available`; own facility only for Facility Admin)
- [x] `facilities/approve.php`: Super Admin approves or rejects with a reason; email sent
- [x] Suspend / reinstate facility (`facility.suspend`)
- [x] Only `approved` facilities appear on the map or receive cases

### Doctors (§4.2)
- [x] Doctor sign-up from the dashboard: name, phone, email, password, facility from approved list, cadre, specialty, licence number, optional document (page added beside the listed files; noted in DECISIONS)
- [x] `doctors/list.php` (scoped to own facility for Facility Admin)
- [x] `doctors/view.php`
- [x] `doctors/verify.php`: verification queue; verify or reject with a reason
- [x] Inline document viewer (PDF/image) through an auth-checked file endpoint
- [x] Doctor notified of the decision by push, email and inbox
- [x] Suspend / reinstate doctor (`doctor.suspend`)

### Availability, cases, map
- [x] `availability.php`: one-click status for doctors; weekly shift editor; heartbeat from the dashboard
- [x] `availability.php`: facility availability overview for admins (`availability.view`)
- [x] `cases/board.php`: columns Pending / Assigned / In progress / Closed today
- [x] Board updates through SSE without a page refresh (verified in headless Chrome: a new case appears without reload)
- [x] Board plays an alert sound and shows a browser notification on a new case for the user's facility
- [x] Doctors can accept or decline from the board
- [x] `cases/view.php`: details, triage explanation, AI suggestion, timeline from `case_events`, status updates, notes
- [x] `cases/view.php`: reassign (admins); access logged in the audit log
- [x] `sse.php`: Server-Sent Events stream, scoped by facility
- [x] Automatic fallback to 5-second polling when SSE is unavailable (§2) (verified in headless Chrome with the stream blocked)
- [x] `map.php`: Leaflet map of all facilities for the Super Admin (§4.7)
- [x] `map.php`: live map of active cases (case pin + assigned facility, linked with a line)

### Admin pages
- [x] `notifications.php`: inbox with read / read-all
- [x] `reports.php`: filters by date range, facility, severity, status
- [x] `reports.php`: CSV export
- [x] Facility Admin sees only own facility's reports; Super Admin sees all
- [x] `users.php`: manage all users (create, edit, suspend)
- [x] `roles.php`: manage roles and permissions
- [x] `settings.php`: timeouts, escalation rounds, campus emergency number, SMS on/off, AI triage on/off, maintenance mode, data retention
- [x] `audit.php`: log of logins, verifications, approvals, role changes, case reassignments, settings changes

---

## Phase 7: Flutter app (§9, §4, §12.7)

### Project and core
- [~] `pubspec.yaml` with all listed packages (dio, flutter_riverpod, go_router, flutter_secure_storage, firebase_core, firebase_messaging, flutter_local_notifications, flutter_map, latlong2, geolocator, permission_handler, url_launcher, intl, connectivity_plus, shared_preferences) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Flutter 3.22+ / Dart 3, Android first, iOS-ready; Riverpod state management (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] `main.dart`, `app.dart`, `router.dart` (go_router) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] `core/config/env.dart`: base URL and keys from `--dart-define` (dev/staging/prod) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] `core/api/dio_client.dart` with auth interceptor (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Refresh interceptor: refresh on 401, clean logout if refresh fails (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] `core/storage/secure_storage.dart`: tokens in `flutter_secure_storage` (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] `core/theme/`, `core/utils/`, `core/widgets/` (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] English UI strings in one file, ready for Runyankore/Luganda (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] `models/` with `fromJson` / `toJson` (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)

### Services
- [~] `push_service.dart`: FCM in foreground, background and terminated states (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Android channel `case_alerts` with max importance and a custom sound (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] `case_new`: high-priority, full-screen-intent notification with a distinct sound (§4.6) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Accept / Decline action buttons on the notification that call the API (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Tapping a notification deep-links to the right screen (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Device token registered with `POST /devices` and removed on logout (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] `location_service.dart`: GPS with graceful permission handling (explain why, manual pin fallback) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] `heartbeat_service.dart`: heartbeat every 10 minutes while open and on app resume (§4.3) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] `connectivity_service.dart` (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)

### Auth
- [~] Login (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Student registration with privacy notice and consent checkbox (§10) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Doctor registration: facility from approved list, cadre, specialty, licence number, optional document upload (PDF/JPG/PNG, max 5 MB) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Forgot password (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Route by role after login: student shell or doctor shell (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Role switcher for a user with both roles (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Doctor with `pending_verification` sees only a status screen and their profile (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)

### Student mode
- [~] Home with a large, high-contrast "Report Emergency" button (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Report step: pick a category (12 categories) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Report step: 3 to 5 yes/no red-flag questions from the API (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Report step: optional description and patient (self / someone else) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Report step: automatic GPS location with manual map-pin fallback (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Result screen: triage severity and matched facility (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Critical: one-tap call buttons for the facility emergency phone and the campus emergency number (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Case tracking: polls `/cases/{id}/status` every 5 s while open (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Case tracking: status timeline, assigned facility, call button (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Case tracking: map with student location and facility (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Case tracking: cancel before assignment (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Case tracking: emergency numbers shown on `unassigned_alert` (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Case history (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Map: `flutter_map` with OSM tiles, centred on the user (default MUST campus -0.6152, 30.6582) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Map markers: green (2+ available), amber (1 available or on_call only), grey (closed / none) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Marker bottom sheet: name, type, services, distance, open status, available doctor count (never names) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Bottom sheet buttons: Call and Directions (Google Maps / geo: intent) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] List view toggle sorted by distance (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Service filter chip row (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Profile with emergency contact (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Offline: clear banner when there is no internet (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Offline: send the report by pre-filled SMS (category + GPS) to the Musawo number (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Offline: direct-call buttons (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)

### Doctor mode
- [~] Home dashboard (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Availability: one-tap status (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Shifts: weekly schedule editor (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Incoming case: full-screen screen with Accept / Decline (optional decline reason) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Active case: update status (en_route, patient_arrived, in_treatment, closed) with notes (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Case history (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Profile (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Verification-pending screen (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)

### Notifications and accessibility
- [~] Notification inbox with read / read-all and unread count (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Big touch targets; works at large font sizes (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)

### Android config
- [~] `AndroidManifest.xml` permissions: location, notifications, full-screen intent, internet (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Instructions for `android/app/google-services.json` (file not included) (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Release signing config read from `key.properties` (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Custom notification sound resource (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)

---

## Phase 8: Docs and tooling (§11, §12.8)

- [x] `README.md`: fresh-install steps and every demo login (email and password)
- [x] `docs/API.md`: every endpoint with request, response and error examples
- [x] `postman/Musawo.postman_collection.json` covering every endpoint
- [x] `docs/DECISIONS.md` complete for all phases
- [~] `composer.json` with only `firebase/php-jwt`, `phpmailer/phpmailer`, `vlucas/phpdotenv`; `composer install` documented in README and DEPLOYMENT. Not yet run against Packagist (blocked in the build environment; the same versions were installed from GitHub for testing)
- [x] `.env.example` with every variable and comments (done in Phase 2, extras in D33): APP_ENV, APP_URL, APP_KEY, DB_*, JWT_SECRET, JWT_TTL, REFRESH_TTL, FCM_PROJECT_ID, FCM_SERVICE_ACCOUNT_PATH, AT_USERNAME, AT_API_KEY, AT_SENDER_ID, SMS_ENABLED, SMTP_*, AI_TRIAGE_ENABLED, AI_API_URL, AI_API_KEY, AI_MODEL, ESCALATION_TIMEOUT_SECONDS, CRITICAL_ESCALATION_TIMEOUT_SECONDS, MAX_ESCALATION_ROUNDS, AVAILABILITY_TIMEOUT_HOURS, CRITICAL_HOSPITAL_PREFERENCE_KM, CAMPUS_EMERGENCY_NUMBER, CORS_ORIGINS, TIMEZONE
- [x] `docs/DEPLOYMENT.md`: shared cPanel (upload, document root `public/`, create DB, import schema + seed, `.env`, `composer install` or upload `vendor/`, exact cron lines, SSL)
- [x] `docs/DEPLOYMENT.md`: Ubuntu 22.04/24.04 VPS (Nginx + PHP-FPM + MariaDB, full server block with SSE settings, Certbot, crontab, file permissions, log rotation)
- [x] `docs/DEPLOYMENT.md`: Firebase setup (project, Android app, `google-services.json`, service account, `.env` path)
- [x] `docs/DEPLOYMENT.md`: Africa's Talking setup (sandbox → live, sender ID, shortcode notes)
- [x] `docs/DEPLOYMENT.md`: Flutter release build (`flutter build apk --release` / `appbundle` with `--dart-define` values)
- [x] `docs/DEPLOYMENT.md`: post-deployment smoke test checklist
- [x] Privacy notice text and data-retention note (Data Protection and Privacy Act, 2019) (§10)

---

## Phase 9: Tests (§12.9)

- [x] `tests/run.php` runner (plain PHP asserts, `php tests/run.php`)
- [x] PHP test: triage scoring
- [x] PHP test: Haversine ranking
- [x] PHP test: atomic accept race
- [x] PHP test: escalation rounds
- [x] PHP test: RBAC scope check
- [~] Flutter widget test: login (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Flutter widget test: report-emergency (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Flutter unit tests: models (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)
- [~] Flutter unit tests: API client (written; not compiled: Flutter SDK blocked in the build environment, run `flutter analyze` / `flutter test`)

---

## Security checklist (§10, checked across phases)

- [x] PDO prepared statements everywhere
- [x] `password_hash` with Argon2id if available, else bcrypt
- [x] `e()` in every view
- [x] CSRF on all dashboard forms
- [x] CORS restricted to configured origins
- [x] Uploads: `finfo` allow-list, size limit, random filenames, outside web root, served only through an auth-checked script
- [x] Security headers in `.htaccess` (and in PHP, so they also apply under Nginx; no duplicates)
- [x] Login lockout and generic auth errors
- [x] `.env` not web-accessible; `display_errors` off in production; errors in `storage/logs/`
- [x] Health data minimised: descriptions limited to assigned doctor, facility admin, super admin; access audited
- [x] Privacy notice + consent checkbox at student registration; data-retention setting

---

## Acceptance checklist (§13, final sign-off)

- [~] A fresh install from the README works on a clean server with only the documented steps (done on a fresh database, PHP built-in server, Apache 2.4 and Nginx 1.24 + PHP-FPM 8.3 in the build environment; not yet on a real cPanel account or VPS)
- [x] A facility registers → the Super Admin approves → it appears on the student map
- [x] A doctor signs up under that facility → the Facility Admin verifies them → the doctor gets push + inbox + email (push against a mock FCM server, email written to the mail log: no real Firebase or SMTP account yet)
- [x] A pending doctor cannot receive cases or access doctor features
- [x] The doctor sets themselves available → the facility marker turns green/amber on the map
- [~] A student reports a critical emergency → triage is correct → the nearest suitable facility's available doctors get a high-priority push with Accept/Decline (server side verified: triage, routing, HIGH-priority data-only push; the Accept/Decline notification on a phone needs the app built)
- [x] Two doctors pressing Accept at the same moment → exactly one gets the case (parallel processes, repeated 8 times + a 3-way race)
- [x] Nobody responds → the case escalates to the next facility after the timeout → after max rounds an `unassigned_alert` reaches the admins and the student sees emergency numbers
- [x] A failed push → SMS fallback is sent and logged (against a mock Africa's Talking endpoint)
- [~] The student sees live status updates and the assigned facility on the tracking screen (status API and poll-driven escalation verified; the screen needs the app built)
- [x] A Facility Admin cannot see or edit another facility's doctors or cases (tested via the API directly)
- [x] Availability auto-expires to `unknown` after the timeout, with a warning push
- [x] The dashboard live board updates without a page refresh (SSE verified unbuffered on Apache and Nginx; polling fallback in place)
- [x] CSV export, audit log and settings all work
- [~] No PHP warnings/notices with `error_reporting(E_ALL)` (verified); `flutter analyze` not run yet

---

## Still to do on a developer machine

- [ ] Install the Flutter SDK, run `flutter create --platforms=android,ios .`, `flutter pub get`, `flutter analyze`, `flutter test`, and fix anything the compiler reports
- [ ] Build the APK and test on two Android phones: full-screen alert, Accept / Decline from the notification, offline SMS, background and terminated push
- [ ] Run `composer install` against Packagist and commit `composer.lock`
- [ ] Import test on MySQL 8 (built and tested on MariaDB 10.11)
- [ ] Deploy to the real host and run the smoke test in `docs/DEPLOYMENT.md` section G

---

## Needed from Dax (cannot be built, only supplied)

- [ ] Real campus emergency number and Musawo SMS number or shortcode
- [ ] Clinician to review `docs/TRIAGE_RULES.md`
- [ ] Firebase project, `google-services.json` and service-account JSON
- [ ] Africa's Talking account (sandbox username and API key, later live sender ID)
- [ ] SMTP account for email
- [ ] Hosting choice (cPanel or VPS) and domain with SSL
- [ ] Android release keystore and `key.properties`
- [ ] AI endpoint and key, only if AI triage will be switched on
