<?php
#session_start();
#Comprobar si la variable está definida
if (isset($_POST['enviar'])) {
    #si no tiene sesion iniciada se manda a login
    require __DIR__ . '/../conexion.php';
    require_permission("usuarios.editar");
    verify_csrf();
    // Un no admin general sin cliente asignado recibe 403.
    $clienteActivo = is_general_admin() ? 0 : active_client_id();
    #asigna el id a la variable convirtiendolo a Int
    $id = (int) $_POST['id'];
    $usuario = clean_text($_POST['usuario'] ?? '', 100);
    $rol = clean_role($_POST['rol'] ?? 0);
    $clienteId = is_general_admin() ? (int) ($_POST["cliente_id"] ?? 1) : $clienteActivo;
    $horarioInicio = $_POST["horario_inicio"] !== "" ? clean_text($_POST["horario_inicio"], 8) : null;
    $horarioFin = $_POST["horario_fin"] !== "" ? clean_text($_POST["horario_fin"], 8) : null;
    $activo = isset($_POST["activo"]) ? 1 : 0;
    $clave = (string) ($_POST['clave'] ?? '');
    // Un usuario de cliente solo edita cuentas de su cliente y nunca cuentas de administrador general.
    $filtro = is_general_admin() ? "" : " AND cliente_id = ? AND rol_id NOT IN " . sql_roles_admin_general();
    $tipoFiltro = is_general_admin() ? "" : "i";
    $paramsFiltro = is_general_admin() ? [] : [$clienteActivo];
    // Validaciones antes de guardar (cada una avisa y no cambia nada).
    $motivo = "";
    if ($usuario === "") {
        $motivo = "El nombre de usuario no puede quedar vacio.";
    } elseif ($clave !== '' && strlen($clave) < 7) {
        $motivo = "La contrasena nueva debe tener al menos 7 caracteres.";
    } elseif (db_one("SELECT id FROM usuarios WHERE Usuario = ? AND id <> ?", "si", $usuario, $id)) {
        $motivo = "Ya existe otro usuario llamado " . $usuario . ".";
    } elseif (!db_one("SELECT id FROM clientes WHERE id = ? AND activo = 1", "i", $clienteId)) {
        $motivo = "El cliente elegido no existe o esta desactivado.";
    } elseif ($id === current_user_id() && !$activo) {
        $motivo = "No puedes desactivar tu propia cuenta.";
    } else {
        $rolActual = db_one("SELECT r.es_admin_general FROM usuarios u INNER JOIN roles r ON r.rol_id = u.rol_id WHERE u.id = ?", "i", $id);
        $rolNuevoInfo = db_one("SELECT es_admin_general FROM roles WHERE rol_id = ?", "i", $rol);
        $seguiraAdmin = $activo === 1 && $rolNuevoInfo && (int) $rolNuevoInfo["es_admin_general"] === 1;
        if ($rolActual && (int) $rolActual["es_admin_general"] === 1 && dejaria_sin_admin_general($id, $seguiraAdmin)) {
            $motivo = "Debe quedar al menos un administrador general activo.";
        }
    }
    if ($motivo !== "") {
        flash($motivo, "danger");
        mysqli_close($conexion);
        header("location: adminUsu.php");
        exit();
    }
    if ($clave !== '') {
        #se hace un update con clave nueva
        $hash = password_hash($clave, PASSWORD_DEFAULT);
        $stmt = db_query("UPDATE usuarios SET Usuario = ?, password = ?, rol_id = ?, cliente_id = ?, horario_inicio = ?, horario_fin = ?, activo = ? WHERE id = ?" . $filtro, "ssiissii" . $tipoFiltro, $usuario, $hash, $rol, $clienteId, $horarioInicio, $horarioFin, $activo, $id, ...$paramsFiltro);
    } else {
        #se hace un update sin clave nueva
        $stmt = db_query("UPDATE usuarios SET Usuario = ?, rol_id = ?, cliente_id = ?, horario_inicio = ?, horario_fin = ?, activo = ? WHERE id = ?" . $filtro, "siissii" . $tipoFiltro, $usuario, $rol, $clienteId, $horarioInicio, $horarioFin, $activo, $id, ...$paramsFiltro);
    }
    // Solo se audita si el UPDATE cambio una fila (usuario del cliente, sin ser admin general).
    if (mysqli_stmt_affected_rows($stmt) > 0) {
        audit_log("usuarios.editar", "usuarios", $id, "Usuario actualizado");
    } else {
        flash("No se pudo actualizar el usuario: no existe, no te pertenece o no hubo cambios.", "danger");
    }
    mysqli_close($conexion);
    #se manda ala pagina de administrar
    header("location: adminUsu.php");
} else {
    require __DIR__ . '/../conexion.php';
    require_permission("usuarios.editar");
    // Un no admin general sin cliente asignado recibe 403.
    $clienteActivo = is_general_admin() ? 0 : active_client_id();
    #se recibe el id que manda el usuario, y se buscan los demas atributos
    $id = (int) $_REQUEST['id'];
    if (is_general_admin()) {
        $row = db_one("SELECT Usuario, rol_id, cliente_id, horario_inicio, horario_fin, activo FROM usuarios WHERE id = ?", "i", $id);
    } else {
        $row = db_one("SELECT Usuario, rol_id, cliente_id, horario_inicio, horario_fin, activo FROM usuarios WHERE id = ? AND cliente_id = ? AND rol_id NOT IN " . sql_roles_admin_general(), "ii", $id, $clienteActivo);
    }
    if (!$row) {
        header("location: adminUsu.php");
        exit();
    }
    #se asignan atributos
    $nombre = $row['Usuario'];
    $rol = $row['rol_id'];
    $clienteId = (int) ($row["cliente_id"] ?? 1);
    $horarioInicio = $row["horario_inicio"] ?? "";
    $horarioFin = $row["horario_fin"] ?? "";
    $activo = (int) ($row["activo"] ?? 1);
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
    <title>Editar Usuario</title>
    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white" href="?">Editar Usuario</a>
    </nav>
</head>

<!-- cuerpo de la pagina-->
<body class="parking-app">
    <div class="container p-4">
        <center>
            <h2>Editar Usuario</h2>
            <!-- imagen -->
            <div>
                <img src="img/logo.png" width="100" class="d-inline-block align-top" alt="" loading="lazy">
            </div> <br>
            <div class="card parking-card col-lg-6 col-md-8 mx-auto">
                <div class="card-body p-4">
                <!-- formulario que contiene los datos que previamente se sacaron de la base de datos -->
                <form action="editUsu.php" method="POST">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <input type="hidden" name="id" id="id" value="<?php echo h((int) $id); ?>">
                        <label for="usuario">Nombre de Usuario</label><br>
                        <input class="form-control" type="text" name="usuario" id="usuario" value="<?php echo h($nombre); ?>" placeholder="Ingresar Usuario" required>
                    </div>
                    <div class="mb-3">
                    <!-- segun el tipo de usuario que trae la base de datos es el que se selecciona -->
                        <label for="clave2">Tipo de Usuario</label><br>
                        <select class="form-control" name="rol" id="rol" required>
                            <?php foreach (db_all("SELECT rol_id, nombre FROM roles WHERE activo = 1" . (is_general_admin() ? "" : " AND es_admin_general = 0") . " ORDER BY rol_id") as $rolRow) { ?>
                                <option value="<?php echo (int) $rolRow["rol_id"]; ?>" <?php echo (int) $rolRow["rol_id"] === (int) $rol ? "selected" : ""; ?>>
                                    <?php echo h($rolRow["nombre"]); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="cliente_id">Cliente</label><br>
                        <select class="form-control" name="cliente_id" id="cliente_id" <?php echo is_general_admin() ? "" : "disabled"; ?>>
                            <?php foreach (db_all("SELECT id, nombre FROM clientes WHERE activo = 1 ORDER BY nombre") as $cliente) { ?>
                                <option value="<?php echo (int) $cliente["id"]; ?>" <?php echo (int) $cliente["id"] === $clienteId ? "selected" : ""; ?>>
                                    <?php echo h($cliente["nombre"]); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="row g-2">
                        <div class="mb-3 col-md-6">
                            <label for="horario_inicio">Horario inicio</label>
                            <input class="form-control" type="time" name="horario_inicio" id="horario_inicio" value="<?php echo h($horarioInicio); ?>">
                        </div>
                        <div class="mb-3 col-md-6">
                            <label for="horario_fin">Horario fin</label>
                            <input class="form-control" type="time" name="horario_fin" id="horario_fin" value="<?php echo h($horarioFin); ?>">
                        </div>
                    </div>
                    <div class="mb-3 form-check text-start">
                        <input class="form-check-input" type="checkbox" name="activo" id="activo" <?php echo $activo === 1 ? "checked" : ""; ?>>
                        <label class="form-check-label" for="activo">Usuario activo</label>
                    </div>
                    <div class="mb-3">
                        <label for="clave">si lo requieres ingresa una Nueva Contraseña</label><br>
                        <input class="form-control" type="password" name="clave" id="clave" placeholder="Ingresar Contraseña">
                    </div>
                    <!-- boton regresar -->
                    <div class="mb-3">
                        <a class="btn btn-outline-secondary" href="adminUsu.php">Regresar</a>
                        <!-- boton enviar -->
                        <button class="btn btn-parking" name="enviar" id="enviar" type="submit">Modificar Usuario</button>
                    </div>
                </form>
                </div>
            </div>
        </center>
    </div>
</body>

</html>
