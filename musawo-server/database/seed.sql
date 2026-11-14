-- =============================================================================
-- Musawo - Emergency Medical Routing System
-- database/seed.sql : run ONCE on a fresh database, after schema.sql
--
--   PART A  Reference data (REQUIRED in every environment)
--           roles, permissions, services, triage configuration, settings
--   PART B  DEMO data (development, testing and demonstrations ONLY)
--           demo facilities, demo staff, demo students
--
-- For a production install without demo data, stop at the marker line
-- "-- >>> DEMO DATA BELOW" (or run: php cli/seed.php --no-demo) and then create
-- the first administrator with: php cli/create_super_admin.php
-- =============================================================================

SET NAMES utf8mb4;

-- =============================================================================
-- PART A - REFERENCE DATA
-- =============================================================================

-- Roles -----------------------------------------------------------------------
INSERT INTO roles (id, role_key, name, description, is_system) VALUES
    (1, 'super_admin', 'Super Admin', 'Approves facilities, manages users, roles, settings, global reports and the audit log', 1),
    (2, 'facility_admin', 'Facility Admin', 'Manages one facility, verifies its doctors, sees its cases and reports', 1),
    (3, 'doctor', 'Doctor / Clinician', 'Manages own availability, receives and handles emergency cases', 1),
    (4, 'student', 'Student', 'Reports emergencies, views the facilities map, tracks own cases', 1);

-- Permissions -----------------------------------------------------------------
INSERT INTO permissions (id, perm_key, group_name, description) VALUES
    (1, 'facility.create', 'facility', 'Create a facility from the dashboard'),
    (2, 'facility.view', 'facility', 'View facility details'),
    (3, 'facility.update', 'facility', 'Edit facility profile and capacity (own facility unless super admin)'),
    (4, 'facility.approve', 'facility', 'Approve or reject facility registrations'),
    (5, 'facility.suspend', 'facility', 'Suspend or reinstate a facility'),
    (6, 'doctor.verify', 'doctor', 'Verify or reject doctor sign-ups'),
    (7, 'doctor.suspend', 'doctor', 'Suspend or reinstate a doctor'),
    (8, 'doctor.view', 'doctor', 'View doctor profiles and licence documents'),
    (9, 'availability.update_own', 'availability', 'Set own availability status and shifts'),
    (10, 'availability.view', 'availability', 'View doctor availability'),
    (11, 'case.create', 'case', 'Report an emergency'),
    (12, 'case.view_own', 'case', 'View cases the user reported'),
    (13, 'case.cancel_own', 'case', 'Cancel own case before it is assigned'),
    (14, 'case.view_assigned', 'case', 'View cases the user was notified about or is assigned to'),
    (15, 'case.view_facility', 'case', 'View all cases routed to own facility'),
    (16, 'case.view_all', 'case', 'View every case in the system'),
    (17, 'case.accept', 'case', 'Accept or decline incoming cases'),
    (18, 'case.update_status', 'case', 'Update the status of an assigned case'),
    (19, 'case.reassign', 'case', 'Manually reassign a case'),
    (20, 'notification.view_own', 'notification', 'View own notification inbox'),
    (21, 'report.view_facility', 'report', 'View and export reports for own facility'),
    (22, 'report.view_all', 'report', 'View and export global reports'),
    (23, 'user.manage', 'admin', 'Create, edit, suspend users'),
    (24, 'role.manage', 'admin', 'Manage roles and permissions'),
    (25, 'settings.manage', 'admin', 'Change system settings'),
    (26, 'audit.view', 'admin', 'View the audit log'),
    (27, 'dashboard.access', 'dashboard', 'Sign in to the web dashboard'),
    (28, 'scope.all_facilities', 'admin', 'Not restricted to one facility (sees and manages every facility)');

-- Role permissions ------------------------------------------------------------
-- Super Admin holds every permission.
INSERT INTO role_permissions (role_id, permission_id)
    SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.role_key = 'super_admin';

INSERT INTO role_permissions (role_id, permission_id)
    SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
    WHERE r.role_key = 'facility_admin' AND p.perm_key IN (
        'dashboard.access', 'facility.view', 'facility.update', 'doctor.verify', 'doctor.suspend', 'doctor.view', 'availability.view', 'case.view_facility', 'case.reassign', 'notification.view_own', 'report.view_facility'
    );

INSERT INTO role_permissions (role_id, permission_id)
    SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
    WHERE r.role_key = 'doctor' AND p.perm_key IN (
        'dashboard.access', 'facility.view', 'availability.update_own', 'availability.view', 'case.view_assigned', 'case.accept', 'case.update_status', 'notification.view_own'
    );

INSERT INTO role_permissions (role_id, permission_id)
    SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
    WHERE r.role_key = 'student' AND p.perm_key IN (
        'facility.view', 'case.create', 'case.view_own', 'case.cancel_own', 'notification.view_own'
    );

-- Services --------------------------------------------------------------------
INSERT INTO services (id, service_key, name, is_active, sort_order) VALUES
    (1, 'general', 'General', 1, 10),
    (2, 'maternity', 'Maternity', 1, 20),
    (3, 'trauma', 'Trauma', 1, 30),
    (4, 'paediatrics', 'Paediatrics', 1, 40),
    (5, 'mental_health', 'Mental Health', 1, 50),
    (6, 'dental', 'Dental', 1, 60),
    (7, 'lab', 'Laboratory', 1, 70),
    (8, 'pharmacy', 'Pharmacy', 1, 80),
    (9, 'ambulance', 'Ambulance', 1, 90);

-- Triage categories -----------------------------------------------------------
INSERT INTO triage_categories (id, category_key, name, description, icon, default_service_id, sort_order, is_active) VALUES
    (1, 'injury_trauma', 'Injury / Trauma', 'Falls, road accidents, sports injuries, burns, cuts', 'personal_injury', 3, 10, 1),
    (2, 'breathing_difficulty', 'Breathing Difficulty', 'Shortness of breath, asthma attack, choking', 'air', 1, 20, 1),
    (3, 'chest_pain', 'Chest Pain', 'Pain, pressure or tightness in the chest', 'monitor_heart', 1, 30, 1),
    (4, 'unconscious_fainting', 'Unconscious / Fainting', 'Collapsed, fainted or cannot be woken', 'airline_seat_flat', 1, 40, 1),
    (5, 'severe_bleeding', 'Severe Bleeding', 'Bleeding from a wound that is hard to control', 'bloodtype', 3, 50, 1),
    (6, 'seizure', 'Seizure / Fits', 'Convulsions or fits', 'bolt', 1, 60, 1),
    (7, 'poisoning_overdose', 'Poisoning / Overdose', 'Swallowed, inhaled or injected something harmful', 'science', 1, 70, 1),
    (8, 'allergic_reaction', 'Allergic Reaction', 'Reaction to food, medicine, insect sting or other trigger', 'sick', 1, 80, 1),
    (9, 'pregnancy_related', 'Pregnancy-related', 'Any emergency in a pregnant person or after delivery', 'pregnant_woman', 2, 90, 1),
    (10, 'mental_health_crisis', 'Mental Health Crisis', 'Severe distress, panic, thoughts of self-harm, unusual behaviour', 'psychology', 5, 100, 1),
    (11, 'fever_illness', 'Fever / Illness', 'Fever, malaria symptoms, vomiting, diarrhoea, severe pain', 'thermostat', 1, 110, 1),
    (12, 'other', 'Other Emergency', 'Anything that does not fit the other categories', 'emergency', 1, 120, 1);

-- Triage questions (yes/no red flags) -----------------------------------------
INSERT INTO triage_questions (id, category_id, question_key, question_text, sort_order, is_active) VALUES
    (1, 1, 'heavy_bleeding', 'Is there heavy bleeding that will not stop?', 10, 1),
    (2, 1, 'reduced_consciousness', 'Did they pass out, or are they confused or very drowsy?', 20, 1),
    (3, 1, 'head_neck_back', 'Did they hit their head or injure their neck or back?', 30, 1),
    (4, 1, 'deformity', 'Does a bone look broken or a limb look out of shape?', 40, 1),
    (5, 1, 'cannot_move', 'Are they unable to walk or to move the injured part?', 50, 1),
    (6, 2, 'cannot_speak', 'Are they too breathless to speak a full sentence?', 10, 1),
    (7, 2, 'blue_lips', 'Are their lips or face turning blue or grey?', 20, 1),
    (8, 2, 'choking', 'Are they choking on something?', 30, 1),
    (9, 2, 'inhaler_not_helping', 'Do they have asthma and the inhaler is not helping?', 40, 1),
    (10, 2, 'sudden_onset', 'Did the breathing problem start suddenly?', 50, 1),
    (11, 3, 'pain_spreading', 'Is the pain spreading to the arm, jaw, neck or back?', 10, 1),
    (12, 3, 'sweating_breathless', 'Are they sweating, feeling sick or short of breath?', 20, 1),
    (13, 3, 'feels_faint', 'Have they fainted or do they feel about to faint?', 30, 1),
    (14, 3, 'over_10_minutes', 'Has the pain lasted more than 10 minutes?', 40, 1),
    (15, 3, 'after_chest_injury', 'Did the pain start after a blow or injury to the chest?', 50, 1),
    (16, 4, 'unresponsive', 'Are they still unresponsive (cannot be woken)?', 10, 1),
    (17, 4, 'not_breathing_normally', 'Are they not breathing, or breathing abnormally?', 20, 1),
    (18, 4, 'still_confused', 'If awake, are they still confused or very drowsy?', 30, 1),
    (19, 4, 'shaking', 'Was there shaking or jerking of the body?', 40, 1),
    (20, 4, 'hit_head', 'Did they hit their head when they fell?', 50, 1),
    (21, 5, 'spurting_soaking', 'Is blood spurting or soaking through cloths?', 10, 1),
    (22, 5, 'not_stopping', 'Is it still bleeding after 10 minutes of firm pressure?', 20, 1),
    (23, 5, 'pale_dizzy', 'Are they pale, cold, dizzy or faint?', 30, 1),
    (24, 5, 'deep_or_object', 'Is the wound deep, or is an object stuck in it?', 40, 1),
    (25, 6, 'still_fitting', 'Are they still fitting now, or did it last more than 5 minutes?', 10, 1),
    (26, 6, 'repeated', 'Have they had more than one fit without waking up in between?', 20, 1),
    (27, 6, 'not_waking', 'After the fit, are they not waking up or not breathing normally?', 30, 1),
    (28, 6, 'first_ever', 'Is this their first ever fit?', 40, 1),
    (29, 6, 'injured', 'Did they hit their head or get injured during the fit?', 50, 1),
    (30, 7, 'drowsy_unconscious', 'Are they very drowsy, hard to wake or unconscious?', 10, 1),
    (31, 7, 'breathing_trouble', 'Are they having trouble breathing?', 20, 1),
    (32, 7, 'corrosive_pesticide', 'Was it a pesticide, paraffin, bleach, acid or another chemical?', 30, 1),
    (33, 7, 'intentional', 'Was it taken on purpose?', 40, 1),
    (34, 7, 'vomiting_fitting', 'Are they vomiting repeatedly or having fits?', 50, 1),
    (35, 8, 'swelling_face_throat', 'Is there swelling of the lips, tongue, face or throat?', 10, 1),
    (36, 8, 'breathing_wheeze', 'Are they wheezing or finding it hard to breathe?', 20, 1),
    (37, 8, 'dizzy_collapsed', 'Are they dizzy, faint or collapsed?', 30, 1),
    (38, 8, 'previous_severe', 'Have they had a severe allergic reaction before?', 40, 1),
    (39, 8, 'rash_spreading', 'Is a rash spreading quickly over the body?', 50, 1),
    (40, 9, 'heavy_vaginal_bleeding', 'Is there heavy bleeding from the vagina?', 10, 1),
    (41, 9, 'fits_headache_vision', 'Are there fits, a severe headache or blurred vision?', 20, 1),
    (42, 9, 'severe_abdominal_pain', 'Is there severe pain in the abdomen?', 30, 1),
    (43, 9, 'labour_signs', 'Have the waters broken, or are there strong regular contractions?', 40, 1),
    (44, 9, 'reduced_movement', 'Has the baby stopped moving or is moving much less?', 50, 1),
    (45, 10, 'already_harmed', 'Have they already hurt themselves or taken something harmful?', 10, 1),
    (46, 10, 'plan_or_means', 'Do they have a plan or the means to end their life right now?', 20, 1),
    (47, 10, 'thoughts_self_harm', 'Are they thinking about ending their life or hurting themselves?', 30, 1),
    (48, 10, 'danger_to_others', 'Are they a danger to other people right now?', 40, 1),
    (49, 10, 'confused_agitated', 'Are they very confused, agitated, or seeing or hearing things?', 50, 1),
    (50, 11, 'confused_drowsy', 'Are they confused, very drowsy or hard to wake?', 10, 1),
    (51, 11, 'stiff_neck', 'Is there a stiff neck, severe headache, or does light hurt the eyes?', 20, 1),
    (52, 11, 'breathing_hard', 'Are they finding it hard to breathe?', 30, 1),
    (53, 11, 'cannot_keep_fluids', 'Are they vomiting everything or unable to drink?', 40, 1),
    (54, 11, 'fever_3_days', 'Has the fever lasted more than 3 days or is it very high?', 50, 1),
    (55, 12, 'life_in_danger', 'Do you think their life is in danger right now?', 10, 1),
    (56, 12, 'severe_pain', 'Are they in severe pain?', 20, 1),
    (57, 12, 'getting_worse', 'Is the problem getting worse quickly?', 30, 1),
    (58, 12, 'cannot_stand', 'Are they unable to stand or walk?', 40, 1);

-- Triage rules (see docs/TRIAGE_RULES.md) ---------------------------------------
INSERT INTO triage_rules (id, category_id, rule_type, question_id, trigger_answer, score, min_severity, service_override_id, explanation) VALUES
    (1, 1, 'base', NULL, 1, 30, NULL, NULL, 'Category: Injury / Trauma (base score 30)'),
    (2, 1, 'red_flag', 1, 1, 40, 'critical', NULL, 'Heavy bleeding that will not stop'),
    (3, 1, 'red_flag', 2, 1, 40, 'critical', NULL, 'Reduced consciousness after an injury'),
    (4, 1, 'red_flag', 3, 1, 25, 'urgent', NULL, 'Possible head, neck or spine injury'),
    (5, 1, 'red_flag', 4, 1, 20, 'urgent', NULL, 'Suspected fracture or dislocation'),
    (6, 1, 'red_flag', 5, 1, 15, NULL, NULL, 'Cannot bear weight or move the injured part'),
    (7, 2, 'base', NULL, 1, 50, NULL, NULL, 'Category: Breathing Difficulty (base score 50)'),
    (8, 2, 'red_flag', 6, 1, 35, 'critical', NULL, 'Too breathless to speak a full sentence'),
    (9, 2, 'red_flag', 7, 1, 40, 'critical', NULL, 'Blue or grey lips or face (low oxygen)'),
    (10, 2, 'red_flag', 8, 1, 40, 'critical', NULL, 'Choking / blocked airway'),
    (11, 2, 'red_flag', 9, 1, 20, 'urgent', NULL, 'Asthma attack not relieved by inhaler'),
    (12, 2, 'red_flag', 10, 1, 15, NULL, NULL, 'Sudden onset of breathing difficulty'),
    (13, 3, 'base', NULL, 1, 50, NULL, NULL, 'Category: Chest Pain (base score 50)'),
    (14, 3, 'red_flag', 11, 1, 30, 'critical', NULL, 'Chest pain spreading to arm, jaw, neck or back'),
    (15, 3, 'red_flag', 12, 1, 30, 'critical', NULL, 'Chest pain with sweating, nausea or breathlessness'),
    (16, 3, 'red_flag', 13, 1, 30, 'critical', NULL, 'Chest pain with fainting or near-fainting'),
    (17, 3, 'red_flag', 14, 1, 15, 'urgent', NULL, 'Chest pain lasting more than 10 minutes'),
    (18, 3, 'red_flag', 15, 1, 15, 'urgent', 3, 'Chest pain after an injury (routed to trauma care)'),
    (19, 4, 'base', NULL, 1, 60, NULL, NULL, 'Category: Unconscious / Fainting (base score 60)'),
    (20, 4, 'red_flag', 16, 1, 40, 'critical', NULL, 'Unresponsive / cannot be woken'),
    (21, 4, 'red_flag', 17, 1, 40, 'critical', NULL, 'Not breathing normally'),
    (22, 4, 'red_flag', 18, 1, 25, 'critical', NULL, 'Still confused or drowsy after collapsing'),
    (23, 4, 'red_flag', 19, 1, 20, NULL, NULL, 'Seizure-like movements during the collapse'),
    (24, 4, 'red_flag', 20, 1, 15, NULL, NULL, 'Head struck during the fall'),
    (25, 5, 'base', NULL, 1, 55, NULL, NULL, 'Category: Severe Bleeding (base score 55)'),
    (26, 5, 'red_flag', 21, 1, 35, 'critical', NULL, 'Blood spurting or soaking through dressings'),
    (27, 5, 'red_flag', 22, 1, 30, 'critical', NULL, 'Bleeding not controlled by 10 minutes of pressure'),
    (28, 5, 'red_flag', 23, 1, 30, 'critical', NULL, 'Signs of shock (pale, cold, dizzy or faint)'),
    (29, 5, 'red_flag', 24, 1, 15, NULL, NULL, 'Deep wound or embedded object'),
    (30, 6, 'base', NULL, 1, 55, NULL, NULL, 'Category: Seizure / Fits (base score 55)'),
    (31, 6, 'red_flag', 25, 1, 40, 'critical', NULL, 'Seizure ongoing or longer than 5 minutes'),
    (32, 6, 'red_flag', 26, 1, 35, 'critical', NULL, 'Repeated seizures without recovery in between'),
    (33, 6, 'red_flag', 27, 1, 40, 'critical', NULL, 'Not recovering or not breathing normally after the seizure'),
    (34, 6, 'red_flag', 28, 1, 15, NULL, NULL, 'First-ever seizure'),
    (35, 6, 'red_flag', 29, 1, 15, NULL, NULL, 'Injury sustained during the seizure'),
    (36, 7, 'base', NULL, 1, 55, NULL, NULL, 'Category: Poisoning / Overdose (base score 55)'),
    (37, 7, 'red_flag', 30, 1, 40, 'critical', NULL, 'Reduced consciousness after poisoning or overdose'),
    (38, 7, 'red_flag', 31, 1, 40, 'critical', NULL, 'Breathing difficulty after poisoning or overdose'),
    (39, 7, 'red_flag', 32, 1, 30, 'critical', NULL, 'Pesticide, fuel or corrosive chemical involved'),
    (40, 7, 'red_flag', 33, 1, 25, 'urgent', NULL, 'Intentional ingestion (needs medical care now and mental health follow-up)'),
    (41, 7, 'red_flag', 34, 1, 20, NULL, NULL, 'Repeated vomiting or seizures after poisoning'),
    (42, 8, 'base', NULL, 1, 35, NULL, NULL, 'Category: Allergic Reaction (base score 35)'),
    (43, 8, 'red_flag', 35, 1, 45, 'critical', NULL, 'Swelling of lips, tongue, face or throat'),
    (44, 8, 'red_flag', 36, 1, 45, 'critical', NULL, 'Breathing difficulty during an allergic reaction'),
    (45, 8, 'red_flag', 37, 1, 45, 'critical', NULL, 'Dizziness or collapse during an allergic reaction'),
    (46, 8, 'red_flag', 38, 1, 15, 'urgent', NULL, 'History of severe allergic reaction'),
    (47, 8, 'red_flag', 39, 1, 15, NULL, NULL, 'Rapidly spreading rash'),
    (48, 9, 'base', NULL, 1, 45, NULL, NULL, 'Category: Pregnancy-related (base score 45)'),
    (49, 9, 'red_flag', 40, 1, 40, 'critical', NULL, 'Heavy vaginal bleeding in pregnancy'),
    (50, 9, 'red_flag', 41, 1, 40, 'critical', NULL, 'Fits, severe headache or blurred vision in pregnancy'),
    (51, 9, 'red_flag', 42, 1, 25, 'urgent', NULL, 'Severe abdominal pain in pregnancy'),
    (52, 9, 'red_flag', 43, 1, 25, 'urgent', NULL, 'Waters broken or active labour'),
    (53, 9, 'red_flag', 44, 1, 20, 'urgent', NULL, 'Reduced or absent baby movements'),
    (54, 10, 'base', NULL, 1, 40, NULL, NULL, 'Category: Mental Health Crisis (base score 40)'),
    (55, 10, 'red_flag', 45, 1, 45, 'critical', 1, 'Self-harm has already happened (routed to medical care first)'),
    (56, 10, 'red_flag', 46, 1, 40, 'critical', NULL, 'Immediate risk to life (plan or means at hand)'),
    (57, 10, 'red_flag', 47, 1, 30, 'urgent', NULL, 'Thoughts of suicide or self-harm'),
    (58, 10, 'red_flag', 48, 1, 30, 'urgent', NULL, 'Risk of harm to others'),
    (59, 10, 'red_flag', 49, 1, 20, 'urgent', NULL, 'Severe agitation, confusion or hallucinations'),
    (60, 11, 'base', NULL, 1, 15, NULL, NULL, 'Category: Fever / Illness (base score 15)'),
    (61, 11, 'red_flag', 50, 1, 65, 'critical', NULL, 'Fever or illness with confusion or reduced consciousness'),
    (62, 11, 'red_flag', 51, 1, 45, 'urgent', NULL, 'Stiff neck, severe headache or light sensitivity (possible meningitis)'),
    (63, 11, 'red_flag', 52, 1, 40, 'urgent', NULL, 'Illness with breathing difficulty'),
    (64, 11, 'red_flag', 53, 1, 25, 'moderate', NULL, 'Unable to keep fluids down (dehydration risk)'),
    (65, 11, 'red_flag', 54, 1, 15, 'moderate', NULL, 'Fever lasting more than 3 days or very high'),
    (66, 12, 'base', NULL, 1, 20, NULL, NULL, 'Category: Other Emergency (base score 20)'),
    (67, 12, 'red_flag', 55, 1, 60, 'critical', NULL, 'Reporter believes life is in immediate danger'),
    (68, 12, 'red_flag', 56, 1, 30, 'urgent', NULL, 'Severe pain'),
    (69, 12, 'red_flag', 57, 1, 25, 'moderate', NULL, 'Condition worsening quickly'),
    (70, 12, 'red_flag', 58, 1, 20, 'moderate', NULL, 'Unable to stand or walk');

-- Settings --------------------------------------------------------------------
-- Only settings without a .env default are seeded. Timeouts, escalation rounds,
-- the campus number and the SMS / AI switches come from .env until an admin
-- saves a value in Dashboard > Settings (see setting() in includes/helpers.php).
INSERT INTO settings (setting_key, setting_value, value_type, description) VALUES
    ('search_radius_km', '50', 'int', 'Maximum distance when looking for candidate facilities'),
    ('sms_fallback_delay_seconds', '30', 'int', 'Send an SMS if a doctor has not opened a new-case alert within this time'),
    ('national_emergency_number', '112', 'string', 'Shown to students alongside the campus number. Confirm before go-live'),
    ('musawo_sms_number', '+256700000998', 'string', 'DEMO placeholder. Number or shortcode that receives offline SMS reports'),
    ('maintenance_mode', '0', 'bool', 'When on, only super admins can use the dashboard and the API returns 503'),
    ('data_retention_days', '365', 'int', 'Closed cases older than this have their description and answers anonymised'),
    ('privacy_notice_version', '1.0', 'string', 'Version of the privacy notice students consent to at registration'),
    ('triage_critical_min_score', '80', 'int', 'Score at or above which a case is critical'),
    ('triage_urgent_min_score', '50', 'int', 'Score at or above which a case is urgent'),
    ('triage_moderate_min_score', '25', 'int', 'Score at or above which a case is moderate (below is low)');


-- >>> DEMO DATA BELOW
-- =============================================================================
-- PART B - DEMO DATA  (NOT FOR PRODUCTION)
--
-- Every record below is fictional. Facility names are prefixed "DEMO -",
-- people are prefixed "DEMO", emails use the reserved .test domain and phone
-- numbers are placeholders. Coordinates are approximate points in real Mbarara
-- neighbourhoods so that the map and distance ranking look realistic.
--
-- Demo passwords (bcrypt hashes below):
--   Super Admin      Demo@Admin2026
--   Facility Admins  Demo@Facility2026
--   Doctors          Demo@Doctor2026
--   Students         Demo@Student2026
-- must_change_password = 1 on all of them: with APP_ENV=production the user is
-- forced to choose a new password at first login.
-- =============================================================================

-- DEMO users -------------------------------------------------------------------
INSERT INTO users (id, full_name, email, phone, password_hash, status, must_change_password, is_demo, email_verified_at) VALUES
    (1, 'DEMO Super Admin', 'admin@musawo.test', '+256700000001', '$2y$10$3HL.zHvOgcm.DPuEGEnUlO72vWYNF2jCGUdL2EQqUyjgeVpO10L.C', 'active', 1, 1, NOW()),
    (2, 'DEMO Facility Admin One', 'fadmin1@musawo.test', '+256700000011', '$2y$10$d4SQ4Fe9UiqpBqviyk3RAOfQtqcuOtZqIb8EUxClugJE75rVhVWaG', 'active', 1, 1, NOW()),
    (3, 'DEMO Facility Admin Two', 'fadmin2@musawo.test', '+256700000012', '$2y$10$d4SQ4Fe9UiqpBqviyk3RAOfQtqcuOtZqIb8EUxClugJE75rVhVWaG', 'active', 1, 1, NOW()),
    (4, 'DEMO Facility Admin Three', 'fadmin3@musawo.test', '+256700000013', '$2y$10$d4SQ4Fe9UiqpBqviyk3RAOfQtqcuOtZqIb8EUxClugJE75rVhVWaG', 'active', 1, 1, NOW()),
    (5, 'DEMO Facility Admin Four', 'fadmin4@musawo.test', '+256700000014', '$2y$10$d4SQ4Fe9UiqpBqviyk3RAOfQtqcuOtZqIb8EUxClugJE75rVhVWaG', 'active', 1, 1, NOW()),
    (6, 'DEMO Dr. Amanya Brian', 'doctor1@musawo.test', '+256700000021', '$2y$10$g42yEQSKu2wM16idWS8ve.lE9Qzj4ABEGYrWbexHA.l8ya1d1S8bW', 'active', 1, 1, NOW()),
    (7, 'DEMO Kyomugisha Sarah', 'doctor2@musawo.test', '+256700000022', '$2y$10$g42yEQSKu2wM16idWS8ve.lE9Qzj4ABEGYrWbexHA.l8ya1d1S8bW', 'active', 1, 1, NOW()),
    (8, 'DEMO Tumusiime Peter', 'doctor3@musawo.test', '+256700000023', '$2y$10$g42yEQSKu2wM16idWS8ve.lE9Qzj4ABEGYrWbexHA.l8ya1d1S8bW', 'active', 1, 1, NOW()),
    (9, 'DEMO Atuhaire Grace', 'doctor4@musawo.test', '+256700000024', '$2y$10$g42yEQSKu2wM16idWS8ve.lE9Qzj4ABEGYrWbexHA.l8ya1d1S8bW', 'active', 1, 1, NOW()),
    (10, 'DEMO Mugisha Ivan', 'doctor5@musawo.test', '+256700000025', '$2y$10$g42yEQSKu2wM16idWS8ve.lE9Qzj4ABEGYrWbexHA.l8ya1d1S8bW', 'active', 1, 1, NOW()),
    (11, 'DEMO Dr. Nuwagaba Ruth', 'doctor6@musawo.test', '+256700000026', '$2y$10$g42yEQSKu2wM16idWS8ve.lE9Qzj4ABEGYrWbexHA.l8ya1d1S8bW', 'active', 1, 1, NOW()),
    (12, 'DEMO Dr. Byaruhanga Joseph', 'doctor7@musawo.test', '+256700000027', '$2y$10$g42yEQSKu2wM16idWS8ve.lE9Qzj4ABEGYrWbexHA.l8ya1d1S8bW', 'active', 1, 1, NOW()),
    (13, 'DEMO Ainembabazi Doreen', 'doctor8@musawo.test', '+256700000028', '$2y$10$g42yEQSKu2wM16idWS8ve.lE9Qzj4ABEGYrWbexHA.l8ya1d1S8bW', 'active', 1, 1, NOW()),
    (14, 'DEMO Dr. Kato Daniel', 'pending1@musawo.test', '+256700000031', '$2y$10$g42yEQSKu2wM16idWS8ve.lE9Qzj4ABEGYrWbexHA.l8ya1d1S8bW', 'pending', 1, 1, NOW()),
    (15, 'DEMO Namara Esther', 'pending2@musawo.test', '+256700000032', '$2y$10$g42yEQSKu2wM16idWS8ve.lE9Qzj4ABEGYrWbexHA.l8ya1d1S8bW', 'pending', 1, 1, NOW()),
    (16, 'DEMO Student One', 'student1@musawo.test', '+256700000041', '$2y$10$aRp1xMNkLMv7.CR39INkxOuUcBIbGhaVNNxvveQgCM2kGIkvfLJNu', 'active', 1, 1, NOW()),
    (17, 'DEMO Student Two', 'student2@musawo.test', '+256700000042', '$2y$10$aRp1xMNkLMv7.CR39INkxOuUcBIbGhaVNNxvveQgCM2kGIkvfLJNu', 'active', 1, 1, NOW()),
    (18, 'DEMO Student Three', 'student3@musawo.test', '+256700000043', '$2y$10$aRp1xMNkLMv7.CR39INkxOuUcBIbGhaVNNxvveQgCM2kGIkvfLJNu', 'active', 1, 1, NOW());

INSERT INTO user_roles (user_id, role_id, assigned_by) VALUES
    (1, 1, NULL),
    (2, 2, 1),
    (3, 2, 1),
    (4, 2, 1),
    (5, 2, 1),
    (6, 3, 1),
    (7, 3, 1),
    (8, 3, 1),
    (9, 3, 1),
    (10, 3, 1),
    (11, 3, 1),
    (12, 3, 1),
    (13, 3, 1),
    (14, 3, 1),
    (15, 3, 1),
    (16, 4, 1),
    (17, 4, 1),
    (18, 4, 1);

-- DEMO students ----------------------------------------------------------------
INSERT INTO student_profiles (user_id, student_reg_no, emergency_contact_name, emergency_contact_phone, consent_accepted_at, consent_version) VALUES
    (16, 'DEMO/2026/BSE/001/PS', 'DEMO Contact One', '+256700000051', NOW(), '1.0'),
    (17, 'DEMO/2026/BSE/002/PS', 'DEMO Contact Two', '+256700000052', NOW(), '1.0'),
    (18, 'DEMO/2026/BSE/003/PS', 'DEMO Contact Three', '+256700000053', NOW(), '1.0');

-- DEMO facilities (all approved by the demo Super Admin) ------------------------
INSERT INTO facilities (id, name, type, licence_number, district, address, lat, lng, emergency_phone, email, is_24_7, status, reviewed_by, reviewed_at, emergency_unit_open, beds_available, ambulance_available, capacity_updated_at, is_demo) VALUES
    (1, 'DEMO - Campus Referral Hospital', 'hospital', 'DEMO-FAC-0001', 'Mbarara', 'Near MUST town campus, Kabale Road, Mbarara', -0.6168000, 30.6589000, '+256700000101', 'facility1@musawo.test', 1, 'approved', 1, NOW(), 1, 12, 1, NOW(), 1),
    (2, 'DEMO - Kakoba Health Centre', 'health_centre', 'DEMO-FAC-0002', 'Mbarara', 'Kakoba, Mbarara City South', -0.6045000, 30.6740000, '+256700000102', 'facility2@musawo.test', 0, 'approved', 1, NOW(), 1, 4, 0, NOW(), 1),
    (3, 'DEMO - Ruharo Community Clinic', 'clinic', 'DEMO-FAC-0003', 'Mbarara', 'Ruharo, Mbarara City North', -0.6105000, 30.6370000, '+256700000103', 'facility3@musawo.test', 0, 'approved', 1, NOW(), 1, NULL, 0, NOW(), 1),
    (4, 'DEMO - Kihumuro Medical Centre', 'hospital', 'DEMO-FAC-0004', 'Mbarara', 'Near MUST Kihumuro campus, Mbarara-Bushenyi Road', -0.5853000, 30.6079000, '+256700000104', 'facility4@musawo.test', 1, 'approved', 1, NOW(), 1, 8, 1, NOW(), 1);

INSERT INTO facility_admins (user_id, facility_id, is_primary) VALUES
    (2, 1, 1),
    (3, 2, 1),
    (4, 3, 1),
    (5, 4, 1);

INSERT INTO facility_services (facility_id, service_id) VALUES
    (1, 1),
    (1, 2),
    (1, 3),
    (1, 4),
    (1, 5),
    (1, 7),
    (1, 8),
    (1, 9),
    (2, 1),
    (2, 2),
    (2, 4),
    (2, 7),
    (3, 1),
    (3, 5),
    (3, 6),
    (3, 8),
    (4, 1),
    (4, 3),
    (4, 5),
    (4, 7),
    (4, 9);

-- Facilities 1 and 4 are 24/7 and need no hours. 1 = Monday ... 7 = Sunday.
INSERT INTO facility_hours (facility_id, weekday, is_closed, opens_at, closes_at) VALUES
    (2, 1, 0, '08:00:00', '20:00:00'),
    (2, 2, 0, '08:00:00', '20:00:00'),
    (2, 3, 0, '08:00:00', '20:00:00'),
    (2, 4, 0, '08:00:00', '20:00:00'),
    (2, 5, 0, '08:00:00', '20:00:00'),
    (2, 6, 0, '08:00:00', '20:00:00'),
    (2, 7, 0, '08:00:00', '20:00:00'),
    (3, 1, 0, '08:00:00', '18:00:00'),
    (3, 2, 0, '08:00:00', '18:00:00'),
    (3, 3, 0, '08:00:00', '18:00:00'),
    (3, 4, 0, '08:00:00', '18:00:00'),
    (3, 5, 0, '08:00:00', '18:00:00'),
    (3, 6, 0, '09:00:00', '14:00:00'),
    (3, 7, 1, NULL, NULL);

-- DEMO doctors: 8 verified (mixed availability) and 2 pending verification ------
INSERT INTO doctor_profiles (user_id, facility_id, cadre, specialty_service_id, licence_number, licensing_council, verification_status, verified_by, verified_at) VALUES
    (6, 1, 'doctor', 3, 'DEMO-UMDPC-0001', 'UMDPC', 'verified', 2, NOW()),
    (7, 1, 'nurse', 1, 'DEMO-UNMC-0001', 'UNMC', 'verified', 2, NOW()),
    (8, 1, 'clinical_officer', 1, 'DEMO-AHPC-0001', 'AHPC', 'verified', 2, NOW()),
    (9, 2, 'midwife', 2, 'DEMO-UNMC-0002', 'UNMC', 'verified', 3, NOW()),
    (10, 2, 'clinical_officer', 4, 'DEMO-AHPC-0002', 'AHPC', 'verified', 3, NOW()),
    (11, 3, 'doctor', 5, 'DEMO-UMDPC-0002', 'UMDPC', 'verified', 4, NOW()),
    (12, 4, 'doctor', 3, 'DEMO-UMDPC-0003', 'UMDPC', 'verified', 5, NOW()),
    (13, 4, 'nurse', 1, 'DEMO-UNMC-0003', 'UNMC', 'verified', 5, NOW()),
    (14, 1, 'doctor', 1, 'DEMO-UMDPC-0004', 'UMDPC', 'pending_verification', NULL, NULL),
    (15, 3, 'nurse', 1, 'DEMO-UNMC-0004', 'UNMC', 'pending_verification', NULL, NULL);

-- Heartbeats start at seed time. Demo doctors who never sign in drop to
-- 'unknown' after AVAILABILITY_TIMEOUT_HOURS, exactly as real doctors would.
INSERT INTO availability_status (doctor_id, status, previous_status, source, manual_override_at, last_heartbeat_at) VALUES
    (6, 'available', NULL, 'manual', NOW(), NOW()),
    (7, 'available', NULL, 'manual', NOW(), NOW()),
    (8, 'on_call', NULL, 'manual', NOW(), NOW()),
    (9, 'available', NULL, 'manual', NOW(), NOW()),
    (10, 'off_duty', NULL, 'manual', NOW(), NOW()),
    (11, 'on_call', NULL, 'manual', NOW(), NOW()),
    (12, 'available', NULL, 'manual', NOW(), NOW()),
    (13, 'unknown', NULL, 'manual', NOW(), NOW()),
    (14, 'off_duty', NULL, 'system', NULL, NULL),
    (15, 'off_duty', NULL, 'system', NULL, NULL);

INSERT INTO availability_logs (doctor_id, facility_id, old_status, new_status, source, changed_by, note) VALUES
    (6, 1, NULL, 'available', 'manual', 6, 'DEMO seed'),
    (7, 1, NULL, 'available', 'manual', 7, 'DEMO seed'),
    (8, 1, NULL, 'on_call', 'manual', 8, 'DEMO seed'),
    (9, 2, NULL, 'available', 'manual', 9, 'DEMO seed'),
    (10, 2, NULL, 'off_duty', 'manual', 10, 'DEMO seed'),
    (11, 3, NULL, 'on_call', 'manual', 11, 'DEMO seed'),
    (12, 4, NULL, 'available', 'manual', 12, 'DEMO seed'),
    (13, 4, NULL, 'unknown', 'manual', 13, 'DEMO seed');

-- One demo weekly schedule (doctor5, Monday to Friday 08:00-17:00).
INSERT INTO doctor_shifts (doctor_id, weekday, starts_at, ends_at, is_active) VALUES
    (10, 1, '08:00:00', '17:00:00', 1),
    (10, 2, '08:00:00', '17:00:00', 1),
    (10, 3, '08:00:00', '17:00:00', 1),
    (10, 4, '08:00:00', '17:00:00', 1),
    (10, 5, '08:00:00', '17:00:00', 1);
