-- Fase 3: mapa del terreno por cliente (MySQL/MariaDB). Haz respaldo antes de ejecutarlo.
-- Aditiva: agrega columnas NULL a cajon (posicion y tamano en el mapa, en proporcion 0 a 1) y crea terreno_mapas.
-- No borra ni cambia datos existentes. Se puede ejecutar mas de una vez.
-- Reverso: 2027_02_mapa_terreno_down.sql

SET NAMES utf8mb4;

SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cajon' AND COLUMN_NAME = 'mapa_x');
SET @sql := IF(@existe = 0,
    'ALTER TABLE cajon
        ADD COLUMN mapa_x DECIMAL(6,4) NULL,
        ADD COLUMN mapa_y DECIMAL(6,4) NULL,
        ADD COLUMN mapa_w DECIMAL(6,4) NULL,
        ADD COLUMN mapa_h DECIMAL(6,4) NULL,
        ADD COLUMN etiqueta VARCHAR(10) NULL,
        ADD COLUMN tamano ENUM(''chico'',''grande'') NULL',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS terreno_mapas (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cliente_id INT UNSIGNED NOT NULL,
    archivo    VARCHAR(120) NOT NULL,
    ancho_px   INT UNSIGNED NOT NULL,
    alto_px    INT UNSIGNED NOT NULL,
    activo     TINYINT(1) NOT NULL DEFAULT 1,
    subido_por INT NULL,
    creado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_terreno_mapas_cliente_activo (cliente_id, activo),
    FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    FOREIGN KEY (subido_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
