<?php
//header('Cache-Control: no cache'); //no cache
//session_cache_limiter('private_no_expire'); // works
//session_cache_limiter('public'); // works too
#session_start();
require __DIR__ . '/../conexion.php';
require_permission("reportes.ver");

if (isset($_POST['agregar'])) {
    verify_csrf();
    // Fechas vacias = hoy; si vienen al reves se acomodan.
    [$_SESSION['fecInicio'], $_SESSION['fecFin']] = rango_reporte((string) ($_POST['fecInicio'] ?? ''), (string) ($_POST['fecFin'] ?? ''));
    header("location:graficas.php");
    exit();
}
?>

<html lang="es">

<!-- cabecera de la pagina web -->
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- titulo de la pagina-->
    <title>Administrar Automoviles</title>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/app.css">

    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white" href="?">Gestionar Estacionamiento</a>
    </nav>
</head>

<!-- cuerpo de la pagina-->
<body class="parking-app">
    <!-- formulario -->
    <form action="reporteFecGraf.php" method="POST">
        <?php echo csrf_field(); ?>
        <div align="center">
            <h3>historial de ocupación por cajón</h3>
            <div class="w-50">
                <div class="col-lg-6 col-sm-12 mb-3">
                    Primer dia:<input type="datetime-local" name="fecInicio" id="fecInicio" class="form-control">
                </div>
                <div class="col-lg-6 col-sm-12 mb-3">
                    Ultimo dia:<input type="datetime-local" name="fecFin" id="fecFin" class="form-control">
                </div>
                <!-- boton regresar -->
                <a class="btn btn-warning" href="index.php">regresar</a>
                <!-- boton enviar -->
                <input type="submit" class="btn btn-parking" name="agregar" value="Consultar">
            </div>
        </div>
    </form>
</body>

</html>
