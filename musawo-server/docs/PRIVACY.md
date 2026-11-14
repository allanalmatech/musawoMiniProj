# Musawo: personal data and privacy

Musawo handles health information about students. It is built to follow the spirit of Uganda's
**Data Protection and Privacy Act, 2019** (and its 2021 Regulations): collect only what is needed to get the student
help, show it only to the people who need it, keep it no longer than necessary, and record who looked at it.

This page describes what the software does. Registering with the Personal Data Protection Office (PDPO), appointing
a data protection officer and the university's own privacy policy are organisational steps outside the software.

## Privacy notice and consent

Students see the privacy notice and must tick the consent box at registration (app). The API refuses a student
sign-up without `consent: true`. The time and the notice version (`privacy_notice_version` setting) are stored in
`student_profiles.consent_accepted_at` / `consent_version`. The notice text is in `musawo_app/lib/core/l10n/strings.dart`
(`S.privacyNotice`); change the version setting whenever the text changes.

## What is collected

| Data | Why | Where |
|---|---|---|
| Name, email, phone, registration number, emergency contact | Identify and contact the student | `users`, `student_profiles` |
| Emergency category, yes/no answers, free-text description, patient (self / other) | Triage and treatment | `emergency_cases`, `case_answers` |
| GPS location of the report (and accuracy) | Find the nearest facility, guide the clinician | `emergency_cases.lat/lng` |
| Clinician licence number and document | Verify the clinician | `doctor_profiles`, `storage/uploads/doctor_docs/` |
| Device push token, last seen time | Deliver alerts, availability expiry | `device_tokens`, `users.last_seen_at` |
| Access and action log | Accountability | `audit_logs` |

Clinicians' personal location is **never** collected. Students only see facility-level data (counts of available
clinicians, never their names or phones) and the cadre of the clinician who took their case.

## Who can see a case

| Viewer | Case summary | Description, answers, student identity |
|---|---|---|
| The reporting student | yes | yes |
| Clinician alerted about the case | yes | **no** (enough to accept or decline) |
| Clinician who accepted the case | yes | yes |
| Facility Admin of the facility the case is assigned to | yes | yes, once assigned |
| Facility Admin of a facility the case only passed through | yes | no |
| Other facilities' staff | no (404) | no |
| Super Admin | yes | yes |

Enforced in `case_access()` / `case_scope_where()` (`includes/rbac.php`) for the API and the dashboard. Every time
staff open a case, an `audit_logs` row (`case.view_detail`) records who, when, from which IP and whether the
description was shown. CSV reports contain no descriptions and no student identities.

## Retention

Setting **Data retention (days)** (default 365, minimum 30). Once a day `cli/cron_availability.php` runs
`data_retention_apply()` for cases closed or cancelled longer ago than that: the description, closing notes, AI
suggestion, cancel reason, timeline notes and yes/no answers are deleted, and the location is rounded to about 1 km.
Category, severity and timings remain for statistics. Notifications older than the retention period are deleted.
Expired tokens and login attempts older than 30 days are purged.

## Security measures

Passwords hashed with Argon2id (bcrypt where unavailable); tokens stored only as keyed hashes; HTTPS with HSTS;
secure, HttpOnly, SameSite cookies with a 30-minute idle timeout; CSRF tokens; CSP; login lockout and rate limits;
prepared statements; uploads checked by content and stored outside the web root; facility scope in every query;
errors logged, never shown, in production.

## AI suggestion

Off by default. When switched on, only the free-text description is sent to the configured AI endpoint, after
removing emails, phone numbers, registration numbers, links and long numbers. Names written in the text cannot be
removed reliably, so tell students not to include them, and choose a provider with an appropriate data-processing
agreement. The AI output is advisory only and never changes routing.

## Requests from data subjects

A student can see and correct their profile in the app. Requests to delete an account or its data are handled by a
Super Admin (suspend the account in Users; delete case data after the legal minimum retention has passed).
