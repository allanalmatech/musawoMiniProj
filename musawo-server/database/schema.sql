-- =============================================================================
-- Musawo - Emergency Medical Routing System
-- database/schema.sql : full schema snapshot for a FRESH install
--
-- Target: MySQL 8.0+ / MariaDB 10.6+   Engine: InnoDB   Charset: utf8mb4
--
-- Use ONE of these two routes on a new database:
--   A) Import this file (phpMyAdmin or: mysql -u USER -p DBNAME < database/schema.sql)
--      then import database/seed.sql.
--   B) Run: php cli/migrate.php   then: php cli/seed.php
--
-- This file is identical to database/migrations/0001_initial_schema.sql plus the
-- `migrations` bookkeeping table, and it records 0001 as already applied so that
-- cli/migrate.php will not try to run it again after route A.
--
-- Conventions
--   * All DATETIME values are stored in the application timezone
--     (Africa/Kampala). includes/db.php sets the session time_zone on connect.
--   * Weekdays are ISO-8601: 1 = Monday ... 7 = Sunday (PHP date('N')).
--   * "doctor_id" columns always reference users.id (the doctor's user account).
-- =============================================================================

SET NAMES utf8mb4;

-- -----------------------------------------------------------------------------
-- Migration bookkeeping (also created automatically by cli/migrate.php)
-- -----------------------------------------------------------------------------
CREATE TABLE migrations (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    migration  VARCHAR(190) NOT NULL,
    applied_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_migrations_migration (migration)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 0;

-- -----------------------------------------------------------------------------
-- RBAC
-- -----------------------------------------------------------------------------
CREATE TABLE roles (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_key    VARCHAR(50)  NOT NULL,
    name        VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    is_system   TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = built-in role, cannot be deleted',
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_key (role_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permissions (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    perm_key    VARCHAR(80)  NOT NULL,
    group_name  VARCHAR(50)  NOT NULL DEFAULT 'general',
    description VARCHAR(255) NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_permissions_key (perm_key),
    KEY idx_permissions_group (group_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permissions (
    role_id       INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    KEY idx_role_permissions_permission (permission_id),
    CONSTRAINT fk_role_permissions_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
    CONSTRAINT fk_role_permissions_permission FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Users
-- -----------------------------------------------------------------------------
CREATE TABLE users (
    id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name            VARCHAR(150) NOT NULL,
    email                VARCHAR(190) NOT NULL,
    phone                VARCHAR(20)  NOT NULL COMMENT 'E.164, e.g. +2567XXXXXXXX',
    password_hash        VARCHAR(255) NOT NULL,
    status               ENUM('active','pending','suspended') NOT NULL DEFAULT 'active',
    must_change_password TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'Enforced when APP_ENV=production',
    is_demo              TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = seeded DEMO account',
    email_verified_at    DATETIME     NULL,
    last_login_at        DATETIME     NULL,
    last_seen_at         DATETIME     NULL,
    locked_until         DATETIME     NULL COMMENT 'Login lockout after repeated failures',
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_phone (phone),
    KEY idx_users_status (status),
    KEY idx_users_last_seen (last_seen_at),
    KEY idx_users_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_roles (
    user_id     BIGINT UNSIGNED NOT NULL,
    role_id     INT UNSIGNED    NOT NULL,
    assigned_by BIGINT UNSIGNED NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, role_id),
    KEY idx_user_roles_role (role_id),
    KEY idx_user_roles_assigned_by (assigned_by),
    CONSTRAINT fk_user_roles_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_roles_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_roles_assigned_by FOREIGN KEY (assigned_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_profiles (
    user_id                 BIGINT UNSIGNED NOT NULL,
    student_reg_no          VARCHAR(40)  NULL,
    emergency_contact_name  VARCHAR(150) NULL,
    emergency_contact_phone VARCHAR(20)  NULL,
    consent_accepted_at     DATETIME     NULL COMMENT 'Privacy notice consent (Data Protection and Privacy Act, 2019)',
    consent_version         VARCHAR(20)  NULL,
    created_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_student_profiles_reg_no (student_reg_no),
    CONSTRAINT fk_student_profiles_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Services and facilities
-- -----------------------------------------------------------------------------
CREATE TABLE services (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    service_key VARCHAR(50)  NOT NULL,
    name        VARCHAR(100) NOT NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order  SMALLINT     NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_services_key (service_key),
    KEY idx_services_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE facilities (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name                VARCHAR(190)  NOT NULL,
    type                ENUM('hospital','clinic','health_centre') NOT NULL,
    licence_number      VARCHAR(80)   NOT NULL,
    district            VARCHAR(100)  NOT NULL,
    address             VARCHAR(255)  NOT NULL,
    lat                 DECIMAL(10,7) NOT NULL,
    lng                 DECIMAL(10,7) NOT NULL,
    emergency_phone     VARCHAR(20)   NOT NULL,
    email               VARCHAR(190)  NOT NULL,
    is_24_7             TINYINT(1)    NOT NULL DEFAULT 0,
    status              ENUM('pending','approved','rejected','suspended') NOT NULL DEFAULT 'pending',
    status_reason       VARCHAR(500)  NULL COMMENT 'Reason given on rejection or suspension',
    reviewed_by         BIGINT UNSIGNED NULL,
    reviewed_at         DATETIME      NULL,
    emergency_unit_open TINYINT(1)    NOT NULL DEFAULT 1,
    beds_available      INT UNSIGNED  NULL,
    ambulance_available TINYINT(1)    NOT NULL DEFAULT 0,
    capacity_updated_at DATETIME      NULL,
    is_demo             TINYINT(1)    NOT NULL DEFAULT 0,
    created_at          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_facilities_licence (licence_number),
    KEY idx_facilities_status (status),
    KEY idx_facilities_type (type),
    KEY idx_facilities_lat_lng (lat, lng),
    KEY idx_facilities_routing (status, emergency_unit_open),
    KEY idx_facilities_reviewed_by (reviewed_by),
    KEY idx_facilities_created (created_at),
    CONSTRAINT fk_facilities_reviewed_by FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_facilities_lat CHECK (lat BETWEEN -90 AND 90),
    CONSTRAINT chk_facilities_lng CHECK (lng BETWEEN -180 AND 180)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Links Facility Admin accounts to the facility they manage (scope enforcement).
CREATE TABLE facility_admins (
    user_id     BIGINT UNSIGNED NOT NULL,
    facility_id BIGINT UNSIGNED NOT NULL,
    is_primary  TINYINT(1)      NOT NULL DEFAULT 0,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    KEY idx_facility_admins_facility (facility_id),
    CONSTRAINT fk_facility_admins_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_facility_admins_facility FOREIGN KEY (facility_id) REFERENCES facilities (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE facility_services (
    facility_id BIGINT UNSIGNED NOT NULL,
    service_id  INT UNSIGNED    NOT NULL,
    PRIMARY KEY (facility_id, service_id),
    KEY idx_facility_services_service (service_id),
    CONSTRAINT fk_facility_services_facility FOREIGN KEY (facility_id) REFERENCES facilities (id) ON DELETE CASCADE,
    CONSTRAINT fk_facility_services_service FOREIGN KEY (service_id) REFERENCES services (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per weekday for facilities that are not 24/7.
-- closes_at earlier than opens_at means the facility stays open past midnight.
CREATE TABLE facility_hours (
    id          BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    facility_id BIGINT UNSIGNED  NOT NULL,
    weekday     TINYINT UNSIGNED NOT NULL COMMENT '1 = Monday ... 7 = Sunday',
    is_closed   TINYINT(1)       NOT NULL DEFAULT 0,
    opens_at    TIME             NULL,
    closes_at   TIME             NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_facility_hours_day (facility_id, weekday),
    CONSTRAINT fk_facility_hours_facility FOREIGN KEY (facility_id) REFERENCES facilities (id) ON DELETE CASCADE,
    CONSTRAINT chk_facility_hours_weekday CHECK (weekday BETWEEN 1 AND 7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Doctors
-- -----------------------------------------------------------------------------
CREATE TABLE doctor_profiles (
    id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id              BIGINT UNSIGNED NOT NULL,
    facility_id          BIGINT UNSIGNED NOT NULL,
    cadre                ENUM('doctor','clinical_officer','nurse','midwife') NOT NULL,
    specialty_service_id INT UNSIGNED    NOT NULL,
    licence_number       VARCHAR(80)     NOT NULL,
    licensing_council    VARCHAR(60)     NULL COMMENT 'e.g. UMDPC, AHPC, UNMC',
    verification_status  ENUM('pending_verification','verified','rejected','suspended') NOT NULL DEFAULT 'pending_verification',
    verified_by          BIGINT UNSIGNED NULL COMMENT 'User who last verified, rejected or suspended',
    verified_at          DATETIME        NULL,
    rejection_reason     VARCHAR(500)    NULL,
    created_at           DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_doctor_profiles_user (user_id),
    UNIQUE KEY uq_doctor_profiles_licence (cadre, licence_number),
    KEY idx_doctor_profiles_facility_status (facility_id, verification_status),
    KEY idx_doctor_profiles_status (verification_status),
    KEY idx_doctor_profiles_specialty (specialty_service_id),
    KEY idx_doctor_profiles_verified_by (verified_by),
    CONSTRAINT fk_doctor_profiles_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_doctor_profiles_facility FOREIGN KEY (facility_id) REFERENCES facilities (id) ON DELETE RESTRICT,
    CONSTRAINT fk_doctor_profiles_specialty FOREIGN KEY (specialty_service_id) REFERENCES services (id) ON DELETE RESTRICT,
    CONSTRAINT fk_doctor_profiles_verified_by FOREIGN KEY (verified_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Files live in storage/uploads/doctor_docs/ (outside the web root).
CREATE TABLE doctor_documents (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    doctor_id     BIGINT UNSIGNED NOT NULL,
    doc_type      ENUM('practising_licence','other') NOT NULL DEFAULT 'practising_licence',
    original_name VARCHAR(255)    NOT NULL,
    stored_name   VARCHAR(100)    NOT NULL COMMENT 'Random filename on disk',
    mime_type     VARCHAR(100)    NOT NULL,
    size_bytes    INT UNSIGNED    NOT NULL,
    sha256        CHAR(64)        NOT NULL,
    uploaded_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_doctor_documents_stored (stored_name),
    KEY idx_doctor_documents_doctor (doctor_id),
    CONSTRAINT fk_doctor_documents_doctor FOREIGN KEY (doctor_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Optional weekly schedule. ends_at earlier than starts_at = overnight shift.
CREATE TABLE doctor_shifts (
    id         BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    doctor_id  BIGINT UNSIGNED  NOT NULL,
    weekday    TINYINT UNSIGNED NOT NULL COMMENT '1 = Monday ... 7 = Sunday (day the shift starts)',
    starts_at  TIME             NOT NULL,
    ends_at    TIME             NOT NULL,
    is_active  TINYINT(1)       NOT NULL DEFAULT 1,
    created_at DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_doctor_shifts_doctor_day (doctor_id, weekday),
    KEY idx_doctor_shifts_active (is_active, weekday),
    CONSTRAINT fk_doctor_shifts_doctor FOREIGN KEY (doctor_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT chk_doctor_shifts_weekday CHECK (weekday BETWEEN 1 AND 7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Current availability, one row per doctor.
CREATE TABLE availability_status (
    doctor_id          BIGINT UNSIGNED NOT NULL,
    status             ENUM('available','on_call','busy','off_duty','unknown') NOT NULL DEFAULT 'off_duty',
    previous_status    ENUM('available','on_call','busy','off_duty','unknown') NULL COMMENT 'Restored when the active case is closed',
    source             ENUM('manual','shift','case','system') NOT NULL DEFAULT 'system',
    manual_override_at DATETIME NULL COMMENT 'Last manual change, used to respect overrides within a shift',
    last_heartbeat_at  DATETIME NULL,
    expiry_warned_at   DATETIME NULL,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (doctor_id),
    KEY idx_availability_status_status (status),
    KEY idx_availability_status_heartbeat (status, last_heartbeat_at),
    CONSTRAINT fk_availability_status_doctor FOREIGN KEY (doctor_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE availability_logs (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    doctor_id   BIGINT UNSIGNED NOT NULL,
    facility_id BIGINT UNSIGNED NULL,
    old_status  ENUM('available','on_call','busy','off_duty','unknown') NULL,
    new_status  ENUM('available','on_call','busy','off_duty','unknown') NOT NULL,
    source      ENUM('manual','shift','case','system') NOT NULL,
    changed_by  BIGINT UNSIGNED NULL COMMENT 'NULL = cron / system',
    note        VARCHAR(255)    NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_availability_logs_doctor (doctor_id, created_at),
    KEY idx_availability_logs_facility (facility_id, created_at),
    KEY idx_availability_logs_changed_by (changed_by),
    KEY idx_availability_logs_created (created_at),
    CONSTRAINT fk_availability_logs_doctor FOREIGN KEY (doctor_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_availability_logs_facility FOREIGN KEY (facility_id) REFERENCES facilities (id) ON DELETE SET NULL,
    CONSTRAINT fk_availability_logs_changed_by FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Triage configuration
-- -----------------------------------------------------------------------------
CREATE TABLE triage_categories (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_key       VARCHAR(50)  NOT NULL,
    name               VARCHAR(100) NOT NULL,
    description        VARCHAR(255) NULL,
    icon               VARCHAR(50)  NULL COMMENT 'Material icon name used by the Flutter app',
    default_service_id INT UNSIGNED NOT NULL,
    sort_order         SMALLINT     NOT NULL DEFAULT 0,
    is_active          TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_triage_categories_key (category_key),
    KEY idx_triage_categories_active (is_active, sort_order),
    KEY idx_triage_categories_service (default_service_id),
    CONSTRAINT fk_triage_categories_service FOREIGN KEY (default_service_id) REFERENCES services (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE triage_questions (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id   INT UNSIGNED NOT NULL,
    question_key  VARCHAR(60)  NOT NULL,
    question_text VARCHAR(255) NOT NULL,
    sort_order    SMALLINT     NOT NULL DEFAULT 0,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_triage_questions_key (category_id, question_key),
    KEY idx_triage_questions_active (category_id, is_active, sort_order),
    CONSTRAINT fk_triage_questions_category FOREIGN KEY (category_id) REFERENCES triage_categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- rule_type 'base'     : one per category, question_id NULL, always fires.
-- rule_type 'red_flag' : fires when the answer to question_id equals trigger_answer.
-- min_severity is a floor: when the rule fires, severity can never be lower.
-- service_override_id replaces the category's default service when the rule fires.
CREATE TABLE triage_rules (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id         INT UNSIGNED NOT NULL,
    rule_type           ENUM('base','red_flag') NOT NULL,
    question_id         INT UNSIGNED NULL,
    trigger_answer      TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '1 = fires on YES, 0 = fires on NO',
    score               SMALLINT     NOT NULL DEFAULT 0,
    min_severity        ENUM('critical','urgent','moderate','low') NULL,
    service_override_id INT UNSIGNED NULL,
    explanation         VARCHAR(255) NOT NULL COMMENT 'Shown in triage_explanation when the rule fires',
    is_active           TINYINT(1)   NOT NULL DEFAULT 1,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_triage_rules_category (category_id, is_active),
    KEY idx_triage_rules_question (question_id),
    KEY idx_triage_rules_service (service_override_id),
    CONSTRAINT fk_triage_rules_category FOREIGN KEY (category_id) REFERENCES triage_categories (id) ON DELETE CASCADE,
    CONSTRAINT fk_triage_rules_question FOREIGN KEY (question_id) REFERENCES triage_questions (id) ON DELETE CASCADE,
    CONSTRAINT fk_triage_rules_service FOREIGN KEY (service_override_id) REFERENCES services (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Emergency cases
-- -----------------------------------------------------------------------------
-- Daily sequence for human-readable case references (MSW-YYYYMMDD-NNNN).
CREATE TABLE case_ref_counters (
    ref_date DATE         NOT NULL,
    last_seq INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (ref_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE emergency_cases (
    id                  BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT,
    case_ref            VARCHAR(24)       NOT NULL COMMENT 'e.g. MSW-20261111-0042',
    student_id          BIGINT UNSIGNED   NOT NULL,
    patient_type        ENUM('self','other') NOT NULL DEFAULT 'self',
    category_id         INT UNSIGNED      NOT NULL,
    description         TEXT              NULL COMMENT 'Personal health data: restricted to assigned doctor, facility admin, super admin',
    lat                 DECIMAL(10,7)     NOT NULL,
    lng                 DECIMAL(10,7)     NOT NULL,
    location_source     ENUM('gps','manual') NOT NULL DEFAULT 'gps',
    location_accuracy_m INT UNSIGNED      NULL,
    severity            ENUM('critical','urgent','moderate','low') NOT NULL,
    triage_score        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    required_service_id INT UNSIGNED      NOT NULL,
    triage_explanation  JSON              NOT NULL,
    ai_suggestion       JSON              NULL,
    status              ENUM('pending','assigned','en_route','patient_arrived','in_treatment','closed','cancelled','unassigned_alert') NOT NULL DEFAULT 'pending',
    current_facility_id BIGINT UNSIGNED   NULL,
    assigned_doctor_id  BIGINT UNSIGNED   NULL,
    escalation_round    TINYINT UNSIGNED  NOT NULL DEFAULT 0,
    round_started_at    DATETIME          NULL COMMENT 'When the current round was notified, drives the escalation timeout',
    closing_notes       TEXT              NULL,
    cancel_reason       VARCHAR(255)      NULL,
    created_at          DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    assigned_at         DATETIME          NULL,
    closed_at           DATETIME          NULL,
    cancelled_at        DATETIME          NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_emergency_cases_ref (case_ref),
    KEY idx_cases_student (student_id, created_at),
    KEY idx_cases_status (status),
    KEY idx_cases_escalation (status, round_started_at),
    KEY idx_cases_facility (current_facility_id, status),
    KEY idx_cases_doctor (assigned_doctor_id, status),
    KEY idx_cases_severity (severity),
    KEY idx_cases_category (category_id),
    KEY idx_cases_service (required_service_id),
    KEY idx_cases_created (created_at),
    KEY idx_cases_lat_lng (lat, lng),
    CONSTRAINT fk_cases_student FOREIGN KEY (student_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_cases_category FOREIGN KEY (category_id) REFERENCES triage_categories (id) ON DELETE RESTRICT,
    CONSTRAINT fk_cases_service FOREIGN KEY (required_service_id) REFERENCES services (id) ON DELETE RESTRICT,
    CONSTRAINT fk_cases_facility FOREIGN KEY (current_facility_id) REFERENCES facilities (id) ON DELETE SET NULL,
    CONSTRAINT fk_cases_doctor FOREIGN KEY (assigned_doctor_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_cases_lat CHECK (lat BETWEEN -90 AND 90),
    CONSTRAINT chk_cases_lng CHECK (lng BETWEEN -180 AND 180)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE case_answers (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    case_id     BIGINT UNSIGNED NOT NULL,
    question_id INT UNSIGNED    NOT NULL,
    answer      TINYINT(1)      NOT NULL COMMENT '1 = yes, 0 = no',
    PRIMARY KEY (id),
    UNIQUE KEY uq_case_answers (case_id, question_id),
    KEY idx_case_answers_question (question_id),
    CONSTRAINT fk_case_answers_case FOREIGN KEY (case_id) REFERENCES emergency_cases (id) ON DELETE CASCADE,
    CONSTRAINT fk_case_answers_question FOREIGN KEY (question_id) REFERENCES triage_questions (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per doctor notified in a given escalation round.
CREATE TABLE case_assignments (
    id             BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    case_id        BIGINT UNSIGNED  NOT NULL,
    facility_id    BIGINT UNSIGNED  NOT NULL,
    doctor_id      BIGINT UNSIGNED  NOT NULL,
    round          TINYINT UNSIGNED NOT NULL DEFAULT 1,
    notified_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    response       ENUM('pending','accepted','declined','expired') NOT NULL DEFAULT 'pending',
    responded_at   DATETIME         NULL,
    decline_reason VARCHAR(255)     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_case_assignments (case_id, doctor_id, round),
    KEY idx_case_assignments_case_round (case_id, round, response),
    KEY idx_case_assignments_doctor (doctor_id, response),
    KEY idx_case_assignments_facility (facility_id),
    KEY idx_case_assignments_notified (notified_at),
    CONSTRAINT fk_case_assignments_case FOREIGN KEY (case_id) REFERENCES emergency_cases (id) ON DELETE CASCADE,
    CONSTRAINT fk_case_assignments_facility FOREIGN KEY (facility_id) REFERENCES facilities (id) ON DELETE CASCADE,
    CONSTRAINT fk_case_assignments_doctor FOREIGN KEY (doctor_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Full timeline of a case. Also the feed for the dashboard SSE stream (by id).
CREATE TABLE case_events (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    case_id       BIGINT UNSIGNED NOT NULL,
    event_type    VARCHAR(40)     NOT NULL COMMENT 'created, routed, accepted, declined, expired, escalated, status_changed, cancelled, reassigned, unassigned_alert, note',
    from_status   VARCHAR(30)     NULL,
    to_status     VARCHAR(30)     NULL,
    actor_type    ENUM('student','doctor','admin','system') NOT NULL DEFAULT 'system',
    actor_user_id BIGINT UNSIGNED NULL,
    facility_id   BIGINT UNSIGNED NULL,
    note          TEXT            NULL,
    meta          JSON            NULL,
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_case_events_case (case_id, created_at),
    KEY idx_case_events_type (event_type),
    KEY idx_case_events_actor (actor_user_id),
    KEY idx_case_events_facility (facility_id, id),
    KEY idx_case_events_created (created_at),
    CONSTRAINT fk_case_events_case FOREIGN KEY (case_id) REFERENCES emergency_cases (id) ON DELETE CASCADE,
    CONSTRAINT fk_case_events_actor FOREIGN KEY (actor_user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_case_events_facility FOREIGN KEY (facility_id) REFERENCES facilities (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Notifications
-- -----------------------------------------------------------------------------
-- The in-app inbox. This table is the source of truth for every notification.
CREATE TABLE notifications (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id             BIGINT UNSIGNED NOT NULL,
    type                VARCHAR(40)     NOT NULL,
    title               VARCHAR(190)    NOT NULL,
    body                VARCHAR(1000)   NOT NULL,
    data                JSON            NULL,
    case_id             BIGINT UNSIGNED NULL,
    channels            VARCHAR(60)     NOT NULL DEFAULT 'push' COMMENT 'Comma-separated channels requested: push,sms,email',
    sms_fallback_due_at DATETIME        NULL COMMENT 'case_new alerts: send SMS if still unread at this time',
    sms_fallback_done   TINYINT(1)      NOT NULL DEFAULT 0,
    delivered_at        DATETIME        NULL,
    read_at             DATETIME        NULL,
    created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notifications_user_read (user_id, read_at),
    KEY idx_notifications_user_created (user_id, created_at),
    KEY idx_notifications_type (type),
    KEY idx_notifications_case (case_id),
    KEY idx_notifications_sms_fallback (sms_fallback_done, sms_fallback_due_at),
    KEY idx_notifications_created (created_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_notifications_case FOREIGN KEY (case_id) REFERENCES emergency_cases (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notification_deliveries (
    id                  BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    notification_id     BIGINT UNSIGNED  NOT NULL,
    channel             ENUM('push','sms','email') NOT NULL,
    destination         VARCHAR(255)     NULL COMMENT 'Device token id, phone number or email address',
    status              ENUM('queued','sent','failed','skipped') NOT NULL DEFAULT 'queued',
    attempt             TINYINT UNSIGNED NOT NULL DEFAULT 1,
    provider_message_id VARCHAR(190)     NULL,
    provider_response   TEXT             NULL,
    error_code          VARCHAR(80)      NULL,
    next_retry_at       DATETIME         NULL,
    created_at          DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_deliveries_notification (notification_id, channel),
    KEY idx_deliveries_retry (status, next_retry_at),
    KEY idx_deliveries_created (created_at),
    CONSTRAINT fk_deliveries_notification FOREIGN KEY (notification_id) REFERENCES notifications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE device_tokens (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      BIGINT UNSIGNED NOT NULL,
    token        VARCHAR(1024)   NOT NULL COMMENT 'FCM registration token',
    token_hash   CHAR(64)        NOT NULL COMMENT 'SHA-256 of token, used for uniqueness and lookup',
    platform     ENUM('android','ios','web') NOT NULL DEFAULT 'android',
    device_name  VARCHAR(100)    NULL,
    app_version  VARCHAR(30)     NULL,
    is_active    TINYINT(1)      NOT NULL DEFAULT 1,
    last_used_at DATETIME        NULL,
    created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_device_tokens_hash (token_hash),
    KEY idx_device_tokens_user (user_id, is_active),
    CONSTRAINT fk_device_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Auth tokens
-- -----------------------------------------------------------------------------
-- Rotating refresh tokens for the mobile API. Only the SHA-256 hash is stored.
-- family_id groups a rotation chain so reuse of an old token revokes the family.
CREATE TABLE api_tokens (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      BIGINT UNSIGNED NOT NULL,
    token_hash   CHAR(64)        NOT NULL,
    family_id    CHAR(32)        NOT NULL,
    device_label VARCHAR(100)    NULL,
    ip_address   VARCHAR(45)     NULL,
    user_agent   VARCHAR(255)    NULL,
    expires_at   DATETIME        NOT NULL,
    last_used_at DATETIME        NULL,
    revoked_at   DATETIME        NULL,
    created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_api_tokens_hash (token_hash),
    KEY idx_api_tokens_user (user_id, revoked_at),
    KEY idx_api_tokens_family (family_id),
    KEY idx_api_tokens_expires (expires_at),
    CONSTRAINT fk_api_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64)        NOT NULL,
    expires_at DATETIME        NOT NULL,
    used_at    DATETIME        NULL,
    ip_address VARCHAR(45)     NULL,
    created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_resets_hash (token_hash),
    KEY idx_password_resets_user (user_id),
    KEY idx_password_resets_expires (expires_at),
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_verifications (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NOT NULL,
    token_hash  CHAR(64)        NOT NULL,
    expires_at  DATETIME        NOT NULL,
    verified_at DATETIME        NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_email_verifications_hash (token_hash),
    KEY idx_email_verifications_user (user_id),
    KEY idx_email_verifications_expires (expires_at),
    CONSTRAINT fk_email_verifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Security, audit and configuration
-- -----------------------------------------------------------------------------
CREATE TABLE login_attempts (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email      VARCHAR(190)    NOT NULL,
    ip_address VARCHAR(45)     NOT NULL,
    channel    ENUM('dashboard','api') NOT NULL DEFAULT 'dashboard',
    success    TINYINT(1)      NOT NULL DEFAULT 0,
    user_agent VARCHAR(255)    NULL,
    created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_attempts_email (email, created_at),
    KEY idx_login_attempts_ip (ip_address, created_at),
    KEY idx_login_attempts_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fixed-window counters for includes/rate_limit.php (works on shared hosting).
CREATE TABLE rate_limits (
    bucket_key   VARCHAR(190) NOT NULL,
    hits         INT UNSIGNED NOT NULL DEFAULT 0,
    window_start INT UNSIGNED NOT NULL COMMENT 'Unix timestamp of the window start',
    expires_at   INT UNSIGNED NOT NULL COMMENT 'Unix timestamp after which the row can be purged',
    PRIMARY KEY (bucket_key),
    KEY idx_rate_limits_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NULL,
    action      VARCHAR(80)     NOT NULL COMMENT 'e.g. auth.login, doctor.verify, case.view_detail',
    entity_type VARCHAR(50)     NULL,
    entity_id   BIGINT UNSIGNED NULL,
    facility_id BIGINT UNSIGNED NULL,
    ip_address  VARCHAR(45)     NULL,
    user_agent  VARCHAR(255)    NULL,
    meta        JSON            NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_logs_user (user_id, created_at),
    KEY idx_audit_logs_action (action, created_at),
    KEY idx_audit_logs_entity (entity_type, entity_id),
    KEY idx_audit_logs_facility (facility_id, created_at),
    KEY idx_audit_logs_created (created_at),
    CONSTRAINT fk_audit_logs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_audit_logs_facility FOREIGN KEY (facility_id) REFERENCES facilities (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Runtime settings edited by the Super Admin. Values here override .env defaults.
CREATE TABLE settings (
    setting_key   VARCHAR(80)  NOT NULL,
    setting_value TEXT         NULL,
    value_type    ENUM('string','int','bool','json') NOT NULL DEFAULT 'string',
    description   VARCHAR(255) NULL,
    updated_by    BIGINT UNSIGNED NULL,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key),
    KEY idx_settings_updated_by (updated_by),
    CONSTRAINT fk_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

INSERT INTO migrations (migration) VALUES ('0001_initial_schema.sql');
