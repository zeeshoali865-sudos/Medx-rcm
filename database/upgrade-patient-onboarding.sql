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
