<?php
#session_start();
require __DIR__ . '/../conexion.php';
require_permission("resguardos.cobrar");
$clienteId = active_client_id();
#el cobro se calcula aqui, con datos de la base y la hora del servidor, antes de mostrar cualquier pantalla
if (isset($_POST['agregar'])) {
    verify_csrf();
    $placas = clean_plate($_POST['placas'] ?? '');
    $error = "";
    $res = null;
    $pago = 0;
    $horaSalida = date("H:i:s");
    try {
        mysqli_begin_transaction($conexion);
        #resguardo abierto de esas placas (si ya se cobro, ya no existe y no se cobra dos veces)
        $res = db_one(
            "SELECT r.*, v.marca, v.modelo, v.color, v.tamano, v.nombredue
               FROM resguardo r
               INNER JOIN vehiculo v ON v.cliente_id = r.cliente_id AND v.placas = r.placas
              WHERE r.cliente_id = ? AND r.placas = ? AND r.hora_salida IS NULL
              FOR UPDATE",
            "is",
            $clienteId,
            $placas
        );
        if (!$res) {
            $error = "No hay un resguardo abierto para esas placas (quiza ya se cobro).";
            mysqli_rollback($conexion);
        } else {
            #horas de estancia desde la llegada (fecha + hora), cada hora iniciada se cobra, minimo una
            $llegada = strtotime(substr($res['fecha'], 0, 10) . ' ' . $res['hora_llegada']);
            $segundos = max(0, time() - $llegada);
            $horas = max(1, (int) ceil($segundos / 3600));
            #tarifa por hora segun el tamano del auto y 30 si se lavo
            $pago = $horas * ($res['tamano'] === 'Chico' ? 12 : 18) + ((int) $res['lavado'] === 1 ? 30 : 0);
            db_query("UPDATE resguardo SET hora_salida = ?, pago = ? WHERE id = ? AND cliente_id = ? AND hora_salida IS NULL", "sdii", $horaSalida, $pago, (int) $res['id'], $clienteId);
            #el cajon se libera solo si no queda otro resguardo abierto en el
            db_query(
                "UPDATE cajon SET situacion = 'disponible'
                  WHERE cliente_id = ? AND id = ?
                    AND NOT EXISTS (SELECT 1 FROM resguardo WHERE cliente_id = ? AND id_cajon = ? AND hora_salida IS NULL)",
                "iiii",
                $clienteId,
                (int) $res['id_cajon'],
                $clienteId,
                (int) $res['id_cajon']
            );
            mysqli_commit($conexion);
        }
    } catch (Throwable $e) {
        mysqli_rollback($conexion);
        error_log("No se pudo cobrar el resguardo: " . $e->getMessage());
        $error = "No se pudo cobrar el resguardo.";
    }
    if ($error !== "") {
        flash($error, "warning");
        header("Location: pagar.php");
        exit();
    }
    #datos para el recibo (generarpdf.php)
    $_SESSION['id'] = $res['id'];
    unset($_SESSION['idresguardo']);
    $_SESSION['marca'] = $res['marca'];
    $_SESSION['modelo'] = $res['modelo'];
    $_SESSION['placas'] = $res['placas'];
    $_SESSION['color'] = $res['color'];
    $_SESSION['tamano'] = $res['tamano'];
    $_SESSION['nombredue'] = $res['nombredue'];
    $_SESSION['cajon'] = $res['id_cajon'];
    $_SESSION['horaEntrada'] = $res['hora_llegada'];
    $_SESSION['hora_salida'] = $horaSalida;
    $_SESSION['lavado'] = $res['lavado'];
    $_SESSION['pago'] = $pago;
    audit_log("resguardos.cobrar", "resguardo", (int) $res['id'], "Cobro de $" . $pago . " (" . $res['placas'] . ", cajon " . $res['id_cajon'] . ")");
    mysqli_close($conexion);
    #se abre una nueva ventana para poder generar el pdf
    echo "<script> window.open('generarpdf.php', '_blank'); </script>";
    #se dirige al index
    echo "<script> window.location='index.php'; </script>";
    exit();
}
#sin una placa verificada antes en pagar.php no hay nada que cobrar
if (empty($_SESSION['idresguardo'])) {
    header("Location: pagar.php");
    exit();
}
?>

<html lang="es">

<!-- cabecera de la pagina web -->
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- titulo de la pagina-->
    <title>Sacar Vehiculo</title>
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/app.css">

    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white" href="?">Sacar Vehiculo</a>
    </nav>
</head>

<!-- cuerpo de la pagina-->
<body class="parking-app">

    <div class="container p-4">
            <!-- div donde esta el formulario que al inicio no es visible -->
            <div id="formulario2">
            <!-- formulario que verifica que exista el registro primeramente -->
                <form action="pagaradd.php" method="POST">
                    <?php echo csrf_field(); ?>
                    <div class="row">
                        <div class="col-lg-6 col-sm-12 mb-3">
                            placas:<input type="text" name="placas" id="placas" class="form-control" value="<?php echo h($_SESSION['placas'] ?? '');?>" readonly>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            id cajon:
                            <?php
                            if ($_SESSION['cajon'] != null) {
                                #se carga el cajon donde se encuentra
                                echo '<input type="text" name="id_cajon" id="id_cajon" class="form-control" value="' . h($_SESSION['cajon']) . '" readonly>';
                            }
                            ?>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            fecha:<input type="text" name="fecha" class="form-control" value="<?php date_default_timezone_set('America/Monterrey');
                                                                                                echo date("d-m-Y"); ?>" readonly>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            hora llegada:<input type="text" name="hora_llegada" id="hora_llegada" class="form-control" value="<?php echo h($_SESSION['horaEntrada'] ?? ''); ?>" readonly>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            hora salida:<input type="text" name="hora_salida" id="hora_salida" class="form-control" value="<?php echo date("H:i:s"); ?>" readonly>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            <?php if ($_SESSION['lavado'] == 0) {   ?>
                                <!-- se muestra si pago por el lavado del auto -->
                                ¿Requiere lavado de auto?:<input type="text" name="lavado" id="lavado" class="form-control" value="No" readonly>
                            <?php
                            }else{?>
                                ¿Requiere lavado de auto?:<input type="text" name="lavado" id="lavado" class="form-control" value="Si" readonly>
                            <?php
                            } ?>                            
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            <?php if ($_SESSION['foto'] != null) {   ?>
                                <!-- se muestra la fotografia -->
                                <label class="form-control" >Foto del Vehiculo:</label>
                                 <img src="foto.php?id=<?php echo (int) $_SESSION['idresguardo']; ?>" width="300" class="d-inline-block align-top" alt="" loading="lazy">
                            <?php
                            } ?>
                        </div>                        
                    </div>
                    <br><br>
                        <!-- boton enviar -->
                    <input type="submit" class="btn btn-success" name="agregar" value="Pagar Vehiculo">                    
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