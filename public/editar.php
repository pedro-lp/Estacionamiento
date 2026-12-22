<?php
#header('Cache-Control: no cache'); //no cache
#session_cache_limiter('private_no_expire'); // works#session_start();
#session_start();
#se incluye la conexion
require __DIR__ . '/../conexion.php';
require_permission("cajones.editar");
#se asignan variables
$id = clean_cajon_id($_GET['id'] ?? 0);
#se hace un select
$mostrar = db_one("SELECT * FROM cajon WHERE cliente_id = ? AND id = ?", "ii", active_client_id(), $id);
#verifica que no este vacio
if ($mostrar != null) {
    #se asignan variables
    $area = $mostrar['area'];
    $situacion = $mostrar['situacion'];
    $_SESSION['area'] = $area;
    $_SESSION['situacion'] = $situacion;
} else {
    #imprime mensaje de error
    http_response_code(404);
    exit("no se encontro el id");
}
?>

<html lang="es">
<!-- cabecera de la paguina web -->
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Cajon</title>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/app.css">
    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white" href="?id=<?php echo (int) $id; ?>">Editar Cajon</a>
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
            <!-- Formulario de la pagina que debe ser rellenado con los nuevos datos-->
            <form action="index.php" method="POST">
                <?php echo csrf_field(); ?>
                <div class="mb-3">
                    ID:<input type="text" value="<?php echo (int) $id; ?>" class="form-control" disabled>
                    <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
                </div>
                <!-- select de area -->
                <div class="mb-3">
                    <label class="input-group-text" for="area">Area: </label>
                    <select name="area" id="area" class="form-select">
                        <option value="<?php echo h(chop($area)); ?>"><?php echo h(chop($area)); ?></option>
                        <?php if (chop($area) == "10m2") { ?>
                            <option value="15m2">15m2</option>
                        <?php  } else if (chop($area) == "15m2") { ?>
                            <option value="10m2">10m2</option>
                        <?php  } ?>
                    </select>
                </div>
                <!-- select de situacion -->
                <div class="mb-3">
                    <label class="input-group-text" for="situacion">Situacion: </label>
                    <select name="situacion" id="situacion" class="form-select">
                        <option value="<?php echo h(chop($situacion)); ?>"><?php echo h(chop($situacion)); ?></option>
                        <?php foreach (['disponible', 'ocupado'] as $otra) {
                            if ($otra !== chop($situacion)) { ?>
                            <option value="<?php echo $otra; ?>"><?php echo $otra; ?></option>
                        <?php }
                        } ?>
                    </select>
                </div>
                <?php if (db_one("SELECT id FROM reservas WHERE cliente_id = ? AND cajon_id = ? AND estado = 'activa'", "ii", active_client_id(), $id)) { ?>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="cancelar_reserva" value="1" id="cancelar_reserva">
                        <label class="form-check-label" for="cancelar_reserva">Cancelar la reserva activa de este cajon</label>
                    </div>
                <?php } ?>
                <!-- boton enviar -->
                <input type="submit" class="btn btn-success" name="add" value="Guardar cajon">
                <!-- boton regresar -->
                <a class="btn btn-warning" href="index.php">regresar</a>
            </form>
        </div>
    </div>
</body>

</html>
<?php

?>
