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
#nadie elimina su propia cuenta ni deja al sistema sin administrador general
$objetivo = db_one("SELECT r.es_admin_general FROM usuarios u INNER JOIN roles r ON r.rol_id = u.rol_id WHERE u.id = ?", "i", $id);
if ($id === current_user_id()) {
    flash("No puedes eliminar tu propia cuenta.", "danger");
    mysqli_close($conexion);
    header("Location: adminUsu.php");
    exit();
}
if ($objetivo && (int) $objetivo["es_admin_general"] === 1 && dejaria_sin_admin_general($id, false)) {
    flash("Debe quedar al menos un administrador general activo.", "danger");
    mysqli_close($conexion);
    header("Location: adminUsu.php");
    exit();
}
#se ejecuta la sentencia sql
if (is_general_admin()) {
    $stmt = db_query("DELETE FROM usuarios WHERE id = ?", "i", $id);
} else {
    $stmt = db_query("DELETE FROM usuarios WHERE id = ? AND cliente_id = ? AND rol_id NOT IN " . sql_roles_admin_general(), "ii", $id, current_client_id());
}
if (mysqli_stmt_affected_rows($stmt) > 0) {
    audit_log("usuarios.eliminar", "usuarios", $id, "Usuario eliminado");
} else {
    flash("No se elimino ningun usuario: no existe o no te pertenece.", "warning");
}
#se cierra la conexion
mysqli_close($conexion);
#se regresa a la pagina de administracion
header("Location: adminUsu.php");
exit();
