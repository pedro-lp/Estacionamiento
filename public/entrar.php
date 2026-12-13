<?php 
#se incluye la conexion
require __DIR__ . '/../conexion.php';
verify_csrf();
#se captura el post
$usuario = clean_text($_POST['usuario'] ?? '', 100);
$clave = (string) ($_POST['clave'] ?? '');
#se hace un select para verificar que existe
$bloqueado = login_bloqueado($usuario);
$mostrar = $bloqueado ? null : authenticate_user($usuario, $clave);
if ($mostrar != null) {
    #si el usuario existe se asigna a la sesion y se manda al index
    login_limpiar_fallos($usuario);
    set_login_session($mostrar);
    audit_log("login", "usuarios", (int) $mostrar["id"], "Inicio de sesion");
    header("location: index.php");
}else{
    #si los datos son incorrectos se manda una alerta
    if ($bloqueado) {
        echo "<script>alert('DEMASIADOS INTENTOS. ESPERA 15 MINUTOS');history.back();</script>";
    } else {
        login_registrar_fallo($usuario);
        echo "<script>alert('LOS DATOS SON INCORRECTOS');history.back();</script>";
    }    
}
