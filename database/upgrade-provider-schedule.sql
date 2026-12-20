-- MEDX Enterprise 4.3. Add recurring availability and exceptions.
-- Requires working v4.2. No modification of existing appointment/portal data.
CREATE TABLE IF NOT EXISTS `medx_rcm`.`medx_provider_availability` (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL,
 provider_id INT UNSIGNED NOT NULL, facility_id INT UNSIGNED NULL,
 weekday TINYINT UNSIGNED NOT NULL,
 start_minute SMALLINT UNSIGNED NOT NULL, end_minute SMALLINT UNSIGNED NOT NULL,
 break_start SMALLINT UNSIGNED NULL, break_end SMALLINT UNSIGNED NULL,
 duration_minutes SMALLINT UNSIGNED NOT NULL,
 visit_type ENUM('new_patient','follow_up','consultation','telehealth') NOT NULL,
 status ENUM('active','disabled') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_avail_scope (organization_id,practice_id,provider_id,weekday,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `medx_rcm`.`medx_provider_schedule_exceptions` (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL, practice_id INT UNSIGNED NOT NULL,
 provider_id INT UNSIGNED NULL,
 starts_on DATE NOT NULL, ends_on DATE NOT NULL,
 start_minute SMALLINT UNSIGNED NOT NULL DEFAULT 0, end_minute SMALLINT UNSIGNED NOT NULL DEFAULT 1440,
 reason VARCHAR(150) NOT NULL,
 status ENUM('active','disabled') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_exception_scope (organization_id,practice_id,status,starts_on,ends_on,provider_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
