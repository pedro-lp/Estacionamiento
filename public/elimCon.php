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
#se ejecuta la sentencia sql
if (is_general_admin()) {
    db_query("DELETE FROM vehiculo WHERE id = ?", "i", $id);
} else {
    db_query("DELETE FROM vehiculo WHERE id = ? AND cliente_id = ?", "ii", $id, current_client_id());
}
audit_log("vehiculos.eliminar", "vehiculo", $id, "Vehiculo eliminado");
#se cierra la conexion
mysqli_close($conexion);
#se regresa a la pagina de administracion
header("Location: adminCon.php");
exit();
