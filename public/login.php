<?php
require __DIR__ . '/../conexion.php';
#Comprobar si la variable está definida
if (isset($_POST['enviar'])) {
    verify_csrf();
    $usuario = clean_text($_POST['usuario'] ?? '', 100);
    $clave = (string) ($_POST['clave'] ?? '');
    $bloqueado = login_bloqueado($usuario);
    $mostrar = $bloqueado ? null : authenticate_user($usuario, $clave);
    #si se encotnro al menos un registro se pasa a lo demas
    if ($mostrar != null) {
        login_limpiar_fallos($usuario);
        set_login_session($mostrar);
        audit_log("login", "usuarios", (int) $mostrar["id"], "Inicio de sesion");
        #se manda al index
        header("location: index.php");
        exit();
    } else {
        #se imprime un mensaje
        if ($bloqueado) {
            echo "<script>alert('DEMASIADOS INTENTOS. ESPERA 15 MINUTOS');</script>";
        } else {
            login_registrar_fallo($usuario);
            echo "<script>alert('LOS DATOS SON INCORRECTOS');</script>";
        }
    }
}
?>
<html lang="es">
<!-- cabecera de la pagina web -->
<head>
    <!-- importacion de bootstrap -->
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/app.css">
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- titulo de la pagina-->
    <title>Login con sesiones</title>
    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white" href="?">Gestionar Estacionamiento</a>
    </nav>
</head>

<!-- cuerpo de la pagina-->
<body class="parking-app">
    <div class="container p-4">
        <div class="row justify-content-center">
            <div class="col-lg-5 col-md-7">
            <h2 class="text-center mb-3">Inicio de Sesión</h2>
            <!-- imagen -->
            <div class="text-center">
                <img src="img/logo.png" class="parking-logo mb-3" alt="Logo" loading="lazy">
            </div> <br>
            <div class="card parking-card">
                <div class="card-body p-4">
                <form action="login.php" method="post">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label for="usuario">Usuario</label><br>
                        <input class="form-control" type="text" name="usuario" id="usuario" placeholder="Ingresar Usuario" required>
                    </div>
                    <div class="mb-3">
                        <label for="clave">Contraseña</label><br>
                        <input class="form-control" type="password" name="clave" id="clave" placeholder="Ingresar Contraseña" required>
                    </div>
                        <!-- boton enviar -->
                    <div class="mb-3">
                        <button class="btn btn-parking w-100" name="enviar" id="enviar" type="submit">Iniciar Sesion</button>
                    </div>
                </form>
                </div>
            </div>
            </div>
        </div>
    </div>
</body>

</html>
