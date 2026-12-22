<?php
//header('Cache-Control: no cache'); //no cache
//session_cache_limiter('private_no_expire'); // works
//session_cache_limiter('public'); // works too
#session_start();
require __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../mapa_lib.php';
require_permission("resguardos.crear");
$clienteId = active_client_id();
expirar_reservas($clienteId);
$idsMapa = [];
// El tamano del vehiculo decide que cajones se ofrecen (grande no va en 10 m2).
$placasLista = clean_plate($_POST['placas'] ?? ($_SESSION['placas'] ?? ''));
$vehiculoLista = $placasLista !== '' ? db_one("SELECT tamano FROM vehiculo WHERE cliente_id = ? AND placas = ?", "is", $clienteId, $placasLista) : null;
$filtroArea = ($vehiculoLista['tamano'] ?? 'Chico') === 'Grande' ? " AND area <> '10m2'" : "";
?>

<html lang="es">

<!-- cabecera de la pagina web -->
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- titulo de la pagina-->
    <title>Resguardar Vehiculo</title>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/app.css">

    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white" href="?">Resguardar Vehiculo</a>
        <!-- Search form
        <form class="d-flex flex-wrap align-items-center justify-content-center md-form form-sm" action="index.php" method="POST">
            <input class="form-control form-control-sm me-3 w-75" type="text" placeholder="buscar ID" name="buscar" id="buscar" aria-label="Search">
            <i class="fas fa-search" aria-hidden="true"></i>
        </form> -->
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

            <!-- formulario que verifica la existencia de la placa -->
            <form action="resguardar.php" method="POST">
                <?php echo csrf_field(); ?>
                <div class="mb-3 w-50">
                    placas:<input type="text" name="placas" id="placas" class="form-control" required>
                </div>
                <a class="btn btn-warning" href="index.php">regresar</a>
                <input type="submit" class="btn btn-info" name="verificar" value="Verificar registro">
            </form>
            <!-- formulario de registro -->
            <div id="formulario1" style="display:none">
                <form action="resguardar.php" method="POST" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <div class="row">
                        <input type="hidden" name="placas" class="form-control" value="<?php echo h($_SESSION['placas'] ?? ''); ?>" required>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            <!-- imprime los cajones que estan disponibles -->
                            id cajon:<select class="form-select" name="id_cajon">
                                <option value="" disabled="disabled">---Disponibles---</option>
                                <?php
                                $cajones = db_all("SELECT * FROM cajon WHERE cliente_id = ? AND situacion = 'disponible' AND bloqueado = 0" . $filtroArea, "i", $clienteId);
                                foreach ($cajones as $valores) {
                                    $idsMapa[] = (int) $valores['id'];
                                    echo '<option value="' . h($valores['id']) . '">' . 'Cajón Num. ' . h($valores['id']) . '</option>';
                                } ?>
                                <option value="" disabled="disabled">---Reservados---</option>
                                <?php $cajones = db_all(
                                    "SELECT * FROM cajon WHERE cliente_id = ? AND situacion = 'reservado' AND bloqueado = 0" . $filtroArea . "
                                        AND NOT EXISTS (SELECT 1 FROM reservas r WHERE r.cliente_id = cajon.cliente_id AND r.cajon_id = cajon.id AND r.estado = 'activa' AND r.placas <> ?)",
                                    "is",
                                    $clienteId,
                                    $placasLista
                                );
                                foreach ($cajones as $valores) {
                                    $idsMapa[] = (int) $valores['id'];
                                    echo '<option value="' . h($valores['id']) . '">' . 'Cajón Num. ' . h($valores['id']) . '</option>';
                                }
                                ?>
                            </select>
                        </div>
                        <!-- mapa del terreno: tocar un cajon elige el del select -->
                        <div class="col-12 mb-3"><?php mapa_render($clienteId, "id_cajon", $idsMapa); ?></div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            fecha:<input type="text" name="fecha" id="fecha" class="form-control" value="<?php date_default_timezone_set('America/Monterrey');
                                                                                                            echo date("d-m-Y"); ?>" readonly>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            hora llegada:<input type="text" name="hora_llegada" id="hora_llegada" class="form-control" value="<?php echo date("H:i:s"); ?>" readonly>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            Servicio de lavado de auto
                            <select class="form-control" name="lavado" id="lavado">
                                <option value="0">No</option>
                                <option value="1">Si</option>
                            </select>
                        </div>
                        <!-- se hace un div de tipo columna -->
                        <div class="col-lg-4 col-sm-12 mb-3"><br>
                            selecciona una foto:<input type="file" name="foto" id="foto" class="custom-file" accept="image/png, .jpeg, .jpg, image/gif">
                        </div>
                    </div>
                    <br><br>
                    <!-- boton enviar -->
                    <input type="submit" class="btn btn-success" name="agregar" value="Resguardar Vehiculo">
                </form>
            </div>
        </div>
</body>
<?php
#muestra la hora actual
date_default_timezone_set('America/Monterrey');
echo date('h:i A');
?>

</html>
<?php
#verifica si el metodo post trae algo
if (isset($_POST['agregar'])) {
    verify_csrf();
    #el vehiculo se toma de la base con las placas del formulario (no de la sesion de una consulta anterior)
    $placas = clean_plate($_POST['placas'] ?? '');
    $vehiculo = $placas !== '' ? db_one("SELECT * FROM vehiculo WHERE cliente_id = ? AND placas = ?", "is", $clienteId, $placas) : null;
    $cajon = clean_cajon_id($_POST['id_cajon'] ?? 0);
    $lavado = (int) ($_POST['lavado'] ?? 0) === 1 ? 1 : 0;
    #la hora y la fecha de llegada las pone el servidor en el momento de guardar
    $horaEntrada = date("H:i:s");
    $fechaEntrada = date("Y-m-d H:i:s");
    $error = "";
    if (!$vehiculo) {
        $error = "El vehiculo no esta registrado. No se creo el resguardo.";
    } elseif ($cajon === 0) {
        $error = "Elige un cajon valido. No se creo el resguardo.";
    }
    $destino = "";
    $archivo = $_FILES['foto'] ?? null;
    #la foto es opcional; si se envia debe pasar todas las validaciones
    if ($error === "" && $archivo !== null && ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $destino = guardar_foto_subida($archivo, $clienteId);
        } catch (RuntimeException $e) {
            $error = $e->getMessage() . " No se creo el resguardo.";
        }
    }

    $resguardoId = 0;
    if ($error === "") {
        #en una transaccion: el cajon debe estar libre o reservado y el auto no debe tener otro resguardo abierto
        try {
            mysqli_begin_transaction($conexion);
            $estadoCajon = db_one("SELECT situacion, area, bloqueado FROM cajon WHERE cliente_id = ? AND id = ? FOR UPDATE", "ii", $clienteId, $cajon);
            $reserva = db_one("SELECT id, placas FROM reservas WHERE cliente_id = ? AND cajon_id = ? AND estado = 'activa' FOR UPDATE", "ii", $clienteId, $cajon);
            $abierto = db_one("SELECT id FROM resguardo WHERE cliente_id = ? AND placas = ? AND hora_salida IS NULL FOR UPDATE", "is", $clienteId, $vehiculo['placas']);
            if (!$estadoCajon) {
                $error = "El cajon no existe. No se creo el resguardo.";
            } elseif ((int) $estadoCajon['bloqueado'] === 1) {
                $error = "El cajon " . $cajon . " esta bloqueado. No se creo el resguardo.";
            } elseif ($estadoCajon['situacion'] === 'ocupado') {
                $error = "El cajon " . $cajon . " ya esta ocupado. No se creo el resguardo.";
            } elseif (!cajon_compatible($vehiculo['tamano'], $estadoCajon['area'])) {
                $error = "El vehiculo es grande y el cajon " . $cajon . " es de 10 m2. No se creo el resguardo.";
            } elseif ($reserva && $reserva['placas'] !== $vehiculo['placas']) {
                $error = "El cajon " . $cajon . " esta reservado para otras placas. No se creo el resguardo.";
            } elseif ($abierto) {
                $error = "El vehiculo " . $vehiculo['placas'] . " ya tiene un resguardo abierto. No se creo el resguardo.";
            } else {
                db_query(
                    "INSERT INTO resguardo (cliente_id, placas, id_cajon, hora_llegada, fecha, lavado, foto) VALUES (?, ?, ?, ?, ?, ?, ?)",
                    "isissis",
                    $clienteId,
                    $vehiculo['placas'],
                    $cajon,
                    $horaEntrada,
                    $fechaEntrada,
                    $lavado,
                    $destino
                );
                $resguardoId = (int) mysqli_insert_id($conexion);
                db_query("UPDATE cajon SET situacion = 'ocupado' WHERE cliente_id = ? AND id = ?", "ii", $clienteId, $cajon);
                if ($reserva) {
                    db_query("UPDATE reservas SET estado = 'usada', resguardo_id = ? WHERE id = ?", "ii", $resguardoId, (int) $reserva['id']);
                }
                // La reserva que el auto tuviera en otro cajon se cancela y ese cajon se libera (si no hay otro auto adentro).
                $otra = db_one("SELECT id, cajon_id FROM reservas WHERE cliente_id = ? AND placas = ? AND estado = 'activa' AND cajon_id <> ? FOR UPDATE", "isi", $clienteId, $vehiculo['placas'], $cajon);
                if ($otra) {
                    db_query("UPDATE reservas SET estado = 'cancelada' WHERE id = ?", "i", (int) $otra['id']);
                    db_query(
                        "UPDATE cajon SET situacion = 'disponible'
                          WHERE cliente_id = ? AND id = ? AND situacion = 'reservado'
                            AND NOT EXISTS (SELECT 1 FROM resguardo WHERE cliente_id = ? AND id_cajon = ? AND hora_salida IS NULL)",
                        "iiii",
                        $clienteId,
                        (int) $otra['cajon_id'],
                        $clienteId,
                        (int) $otra['cajon_id']
                    );
                }
            }
            if ($error === "") {
                mysqli_commit($conexion);
            } else {
                mysqli_rollback($conexion);
            }
        } catch (Throwable $e) {
            mysqli_rollback($conexion);
            error_log("No se pudo crear el resguardo: " . $e->getMessage());
            $error = "No se pudo crear el resguardo.";
        }
    }
    if ($error !== "") {
        #sin resguardo no queda foto huerfana
        if ($destino !== "") {
            @unlink(dirname(__DIR__) . "/storage/" . $destino);
        }
        flash($error, "warning");
        echo "<script> window.location='resguardar.php'; </script>";
        exit();
    }
    #datos para el ticket (pdfresguardo.php)
    $_SESSION['id'] = $vehiculo['id'];
    $_SESSION['marca'] = $vehiculo['marca'];
    $_SESSION['modelo'] = $vehiculo['modelo'];
    $_SESSION['placas'] = $vehiculo['placas'];
    $_SESSION['color'] = $vehiculo['color'];
    $_SESSION['tamano'] = $vehiculo['tamano'];
    $_SESSION['nombredue'] = $vehiculo['nombredue'];
    $_SESSION['cajon'] = $cajon;
    $_SESSION['horaEntrada'] = $horaEntrada;
    audit_log("resguardos.crear", "resguardo", $resguardoId, "Resguardo creado para " . $vehiculo['placas'] . " en cajon " . $cajon);
    mysqli_close($conexion);
    echo "<script> window.open('pdfresguardo.php', '_blank'); </script>";
    #se dirige al index
    echo "<script> window.location='index.php'; </script>";
}
#se verifica que el metodo trae algo
if (isset($_POST['verificar'])) {
    verify_csrf();
    $placas = clean_plate($_POST['placas'] ?? '');
    #se recibe el id que manda el usuario, y se buscan los demas atributos
    $mostrar = db_one("SELECT * FROM vehiculo WHERE cliente_id = ? AND placas = ?", "is", $clienteId, $placas);
    #si se encontro algo se pasa a lo siguiente
    if ($mostrar != null) {
        #se asignan atributos
        $_SESSION['id'] = $mostrar['id'];
        $_SESSION['marca'] = $mostrar['marca'];
        $_SESSION['modelo'] = $mostrar['modelo'];
        $_SESSION['placas'] = $mostrar['placas'];
        $_SESSION['color'] = $mostrar['color'];
        $_SESSION['tamano'] = $mostrar['tamano'];
        $_SESSION['nombredue'] = $mostrar['nombredue'];
            #se imprime un mensaje
        echo ('<br><h3>La placa: ' . h($_SESSION['placas']) . ' tiene el id: ' . h($_SESSION['id']) . ' y pertenece a: ' . h($_SESSION['nombredue']) . '<h3>');
        echo ("<script>document.getElementById('placas').value = '" . h($_SESSION['placas']) . "'; document.getElementById('formulario1').style.display = 'block';</script>");
    } else {
            #se imprime un mensaje
        echo ('<br><h3>No se encontro el Id<h3> <a class="btn btn-warning" href="regvehiculo.php">Registrar Vehiculo</a>');
    }


    //mysqli_close($conexion);
    //<div class="col-lg-6 col-sm-12 mb-3">
    //hora salida:<input type="time" name="hora_salida" class="form-control" required>
    //</div>

    /*hora llegada:<input type="text" name="hora_llegada" class="form-control" value="<?php date_default_timezone_set('America/Monterrey'); echo date('h:i:sA'); ?>" disabled>*/
}
?>
