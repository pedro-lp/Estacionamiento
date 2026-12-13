-- Limite de intentos de login (MySQL/MariaDB). Haz respaldo antes de ejecutarlo.
-- Solo crea una tabla nueva; no toca tablas existentes. La IP se guarda como HMAC con APP_SECRET, nunca en claro.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS login_intentos (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_hash    CHAR(64) NOT NULL,
    usuario    VARCHAR(100) NOT NULL,
    creado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_intentos (ip_hash, usuario, creado_en),
    KEY idx_login_intentos_fecha (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
