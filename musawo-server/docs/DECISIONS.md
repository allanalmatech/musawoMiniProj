# Musawo design decisions

Choices made where the build prompt was silent or ambiguous. Later phases append to this file.

## Phase 1: Database

| # | Decision | Why |
|---|---|---|
| D1 | Added `student_profiles` | Requested by the prompt for `student_reg_no` and the emergency contact. It also stores privacy consent (`consent_accepted_at`, `consent_version`). |
| D2 | Added `facility_admins` (user_id, facility_id) | The prompt gives doctors a `facility_id` through `doctor_profiles` but does not say how a Facility Admin is tied to a facility. Scope checks need this link. One admin manages one facility. A facility can have several admins. |
| D3 | Added `case_ref_counters` | Gives an atomic per-day sequence for `case_ref` (`MSW-YYYYMMDD-NNNN`) using `INSERT ... ON DUPLICATE KEY UPDATE last_seq = LAST_INSERT_ID(last_seq + 1)`. No table locks, safe under concurrent case creation. |
| D4 | Added `rate_limits` | Shared cPanel hosting has no Redis or APCu guarantee, so rate-limit counters are kept in MySQL. |
| D5 | Added `migrations` | Required by `cli/migrate.php`. `schema.sql` creates it and records `0001_initial_schema.sql` as applied, so importing `schema.sql` and later running the migrator do not conflict. |
| D6 | `schema.sql` and `migrations/0001_initial_schema.sql` hold the same structure | cPanel users import one file in phpMyAdmin. VPS users run the migrator. Both routes give an identical database (checked by diffing the two dumps). Future changes go in new numbered migrations and `schema.sql` is regenerated. |
| D7 | `seed.sql` has two parts split by the marker `-- >>> DEMO DATA BELOW` | Part A (roles, permissions, services, triage, settings) is needed everywhere. Part B is demo-only. `cli/seed.php --no-demo` stops at the marker. |
| D8 | Extra permissions: `dashboard.access`, `case.cancel_own`, `case.view_assigned` | `dashboard.access` keeps students out of the web dashboard without a role-name check. `case.cancel_own` covers `POST /cases/{id}/cancel`. `case.view_assigned` lets a doctor see only cases they were notified about or assigned to, which is narrower than `case.view_facility`. |
| D9 | `users.must_change_password` and `users.is_demo` | Demo accounts are seeded with `must_change_password = 1`. The flag is enforced when `APP_ENV=production`, as the prompt requires, and ignored in development so demos stay quick. |
| D10 | Demo password hashes are bcrypt (cost 10) | A seed file must work on any PHP build, and Argon2id is not compiled into every shared host. On login the app calls `password_needs_rehash()` and upgrades to Argon2id where available. |
| D11 | `doctor_id` columns reference `users.id`, not `doctor_profiles.id` | Notifications, tokens and case assignment are all keyed by user. One key avoids a join in the hot routing path. |
| D12 | `availability_status.previous_status` | Stores the status to restore when a doctor closes a case (accepting sets `busy`). |
| D13 | `triage_rules` holds both the category base score (`rule_type = 'base'`) and the red-flag weights (`rule_type = 'red_flag'`), plus `min_severity` and `service_override_id` | Matches the prompt ("category base score + weight per red flag"). The severity floor makes a single life-threatening sign critical regardless of arithmetic. The service override handles cases like chest pain after an injury. See `docs/TRIAGE_RULES.md`. |
| D14 | Severity thresholds are settings (80 / 50 / 25) | Clinicians can tune them from the dashboard without a deployment. |
| D15 | `emergency_cases.round_started_at` | Escalation timeouts are measured from when the current round's doctors were notified, not from case creation. |
| D16 | `notifications.case_id`, `sms_fallback_due_at`, `sms_fallback_done` | Lets `cron_notifications.php` find unread `case_new` alerts that are past the 30-second mark with one indexed query. |
| D17 | `device_tokens.token_hash` (SHA-256) carries the unique index | FCM tokens can exceed the InnoDB index length limit for utf8mb4 columns. |
| D18 | `api_tokens.family_id` | Groups a refresh-token rotation chain. If an already-rotated token is presented again, the whole family is revoked (token theft detection). |
| D19 | Weekdays are ISO (1 = Monday to 7 = Sunday). A closing time earlier than the opening time means "open past midnight" | Matches PHP `date('N')` and handles night shifts and late clinics without extra columns. |
| D20 | DATETIME columns in Africa/Kampala time, session `time_zone` set on connect | Uganda has no daylight saving, the system serves one campus, and local times keep reports and cron logic simple. |
| D21 | Licence uniqueness is per cadre (`UNIQUE (cadre, licence_number)`) | Different councils (UMDPC, AHPC, UNMC) can issue the same number. |
| D22 | No triggers, stored procedures or `DELIMITER` blocks, and no semicolons inside seeded strings | The SQL files run unchanged in phpMyAdmin, the mysql client and the PHP migrator. |
| D23 | Demo facilities use fictional names at approximate coordinates in real Mbarara neighbourhoods | Realistic distances for routing demos without presenting a real hospital as a Musawo partner. |
| D24 | `campus_emergency_number` (in `.env.example`), `national_emergency_number` and `musawo_sms_number` (seeded settings) hold placeholders | The real numbers must be confirmed with the university before go-live. All three are editable in Dashboard, Settings. |
| D25 | Settings resolve in this order: row in `settings`, then the `.env` variable (upper-case key), then a built-in default in `setting_defaults()` | `.env` supplies deployment defaults and the Super Admin can override them from the dashboard without server access. `seed.sql` only inserts settings that have no `.env` variable, so the `.env` values in the prompt (timeouts, rounds, campus number, SMS and AI switches) stay effective until an admin saves a different value. |

## Phase 2: Backend core

| # | Decision | Why |
|---|---|---|
| D26 | Extra permission `scope.all_facilities` (Super Admin only) | Global scope has to be decided without testing role names. Users with this permission are not restricted to one facility. Everyone else is limited to the facility found in `facility_admins` or `doctor_profiles`, and users with no facility match nothing. |
| D27 | `APP_KEY` is the HMAC key for stored token hashes (refresh, reset, verification, device) | A leaked database dump cannot be turned back into usable tokens. Changing `APP_KEY` signs every mobile user out. |
| D28 | Lockout: 5 failed logins within 15 minutes lock the account for 15 minutes (`LOGIN_MAX_FAILURES`, `LOGIN_LOCKOUT_MINUTES`) | Works alongside the 5 per minute rate limit per IP + email. A locked account gets the same generic message as a wrong password, so nothing is revealed. |
| D29 | Access tokens carry a fingerprint of the password hash, and a password change revokes all refresh tokens | A stolen token stops working as soon as the user changes their password, instead of up to 15 minutes later. |
| D30 | Email verification does not block login | A student must never be locked out of reporting an emergency because of an unconfirmed email. The verification state is stored and shown. |
| D31 | Records of another facility answer 404, not 403 | Does not reveal that the record exists. The attempt is logged. |
| D32 | Case description visibility: reporting student, assigned doctor, facility admin of the assigned facility, Super Admin | The prompt lists the last three. The student is included because it is their own data. A doctor who was only notified, and admins of facilities the case passed through, see the case without the free text. |
| D33 | `composer.json` and `.env.example` were written in Phase 2, not Phase 8 | The core cannot run without them. Extra optional variables: `TRUST_PROXY`, `DB_SOCKET`, `LOGIN_MAX_FAILURES`, `LOGIN_LOCKOUT_MINUTES`, `SMTP_ENCRYPTION`, `SMTP_FROM_EMAIL`, `SMTP_FROM_NAME`. |
| D34 | Users with status `pending` can sign in. Only `suspended` users are blocked | A doctor waiting for verification must be able to open the app and see the status screen. Doctor features are gated by `require_verified_doctor()`, not by login. |
| D35 | Rate limits use fixed windows in the `rate_limits` table, updated with one atomic upsert | No Redis or APCu on shared hosting. One statement per hit keeps it correct under concurrent requests. |
| D36 | Native prepared statements (`ATTR_EMULATE_PREPARES = false`) with typed binding | Real server-side prepares, and integer parameters work in `LIMIT`. A named placeholder cannot be repeated in one query, so queries use positional placeholders. |
| D37 | The API envelope is exactly `{success, data, error}`. List endpoints return `data = {items, pagination}` | Keeps the envelope in the prompt unchanged while still paginating. |

## Phase 3: Domain logic

| # | Decision | Why |
|---|---|---|
| D38 | Notifications are sent only after the database transaction commits (an "outbox" list per action) | External calls (FCM, SMS, email) must never hold row locks or be sent for a change that is rolled back. |
| D39 | Accepting a case locks the clinician's availability row and the case row, then claims the case with `UPDATE ... WHERE status = 'pending' AND escalation_round = ?` and checks the row count | Exactly one winner, and an accept from an expired round can never succeed. Verified with real parallel processes in `tests/accept_race_test.php`. |
| D40 | Escalation is idempotent: `routing_advance()` locks the case and does nothing unless the round the caller saw is still current | Cron and every student status poll may check the same case at the same moment; tests show exactly one move. |
| D41 | `cron_escalation.php` and `cron_notifications.php` loop for ~55 s with a 5 s step | Cron runs at most once a minute, but the 30-second SMS fallback and the 60-second critical timeout need finer timing. A file lock prevents overlapping runs. |
| D42 | A clinician who already has an active case is not alerted and cannot accept another | One clinician, one emergency. Accepting a case also declines their other pending alerts, which moves those cases on immediately if nobody else is waiting. |
| D43 | `case_new` is a data-only FCM message; other types also include a notification block | Only the app can build the full-screen alert with Accept / Decline, including from the background isolate. |
| D44 | Automatic SMS on a failed push is skipped for purely informational messages (`sms_fallback => false`) | SMS costs money. Life-relevant messages (new case, unassigned alert, case assigned) always fall back; "a colleague took the case" does not. |
| D45 | Facilities with no opening hours on record and not 24/7 are treated as closed | A facility must declare when it is open before it receives cases. |
| D46 | Unassigned alerts go to every Super Admin and to Facility Admins of approved facilities within `search_radius_km` (default 50 km), by push, SMS and email | "In range" was not defined; the routing radius is the natural boundary. |
| D47 | The AI call runs after the clinicians are alerted, never before | A slow AI endpoint (up to 5 s) must not delay the alert. Its result is stored in `ai_suggestion` and shown to clinicians as advisory. |
| D48 | Shift boundaries are applied once, within 15 minutes after the boundary; a manual change made since the shift started wins | Matches "unless the doctor manually overrode it within the current shift", and survives a delayed cron. A busy clinician is not interrupted: only the status to return to is adjusted. |
| D49 | Additional settings: `search_radius_km`, `sms_fallback_delay_seconds`, `national_emergency_number`, `musawo_sms_number`, triage thresholds | Tunable from the dashboard without a deployment. |

## Phase 4: REST API

| # | Decision | Why |
|---|---|---|
| D50 | Anonymous requests to public endpoints are limited to 120/min per IP; authenticated ones to 120/min per token | The global limit in the specification is per token; public endpoints need an equivalent. |
| D51 | Doctor endpoints answer `403 doctor_not_verified` for pending, rejected or suspended clinicians, in addition to the permission check | The permission comes from the role, which an unverified clinician also has. |
| D52 | `GET /cases/{id}` serves the student, alerted or assigned clinicians and in-scope admins; `GET /doctor/cases` returns all three lists when no status is given | Matches "student or assigned doctor" while letting an alerted clinician see enough to decide. |

## Phase 6: Dashboard

| # | Decision | Why |
|---|---|---|
| D53 | Content-Security-Policy with a per-request script nonce is sent from PHP; `.htaccess` adds the other headers and a fallback CSP | The same protection on Apache and Nginx, and inline page data without `unsafe-inline` scripts. |
| D54 | The SSE stream sends a board "version" fingerprint every 2 s when it changes; the browser then reloads the board JSON. Connections close after ~25 s and reconnect | Simple, scoped by the same SQL as the board, and friendly to shared hosting worker limits. After 3 stream errors the page polls every 5 s. |
| D55 | The alert sound is generated in the browser with the Web Audio API | No audio file to host; browsers allow it after one click on "Enable sound and notifications". |
| D56 | Added pages: `doctors/register.php` (clinician sign-up), `doctors/document.php` (auth-checked file endpoint), `cases/feed.php` (board JSON and board actions), `verify-email.php` | Needed by the requirements but not in the folder list. |
| D57 | CSV exports contain no description, no student name and neutralise formula characters | Data minimisation; prevents spreadsheet formula injection. |
| D58 | The Super Admin role always keeps `role.manage`, `scope.all_facilities` and `dashboard.access`; admins cannot suspend themselves or change their own roles | Nobody can lock the system out by accident. |

## Phase 7: Flutter app

| # | Decision | Why |
|---|---|---|
| D59 | `file_picker` added to the app's packages | Needed to choose the optional licence document; none of the listed packages can pick files. |
| D60 | One app with a role switcher; `/doctor/*` routes redirect unverified clinicians to the status screen | Matches "a doctor with pending_verification sees only a status screen and their profile". |
| D61 | Triage categories, emergency numbers and the SMS number are cached on the phone | The report form and the SMS fallback must work offline. The SMS option is also shown on the sign-in screen. |
| D62 | The SMS report is opened in the phone's SMS app; the server does not process incoming SMS | The specification asks for a pre-filled SMS. The receiving number should be a staffed line (see `docs/DEPLOYMENT.md` D2). |
| D63 | The app was written but could not be compiled in the build environment (the Flutter SDK and pub.dev were blocked by its network policy). Imports, brackets and string interpolation were checked with a script | `flutter analyze` and `flutter test` must be run on a developer machine before release (see `toDo.md`). |

## Phase 9: Tests

| # | Decision | Why |
|---|---|---|
| D64 | PHP tests run against a separate database rebuilt from `schema.sql` + `seed.sql` before each file; concurrency tests use real parallel PHP processes | Realistic race conditions that a single process cannot reproduce, with no risk to real data. |

