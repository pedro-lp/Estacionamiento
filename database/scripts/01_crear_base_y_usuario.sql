-- Crea la base y el usuario de la aplicacion con permisos minimos.
-- Lo ejecuta una cuenta administradora de MySQL/MariaDB (por ejemplo root), NO la aplicacion.
--
-- Antes de ejecutar, reemplaza los marcadores:
--   <CAMBIAR_CONTRASENA_APP>  contrasena larga y aleatoria del usuario de la aplicacion
-- (no guardes la version con la contrasena real en git; el valor real va en config.local.php o en variables de entorno)
--
-- Uso:
--   mysql -u root -p < database/scripts/01_crear_base_y_usuario.sql
-- Despues, con la misma cuenta administradora:
--   mysql -u root -p estacionamiento < database.sql
--   mysql -u root -p estacionamiento < database/migrations/2026_12_12_chat_ayuda.sql
--   mysql -u root -p estacionamiento < database/migrations/2026_12_12_password_255.sql   (solo si la base ya existia)

CREATE DATABASE IF NOT EXISTS estacionamiento
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'estacionamiento_user'@'localhost' IDENTIFIED BY '<CAMBIAR_CONTRASENA_APP>';

-- Solo lectura y escritura de datos: sin CREATE, ALTER, DROP ni GRANT.
-- Las migraciones (ALTER/CREATE) las corre la cuenta administradora, no la aplicacion.
GRANT SELECT, INSERT, UPDATE, DELETE ON estacionamiento.* TO 'estacionamiento_user'@'localhost';

FLUSH PRIVILEGES;
