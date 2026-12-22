-- Fase 2: reservas con placas, expiracion y una sola reserva activa por cajon y por vehiculo (MySQL/MariaDB).
-- Haz respaldo antes de ejecutarlo. Aditiva: solo crea la tabla reservas. No borra ni cambia datos existentes.
-- Reverso: 2027_02_reservas_down.sql

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS reservas (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cliente_id  INT UNSIGNED NOT NULL,
    cajon_id    TINYINT UNSIGNED NOT NULL,
    placas      VARCHAR(20) NOT NULL,
    usuario_id  INT NULL,
    creada_en   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expira_en   DATETIME NOT NULL,
    estado      ENUM('activa','usada','expirada','cancelada') NOT NULL DEFAULT 'activa',
    resguardo_id INT UNSIGNED NULL,
    -- Columnas generadas: solo valen mientras la reserva esta activa; los UNIQUE impiden dos activas por cajon o por placas.
    activa_cajon TINYINT UNSIGNED GENERATED ALWAYS AS (IF(estado = 'activa', cajon_id, NULL)) VIRTUAL,
    activa_placas VARCHAR(20) GENERATED ALWAYS AS (IF(estado = 'activa', placas, NULL)) VIRTUAL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reservas_cajon_activa (cliente_id, activa_cajon),
    UNIQUE KEY uq_reservas_placas_activa (cliente_id, activa_placas),
    KEY idx_reservas_cliente_estado_expira (cliente_id, estado, expira_en),
    FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    FOREIGN KEY (cliente_id, cajon_id) REFERENCES cajon(cliente_id, id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (resguardo_id) REFERENCES resguardo(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
