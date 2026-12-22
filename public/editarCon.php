<?php
#inicia la sesion
#session_start();
#Comprobar si la variable está definida
if (isset($_POST['enviar'])) {
    #si no tiene sesion iniciada se manda a login
    require __DIR__ . '/../conexion.php';
    require_permission("vehiculos.editar");
    verify_csrf();
    #asigna el id a la variable convirtiendolo a Int
    $id = (int) $_POST['id'];
    $marca = clean_text($_POST['marca'] ?? '', 50);
    $modelo = clean_text($_POST['modelo'] ?? '', 50);
    $placas = clean_plate($_POST['placas'] ?? '');
    $color = clean_text($_POST['color'] ?? '', 30);
    $tamano = clean_tamano($_POST['tamano'] ?? 'Chico');
    $nombredue = clean_text($_POST['nombredue'] ?? '', 100);
    #vehiculo actual (de su cliente, salvo el administrador general)
    if (is_general_admin()) {
        $actual = db_one("SELECT cliente_id, placas FROM vehiculo WHERE id = ?", "i", $id);
    } else {
        $actual = db_one("SELECT cliente_id, placas FROM vehiculo WHERE id = ? AND cliente_id = ?", "ii", $id, current_client_id());
    }
    if (!$actual) {
        flash("El vehiculo no existe.", "warning");
    } elseif ($placas === '' || $marca === '' || $modelo === '' || $color === '' || $nombredue === '') {
        flash("Completa todos los datos del vehiculo (las placas solo admiten letras, numeros y guion).", "warning");
    } elseif ($placas !== $actual['placas'] && db_one("SELECT id FROM vehiculo WHERE cliente_id = ? AND placas = ? AND id <> ?", "isi", $actual['cliente_id'], $placas, $id)) {
        flash("Ya existe otro vehiculo con las placas " . $placas . ".", "warning");
    } elseif ($tamano === 'Grande' && db_one(
        "SELECT c.id FROM cajon c
          WHERE c.cliente_id = ? AND c.area = '10m2'
            AND (EXISTS (SELECT 1 FROM resguardo r WHERE r.cliente_id = c.cliente_id AND r.id_cajon = c.id AND r.placas = ? AND r.hora_salida IS NULL)
              OR EXISTS (SELECT 1 FROM reservas v WHERE v.cliente_id = c.cliente_id AND v.cajon_id = c.id AND v.placas = ? AND v.estado = 'activa'))",
        "iss",
        $actual['cliente_id'],
        $actual['placas'],
        $actual['placas']
    )) {
        flash("El vehiculo esta resguardado o reservado en un cajon de 10 m2: no puede ser Grande hasta que salga o cancele la reserva.", "warning");
    } else {
        #el vehiculo y su resguardo abierto se actualizan juntos (el resguardo se busca por placas)
        mysqli_begin_transaction($conexion);
        db_query(
            "UPDATE vehiculo SET marca = ?, modelo = ?, placas = ?, color = ?, tamano = ?, nombredue = ? WHERE id = ?",
            "ssssssi",
            $marca,
            $modelo,
            $placas,
            $color,
            $tamano,
            $nombredue,
            $id
        );
        if ($placas !== $actual['placas']) {
            db_query("UPDATE resguardo SET placas = ? WHERE cliente_id = ? AND placas = ? AND hora_salida IS NULL", "sis", $placas, $actual['cliente_id'], $actual['placas']);
            db_query("UPDATE reservas SET placas = ? WHERE cliente_id = ? AND placas = ? AND estado = 'activa'", "sis", $placas, $actual['cliente_id'], $actual['placas']);
        }
        mysqli_commit($conexion);
        audit_log("vehiculos.editar", "vehiculo", $id, "Vehiculo actualizado");
    }
    #se cierra la conexion
    mysqli_close($conexion);
    #se manda a la pagina de administrar
    header("location: adminCon.php");
} else {
    require __DIR__ . '/../conexion.php';
    require_permission("vehiculos.editar");
    #se recibe el id que manda el usuario, y se buscan los demas atributos
    $id = (int) $_REQUEST['id'];
    if (is_general_admin()) {
        $row = db_one("SELECT * FROM vehiculo WHERE id = ?", "i", $id);
    } else {
        $row = db_one("SELECT * FROM vehiculo WHERE id = ? AND cliente_id = ?", "ii", $id, current_client_id());
    }
    if (!$row) {
        header("location: adminCon.php");
        exit();
    }
    #se asignan atributos
    $id = $row['id'];;
    $marca = $row['marca'];
    $modelo = $row['modelo'];
    $placas = $row['placas'];
    $color = $row['color'];
    $tamano = $row['tamano'];
    $nombredue = $row['nombredue'];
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
    <title>Editar Conductor</title>
    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white" href="?">Editar Conductor</a>
    </nav>
</head>

<!-- cuerpo de la pagina-->
<body class="parking-app">
    <div class="container p-4">
        <center>
            <h2>Editar Conductor</h2>
            <!-- imagen -->
            <div>
                <img src="img/logo.png" width="100" class="d-inline-block align-top" alt="" loading="lazy">
            </div> <br>
            <div class="card parking-card col-lg-6 col-md-8 mx-auto">
                <div class="card-body p-4">
                <!-- formulario que contiene los datos que previamente se sacaron de la base de datos -->
                <form action="editarCon.php" method="POST">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <input type="hidden" name="id" id="id" value="<?php echo h((int) $id); ?>">
                        <label for="usuario">Marca</label><br>
                        <input class="form-control" type="text" name="marca" id="marca" value="<?php echo h($marca); ?>" placeholder="Marca del Automovil" required>
                    </div>
                    <div class="mb-3">
                        <label for="usuario">Modelo</label><br>
                        <input class="form-control" type="text" name="modelo" id="modelo" value="<?php echo h($modelo); ?>" placeholder="Modelo del Automovil" required>
                    </div>
                    <div class="mb-3">
                        <label for="usuario">Placas</label><br>
                        <input class="form-control" type="text" name="placas" id="placas" value="<?php echo h($placas); ?>" placeholder="Placas del Automovil" required>
                    </div>
                    <div class="mb-3">
                        <label for="usuario">Color</label><br>
                        <input class="form-control" type="text" name="color" id="color" value="<?php echo h($color); ?>" placeholder="Color del Automovil" required>
                    </div>
                    <!-- segun el tamaño que trae la base de datos es el que se selecciona -->
                    <div class="mb-3">
                        <label for="usuario">Tamaño</label><br>
                        <select class="form-control" name="tamano" id="tamano" required>
                            <option value="Chico" <?php if ($tamano =="Chico") {
                                                        echo "selected";
                                                    } ?>>Chico</option>
                            <option value="Grande" <?php if ($tamano =="Grande") {
                                                        echo "selected";
                                                    } ?>>Grande</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="usuario">Nombre del dueño</label><br>
                        <input class="form-control" type="text" name="nombredue" id="nombredue" value="<?php echo h($nombredue); ?>" placeholder="Dueño del Automovil" required>
                    </div>
                    <!-- boton regresar -->
                    <div class="mb-3">
                        <a class="btn btn-outline-secondary" href="adminCon.php">Regresar</a>
                        <!-- boton enviar -->
                        <button class="btn btn-parking" name="enviar" id="enviar" type="submit">Editar Conductor</button>
                    </div>
                </form>
                </div>
            </div>
        </center>
    </div>
</body>

</html>
