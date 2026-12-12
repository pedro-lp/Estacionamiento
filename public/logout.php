<?php 
#solo se acepta POST con token CSRF
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header("Allow: POST");
    exit("Metodo no permitido");
}
#se inicia la sesion
require __DIR__ . '/../conexion.php';
verify_csrf();
audit_log("logout", "sesion", current_user_id(), "Cierre de sesion");
#se vacian las variables
session_unset();
#se desrtuye la sesion
session_destroy();
#se regresa al login
header("location: login.php");
exit();
