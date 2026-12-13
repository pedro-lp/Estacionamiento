<?php
//header('Cache-Control: no cache'); //no cache
//session_cache_limiter('private_no_expire'); // works
//session_cache_limiter('public'); // works too
#session_start();
require __DIR__ . '/../conexion.php';
require_permission("resguardos.crear");
$clienteId = active_client_id();
?>

<html lang="es">

<!-- cabecera de la pagina web -->
<head>
    <meta charset="UTF-8">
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
                                $cajones = db_all("SELECT * FROM cajon WHERE cliente_id = ? AND situacion = 'disponible'", "i", $clienteId);
                                foreach ($cajones as $valores) {
                                    echo '<option value="' . h($valores['id']) . '">' . 'Cajón Num. ' . h($valores['id']) . '</option>';
                                } ?>
                                <option value="" disabled="disabled">---Reservados---</option>
                                <?php $cajones = db_all("SELECT * FROM cajon WHERE cliente_id = ? AND situacion = 'reservado'", "i", $clienteId);
                                foreach ($cajones as $valores) {
                                    echo '<option value="' . h($valores['id']) . '">' . 'Cajón Num. ' . h($valores['id']) . '</option>';
                                }
                                ?>
                            </select>
                        </div>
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
    #se incluiye la conexion
    $_SESSION['cajon'] = clean_cajon_id($_POST['id_cajon'] ?? 0);
    $_SESSION['horaEntrada'] = clean_text($_POST['hora_llegada'] ?? date("H:i:s"), 8);
    $lavado = (int) ($_POST['lavado'] ?? 0);
    $destino = "";
    $archivo = $_FILES['foto'] ?? null;
    #la foto es opcional; si se envia debe pasar todas las validaciones
    if ($archivo !== null && ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $destino = guardar_foto_subida($archivo, $clienteId);
        } catch (RuntimeException $e) {
            flash($e->getMessage() . " No se creo el resguardo.", "warning");
            echo "<script> window.location='resguardar.php'; </script>";
            exit();
        }
    }

    #primero se registra el resguardo; si falla se borra la foto recien guardada (sin archivos huerfanos)
    try {
        db_query(
            "INSERT INTO resguardo (cliente_id, placas, id_cajon, hora_llegada, fecha, lavado, foto) VALUES (?, ?, ?, ?, NOW(), ?, ?)",
            "isisis",
            $clienteId,
            $_SESSION['placas'],
            $_SESSION['cajon'],
            $_SESSION['horaEntrada'],
            $lavado,
            $destino
        );
    } catch (Throwable $e) {
        if ($destino !== "") {
            @unlink(dirname(__DIR__) . "/storage/" . $destino);
        }
        error_log("No se pudo crear el resguardo: " . $e->getMessage());
        flash("No se pudo crear el resguardo.", "danger");
        echo "<script> window.location='resguardar.php'; </script>";
        exit();
    }
    #se hace la actualizacion en la base de datos
    db_query("UPDATE cajon SET situacion = 'ocupado' WHERE cliente_id = ? AND id = ?", "ii", $clienteId, $_SESSION['cajon']);
    audit_log("resguardos.crear", "resguardo", null, "Resguardo creado para " . $_SESSION['placas']);
    mysqli_close($conexion);
    echo "<script> window.open('pdfresguardo.php', '_blank'); </script>";
    //header("location:pdfresguardo.php");
    //header("Location:index.php");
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
