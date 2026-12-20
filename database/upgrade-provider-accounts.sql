-- MEDX 4.4: explicit Provider <-> staff login identity mapping.
-- Requires existing v4.3, including recurring availability. Additive.
CREATE TABLE IF NOT EXISTS `medx_rcm`.`medx_provider_accounts` (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 organization_id INT UNSIGNED NOT NULL,
 practice_id INT UNSIGNED NOT NULL,
 provider_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 must_change TINYINT UNSIGNED NOT NULL DEFAULT 1,
 auth_version INT UNSIGNED NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NOT NULL,
 updated_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_provider_account_provider (provider_id),
 UNIQUE KEY uq_provider_account_user (user_id),
 KEY ix_provider_accounts_scope (organization_id,practice_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
