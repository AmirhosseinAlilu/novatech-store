-- ==============================================================================
-- Least-Privilege MySQL Roles & User Grants for Shop Platform
-- Execute as root/admin user once during initial server provisioning.
--
-- IMPORTANT: Replace all placeholder passwords (CHANGE_TO_STRONG_PASSWORD_*)
-- with unique, cryptographically random strings (min 16 chars).
-- ==============================================================================

-- 1. Create Production and Verification Schemas
CREATE DATABASE IF NOT EXISTS `shop` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `shop_restore_test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 2. Runtime Application User: Least privilege (DML only, no DDL/DROP)
CREATE USER IF NOT EXISTS 'shop_app'@'127.0.0.1' IDENTIFIED BY 'CHANGE_TO_STRONG_PASSWORD_APP';
GRANT SELECT, INSERT, UPDATE, DELETE ON `shop`.* TO 'shop_app'@'127.0.0.1';

-- 3. Deployment Migration User: DDL + DML (used exclusively during deployments)
CREATE USER IF NOT EXISTS 'shop_migrate'@'127.0.0.1' IDENTIFIED BY 'CHANGE_TO_STRONG_PASSWORD_MIGRATE';
GRANT ALL PRIVILEGES ON `shop`.* TO 'shop_migrate'@'127.0.0.1';

-- 4. Backup User: Read-only with table locking & triggers
CREATE USER IF NOT EXISTS 'shop_backup'@'127.0.0.1' IDENTIFIED BY 'CHANGE_TO_STRONG_PASSWORD_BACKUP';
GRANT SELECT, SHOW VIEW, TRIGGER, EVENT, LOCK TABLES ON `shop`.* TO 'shop_backup'@'127.0.0.1';

-- 5. Restore Verification User: Full access restricted strictly to scratch test schema
CREATE USER IF NOT EXISTS 'shop_restore_test'@'127.0.0.1' IDENTIFIED BY 'CHANGE_TO_STRONG_PASSWORD_RESTORE';
GRANT ALL PRIVILEGES ON `shop_restore_test`.* TO 'shop_restore_test'@'127.0.0.1';

FLUSH PRIVILEGES;
