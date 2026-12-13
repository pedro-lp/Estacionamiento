<?php
#solo se acepta POST con token CSRF
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header("Allow: POST");
    exit("Metodo no permitido");
}
#se incluye la conexion
require __DIR__ . '/../conexion.php';
require_permission("vehiculos.eliminar");
verify_csrf();
$id = (int) ($_POST['id'] ?? 0);
#un vehiculo con resguardo abierto no se elimina: su cajon quedaria ocupado sin poder cobrarse
$abierto = db_one(
    "SELECT r.id FROM resguardo r INNER JOIN vehiculo v ON v.cliente_id = r.cliente_id AND v.placas = r.placas
      WHERE v.id = ? AND r.hora_salida IS NULL",
    "i",
    $id
);
if ($abierto) {
    flash("El vehiculo tiene un resguardo abierto: cobra su salida antes de eliminarlo.", "warning");
    mysqli_close($conexion);
    header("Location: adminCon.php");
    exit();
}
#se ejecuta la sentencia sql
if (is_general_admin()) {
    $stmt = db_query("DELETE FROM vehiculo WHERE id = ?", "i", $id);
} else {
    $stmt = db_query("DELETE FROM vehiculo WHERE id = ? AND cliente_id = ?", "ii", $id, current_client_id());
}
if (mysqli_stmt_affected_rows($stmt) > 0) {
    audit_log("vehiculos.eliminar", "vehiculo", $id, "Vehiculo eliminado");
}
#se cierra la conexion
mysqli_close($conexion);
#se regresa a la pagina de administracion
header("Location: adminCon.php");
exit();
