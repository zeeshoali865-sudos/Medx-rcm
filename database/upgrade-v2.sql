-- MEDX RCM 2.0 | Additive upgrade for the existing medx_rcm database.
-- Export the database first. Run once in phpMyAdmin. No existing rows or tables are dropped.
USE medx_rcm;

CREATE TABLE IF NOT EXISTS medx_facilities (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organization_id INT UNSIGNED NOT NULL,
    practice_id INT UNSIGNED NOT NULL,
    facility_name VARCHAR(150) NOT NULL,
    facility_code VARCHAR(30) NOT NULL,
    address VARCHAR(255) DEFAULT NULL,
    phone VARCHAR(30) DEFAULT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_medx_facility_code (organization_id, practice_id, facility_code),
    KEY ix_medx_facilities (organization_id, practice_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_appointments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organization_id INT UNSIGNED NOT NULL,
    practice_id INT UNSIGNED NOT NULL,
    patient_id INT UNSIGNED NOT NULL,
    provider_id INT UNSIGNED NOT NULL,
    facility_id INT UNSIGNED DEFAULT NULL,
    appointment_number VARCHAR(40) NOT NULL UNIQUE,
    visit_type ENUM('new_patient','follow_up','consultation','procedure','telehealth','other') NOT NULL,
    visit_reason VARCHAR(255) DEFAULT NULL,
    service_date DATE NOT NULL COMMENT 'Practice local date',
    start_at DATETIME NOT NULL COMMENT 'UTC',
    end_at DATETIME NOT NULL COMMENT 'UTC',
    practice_timezone VARCHAR(60) NOT NULL,
    status ENUM('scheduled','confirmed','checked_in','completed','no_show','cancelled') NOT NULL DEFAULT 'scheduled',
    status_changed_at DATETIME DEFAULT NULL,
    created_by INT UNSIGNED NOT NULL,
    updated_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_medx_appt_day (organization_id, practice_id, service_date, status),
    KEY ix_medx_appt_provider (organization_id, practice_id, provider_id, start_at, end_at),
    KEY ix_medx_appt_patient (organization_id, practice_id, patient_id, start_at, end_at),
    CONSTRAINT fk_medx_appt_facility FOREIGN KEY (facility_id) REFERENCES medx_facilities(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_visits (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organization_id INT UNSIGNED NOT NULL,
    practice_id INT UNSIGNED NOT NULL,
    patient_id INT UNSIGNED NOT NULL,
    provider_id INT UNSIGNED NOT NULL,
    appointment_id BIGINT UNSIGNED NOT NULL UNIQUE,
    encounter_number VARCHAR(40) NOT NULL UNIQUE,
    service_date DATE NOT NULL,
    status ENUM('waiting','in_progress','ready_for_billing','charge_linked','cancelled') NOT NULL DEFAULT 'waiting',
    documentation_status ENUM('pending','received') NOT NULL DEFAULT 'pending',
    billing_note VARCHAR(1000) DEFAULT NULL,
    checked_in_at DATETIME NOT NULL,
    started_at DATETIME DEFAULT NULL,
    checked_out_at DATETIME DEFAULT NULL,
    charge_id INT UNSIGNED DEFAULT NULL UNIQUE,
    created_by INT UNSIGNED NOT NULL,
    updated_by INT UNSIGNED DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_medx_visits_worklist (organization_id, practice_id, status, service_date),
    KEY ix_medx_visits_patient (organization_id, practice_id, patient_id, service_date),
    CONSTRAINT fk_medx_visit_appointment FOREIGN KEY (appointment_id) REFERENCES medx_appointments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_tasks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organization_id INT UNSIGNED NOT NULL,
    practice_id INT UNSIGNED NOT NULL,
    patient_id INT UNSIGNED DEFAULT NULL,
    assigned_to INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    category ENUM('registration','eligibility','authorization','documentation','billing','other') NOT NULL DEFAULT 'other',
    description VARCHAR(1000) DEFAULT NULL,
    due_date DATE NOT NULL,
    priority ENUM('low','normal','high') NOT NULL DEFAULT 'normal',
    status ENUM('open','in_progress','completed','cancelled') NOT NULL DEFAULT 'open',
    created_by INT UNSIGNED NOT NULL,
    updated_by INT UNSIGNED DEFAULT NULL,
    completed_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_medx_task_work (organization_id, practice_id, status, due_date),
    KEY ix_medx_task_assignee (organization_id, assigned_to, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_visit_intake (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organization_id INT UNSIGNED NOT NULL,
    practice_id INT UNSIGNED NOT NULL,
    visit_id BIGINT UNSIGNED NOT NULL UNIQUE,
    systolic_mmhg SMALLINT UNSIGNED DEFAULT NULL,
    diastolic_mmhg SMALLINT UNSIGNED DEFAULT NULL,
    pulse_bpm SMALLINT UNSIGNED DEFAULT NULL,
    respiratory_rate SMALLINT UNSIGNED DEFAULT NULL,
    temperature_c DECIMAL(5,2) DEFAULT NULL,
    oxygen_saturation DECIMAL(5,2) DEFAULT NULL,
    weight_kg DECIMAL(7,2) DEFAULT NULL,
    height_cm DECIMAL(7,2) DEFAULT NULL,
    allergy_history VARCHAR(2000) DEFAULT NULL,
    medication_history VARCHAR(2000) DEFAULT NULL,
    intake_note VARCHAR(2000) DEFAULT NULL,
    status ENUM('draft','finalized') NOT NULL DEFAULT 'draft',
    recorded_by INT UNSIGNED NOT NULL,
    updated_by INT UNSIGNED DEFAULT NULL,
    finalized_by INT UNSIGNED DEFAULT NULL,
    finalized_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_medx_intake_scope (organization_id,practice_id),
    CONSTRAINT fk_medx_intake_visit FOREIGN KEY (visit_id) REFERENCES medx_visits(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Existing RBAC is reused. Existing permission assignments are not removed.
INSERT IGNORE INTO permissions (permission_name, permission_slug) VALUES
('View appointment schedule','appointments.view'),
('Manage appointments and check-in','appointments.manage'),
('View encounter operations','visits.view'),
('Manage encounter operations','visits.manage'),
('Link encounter charges','visits.billing'),
('Manage service locations','facilities.manage'),
('View assigned practice tasks','tasks.view'),
('Manage practice task assignments','tasks.manage'),
('View intake records','intake.view'),
('Record and finalize intake','intake.manage');

INSERT IGNORE INTO roles (role_name, role_slug, description)
VALUES ('Front Desk','front_desk','Registration, scheduling, check-in and insurance administration'),
('Clinical Intake Staff','clinical_intake','Record and review structured visit intake');

-- Admin: all new operational permissions. No automatic user/role changes.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id,p.id FROM roles r CROSS JOIN permissions p
WHERE r.role_slug='admin'
AND p.permission_slug IN ('appointments.view','appointments.manage','visits.view','visits.manage','visits.billing','facilities.manage','tasks.view','tasks.manage','intake.view','intake.manage');

-- Managers supervise operations; billers use the billing handoff; coders have read access to visits.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id,p.id FROM roles r CROSS JOIN permissions p
WHERE (r.role_slug='rcm_manager' AND p.permission_slug IN
('appointments.view','appointments.manage','visits.view','visits.manage','facilities.manage','tasks.view','tasks.manage'))
OR (r.role_slug='medical_biller' AND p.permission_slug IN
('appointments.view','visits.view','visits.billing','tasks.view'))
OR (r.role_slug='medical_coder' AND p.permission_slug IN ('visits.view','tasks.view'))
OR (r.role_slug='clinical_intake' AND p.permission_slug IN ('dashboard.view','patients.view','visits.view','intake.view','intake.manage','tasks.view'))
OR (r.role_slug='front_desk' AND p.permission_slug IN
('dashboard.view','patients.view','patients.manage','insurance.manage','eligibility.manage','appointments.view','appointments.manage','visits.view','tasks.view'));

-- Confirm all five new tables and ten permissions exist before opening the new modules.
SELECT table_name FROM information_schema.tables
WHERE table_schema=DATABASE()
AND table_name IN ('medx_facilities','medx_appointments','medx_visits','medx_tasks','medx_visit_intake');
