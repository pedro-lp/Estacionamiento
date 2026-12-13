<?php
// Sirve la foto de un resguardo solo con sesion y permiso, y solo del cliente activo.
require __DIR__ . '/../conexion.php';
require_permission("resguardos.cobrar");
$clienteId = active_client_id();
$id = (int) ($_GET['id'] ?? 0);

$row = db_one("SELECT foto FROM resguardo WHERE id = ? AND cliente_id = ?", "ii", $id, $clienteId);
$foto = (string) ($row['foto'] ?? '');
if (!$row || $foto === '') {
    http_response_code(404);
    exit("No encontrada");
}

$ruta = null;
if (preg_match('#^fotos/(\d+)/([a-f0-9]{32}\.(?:jpg|png|gif))$#', $foto, $m) && (int) $m[1] === $clienteId) {
    // Ruta nueva: fuera de public/.
    $ruta = dirname(__DIR__) . "/storage/fotos/" . $m[1] . "/" . $m[2];
} elseif (preg_match('#^img/([A-Za-z0-9._-]+)$#', $foto, $m)) {
    // Ruta vieja (img/<nombre>) que sigue en public/img.
    $ruta = __DIR__ . "/img/" . $m[1];
}

if ($ruta === null || !is_file($ruta)) {
    http_response_code(404);
    exit("No encontrada");
}

// Solo se entregan imagenes reales, sea cual sea la extension guardada.
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($ruta);
if (!in_array($mime, ["image/jpeg", "image/png", "image/gif"], true)) {
    http_response_code(403);
    exit("Tipo no permitido");
}

header("Content-Type: " . $mime);
header("Content-Length: " . filesize($ruta));
header("Cache-Control: private, max-age=300");
readfile($ruta);
