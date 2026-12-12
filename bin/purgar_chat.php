<?php
// Mantenimiento del chat de ayuda: cierra conversaciones inactivas (30 dias) y borra las de mas de 90 dias.
// Solo CLI. Simulacro por defecto; usa --aplicar para escribir. Solo imprime conteos.
// Uso: php bin/purgar_chat.php [--aplicar]
// Se puede programar (cron) una vez al dia despues de revisar el simulacro.

if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit();
}

define("ESTACIONAMIENTO_SIN_SESION", true);
require __DIR__ . "/../conexion.php";

$aplicar = in_array("--aplicar", $argv, true);

$aCerrar = db_one(
    "SELECT COUNT(*) AS n FROM chat_conversaciones WHERE estado = 'abierta' AND ultimo_mensaje_en < NOW() - INTERVAL 30 DAY"
);
$aBorrar = db_one(
    "SELECT COUNT(*) AS n, COALESCE(SUM((SELECT COUNT(*) FROM chat_mensajes m WHERE m.conversacion_id = c.id)), 0) AS mensajes
       FROM chat_conversaciones c WHERE c.ultimo_mensaje_en < NOW() - INTERVAL 90 DAY"
);

echo "Modo: " . ($aplicar ? "APLICAR" : "simulacro (no se escribe nada)") . "\n";
echo "Conversaciones a cerrar (inactivas > 30 dias): " . (int) $aCerrar["n"] . "\n";
echo "Conversaciones a borrar (> 90 dias): " . (int) $aBorrar["n"] . " con " . (int) $aBorrar["mensajes"] . " mensajes\n";

if (!$aplicar) {
    echo "Para ejecutar: php bin/purgar_chat.php --aplicar (haz respaldo antes)\n";
    exit(0);
}

mysqli_begin_transaction($conexion);
try {
    $s1 = db_query("UPDATE chat_conversaciones SET estado = 'cerrada' WHERE estado = 'abierta' AND ultimo_mensaje_en < NOW() - INTERVAL 30 DAY");
    $cerradas = mysqli_stmt_affected_rows($s1);
    // Los mensajes se borran solos por ON DELETE CASCADE.
    $s2 = db_query("DELETE FROM chat_conversaciones WHERE ultimo_mensaje_en < NOW() - INTERVAL 90 DAY");
    $borradas = mysqli_stmt_affected_rows($s2);
    mysqli_commit($conexion);
} catch (Throwable $e) {
    mysqli_rollback($conexion);
    fwrite(STDERR, "Error, se revirtio todo (0 cambios): " . get_class($e) . "\n");
    exit(1);
}

echo "Cerradas: $cerradas | Borradas: $borradas\n";
