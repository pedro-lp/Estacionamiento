<?php
// Convierte contrasenas en texto plano de usuarios.password a hash (password_hash).
// Solo CLI. Simulacro por defecto; usa --aplicar para escribir. Solo imprime conteos (nunca contrasenas ni hashes).
// Uso: php bin/migrar_passwords.php [--aplicar]

if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit();
}

define("ESTACIONAMIENTO_SIN_SESION", true);
require __DIR__ . "/../conexion.php";

$aplicar = in_array("--aplicar", $argv, true);

$col = db_one(
    "SELECT CHARACTER_MAXIMUM_LENGTH AS largo
       FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'password'"
);
$largo = $col ? (int) $col["largo"] : 0;
if ($largo < 255) {
    fwrite(STDERR, "Detenido: usuarios.password mide $largo (< 255). Ejecuta primero database/migrations/2026_12_12_password_255.sql\n");
    exit(1);
}

$usuarios = db_all("SELECT id, password FROM usuarios");
$total = count($usuarios);
$yaHash = 0;
$vacias = 0;
$pendientes = [];
foreach ($usuarios as $u) {
    $valor = (string) $u["password"];
    if (!empty(password_get_info($valor)["algo"])) {
        $yaHash++;
    } elseif ($valor === "") {
        $vacias++;
    } else {
        $pendientes[] = (int) $u["id"];
    }
}

echo "Modo: " . ($aplicar ? "APLICAR" : "simulacro (no se escribe nada)") . "\n";
echo "Usuarios: $total | ya con hash: $yaHash | vacias (se omiten): $vacias | en texto plano: " . count($pendientes) . "\n";

if (!$aplicar) {
    echo "Para escribir los cambios: php bin/migrar_passwords.php --aplicar (haz respaldo antes)\n";
    exit(0);
}

$convertidas = 0;
mysqli_begin_transaction($conexion);
try {
    foreach ($pendientes as $id) {
        $fila = db_one("SELECT password FROM usuarios WHERE id = ? FOR UPDATE", "i", $id);
        // Se vuelve a comprobar dentro de la transaccion por si alguien inicio sesion y ya se convirtio.
        if (!$fila || !empty(password_get_info((string) $fila["password"])["algo"])) {
            continue;
        }
        db_query("UPDATE usuarios SET password = ? WHERE id = ?", "si", password_hash((string) $fila["password"], PASSWORD_DEFAULT), $id);
        $convertidas++;
    }
    mysqli_commit($conexion);
} catch (Throwable $e) {
    mysqli_rollback($conexion);
    fwrite(STDERR, "Error, se revirtio todo (0 cambios): " . get_class($e) . "\n");
    exit(1);
}

echo "Convertidas: $convertidas\n";
