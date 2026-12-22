-- Fase 2: bloqueo manual de un cajon para casos extraordinarios (MySQL/MariaDB). Haz respaldo antes de ejecutarlo.
-- Aditiva: agrega cajon.bloqueado (0 = normal). No borra ni cambia datos existentes. El motivo queda en la bitacora.
-- Reverso: 2027_02_cajon_bloqueo_down.sql

SET NAMES utf8mb4;

SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cajon' AND COLUMN_NAME = 'bloqueado');
SET @sql := IF(@existe = 0,
    'ALTER TABLE cajon ADD COLUMN bloqueado TINYINT(1) NOT NULL DEFAULT 0',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
