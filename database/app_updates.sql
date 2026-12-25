-- SmartAttend Android app update management
-- Run once in the production MySQL database before deploying the PHP files.
CREATE TABLE IF NOT EXISTS app_updates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  version_name VARCHAR(32) NOT NULL,
  version_code INT UNSIGNED NOT NULL,
  apk_url VARCHAR(2048) NOT NULL,
  update_notes TEXT NOT NULL,
  force_update TINYINT(1) NOT NULL DEFAULT 0,
  min_supported_version_code INT UNSIGNED NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  published_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_app_updates_version_code (version_code),
  KEY idx_app_updates_active (is_active, version_code),
  KEY idx_app_updates_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
