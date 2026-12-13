-- Reverso de 2027_01_caja_pagos.sql. Borra la tabla pagos (con sus cobros registrados) y la columna ultimo_folio.
-- Haz respaldo antes. Los resguardos y su campo pago no se tocan.

SET NAMES utf8mb4;

DROP TABLE IF EXISTS pagos;

SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clientes' AND COLUMN_NAME = 'ultimo_folio');
SET @sql := IF(@existe = 1,
    'ALTER TABLE clientes DROP COLUMN ultimo_folio',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
