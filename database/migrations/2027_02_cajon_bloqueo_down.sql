-- Reverso de 2027_02_cajon_bloqueo.sql. Quita la columna cajon.bloqueado (los cajones bloqueados quedan libres de bloqueo).
-- Haz respaldo antes. La bitacora no se toca.

SET NAMES utf8mb4;

SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cajon' AND COLUMN_NAME = 'bloqueado');
SET @sql := IF(@existe = 1,
    'ALTER TABLE cajon DROP COLUMN bloqueado',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
