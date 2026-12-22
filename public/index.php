<?php
//header('Cache-Control: no cache'); //no cache
//session_cache_limiter('private_no_expire'); // works
#session_cache_limiter('public'); // works too
/*session_start();
session_unset();
$_SESSION['usuario'] = $usuario;
$_SESSION['rol'] = $rol;*/
require __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../mapa_lib.php';
require_permission("dashboard.ver");
$rol = (int) $_SESSION['rol'];
$clienteId = active_client_id();
expirar_reservas($clienteId);

// Bloqueo manual de un cajon (casos extraordinarios): pide motivo, queda en la bitacora y se puede liberar.
if (isset($_POST['bloqueo'])) {
    verify_csrf();
    require_permission("cajones.editar");
    $id = clean_cajon_id($_POST['id'] ?? 0);
    $liberar = ($_POST['bloqueo'] ?? '') === 'liberar';
    $motivo = clean_text($_POST['motivo'] ?? '', 150);
    try {
        mysqli_begin_transaction($conexion);
        $cajon = $id ? db_one("SELECT situacion, bloqueado FROM cajon WHERE cliente_id = ? AND id = ? FOR UPDATE", "ii", $clienteId, $id) : null;
        if (!$cajon) {
            mysqli_rollback($conexion);
            http_response_code(404);
            exit("Cajon no encontrado");
        }
        $abierto = db_one("SELECT id FROM resguardo WHERE cliente_id = ? AND id_cajon = ? AND hora_salida IS NULL", "ii", $clienteId, $id);
        $reservada = db_one("SELECT id FROM reservas WHERE cliente_id = ? AND cajon_id = ? AND estado = 'activa'", "ii", $clienteId, $id);
        if ($liberar) {
            db_query("UPDATE cajon SET bloqueado = 0 WHERE cliente_id = ? AND id = ?", "ii", $clienteId, $id);
            audit_log("cajones.desbloquear", "cajon", $id, "Cajon liberado del bloqueo");
            flash("Cajon " . $id . " liberado del bloqueo.", "success");
        } elseif ($motivo === '') {
            flash("Escribe el motivo del bloqueo. No se bloqueo el cajon.", "warning");
        } elseif ($abierto || $cajon['situacion'] === 'ocupado') {
            flash("El cajon " . $id . " esta ocupado: no se puede bloquear.", "warning");
        } elseif ($reservada) {
            flash("El cajon " . $id . " tiene una reserva activa: no se puede bloquear.", "warning");
        } else {
            db_query("UPDATE cajon SET bloqueado = 1 WHERE cliente_id = ? AND id = ?", "ii", $clienteId, $id);
            audit_log("cajones.bloquear", "cajon", $id, "Cajon bloqueado: " . $motivo);
            flash("Cajon " . $id . " bloqueado.", "success");
        }
        mysqli_commit($conexion);
    } catch (Throwable $e) {
        mysqli_rollback($conexion);
        error_log("No se pudo cambiar el bloqueo del cajon: " . $e->getMessage());
        flash("No se pudo cambiar el bloqueo del cajon.", "danger");
    }
    mysqli_close($conexion);
    header("location:index.php");
    exit();
}

if (isset($_POST['add'])) {
    verify_csrf();
    require_permission("cajones.editar");
    $id = clean_cajon_id($_POST['id'] ?? 0);
    $cajon = $id ? db_one("SELECT id FROM cajon WHERE cliente_id = ? AND id = ?", "ii", $clienteId, $id) : null;
    if (!$cajon) {
        http_response_code(404);
        exit("Cajon no encontrado");
    }
    $area = in_array($_POST['area'] ?? '', ['10m2', '15m2'], true) ? $_POST['area'] : null;
    $situacion = in_array($_POST['situacion'] ?? '', ['disponible', 'ocupado', 'reservado'], true) ? $_POST['situacion'] : null;
    $cancelarReserva = !empty($_POST['cancelar_reserva']);
    try {
        mysqli_begin_transaction($conexion);
        $actual = db_one("SELECT situacion, bloqueado FROM cajon WHERE cliente_id = ? AND id = ? FOR UPDATE", "ii", $clienteId, $id);
        // Un cajon con un auto adentro (resguardo abierto) solo se libera cobrando la salida.
        $abierto = db_one("SELECT id FROM resguardo WHERE cliente_id = ? AND id_cajon = ? AND hora_salida IS NULL", "ii", $clienteId, $id);
        $reservada = db_one("SELECT id, placas FROM reservas WHERE cliente_id = ? AND cajon_id = ? AND estado = 'activa' FOR UPDATE", "ii", $clienteId, $id);
        if ($area === null || $situacion === null) {
            flash("Area o situacion no validas. No se cambio el cajon.", "warning");
        } elseif ($abierto && $situacion !== 'ocupado') {
            flash("El cajon " . $id . " tiene un vehiculo resguardado: cobra la salida en Sacar Vehiculo para liberarlo.", "warning");
        } elseif ($situacion === 'ocupado' && !$abierto) {
            flash("El cajon " . $id . " no tiene un vehiculo resguardado: solo se marca ocupado al resguardar. No se cambio el cajon.", "warning");
        } elseif ($situacion === 'reservado' && $actual['situacion'] !== 'reservado') {
            flash("Un cajon no se marca reservado a mano: usa Reservar. No se cambio el cajon.", "warning");
        } elseif ((int) $actual['bloqueado'] === 1 && $situacion !== $actual['situacion']) {
            flash("El cajon " . $id . " esta bloqueado: quita antes el bloqueo (con su motivo) para cambiar su situacion.", "warning");
        } elseif ($reservada && $situacion !== 'reservado' && !$cancelarReserva) {
            flash("El cajon " . $id . " tiene una reserva activa: cancela la reserva explicitamente para cambiar su situacion.", "warning");
        } else {
            db_query("UPDATE cajon SET area = ?, situacion = ? WHERE cliente_id = ? AND id = ?", "ssii", $area, $situacion, $clienteId, $id);
            // Un cajon que ya no esta 'reservado' pierde su reserva activa (solo con cancelacion explicita).
            if ($situacion !== 'reservado' && $reservada) {
                db_query("UPDATE reservas SET estado = 'cancelada' WHERE cliente_id = ? AND cajon_id = ? AND estado = 'activa'", "ii", $clienteId, $id);
                audit_log("reservas.cancelar", "cajon", $id, "Reserva cancelada al editar el cajon: " . $reservada['placas']);
            }
            audit_log("cajones.editar", "cajon", $id, "Cambio manual de cajon: " . $area . ", " . $situacion);
        }
        mysqli_commit($conexion);
    } catch (Throwable $e) {
        mysqli_rollback($conexion);
        error_log("No se pudo editar el cajon: " . $e->getMessage());
        flash("No se pudo editar el cajon.", "danger");
    }
    mysqli_close($conexion);
    header("location:index.php");
    exit();
}
?>

<html lang="es">

<head>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/app.css">
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white">
        <!-- se imprime el nombre de usuario y el tipo de usuario que es -->
            <h6>Usuario: <?php echo h($_SESSION['usuario']); ?> | Rol: <?php echo h($_SESSION["rol_nombre"] ?? "Usuario"); ?> | Cliente: <?php echo h($_SESSION["cliente_nombre"] ?? "Cliente demo"); ?></h6>
        </a>
        <a class="navbar-brand text-white" href="?">
            <h4>Gestionar Estacionamiento</h4>
        </a>
        <!-- boton para cerrar la sesion -->
        <form method="POST" action="logout.php" class="d-flex flex-wrap align-items-center my-0">
            <?php echo csrf_field(); ?>
            <button type="submit" class="navbar-brand text-white btn btn-link border-0 p-0">
                <h6 class="mb-0">Cerrar Sesion</h6>
            </button>
        </form>
    </nav>
</head>

<!-- cuerpo de la pagina-->
<body class="parking-app">
    <div class="container p-4">
        <br>
        <div align="center">
            <?php if (isset($_SESSION['message'])) { ?>
                <div class="alert alert-<?= h(alert_type($_SESSION['message_type'] ?? '')); ?> alert-dismissible fade show" role="alert">
                    <?= h($_SESSION['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php unset($_SESSION['message'], $_SESSION['message_type']);
            } ?>
            <?php if (is_general_admin()) { ?>
                <form class="d-flex flex-wrap align-items-center justify-content-center mb-3" method="GET" action="index.php">
                    <label class="me-2" for="cliente_id">Cliente activo</label>
                    <select class="form-select w-auto me-2" name="cliente_id" id="cliente_id">
                        <?php foreach (db_all("SELECT id, nombre FROM clientes WHERE activo = 1 ORDER BY nombre") as $cliente) { ?>
                            <option value="<?php echo (int) $cliente["id"]; ?>" <?php echo (int) $cliente["id"] === $clienteId ? "selected" : ""; ?>>
                                <?php echo h($cliente["nombre"]); ?>
                            </option>
                        <?php } ?>
                    </select>
                    <button class="btn btn-outline-primary" type="submit">Cambiar</button>
                </form>
            <?php } ?>
            <!-- dependiendo el tipo de usuario se mostraran las diferentes opciones-->
            <div class="row p-3 mb-2 bg-white parking-card parking-actions">
                <?php if (can("vehiculos.crear")) {
                ?>
                    <div class="col">
                        <a class="btn btn-parking" href="regvehiculo.php">Registrar Vehiculo</a>
                    </div>
                <?php
                }
                if (can("resguardos.crear")) {
                ?>
                    <div class="col">
                        <a class="btn btn-secondary" href="resguardar.php">Resguardar Vehiculo</a>
                    </div>
                <?php
                }
                if (can("resguardos.cobrar")) {
                ?>
                    <div class="col">
                        <a class="btn btn-success" href="pagar.php">Sacar Vehiculo</a>
                    </div>
                <?php
                }
                if (can("reportes.ver")) {
                ?>
                    <div class="col">
                        <a class="btn btn-danger" href="reporteFecGraf.php">Ocupación por cajón</a>
                    </div>
                <?php
                }
                ?>
            </div><br>
            <div class="row p-3 mb-2 bg-white parking-card parking-actions">
                <?php
                if (can("vehiculos.ver")) {
                ?>
                    <div class="col">
                        <a class="btn btn-accent" href="adminCon.php">Administrar Conductores</a>
                    </div>
                <?php
                }
                if (can("usuarios.ver")) {
                ?>
                    <div class="col">
                        <a class="btn btn-info" href="adminUsu.php">Administrar Usuarios</a>
                    </div>
                <?php
                }
                if (can("reportes.ver")) {
                ?>
                    <div class="col">
                        <a class="btn btn-dark" href="reporte.php">Corte de caja</a>
                    </div>
                <?php
                }
                if (can("chat.atender")) {
                ?>
                    <div class="col">
                        <a class="btn btn-primary" href="chat/index.php">Chat de ayuda</a>
                    </div>
                <?php
                }
                if (can("resguardos.reservar")) {
                ?>
                    <div class="col">
                        <a class="btn btn-info" href="resguardarRes.php">Reservar Vehiculo</a>
                    </div>
                <?php
                }
                if (can("resguardos.cobrar")) {
                ?>
                    <div class="col">
                        <a class="btn btn-outline-success" href="pagos.php">Historial de cobros</a>
                    </div>
                <?php
                }
                if (can("bitacora.ver")) {
                ?>
                    <div class="col">
                        <a class="btn btn-outline-dark" href="bitacora.php">Bitacora</a>
                    </div>
                <?php
                }
                if (can("cajones.editar")) {
                ?>
                    <div class="col">
                        <a class="btn btn-outline-secondary" href="mapa.php">Mapa del terreno</a>
                    </div>
                <?php
                }
                if (can("clientes.ver")) {
                ?>
                    <div class="col">
                        <a class="btn btn-outline-primary" href="clientes.php">Clientes</a>
                    </div>
                <?php
                }
                ?>
            </div>
        </div>
    </div>
    <br>
    <div><?php
        if (can("cajones.ver")) {
        ?>
        <div>
            <!-- mapa del terreno (si el cliente lo tiene) -->
            <?php mapa_render($clienteId); ?>
            <!-- tabla donde se muestran los cajones del estacionamiento -->
            <table class="table table-parking">
                <thead class="table-dark text-center">
                    <th colspan="8">Estado de los Cajones</th>
                </thead>
                <tbody>
                    <tr>
                        <?php #se hace un ciclo de repeticion de 8 registros
                        #se hace un ciclo de repeticion de 8 registros
                        for ($i = 1; $i <= 8; $i++) {
                            #se hace un select
                            $mostrar = db_one("SELECT * FROM cajon WHERE cliente_id = ? AND id = ?", "ii", $clienteId, $i);
                            #se hace un select de los autos que aun no han salido
                            $mostrar2 = db_one("SELECT placas FROM resguardo WHERE cliente_id = ? AND id_cajon = ? AND hora_salida IS NULL", "ii", $clienteId, $i);
                            #dependiendo la situacion es el color de fondo que asignara?>
                            <td class="parking-space text-white <?php echo h($mostrar['situacion']); ?>">

                                <?php echo "Id Cajon = " . h($mostrar['id']) . "<br>";#imprime el cajon
                                echo "Situacion = " . h($mostrar['situacion']) . "<br>";#imprime la situacion
                                if ((int) $mostrar['bloqueado'] === 1) { echo "BLOQUEADO<br>"; }
                                if ($mostrar['situacion'] == 'ocupado') {
                                    if ($mostrar2 != null) {#si el cajon esta ocupado lo que hace es mostrar la placa
                                        echo "Placa = " . h($mostrar2['placas']);
                                    }
                                    echo ("<br><img src='img/carro.png' width='100'/>");#se muestra la imagen de un auto
                                }
                                //<a href="editar.php?id=<?php echo $mostrar['id'] ? >" class="btn btn-outline-warning">Editar</a>
                                ?>

                            </td>
                        <?php
                        }
                        ?>
                    </tr>
                    <tr>
                        <?php #se hace un ciclo de repeticion de 8 registros
                        #se hace un ciclo de repeticion de 8 registros
                        for ($i = 9; $i <= 16; $i++) {
                            #se hace un select
                            $mostrar = db_one("SELECT * FROM cajon WHERE cliente_id = ? AND id = ?", "ii", $clienteId, $i);
                            #se hace un select de los autos que aun no han salido
                            $mostrar2 = db_one("SELECT placas FROM resguardo WHERE cliente_id = ? AND id_cajon = ? AND hora_salida IS NULL", "ii", $clienteId, $i);
                            #dependiendo la situacion es el color de fondo que asignara?>
                            <td class="parking-space text-white <?php echo h($mostrar['situacion']); ?>">
                                <?php echo "Id Cajon = " . h($mostrar['id']) . "<br>";#imprime el cajon
                                echo "Situacion = " . h($mostrar['situacion']) . "<br>";#imprime la situacion
                                if ((int) $mostrar['bloqueado'] === 1) { echo "BLOQUEADO<br>"; }
                                if ($mostrar['situacion'] == 'ocupado') {
                                    if ($mostrar2 != null) {#si el cajon esta ocupado lo que hace es mostrar la placa
                                        echo "Placa = " . h($mostrar2['placas']);
                                    }
                                    echo ("<br><img src='img/carro.png' width='100'/>");#se muestra la imagen de un auto
                                }
                                //<a href="editar.php?id=<?php echo $mostrar['id'] ? >" class="btn btn-outline-warning">Editar</a>
                                ?>

                            </td>
                        <?php
                        }
                        ?>
                    </tr>
                    <tr>
                        <?php #se hace un ciclo de repeticion de 8 registros
                        #se hace un ciclo de repeticion de 8 registros
                        for ($i = 17; $i <= 24; $i++) {
                            #se hace un select
                            $mostrar = db_one("SELECT * FROM cajon WHERE cliente_id = ? AND id = ?", "ii", $clienteId, $i);
                            #se hace un select de los autos que aun no han salido
                            $mostrar2 = db_one("SELECT placas FROM resguardo WHERE cliente_id = ? AND id_cajon = ? AND hora_salida IS NULL", "ii", $clienteId, $i);
                            #dependiendo la situacion es el color de fondo que asignara?>
                            <td class="parking-space text-white <?php echo h($mostrar['situacion']); ?>">
                                <?php echo "Id Cajon = " . h($mostrar['id']) . "<br>";#imprime el cajon
                                echo "Situacion = " . h($mostrar['situacion']) . "<br>";#imprime la situacion
                                if ((int) $mostrar['bloqueado'] === 1) { echo "BLOQUEADO<br>"; }
                                if ($mostrar['situacion'] == 'ocupado') {
                                    if ($mostrar2 != null) {#si el cajon esta ocupado lo que hace es mostrar la placa
                                        echo "Placa = " . h($mostrar2['placas']);
                                    }
                                    echo ("<br><img src='img/carro.png' width='100'/>");#se muestra la imagen de un auto
                                }
                                //<a href="editar.php?id=<?php echo $mostrar['id'] ? >" class="btn btn-outline-warning">Editar</a>
                                ?>

                            </td>
                        <?php
                        }
                        ?>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php
        }
        ?>
    </div>
    <?php if (can("cajones.editar")) { ?>
    <div class="container p-3">
        <form class="row g-2 align-items-end justify-content-center" method="POST" action="index.php">
            <?php echo csrf_field(); ?>
            <div class="col-auto"><label for="bloqueo_id">Cajon</label><input class="form-control" type="number" min="1" max="24" name="id" id="bloqueo_id" required></div>
            <div class="col-auto"><label for="bloqueo_motivo">Motivo (para bloquear)</label><input class="form-control" type="text" maxlength="150" name="motivo" id="bloqueo_motivo"></div>
            <div class="col-auto"><button class="btn btn-outline-danger" type="submit" name="bloqueo" value="bloquear">Bloquear cajon</button></div>
            <div class="col-auto"><button class="btn btn-outline-secondary" type="submit" name="bloqueo" value="liberar">Liberar bloqueo</button></div>
        </form>
    </div>
    <?php } ?>
    <!-- JavaScript Script-->
    <script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
</body>

</html>
