-- Chat de ayuda sin login (MySQL/MariaDB). Haz respaldo antes de ejecutarlo.
-- Reemplaza al chat anterior; no toca tablas existentes salvo agregar el permiso chat.atender.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS chat_conversaciones (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cliente_id         INT UNSIGNED NOT NULL,
    token_hash         CHAR(64) NOT NULL,
    nombre_visitante   VARCHAR(60) NULL,
    estado             ENUM('abierta','cerrada') NOT NULL DEFAULT 'abierta',
    ip_hash            CHAR(64) NOT NULL,
    creado_en          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultimo_mensaje_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_chat_conv_token (token_hash),
    UNIQUE KEY uq_chat_conv_id_cliente (id, cliente_id),
    KEY idx_chat_conv_bandeja (cliente_id, estado, ultimo_mensaje_en),
    KEY idx_chat_conv_ip (cliente_id, ip_hash, creado_en),
    CONSTRAINT fk_chat_conv_cliente FOREIGN KEY (cliente_id) REFERENCES clientes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_mensajes (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conversacion_id BIGINT UNSIGNED NOT NULL,
    cliente_id      INT UNSIGNED NOT NULL,
    autor           ENUM('visitante','personal') NOT NULL,
    usuario_id      INT NULL,
    texto           VARCHAR(1000) NOT NULL,
    creado_en       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_chat_msg_conv (conversacion_id, id),
    -- El cliente del mensaje siempre coincide con el de su conversacion.
    CONSTRAINT fk_chat_msg_conv FOREIGN KEY (conversacion_id, cliente_id)
        REFERENCES chat_conversaciones (id, cliente_id) ON DELETE CASCADE,
    CONSTRAINT fk_chat_msg_cliente FOREIGN KEY (cliente_id) REFERENCES clientes (id),
    CONSTRAINT fk_chat_msg_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permiso para atender el chat. El administrador general (rol 1) siempre puede por su bandera de rol;
-- aqui se concede ademas a Cajero (2) y Administrador Cliente (5).
INSERT INTO permisos (clave, nombre) VALUES ('chat.atender', 'Atender chat de ayuda')
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre);

INSERT IGNORE INTO rol_permisos (rol_id, permiso_id)
SELECT r.rol_id, p.id FROM roles r INNER JOIN permisos p ON p.clave = 'chat.atender'
WHERE r.rol_id IN (1, 2, 5);
