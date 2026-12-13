<?php
//header('Cache-Control: no cache'); //no cache
//session_cache_limiter('private_no_expire'); // works
//session_cache_limiter('public'); // works too
#session_start();
require __DIR__ . '/../conexion.php';
require_permission("resguardos.reservar");
$clienteId = active_client_id();
?>

<html lang="es">

<!-- cabecera de la pagina web -->
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- titulo de la pagina-->
    <title>Reservar Vehiculo</title>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/app.css">

    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white" href="?">Reservar Vehiculo</a>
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
            <form action="resguardarRes.php" method="POST">
                <?php echo csrf_field(); ?>
                <div class="mb-3 w-50">
                    placas:<input type="text" name="placas" id="placas" class="form-control" required>
                </div>
                <input type="submit" class="btn btn-info" name="verificar" value="Verificar registro">
            </form>
            <!-- formulario de registro -->
            <div id="formulario1" style="display:none">
                <form action="resguardarRes.php" method="POST" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <div class="row">
                        <input type="hidden" name="placas" class="form-control" value="<?php echo h($_SESSION['placas'] ?? ''); ?>" required>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            <!-- imprime los cajones que estan disponibles -->
                            id cajon:<select class="form-select" name="id_cajon">
                                <option value="" disabled="disabled">---Disponibles---</option>
                                <?php
                                $cajones = db_all("SELECT * FROM cajon WHERE cliente_id = ? AND situacion = 'disponible'", "i", $clienteId);
                                foreach ($cajones as $valores) {
                                    echo '<option value="' . h($valores['id']) . '">' . 'Cajón Num. ' . h($valores['id']) . '</option>';
                                } ?>
                            </select>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            fecha:<input type="text" name="fecha" id="fecha" class="form-control" value="<?php date_default_timezone_set('America/Monterrey');
                                                                                                            echo date("d-m-Y"); ?>" readonly>
                        </div>
                    </div>
                    <br><br>
                    <!-- boton regresar -->
                    <a class="btn btn-warning" href="index.php">regresar</a>
                    <!-- boton enviar -->
                    <input type="submit" class="btn btn-success" name="agregar" value="Reservar Espacio">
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
    $error = "";
    if (!$vehiculo) {
        $error = "El vehiculo no esta registrado. No se hizo la reserva.";
    } elseif ($cajon === 0) {
        $error = "Elige un cajon valido. No se hizo la reserva.";
    } else {
        #solo un cajon disponible se puede reservar (uno ocupado o ya reservado no se pisa)
        $stmt = db_query("UPDATE cajon SET situacion = 'reservado' WHERE cliente_id = ? AND id = ? AND situacion = 'disponible'", "ii", $clienteId, $cajon);
        if (mysqli_stmt_affected_rows($stmt) !== 1) {
            $error = "El cajon " . $cajon . " ya no esta disponible. No se hizo la reserva.";
        }
    }
    if ($error !== "") {
        flash($error, "warning");
        echo "<script> window.location='resguardarRes.php'; </script>";
        exit();
    }
    #datos para el comprobante (reservarpdf.php)
    $_SESSION['id'] = $vehiculo['id'];
    $_SESSION['marca'] = $vehiculo['marca'];
    $_SESSION['modelo'] = $vehiculo['modelo'];
    $_SESSION['placas'] = $vehiculo['placas'];
    $_SESSION['color'] = $vehiculo['color'];
    $_SESSION['tamano'] = $vehiculo['tamano'];
    $_SESSION['nombredue'] = $vehiculo['nombredue'];
    $_SESSION['cajon'] = $cajon;
    audit_log("resguardos.reservar", "cajon", $cajon, "Cajon reservado para " . $vehiculo['placas']);
    mysqli_close($conexion);
    #se abre una nueva ventana para poder generar el pdf
    echo "<script> window.open('reservarpdf.php', '_blank'); </script>";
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
