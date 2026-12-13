<?php
#solo se acepta POST con token CSRF
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header("Allow: POST");
    exit("Metodo no permitido");
}
#se incluye la conexion
require __DIR__ . '/../conexion.php';
require_permission("usuarios.eliminar");
verify_csrf();
$id = (int) ($_POST['id'] ?? 0);
#se ejecuta la sentencia sql
if (is_general_admin()) {
    db_query("DELETE FROM usuarios WHERE id = ?", "i", $id);
} else {
    db_query("DELETE FROM usuarios WHERE id = ? AND cliente_id = ? AND rol_id NOT IN " . sql_roles_admin_general(), "ii", $id, current_client_id());
}
audit_log("usuarios.eliminar", "usuarios", $id, "Usuario eliminado");
#se cierra la conexion
mysqli_close($conexion);
#se regresa a la pagina de administracion
header("Location: adminUsu.php");
exit();
