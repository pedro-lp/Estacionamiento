<?php
#inicia la sesion
#session_start();
require __DIR__ . '/../conexion.php';
require_permission("vehiculos.ver");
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
    <title>Administrar Conductores</title>
    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white" href="?">Administrar Conductores</a>
    </nav>
</head>
<!-- cuerpo de la pagina-->
<body class="parking-app">

    <div class="container p-4">
        <?php if (isset($_SESSION['message'])) { ?>
            <div class="alert alert-<?php echo h(alert_type($_SESSION['message_type'] ?? '')); ?>"><?php echo h($_SESSION['message']); ?></div>
        <?php unset($_SESSION['message'], $_SESSION['message_type']); } ?>
        <!-- boton registrar -->
        <div class="col">
            <?php if (can("vehiculos.crear")) { ?><a class="btn btn-accent" href="regvehiculo.php">Registrar Vehiculo</a><?php } ?>
        </div><br><br>
        <?php
        #se incluye la conexion
        #se hace un select
        $sql = "SELECT v.*, c.nombre AS cliente_nombre FROM vehiculo v LEFT JOIN clientes c ON c.id = v.cliente_id";
        $sql .= tenant_clause("v.cliente_id");
        $result = tenant_result($sql . " ORDER BY v.id");
        #se imprime la tabla
        echo "        
        <table class='table'>
        <thead class='table-dark'>
            <th scope='col' colspan='9'>Tabla General</th>
        </thead>
        <tbody>
            <th scope='col'>ID</th>
            <th scope='col'>Marca</th>
            <th scope='col'>Modelo</th>
            <th scope='col'>Placas</th>
            <th scope='col'>Color</th>
            <th scope='col'>Tamaño</th>
            <th scope='col'>Dueño</th>
            <th scope='col'>Cliente</th>
            <th scope='col'>Opciones</th>";
            #se hace un while para obtener todos los datos
        while ($row = mysqli_fetch_array($result)) {
            $id = (int) $row[0];
            echo "<tr>
			<td>" . h($row[0]) . "</td>
            <td>" . h($row['marca']) . "</td>
            <td>" . h($row['modelo']) . "</td>
            <td>" . h($row['placas']) . "</td>
            <td>" . h($row['color']) . "</td>
            <td>" . h($row['tamano']) . "</td>
            <td>" . h($row['nombredue']) . "</td>
            <td>" . h($row['cliente_nombre'] ?? '') . "</td>
            <td>";
            if (can("vehiculos.editar")) {
                echo "<a href='editarCon.php?id=$id' class='btn btn-outline-warning'>Editar</a> ";
            }
            if (can("vehiculos.eliminar")) {
                echo "<form method='POST' action='elimCon.php' class='d-inline'>" . csrf_field() . "<input type='hidden' name='id' value='$id'><button type='submit' class='btn btn-outline-danger'>Remover</button></form>";
            }
            echo "</td>
        </tr>
        <tbody>";
        }
        #se cierra la tabla
        echo "</table>";
        ?>
        <!-- boton regresar -->
        <a class="btn btn-outline-secondary" href="index.php">Regresar</a>
    </div>

</body>

</html>
