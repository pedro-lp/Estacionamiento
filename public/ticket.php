<?php
// Ticket de cobro imprimible (80 mm por omision, 58 mm con ?ancho=58). Solo HTML y CSS de impresion.
require __DIR__ . '/../conexion.php';
require_permission("resguardos.cobrar");
$clienteId = active_client_id();
$pagoId = (int) ($_GET['pago'] ?? 0);
// Solo pagos del cliente activo: uno de otro cliente responde igual que uno inexistente.
$t = $pagoId > 0 ? db_one(
    "SELECT p.*, c.nombre AS cliente_nombre, r.placas, r.id_cajon, r.fecha AS entrada_fecha, r.hora_llegada,
            v.tamano, u.Usuario AS cajero
       FROM pagos p
       INNER JOIN clientes c ON c.id = p.cliente_id
       INNER JOIN resguardo r ON r.id = p.resguardo_id AND r.cliente_id = p.cliente_id
       LEFT JOIN vehiculo v ON v.cliente_id = r.cliente_id AND v.placas = r.placas
       LEFT JOIN usuarios u ON u.id = p.usuario_id
      WHERE p.id = ? AND p.cliente_id = ?",
    "ii",
    $pagoId,
    $clienteId
) : null;
if (!$t) {
    http_response_code(404);
    exit("Ticket no encontrado");
}
$ancho = (($_GET['ancho'] ?? '') === '58') ? 58 : 80;
$entrada = strtotime(substr($t['entrada_fecha'], 0, 10) . ' ' . $t['hora_llegada']);
$salida = strtotime($t['creado_en']);
$dinero = function ($v) {
    return '$' . number_format((float) $v, 2);
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ticket <?php echo h($t['folio']); ?></title>
    <style>
        @page { size: <?php echo (int) $ancho; ?>mm auto; margin: 0; }
        body { font-family: monospace; font-size: 12px; margin: 0; padding: 4mm; width: <?php echo (int) $ancho; ?>mm; box-sizing: border-box; color: #000; }
        h1 { font-size: 15px; text-align: center; margin: 0 0 4px; }
        .centro { text-align: center; }
        .fila { display: flex; justify-content: space-between; gap: 6px; }
        .fila span:last-child { text-align: right; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        .total { font-size: 15px; font-weight: bold; }
        .acciones { margin-top: 10px; text-align: center; font-family: sans-serif; }
        .acciones button, .acciones a { font-size: 14px; margin: 2px; padding: 6px 10px; }
        @media print { .acciones { display: none; } body { padding: 2mm; } }
    </style>
</head>
<body class="w<?php echo (int) $ancho; ?>">
    <h1><?php echo h($t['cliente_nombre']); ?></h1>
    <div class="centro">Ticket de cobro</div>
    <hr>
    <div class="fila"><span>Folio</span><span><?php echo h($t['folio']); ?></span></div>
    <div class="fila"><span>Placas</span><span><?php echo h($t['placas']); ?></span></div>
    <div class="fila"><span>Tamano</span><span><?php echo h($t['tamano'] ?? ''); ?></span></div>
    <div class="fila"><span>Cajon</span><span><?php echo h($t['id_cajon']); ?></span></div>
    <hr>
    <div class="fila"><span>Entrada</span><span><?php echo h(date('d/m/Y H:i', $entrada)); ?></span></div>
    <div class="fila"><span>Salida</span><span><?php echo h(date('d/m/Y H:i', $salida)); ?></span></div>
    <div class="fila"><span>Detalle</span><span><?php echo h($t['desglose']); ?></span></div>
    <hr>
    <div class="fila total"><span>TOTAL</span><span><?php echo h($dinero($t['importe'])); ?></span></div>
    <div class="fila"><span>Recibido (<?php echo h($t['metodo']); ?>)</span><span><?php echo h($dinero($t['recibido'])); ?></span></div>
    <div class="fila total"><span>Cambio</span><span><?php echo h($dinero($t['cambio'])); ?></span></div>
    <hr>
    <?php if (!empty($t['cajero'])) { ?>
        <div class="centro">Atendio: <?php echo h($t['cajero']); ?></div>
    <?php } ?>
    <div class="centro">Gracias por su visita</div>
    <div class="acciones">
        <button type="button" onclick="window.print()">Imprimir ticket</button>
        <a href="ticket.php?pago=<?php echo (int) $t['id']; ?>&amp;ancho=<?php echo $ancho === 58 ? '80' : '58'; ?>">Ver en <?php echo $ancho === 58 ? '80' : '58'; ?> mm</a>
        <a href="pagar.php">Sacar otro vehiculo</a>
        <a href="index.php">Inicio</a>
    </div>
</body>
</html>
