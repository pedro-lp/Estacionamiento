<?php
#session_start();
require __DIR__ . '/../conexion.php';
require_permission("resguardos.cobrar");
$clienteId = active_client_id();
#horas de estancia desde la llegada (fecha + hora), cada hora iniciada se cobra, minimo una; tarifa por hora segun el tamano y 30 si se lavo
function calcular_cobro(array $res, int $ahora): array
{
    $llegada = strtotime(substr($res['fecha'], 0, 10) . ' ' . $res['hora_llegada']);
    $segundos = max(0, $ahora - $llegada);
    $horas = max(1, (int) ceil($segundos / 3600));
    $tarifa = $res['tamano'] === 'Chico' ? 12 : 18;
    $lavado = (int) $res['lavado'] === 1 ? 30 : 0;
    return ['horas' => $horas, 'tarifa' => $tarifa, 'lavado' => $lavado, 'total' => $horas * $tarifa + $lavado];
}
#monto capturado por el cajero a centavos (entero); null si no es un monto valido
function centavos_monto($texto): ?int
{
    $texto = str_replace(',', '.', trim((string) $texto));
    if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $texto)) {
        return null;
    }
    return (int) round(((float) $texto) * 100);
}
function dinero(int $centavos): string
{
    return '$' . number_format($centavos / 100, 2);
}
#el cobro se calcula aqui, con datos de la base y la hora del servidor, antes de mostrar cualquier pantalla
if (isset($_POST['agregar'])) {
    verify_csrf();
    $placas = clean_plate($_POST['placas'] ?? '');
    $resguardoId = (int) ($_POST['resguardo_id'] ?? 0);
    $recibidoCent = centavos_monto($_POST['recibido'] ?? '');
    $error = "";
    $volver = "pagar.php";
    $irTicket = 0;
    $res = null;
    $pago = 0;
    $pagoId = 0;
    $cambioCent = 0;
    $horaSalida = date("H:i:s");
    try {
        mysqli_begin_transaction($conexion);
        #resguardo del cliente activo: por id si el formulario lo trae, si no el abierto de esas placas
        $sqlRes = "SELECT r.*, v.marca, v.modelo, v.color, v.tamano, v.nombredue
               FROM resguardo r
               INNER JOIN vehiculo v ON v.cliente_id = r.cliente_id AND v.placas = r.placas
              WHERE r.cliente_id = ? AND ";
        if ($resguardoId > 0) {
            $res = db_one($sqlRes . "r.id = ? FOR UPDATE", "ii", $clienteId, $resguardoId);
        } else {
            $res = db_one($sqlRes . "r.placas = ? AND r.hora_salida IS NULL FOR UPDATE", "is", $clienteId, $placas);
        }
        if (!$res) {
            $error = "No hay un resguardo abierto para esas placas (quiza ya se cobro).";
            mysqli_rollback($conexion);
        } elseif ($res['hora_salida'] !== null) {
            #ya estaba cobrado: no se duplica el pago, se manda al ticket
            $yaPagado = db_one("SELECT id FROM pagos WHERE cliente_id = ? AND resguardo_id = ?", "ii", $clienteId, (int) $res['id']);
            if ($yaPagado) {
                $irTicket = (int) $yaPagado['id'];
            } else {
                $error = "Ese resguardo ya no esta abierto.";
            }
            mysqli_rollback($conexion);
        } else {
            $cobro = calcular_cobro($res, time());
            $pago = $cobro['total'];
            if ($recibidoCent === null) {
                $error = "Captura el monto recibido (por ejemplo 50 o 50.50).";
                $volver = "pagaradd.php";
                mysqli_rollback($conexion);
            } elseif ($recibidoCent < $pago * 100) {
                $error = "El monto recibido (" . dinero($recibidoCent) . ") es menor al total (" . dinero($pago * 100) . "). No se cobro.";
                $volver = "pagaradd.php";
                mysqli_rollback($conexion);
            } else {
                $cambioCent = $recibidoCent - $pago * 100;
                #solo un cobro gana: el UPDATE condicionado impide cobrar dos veces el mismo resguardo
                $upd = db_query("UPDATE resguardo SET hora_salida = ?, pago = ? WHERE id = ? AND cliente_id = ? AND hora_salida IS NULL", "sdii", $horaSalida, $pago, (int) $res['id'], $clienteId);
                if (mysqli_stmt_affected_rows($upd) !== 1) {
                    throw new RuntimeException("El resguardo ya estaba cobrado.");
                }
                #folio consecutivo por cliente: la fila del cliente queda bloqueada hasta el commit
                $cli = db_one("SELECT ultimo_folio FROM clientes WHERE id = ? FOR UPDATE", "i", $clienteId);
                if (!$cli) {
                    throw new RuntimeException("Cliente no encontrado.");
                }
                $folio = (int) $cli['ultimo_folio'] + 1;
                db_query("UPDATE clientes SET ultimo_folio = ? WHERE id = ?", "ii", $folio, $clienteId);
                $desglose = $cobro['horas'] . " h x $" . $cobro['tarifa'] . ($cobro['lavado'] > 0 ? " + lavado $" . $cobro['lavado'] : "");
                $ins = db_query(
                    "INSERT INTO pagos (cliente_id, resguardo_id, usuario_id, folio, metodo, importe, recibido, cambio, desglose, creado_en)
                     VALUES (?, ?, ?, ?, 'efectivo', ?, ?, ?, ?, ?)",
                    "iiiidddss",
                    $clienteId,
                    (int) $res['id'],
                    current_user_id(),
                    $folio,
                    $pago,
                    $recibidoCent / 100,
                    $cambioCent / 100,
                    $desglose,
                    date("Y-m-d H:i:s")
                );
                $pagoId = (int) mysqli_stmt_insert_id($ins);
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
        }
    } catch (Throwable $e) {
        mysqli_rollback($conexion);
        error_log("No se pudo cobrar el resguardo: " . $e->getMessage());
        $error = "No se pudo cobrar el resguardo.";
        $volver = "pagar.php";
    }
    if ($irTicket > 0) {
        unset($_SESSION['idresguardo']);
        header("Location: ticket.php?pago=" . $irTicket);
        exit();
    }
    if ($error !== "") {
        flash($error, "warning");
        header("Location: " . $volver);
        exit();
    }
    #datos para el recibo (generarpdf.php, que ya no se abre solo: el ticket lo reemplaza)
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
    audit_log("resguardos.cobrar", "resguardo", (int) $res['id'], "Cobro de $" . $pago . " (" . $res['placas'] . ", cajon " . $res['id_cajon'] . "), recibido " . dinero($recibidoCent) . ", cambio " . dinero($cambioCent));
    flash("Cobro registrado. Cambio: " . dinero($cambioCent), "success");
    mysqli_close($conexion);
    header("Location: ticket.php?pago=" . $pagoId);
    exit();
}
#sin una placa verificada antes en pagar.php no hay nada que cobrar
if (empty($_SESSION['idresguardo'])) {
    header("Location: pagar.php");
    exit();
}
#resguardo a cobrar y total que se muestra antes de confirmar
$vista = db_one(
    "SELECT r.*, v.tamano FROM resguardo r
       INNER JOIN vehiculo v ON v.cliente_id = r.cliente_id AND v.placas = r.placas
      WHERE r.id = ? AND r.cliente_id = ?",
    "ii",
    (int) $_SESSION['idresguardo'],
    $clienteId
);
if ($vista && $vista['hora_salida'] !== null) {
    $yaPagado = db_one("SELECT id FROM pagos WHERE cliente_id = ? AND resguardo_id = ?", "ii", $clienteId, (int) $vista['id']);
    unset($_SESSION['idresguardo']);
    header("Location: " . ($yaPagado ? "ticket.php?pago=" . (int) $yaPagado['id'] : "pagar.php"));
    exit();
}
if (!$vista) {
    unset($_SESSION['idresguardo']);
    header("Location: pagar.php");
    exit();
}
$cobroVista = calcular_cobro($vista, time());
?>

<html lang="es">

<!-- cabecera de la pagina web -->
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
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
            <?php if (isset($_SESSION['message'])) { ?>
                <div class="alert alert-<?= h(alert_type($_SESSION['message_type'] ?? '')); ?>" role="alert">
                    <?= h($_SESSION['message']) ?>
                </div>
            <?php unset($_SESSION['message'], $_SESSION['message_type']);
            } ?>
            <!-- div donde esta el formulario que al inicio no es visible -->
            <div id="formulario2">
            <!-- formulario que verifica que exista el registro primeramente -->
                <form action="pagaradd.php" method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="resguardo_id" value="<?php echo (int) $vista['id']; ?>">
                    <div class="row">
                        <div class="col-lg-6 col-sm-12 mb-3">
                            placas:<input type="text" name="placas" id="placas" class="form-control" value="<?php echo h($vista['placas']);?>" readonly>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            id cajon:
                            <?php
                            if ($vista['id_cajon'] != null) {
                                #se carga el cajon donde se encuentra
                                echo '<input type="text" name="id_cajon" id="id_cajon" class="form-control" value="' . h($vista['id_cajon']) . '" readonly>';
                            }
                            ?>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            fecha:<input type="text" name="fecha" class="form-control" value="<?php date_default_timezone_set('America/Monterrey');
                                                                                                echo date("d-m-Y"); ?>" readonly>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            hora llegada:<input type="text" name="hora_llegada" id="hora_llegada" class="form-control" value="<?php echo h($vista['hora_llegada']); ?>" readonly>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            hora salida:<input type="text" name="hora_salida" id="hora_salida" class="form-control" value="<?php echo date("H:i:s"); ?>" readonly>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            <?php if ((int) $vista['lavado'] === 0) {   ?>
                                <!-- se muestra si pago por el lavado del auto -->
                                ¿Requiere lavado de auto?:<input type="text" name="lavado" id="lavado" class="form-control" value="No" readonly>
                            <?php
                            }else{?>
                                ¿Requiere lavado de auto?:<input type="text" name="lavado" id="lavado" class="form-control" value="Si" readonly>
                            <?php
                            } ?>                            
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            <?php if ($vista['foto'] != null) {   ?>
                                <!-- se muestra la fotografia -->
                                <label class="form-control" >Foto del Vehiculo:</label>
                                 <img src="foto.php?id=<?php echo (int) $vista['id']; ?>" width="300" class="d-inline-block align-top" alt="" loading="lazy">
                            <?php
                            } ?>
                        </div>                        
                    </div>
                    <div class="row">
                        <div class="col-lg-6 col-sm-12 mb-3">
                            Total a cobrar (<?php echo h($cobroVista['horas']); ?> h x $<?php echo h($cobroVista['tarifa']); ?><?php echo $cobroVista['lavado'] > 0 ? ' + lavado $' . h($cobroVista['lavado']) : ''; ?>):
                            <input type="text" id="total" class="form-control fs-4 fw-bold" value="$<?php echo h(number_format($cobroVista['total'], 2)); ?>" readonly>
                        </div>
                        <div class="col-lg-6 col-sm-12 mb-3">
                            Monto recibido (efectivo):
                            <input type="text" name="recibido" id="recibido" class="form-control fs-4" inputmode="decimal" autocomplete="off" required autofocus>
                        </div>
                    </div>
                    <br><br>
                        <!-- boton enviar -->
                    <input type="submit" class="btn btn-success" name="agregar" value="Cobrar y ver ticket">                    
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