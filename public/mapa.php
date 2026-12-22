<?php
// Mapa del terreno: sube la imagen del cliente y coloca los cajones encima (solo quien configura cajones).
require __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../mapa_lib.php';
require_permission("cajones.editar");
$clienteId = active_client_id();

// Respuesta JSON del guardado de la distribucion.
function mapa_responder(int $codigo, array $datos): void
{
    http_response_code($codigo);
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit();
}

// Guardar la distribucion: JSON { csrf_token, cajones: [{id, x, y, w, h, etiqueta, tamano}] } con valores de 0 a 1.
if (($_GET['accion'] ?? '') === 'guardar') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        mapa_responder(405, ["ok" => false, "error" => "Metodo no permitido."]);
    }
    $datos = json_decode((string) file_get_contents("php://input"), true);
    if (!is_array($datos)) {
        mapa_responder(400, ["ok" => false, "error" => "El cuerpo no es JSON valido."]);
    }
    $token = is_string($datos['csrf_token'] ?? null) ? $datos['csrf_token'] : "";
    if (!hash_equals($_SESSION["csrf_token"] ?? "", $token)) {
        mapa_responder(419, ["ok" => false, "error" => "Sesion invalida. Recarga la pagina e intenta de nuevo."]);
    }
    $mapa = mapa_activo($clienteId);
    if (!$mapa) {
        mapa_responder(409, ["ok" => false, "error" => "Primero sube la imagen del terreno."]);
    }
    try {
        $lista = mapa_validar_cajones($datos['cajones'] ?? null, $clienteId);
    } catch (RuntimeException $e) {
        mapa_responder(422, ["ok" => false, "error" => $e->getMessage()]);
    }
    try {
        mysqli_begin_transaction($conexion);
        // Los cajones que ya no estan en la lista salen del mapa (no se borra ningun cajon).
        db_query("UPDATE cajon SET mapa_x = NULL, mapa_y = NULL, mapa_w = NULL, mapa_h = NULL, etiqueta = NULL, tamano = NULL WHERE cliente_id = ?", "i", $clienteId);
        foreach ($lista as $c) {
            db_query(
                "UPDATE cajon SET mapa_x = ?, mapa_y = ?, mapa_w = ?, mapa_h = ?, etiqueta = ?, tamano = ? WHERE cliente_id = ? AND id = ?",
                "ssssssii",
                number_format($c['x'], 4, '.', ''),
                number_format($c['y'], 4, '.', ''),
                number_format($c['w'], 4, '.', ''),
                number_format($c['h'], 4, '.', ''),
                $c['etiqueta'],
                $c['tamano'],
                $clienteId,
                $c['id']
            );
        }
        mysqli_commit($conexion);
    } catch (Throwable $e) {
        mysqli_rollback($conexion);
        error_log("No se pudo guardar el mapa: " . $e->getMessage());
        mapa_responder(500, ["ok" => false, "error" => "No se pudo guardar el mapa."]);
    }
    audit_log("mapa.guardar", "terreno_mapas", (int) $mapa['id'], count($lista) . " cajones colocados en el mapa");
    mapa_responder(200, ["ok" => true, "guardados" => count($lista)]);
}

// Subir una imagen nueva (reemplaza a la activa; la anterior queda inactiva en storage).
if (isset($_POST['accion']) && $_POST['accion'] === 'subir') {
    verify_csrf();
    try {
        $img = mapa_guardar_imagen($_FILES['imagen'] ?? [], $clienteId);
        try {
            mysqli_begin_transaction($conexion);
            db_query("UPDATE terreno_mapas SET activo = 0 WHERE cliente_id = ?", "i", $clienteId);
            db_query(
                "INSERT INTO terreno_mapas (cliente_id, archivo, ancho_px, alto_px, activo, subido_por) VALUES (?, ?, ?, ?, 1, ?)",
                "isiii",
                $clienteId,
                $img['archivo'],
                $img['ancho'],
                $img['alto'],
                current_user_id()
            );
            $nuevoId = (int) mysqli_insert_id($conexion);
            mysqli_commit($conexion);
        } catch (Throwable $e) {
            mysqli_rollback($conexion);
            @unlink(dirname(__DIR__) . "/storage/" . $img['archivo']);
            error_log("No se pudo registrar el mapa: " . $e->getMessage());
            throw new RuntimeException("No se pudo guardar la imagen.");
        }
        audit_log("mapa.subir", "terreno_mapas", $nuevoId, "Imagen del terreno subida (" . $img['ancho'] . "x" . $img['alto'] . ")");
        flash("Imagen del terreno guardada. Coloca los cajones y pulsa Guardar.", "success");
    } catch (RuntimeException $e) {
        flash($e->getMessage() . " No se cambio el mapa.", "warning");
    }
    header("Location: mapa.php");
    exit();
}

$mapa = mapa_activo($clienteId);
$colocados = $mapa ? mapa_cajones_colocados($clienteId) : [];
$todos = array_map(function ($f) {
    return (int) $f['id'];
}, db_all("SELECT id FROM cajon WHERE cliente_id = ? ORDER BY id", "i", $clienteId));
$inicial = [];
foreach ($colocados as $c) {
    $inicial[] = [
        "id" => (int) $c['id'],
        "x" => (float) $c['mapa_x'],
        "y" => (float) $c['mapa_y'],
        "w" => (float) $c['mapa_w'],
        "h" => (float) $c['mapa_h'],
        "etiqueta" => (string) $c['etiqueta'],
        "tamano" => $c['tamano'],
    ];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mapa del terreno</title>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/app.css">
    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <a class="navbar-brand text-white" href="?">Mapa del terreno</a>
    </nav>
</head>
<body class="parking-app">
    <div class="container p-4">
        <?php if (isset($_SESSION['message'])) { ?>
            <div class="alert alert-<?php echo h(alert_type($_SESSION['message_type'] ?? '')); ?>"><?php echo h($_SESSION['message']); ?></div>
        <?php unset($_SESSION['message'], $_SESSION['message_type']); } ?>

        <form method="POST" action="mapa.php" enctype="multipart/form-data" class="row g-2 align-items-end mb-4">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="accion" value="subir">
            <div class="col-md-8">
                <label for="imagen">Imagen del terreno (JPG o PNG, maximo 5 MB y 4000 x 4000 px)</label>
                <input class="form-control" type="file" name="imagen" id="imagen" accept="image/png, image/jpeg" required>
            </div>
            <div class="col-md-4">
                <button class="btn btn-accent" type="submit"><?php echo $mapa ? "Reemplazar imagen" : "Subir imagen"; ?></button>
            </div>
        </form>

        <?php if ($mapa) { ?>
            <div id="mapa-editor" data-guardar="mapa.php?accion=guardar" data-csrf="<?php echo h(csrf_token()); ?>"
                 data-cajones="<?php echo h(json_encode($inicial)); ?>" data-todos="<?php echo h(json_encode($todos)); ?>">
                <div class="row g-2 align-items-end mb-3">
                    <div class="col-auto">
                        <label for="mapa-agregar-id">Cajon</label>
                        <select class="form-select" id="mapa-agregar-id"></select>
                    </div>
                    <div class="col-auto"><button type="button" class="btn btn-outline-primary" id="mapa-agregar">Agregar al mapa</button></div>
                    <div class="col-auto">
                        <label for="mapa-etiqueta">Etiqueta</label>
                        <input class="form-control" type="text" id="mapa-etiqueta" maxlength="10" disabled>
                    </div>
                    <div class="col-auto">
                        <label for="mapa-tamano">Tamano</label>
                        <select class="form-select" id="mapa-tamano" disabled>
                            <option value="">Sin indicar</option>
                            <option value="chico">Chico</option>
                            <option value="grande">Grande</option>
                        </select>
                    </div>
                    <div class="col-auto"><button type="button" class="btn btn-outline-danger" id="mapa-quitar" disabled>Quitar del mapa</button></div>
                    <div class="col-auto"><button type="button" class="btn btn-success" id="mapa-guardar">Guardar</button></div>
                </div>
                <div id="mapa-estado" class="small mb-2" role="status"></div>
                <div class="mapa-lienzo" id="mapa-lienzo" style="aspect-ratio: <?php echo (int) $mapa['ancho_px']; ?> / <?php echo (int) $mapa['alto_px']; ?>">
                    <img src="terreno.php?id=<?php echo (int) $mapa['id']; ?>" alt="Mapa del terreno" draggable="false">
                </div>
                <div class="small text-muted mt-1">Arrastra un recuadro para moverlo y la esquina inferior derecha para cambiar su tamano. Con un recuadro elegido, las flechas lo mueven.</div>
            </div>
            <script src="assets/mapa_editor.js"></script>
        <?php } else { ?>
            <div class="alert alert-info">Este cliente aun no tiene mapa. Sube la imagen de su terreno para colocar los cajones.</div>
        <?php } ?>
        <a class="btn btn-outline-secondary mt-3" href="index.php">Regresar</a>
    </div>
</body>
</html>
