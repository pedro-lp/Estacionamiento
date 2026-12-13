-- Fase 1: caja de cobro en efectivo y ticket (MySQL/MariaDB). Haz respaldo antes de ejecutarlo.
-- Aditiva: crea la tabla pagos y la columna clientes.ultimo_folio. No borra ni cambia datos existentes.
-- Reverso: 2027_01_caja_pagos_down.sql

SET NAMES utf8mb4;

-- Contador de folios por cliente (se incrementa dentro de la transaccion del cobro, con FOR UPDATE).
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clientes' AND COLUMN_NAME = 'ultimo_folio');
SET @sql := IF(@existe = 0,
    'ALTER TABLE clientes ADD COLUMN ultimo_folio INT NOT NULL DEFAULT 0',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS pagos (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cliente_id  INT UNSIGNED NOT NULL,
    resguardo_id INT UNSIGNED NOT NULL,
    usuario_id  INT NULL,
    folio       INT UNSIGNED NOT NULL,
    metodo      ENUM('efectivo') NOT NULL DEFAULT 'efectivo',
    importe     DECIMAL(10,2) NOT NULL,
    recibido    DECIMAL(10,2) NOT NULL,
    cambio      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    desglose    VARCHAR(255) NULL,
    creado_en   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pagos_resguardo (resguardo_id),
    UNIQUE KEY uq_pagos_cliente_folio (cliente_id, folio),
    KEY idx_pagos_cliente_fecha (cliente_id, creado_en),
    FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    FOREIGN KEY (resguardo_id) REFERENCES resguardo(id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
