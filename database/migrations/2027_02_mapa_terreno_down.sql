-- Reverso de 2027_02_mapa_terreno.sql. Borra la tabla terreno_mapas y las columnas del mapa en cajon
-- (se pierde la posicion de los cajones en el mapa). Los cajones, vehiculos y resguardos no se tocan.
-- Las imagenes quedan en storage/terrenos/ (borralas a mano si ya no las quieres). Haz respaldo antes.

SET NAMES utf8mb4;

DROP TABLE IF EXISTS terreno_mapas;

SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cajon' AND COLUMN_NAME = 'mapa_x');
SET @sql := IF(@existe = 1,
    'ALTER TABLE cajon DROP COLUMN mapa_x, DROP COLUMN mapa_y, DROP COLUMN mapa_w, DROP COLUMN mapa_h, DROP COLUMN etiqueta, DROP COLUMN tamano',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
