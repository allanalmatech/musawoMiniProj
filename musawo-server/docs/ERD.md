# Musawo entity relationship diagram

Source of truth: `database/schema.sql`. The diagram shows keys and the main columns of each table. Standard `created_at` / `updated_at` columns are left out.

```mermaid
erDiagram
    roles ||--o{ role_permissions : grants
    permissions ||--o{ role_permissions : "granted to"
    users ||--o{ user_roles : has
    roles ||--o{ user_roles : "assigned to"
    users ||--o| student_profiles : "is student"
    users ||--o| doctor_profiles : "is doctor"
    users ||--o| facility_admins : "is facility admin"
    facilities ||--o{ facility_admins : "managed by"
    facilities ||--o{ facility_services : offers
    services ||--o{ facility_services : "offered at"
    facilities ||--o{ facility_hours : opens
    facilities ||--o{ doctor_profiles : employs
    services ||--o{ doctor_profiles : specialty
    users ||--o{ doctor_documents : uploads
    users ||--o{ doctor_shifts : schedules
    users ||--o| availability_status : "current status"
    users ||--o{ availability_logs : "status history"
    services ||--o{ triage_categories : "default service"
    triage_categories ||--o{ triage_questions : asks
    triage_categories ||--o{ triage_rules : "scored by"
    triage_questions ||--o| triage_rules : "red flag"
    users ||--o{ emergency_cases : reports
    triage_categories ||--o{ emergency_cases : classifies
    services ||--o{ emergency_cases : "required service"
    facilities ||--o{ emergency_cases : "currently routed to"
    emergency_cases ||--o{ case_answers : has
    triage_questions ||--o{ case_answers : answered
    emergency_cases ||--o{ case_assignments : "offered to"
    facilities ||--o{ case_assignments : "in round"
    users ||--o{ case_assignments : "doctor notified"
    emergency_cases ||--o{ case_events : timeline
    users ||--o{ notifications : receives
    emergency_cases ||--o{ notifications : about
    notifications ||--o{ notification_deliveries : "delivery attempts"
    users ||--o{ device_tokens : registers
    users ||--o{ api_tokens : "refresh tokens"
    users ||--o{ password_resets : requests
    users ||--o{ email_verifications : verifies
    users ||--o{ audit_logs : performs

    users {
        bigint id PK
        varchar full_name
        varchar email UK
        varchar phone UK
        varchar password_hash
        enum status "active, pending, suspended"
        tinyint must_change_password
        tinyint is_demo
        datetime email_verified_at
        datetime last_seen_at
        datetime locked_until
    }
    roles {
        int id PK
        varchar role_key UK
        varchar name
    }
    permissions {
        int id PK
        varchar perm_key UK
        varchar group_name
    }
    role_permissions {
        int role_id PK, FK
        int permission_id PK, FK
    }
    user_roles {
        bigint user_id PK, FK
        int role_id PK, FK
        bigint assigned_by FK
    }
    student_profiles {
        bigint user_id PK, FK
        varchar student_reg_no UK
        varchar emergency_contact_name
        varchar emergency_contact_phone
        datetime consent_accepted_at
    }
    services {
        int id PK
        varchar service_key UK
        varchar name
    }
    facilities {
        bigint id PK
        varchar name
        enum type "hospital, clinic, health_centre"
        varchar licence_number UK
        decimal lat
        decimal lng
        varchar emergency_phone
        tinyint is_24_7
        enum status "pending, approved, rejected, suspended"
        bigint reviewed_by FK
        tinyint emergency_unit_open
        int beds_available
        tinyint ambulance_available
    }
    facility_admins {
        bigint user_id PK, FK
        bigint facility_id FK
    }
    facility_services {
        bigint facility_id PK, FK
        int service_id PK, FK
    }
    facility_hours {
        bigint id PK
        bigint facility_id FK
        tinyint weekday "1 Mon to 7 Sun"
        tinyint is_closed
        time opens_at
        time closes_at
    }
    doctor_profiles {
        bigint id PK
        bigint user_id FK, UK
        bigint facility_id FK
        enum cadre "doctor, clinical_officer, nurse, midwife"
        int specialty_service_id FK
        varchar licence_number
        enum verification_status "pending_verification, verified, rejected, suspended"
        bigint verified_by FK
        datetime verified_at
        varchar rejection_reason
    }
    doctor_documents {
        bigint id PK
        bigint doctor_id FK
        varchar stored_name UK
        varchar mime_type
        int size_bytes
    }
    doctor_shifts {
        bigint id PK
        bigint doctor_id FK
        tinyint weekday
        time starts_at
        time ends_at
    }
    availability_status {
        bigint doctor_id PK, FK
        enum status "available, on_call, busy, off_duty, unknown"
        enum previous_status
        enum source "manual, shift, case, system"
        datetime manual_override_at
        datetime last_heartbeat_at
        datetime expiry_warned_at
    }
    availability_logs {
        bigint id PK
        bigint doctor_id FK
        bigint facility_id FK
        enum old_status
        enum new_status
        enum source
        bigint changed_by FK
    }
    triage_categories {
        int id PK
        varchar category_key UK
        varchar name
        int default_service_id FK
    }
    triage_questions {
        int id PK
        int category_id FK
        varchar question_key
        varchar question_text
    }
    triage_rules {
        int id PK
        int category_id FK
        enum rule_type "base, red_flag"
        int question_id FK
        tinyint trigger_answer
        smallint score
        enum min_severity
        int service_override_id FK
        varchar explanation
    }
    emergency_cases {
        bigint id PK
        varchar case_ref UK
        bigint student_id FK
        enum patient_type "self, other"
        int category_id FK
        text description
        decimal lat
        decimal lng
        enum severity "critical, urgent, moderate, low"
        smallint triage_score
        int required_service_id FK
        json triage_explanation
        json ai_suggestion
        enum status
        bigint current_facility_id FK
        bigint assigned_doctor_id FK
        tinyint escalation_round
        datetime round_started_at
        datetime assigned_at
        datetime closed_at
    }
    case_answers {
        bigint id PK
        bigint case_id FK
        int question_id FK
        tinyint answer
    }
    case_assignments {
        bigint id PK
        bigint case_id FK
        bigint facility_id FK
        bigint doctor_id FK
        tinyint round
        datetime notified_at
        enum response "pending, accepted, declined, expired"
        datetime responded_at
        varchar decline_reason
    }
    case_events {
        bigint id PK
        bigint case_id FK
        varchar event_type
        varchar from_status
        varchar to_status
        enum actor_type
        bigint actor_user_id FK
        bigint facility_id FK
        json meta
    }
    notifications {
        bigint id PK
        bigint user_id FK
        varchar type
        varchar title
        varchar body
        json data
        bigint case_id FK
        datetime sms_fallback_due_at
        datetime delivered_at
        datetime read_at
    }
    notification_deliveries {
        bigint id PK
        bigint notification_id FK
        enum channel "push, sms, email"
        enum status "queued, sent, failed, skipped"
        tinyint attempt
        text provider_response
        datetime next_retry_at
    }
    device_tokens {
        bigint id PK
        bigint user_id FK
        varchar token
        char token_hash UK
        enum platform
        tinyint is_active
    }
    api_tokens {
        bigint id PK
        bigint user_id FK
        char token_hash UK
        char family_id
        datetime expires_at
        datetime revoked_at
    }
    password_resets {
        bigint id PK
        bigint user_id FK
        char token_hash UK
        datetime expires_at
        datetime used_at
    }
    email_verifications {
        bigint id PK
        bigint user_id FK
        char token_hash UK
        datetime expires_at
        datetime verified_at
    }
    audit_logs {
        bigint id PK
        bigint user_id FK
        varchar action
        varchar entity_type
        bigint entity_id
        bigint facility_id FK
        json meta
    }
    settings {
        varchar setting_key PK
        text setting_value
        enum value_type
        bigint updated_by FK
    }
    login_attempts {
        bigint id PK
        varchar email
        varchar ip_address
        tinyint success
    }
    rate_limits {
        varchar bucket_key PK
        int hits
        int window_start
    }
    case_ref_counters {
        date ref_date PK
        int last_seq
    }
    migrations {
        int id PK
        varchar migration UK
        datetime applied_at
    }
```

## Notes

- **Scope.** A Facility Admin's facility comes from `facility_admins`. A doctor's facility comes from `doctor_profiles`. Every facility-scoped query filters on that `facility_id`.
- **Doctor keys.** `doctor_id` columns (`doctor_documents`, `doctor_shifts`, `availability_status`, `availability_logs`, `case_assignments`) and `emergency_cases.assigned_doctor_id` all reference `users.id`.
- **Case timeline.** `case_events` records every transition with its actor. It is also the feed the dashboard SSE stream reads (by increasing `id`).
- **Atomic accept.** A case is won with `UPDATE emergency_cases SET status = 'assigned', assigned_doctor_id = ? WHERE id = ? AND status = 'pending'` plus a row-count check inside a transaction. `case_assignments` records who was notified and how each doctor responded.
- **Inbox.** `notifications` is the source of truth. `notification_deliveries` logs each push, SMS and email attempt.
- **Standalone tables.** `settings`, `login_attempts`, `rate_limits`, `case_ref_counters` and `migrations` have no (or only optional) relationships.
