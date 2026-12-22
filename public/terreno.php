<?php
// Sirve la imagen del mapa del terreno solo con sesion y permiso, y solo la del cliente activo (activa).
require __DIR__ . '/../conexion.php';
require_permission("cajones.ver");
$clienteId = active_client_id();
$id = (int) ($_GET['id'] ?? 0);

$row = $id > 0 ? db_one("SELECT archivo FROM terreno_mapas WHERE id = ? AND cliente_id = ? AND activo = 1", "ii", $id, $clienteId) : null;
$archivo = (string) ($row['archivo'] ?? '');
if (!$row || !preg_match('#^terrenos/(\d+)/([a-f0-9]{32}\.(?:jpg|png))$#', $archivo, $m) || (int) $m[1] !== $clienteId) {
    http_response_code(404);
    exit("No encontrada");
}

$ruta = dirname(__DIR__) . "/storage/terrenos/" . $m[1] . "/" . $m[2];
if (!is_file($ruta)) {
    http_response_code(404);
    exit("No encontrada");
}

// Solo se entregan imagenes reales, sea cual sea la extension guardada.
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($ruta);
if (!in_array($mime, ["image/jpeg", "image/png"], true)) {
    http_response_code(403);
    exit("Tipo no permitido");
}

header("Content-Type: " . $mime);
header("Content-Length: " . filesize($ruta));
header("Cache-Control: private, max-age=300");
readfile($ruta);
