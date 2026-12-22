<?php
#header('Cache-Control: no cache'); //no cache
#session_cache_limiter('private_no_expire'); // works
//session_cache_limiter('public'); // works too
#session_start();
#se incluiye la conexion
require __DIR__ . '/../conexion.php';
require_permission("vehiculos.crear");

if (isset($_POST['agregar'])) {
    verify_csrf();
    $marca = clean_text($_POST['marca'] ?? '', 50);
    $modelo = clean_text($_POST['modelo'] ?? '', 50);
    $placas = clean_plate($_POST['placas'] ?? '');
    $color = clean_text($_POST['color'] ?? '', 30);
    $tamano = clean_tamano($_POST['tamano'] ?? 'Chico');
    $nombredue = clean_text($_POST['nombredue'] ?? '', 100);

    $clienteVehiculo = active_client_id();
    if ($placas === '' || $marca === '' || $modelo === '' || $color === '' || $nombredue === '') {
        flash("Completa todos los datos del vehiculo (las placas solo admiten letras, numeros y guion).", "warning");
    } elseif (db_one("SELECT id FROM vehiculo WHERE cliente_id = ? AND placas = ?", "is", $clienteVehiculo, $placas)) {
        flash("Ya existe un vehiculo con las placas " . $placas . ".", "warning");
    } else {
        db_query(
            "INSERT INTO vehiculo (cliente_id, marca, modelo, placas, color, tamano, nombredue) VALUES (?, ?, ?, ?, ?, ?, ?)",
            "issssss",
            $clienteVehiculo,
            $marca,
            $modelo,
            $placas,
            $color,
            $tamano,
            $nombredue
        );
        audit_log("vehiculos.crear", "vehiculo", (int) mysqli_insert_id($conexion), "Vehiculo registrado: " . $placas);
        header("location:index.php");
        exit();
    }
}
?>
<html lang="es">

<!-- cabecera de la pagina web -->
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- titulo de la pagina-->
    <title>Registrar Vehiculo</title>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/app.css">



    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white" href="?">Registrar Vehiculo</a>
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
            <!-- formulario de registro-->
            <form action="regvehiculo.php" method="POST" class="card parking-card p-4">
                <?php echo csrf_field(); ?>
                <div class="row">
                    <div class="col-lg-6 col-sm-12 mb-3">
                        <!-- se obtiene el id a partir del ultimo registro que se tiene en la base de datos -->
                        ID:<input type="text" name="id" class="form-control" value="<?php
                                                                                    // El id es global (no por cliente): se muestra el siguiente de la tabla.
                                                                                    $mostrar = db_one("SELECT AUTO_INCREMENT AS siguiente FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehiculo'");
                                                                                    echo (int) ($mostrar['siguiente'] ?? 1);
                                                                                    ?>" disabled>
                    </div>
                    <div class="col-lg-6 col-sm-12 mb-3">
                        Nombre del Dueño:<input type="text" name="nombredue" class="form-control" required>
                    </div>
                    <div class="col-lg-6 col-sm-12 mb-3">
                        Marca:<input type="text" name="marca" class="form-control" required>
                    </div>
                    <div class="col-lg-6 col-sm-12 mb-3">
                        Modelo:<input type="text" name="modelo" class="form-control" required>
                    </div>
                    <div class="col-lg-6 col-sm-12 mb-3">
                        Placas:<input type="text" name="placas" class="form-control" required>
                    </div>
                    <div class="col-lg-6 col-sm-12 mb-3">
                        Color:<input type="text" name="color" class="form-control" required>
                    </div>

                    <div class="col-lg-6 col-sm-12 input-group mb-3">
                        <label class="input-group-text" for="tamano">Seleccionar tamano: </label>
                        <select name="tamano" id="tamano" class="form-select">
                            <option value="Chico">Chico</option>
                            <option value="Grande">Grande</option>
                        </select>
                    </div>
                </div>
                <br><br>
                <div align="center">
                        <!-- boton enviar -->
                    <a class="btn btn-outline-secondary" href="index.php">Regresar</a>
                    <input type="submit" class="btn btn-parking" name="agregar" value="Agregar Vehiculo">
                </div>
            </form>
        </div>
</body>

</html>
