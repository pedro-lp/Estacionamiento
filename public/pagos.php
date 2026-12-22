<?php
// Historial de cobros del cliente activo, con enlace para reimprimir el ticket.
require __DIR__ . '/../conexion.php';
require_permission("resguardos.cobrar");
$clienteId = active_client_id();
$pagos = db_all(
    "SELECT p.id, p.folio, p.creado_en, p.importe, r.placas
       FROM pagos p
       INNER JOIN resguardo r ON r.id = p.resguardo_id AND r.cliente_id = p.cliente_id
      WHERE p.cliente_id = ?
      ORDER BY p.folio DESC
      LIMIT 200",
    "i",
    $clienteId
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historial de cobros</title>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/app.css">
    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white" href="?">Historial de cobros</a>
    </nav>
</head>
<body class="parking-app">
    <div class="container p-4">
        <a class="btn btn-warning mb-3" href="index.php">regresar</a>
        <p>Ultimos <?php echo count($pagos); ?> cobros (maximo 200).</p>
        <table class="table table-parking">
            <thead class="table-dark text-center">
                <tr><th>Folio</th><th>Fecha</th><th>Placas</th><th>Total</th><th>Ticket</th></tr>
            </thead>
            <tbody>
                <?php foreach ($pagos as $p) { ?>
                    <tr class="text-center">
                        <td><?php echo h($p['folio']); ?></td>
                        <td><?php echo h(date('d/m/Y H:i', strtotime($p['creado_en']))); ?></td>
                        <td><?php echo h($p['placas']); ?></td>
                        <td>$<?php echo h(number_format((float) $p['importe'], 2)); ?></td>
                        <td><a href="ticket.php?pago=<?php echo (int) $p['id']; ?>">Reimprimir</a></td>
                    </tr>
                <?php } ?>
                <?php if (!$pagos) { ?>
                    <tr><td colspan="5" class="text-center">Todavia no hay cobros registrados.</td></tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</body>
</html>
