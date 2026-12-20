-- MEDX Patient Portal 2.0. Requires installed v2/v3 MEDX RCM tables.
-- Back up medx_rcm first. Explicitly scoped; no USE, destructive SQL or data dump.
CREATE TABLE IF NOT EXISTS `medx_rcm`.`medx_portal_slots` (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL,
 provider_id INT UNSIGNED NOT NULL, facility_id INT UNSIGNED NULL,
 visit_type ENUM('new_patient','follow_up','consultation','telehealth') NOT NULL,
 start_at DATETIME NOT NULL, end_at DATETIME NOT NULL,
 service_date DATE NOT NULL, practice_timezone VARCHAR(60) NOT NULL,
 status ENUM('published','closed') NOT NULL DEFAULT 'published',
 published_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_portal_slot_scope (organization_id,practice_id,status,start_at),
 KEY ix_portal_slot_provider (organization_id,practice_id,provider_id,start_at,end_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `medx_rcm`.`medx_portal_booking_events` (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL,
 account_id BIGINT UNSIGNED NOT NULL, appointment_id BIGINT UNSIGNED NOT NULL, slot_id BIGINT UNSIGNED NULL,
 event_type ENUM('booked','rescheduled','cancelled') NOT NULL,
 old_start_at DATETIME NULL, new_start_at DATETIME NULL, reason VARCHAR(255) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_portal_booking_patient (organization_id,practice_id,patient_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `medx_rcm`.`medx_portal_record_releases` (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL, patient_id INT UNSIGNED NOT NULL,
 record_type ENUM('soap','problem','order','medication','immunization','intake','document') NOT NULL,
 source_id BIGINT UNSIGNED NOT NULL, source_hash CHAR(64) NOT NULL,
 status ENUM('released','revoked') NOT NULL DEFAULT 'released',
 released_by INT UNSIGNED NOT NULL, released_at DATETIME NOT NULL,
 revoked_by INT UNSIGNED NULL, revoked_at DATETIME NULL,
 UNIQUE KEY uq_portal_release (organization_id,practice_id,patient_id,record_type,source_id),
 KEY ix_portal_release_scope (organization_id,practice_id,patient_id,status,released_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `medx_rcm`.`permissions` (permission_name,permission_slug) VALUES
('Publish patient bookable appointment slots','portal.slots'),
('Approve patient portal record releases','portal.records');
INSERT IGNORE INTO `medx_rcm`.`role_permissions` (role_id,permission_id)
SELECT r.id,p.id FROM `medx_rcm`.`roles` r CROSS JOIN `medx_rcm`.`permissions` p
WHERE (r.role_slug='admin' AND p.permission_slug IN ('portal.slots','portal.records'))
OR (r.role_slug IN ('front_desk','rcm_manager') AND p.permission_slug='portal.slots')
OR (r.role_slug='clinical_provider' AND p.permission_slug='portal.records');
-- MEDX Patient Self Registration & Recovery. Requires existing medx_rcm and V2/V3 core.
-- Explicitly scoped, additive. Import after backup. No destructive statements.
-- If Portal 2.0 is not already installed, import upgrade-portal-v2.sql first.
CREATE TABLE IF NOT EXISTS `medx_rcm`.`medx_portal_access_requests` (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL,
 request_type ENUM('registration','recovery') NOT NULL,
 receipt_hash CHAR(64) NOT NULL UNIQUE,
 requested_login VARCHAR(64) NOT NULL,
 patient_kind ENUM('new_patient','existing_patient') NULL,
 patient_number VARCHAR(40) NULL,
 first_name VARCHAR(100) NULL, last_name VARCHAR(100) NULL,
 date_of_birth DATE NULL, gender ENUM('male','female','other','unknown') NULL,
 phone VARCHAR(30) NULL, email VARCHAR(191) NULL, address VARCHAR(255) NULL,
 city VARCHAR(100) NULL, state VARCHAR(2) NULL, zip_code VARCHAR(10) NULL,
 status ENUM('pending','completed','rejected') NOT NULL DEFAULT 'pending',
 patient_id INT UNSIGNED NULL, account_id BIGINT UNSIGNED NULL,
 verification_method ENUM('in_person','verified_existing_contact') NULL,
 reviewed_by INT UNSIGNED NULL, reviewed_at DATETIME NULL,
 review_note VARCHAR(500) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_access_request_scope (organization_id,practice_id,status,request_type,id),
 KEY ix_access_request_login (organization_id,practice_id,requested_login,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO `medx_rcm`.`permissions` (permission_name,permission_slug)
VALUES ('Review patient self-registration and recovery requests','portal.onboarding');
INSERT IGNORE INTO `medx_rcm`.`role_permissions` (role_id,permission_id)
SELECT r.id,p.id FROM `medx_rcm`.`roles` r CROSS JOIN `medx_rcm`.`permissions` p
WHERE r.role_slug='admin' AND p.permission_slug='portal.onboarding';
