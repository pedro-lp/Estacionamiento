-- Amplia usuarios.password para guardar hashes (password_hash usa 60 caracteres con bcrypt; hasta 255 por si cambia el algoritmo).
-- Haz respaldo antes. Despues ejecuta: php bin/migrar_passwords.php (simulacro) y php bin/migrar_passwords.php --aplicar

ALTER TABLE usuarios MODIFY password VARCHAR(255) NOT NULL;
