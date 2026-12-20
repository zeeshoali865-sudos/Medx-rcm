-- MEDX 3.0: Run upgrade-v2.sql first if not already installed.
-- Additive migration; backup medx_rcm before using. No existing data is replaced.
USE medx_rcm;

CREATE TABLE IF NOT EXISTS medx_chart_notes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL,
 patient_id INT UNSIGNED NOT NULL, visit_id BIGINT UNSIGNED NOT NULL UNIQUE,
 subjective TEXT NOT NULL, objective TEXT NOT NULL, assessment TEXT NOT NULL, plan TEXT NOT NULL,
 status ENUM('draft','finalized') NOT NULL DEFAULT 'draft', row_version INT UNSIGNED NOT NULL DEFAULT 1,
 author_id INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 finalized_by INT UNSIGNED NULL, finalized_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY ix_chart_notes_scope (organization_id,practice_id,patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_chart_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL,
 item_type ENUM('problem','allergy') NOT NULL, item_name VARCHAR(200) NOT NULL,
 details VARCHAR(1000) NULL,
 status ENUM('active','inactive','entered_in_error') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY ix_chart_item_scope (organization_id,practice_id,patient_id,item_type,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_clinical_orders (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL,
 visit_id BIGINT UNSIGNED NULL, order_number VARCHAR(40) NOT NULL UNIQUE,
 order_type ENUM('laboratory','imaging') NOT NULL, order_name VARCHAR(200) NOT NULL,
 reason VARCHAR(1000) NULL, result_text TEXT NULL, result_date DATE NULL,
 status ENUM('draft','local_requested','result_recorded','reviewed','cancelled') NOT NULL DEFAULT 'draft',
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY ix_order_scope (organization_id,practice_id,patient_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_medication_records (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL,
 visit_id BIGINT UNSIGNED NULL, medication_name VARCHAR(200) NOT NULL,
 record_type ENUM('history','prescription_draft') NOT NULL,
 strength VARCHAR(100) NULL, directions VARCHAR(1000) NULL,
 quantity_text VARCHAR(100) NULL, pharmacy_text VARCHAR(200) NULL,
 status ENUM('recorded','draft','reviewed_draft','inactive','cancelled') NOT NULL,
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY ix_medications_scope (organization_id,practice_id,patient_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_immunizations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL,
 vaccine_name VARCHAR(200) NOT NULL, administered_on DATE NOT NULL,
 source ENUM('patient_reported','external_record','local_record') NOT NULL,
 manufacturer VARCHAR(150) NULL, lot_number VARCHAR(80) NULL, notes VARCHAR(1000) NULL,
 status ENUM('recorded','entered_in_error') NOT NULL DEFAULT 'recorded',
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_immunization_scope (organization_id,practice_id,patient_id,administered_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_telehealth_sessions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL,
 appointment_id BIGINT UNSIGNED NOT NULL UNIQUE, reference_number VARCHAR(40) NOT NULL UNIQUE,
 status ENUM('planned','ready','finished','cancelled') NOT NULL DEFAULT 'planned',
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY ix_telehealth_scope (organization_id,practice_id,patient_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_statements (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL,
 statement_number VARCHAR(40) NOT NULL UNIQUE, statement_date DATE NOT NULL,
 snapshot_json MEDIUMTEXT NOT NULL, total_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
 status ENUM('draft','released','voided','superseded') NOT NULL DEFAULT 'draft',
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 released_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_statement_scope (organization_id,practice_id,patient_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_portal_accounts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL,
 login_name VARCHAR(64) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL,
 status ENUM('active','disabled') NOT NULL DEFAULT 'active',
 must_change TINYINT UNSIGNED NOT NULL DEFAULT 1, auth_version INT UNSIGNED NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_portal_patient (organization_id,practice_id,patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_portal_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL,
 account_id BIGINT UNSIGNED NOT NULL,
 category ENUM('appointment','billing','administrative') NOT NULL,
 preferred_date DATE NULL, message VARCHAR(2000) NOT NULL,
 status ENUM('open','responded','closed') NOT NULL DEFAULT 'open',
 staff_response VARCHAR(2000) NULL, responded_by INT UNSIGNED NULL, responded_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_portal_request_scope (organization_id,practice_id,patient_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_portal_login_limits (
 key_hash CHAR(64) PRIMARY KEY, attempts INT UNSIGNED NOT NULL DEFAULT 0,
 window_start DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medx_integration_jobs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL,
 job_type ENUM('claim','eligibility','pharmacy') NOT NULL, source_id BIGINT UNSIGNED NOT NULL,
 job_number VARCHAR(40) NOT NULL UNIQUE,
 status ENUM('queued_test','test_pass','test_fail','cancelled') NOT NULL DEFAULT 'queued_test',
 service_date DATE NULL, note VARCHAR(1000) NULL, created_by INT UNSIGNED NOT NULL,
 updated_by INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY ix_integration_scope (organization_id,practice_id,job_type,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO permissions(permission_name,permission_slug) VALUES
('View clinical chart and clinical history','clinical.view'),
('Record and finalize local clinical records','clinical.manage'),
('View local diagnostic orders','orders.view'),
('Manage local diagnostic orders','orders.manage'),
('View medication records','medications.view'),
('Manage medication history and prescription drafts','medications.manage'),
('View immunization history','immunizations.view'),
('Manage immunization history','immunizations.manage'),
('View telehealth coordination','telehealth.view'),
('Manage telehealth coordination','telehealth.manage'),
('View patient statement snapshots','statements.view'),
('Generate and release patient statement snapshots','statements.manage'),
('Manage portal accounts','portal.accounts'),
('Handle portal requests','portal.requests'),
('View population worklists','population.view'),
('View administrative review alerts','review.view'),
('View integration test queues','integrations.view'),
('Run local integration test workflows','integrations.manage');

INSERT IGNORE INTO roles(role_name,role_slug,description) VALUES
('Clinical Provider','clinical_provider','Academic chart, order and medication draft workflows'),
('Diagnostic Staff','diagnostic_staff','Academic diagnostic order register');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r CROSS JOIN permissions p
WHERE (r.role_slug='admin' AND p.permission_slug IN (
'clinical.view','clinical.manage','orders.view','orders.manage','medications.view','medications.manage','immunizations.view','immunizations.manage','telehealth.view','telehealth.manage','statements.view','statements.manage','portal.accounts','portal.requests','population.view','review.view','integrations.view','integrations.manage'))
OR (r.role_slug='clinical_provider' AND p.permission_slug IN (
'dashboard.view','patients.view','appointments.view','visits.view','intake.view','intake.manage','clinical.view','clinical.manage','orders.view','orders.manage','medications.view','medications.manage','immunizations.view','immunizations.manage','telehealth.view','review.view','tasks.view'))
OR (r.role_slug='diagnostic_staff' AND p.permission_slug IN ('dashboard.view','patients.view','orders.view','orders.manage','tasks.view'))
OR (r.role_slug='front_desk' AND p.permission_slug IN ('telehealth.view','telehealth.manage','portal.requests'))
OR (r.role_slug='medical_biller' AND p.permission_slug IN ('statements.view','statements.manage','integrations.view','integrations.manage'))
OR (r.role_slug='rcm_manager' AND p.permission_slug IN ('telehealth.view','telehealth.manage','statements.view','population.view','review.view','portal.requests','integrations.view'))
OR (r.role_slug='payment_poster' AND p.permission_slug IN ('statements.view','statements.manage'));

SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN
('medx_chart_notes','medx_chart_items','medx_clinical_orders','medx_medication_records','medx_immunizations','medx_telehealth_sessions','medx_statements','medx_portal_accounts','medx_portal_requests','medx_portal_login_limits','medx_integration_jobs');
