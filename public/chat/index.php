<?php
// Bandeja del chat de ayuda para el personal.
require_once __DIR__ . "/../../conexion.php";
require_once __DIR__ . "/../../chat_lib.php";
require_permission("chat.atender");

// El administrador general ve cualquier cliente, solo en lectura; el resto, solo el suyo.
$soloLectura = is_general_admin();
$clientes = [];
if ($soloLectura) {
    $clientes = db_all("SELECT id, nombre, slug FROM clientes ORDER BY nombre");
    $clienteId = (int) ($_GET["cliente"] ?? 0);
    $ids = array_column($clientes, "id");
    if (!in_array((string) $clienteId, array_map("strval", $ids), true)) {
        $clienteId = $clientes ? (int) $clientes[0]["id"] : 0;
    }
} else {
    $clienteId = (int) (current_client_id() ?? 0);
}
$cliente = $clienteId ? db_one("SELECT id, nombre, slug FROM clientes WHERE id = ?", "i", $clienteId) : null;
if (!$cliente) {
    http_response_code(404);
    exit("Cliente no encontrado");
}
$esquema = chat_es_https() ? "https" : "http";
$enlace = $esquema . "://" . ($_SERVER["HTTP_HOST"] ?? "") . dirname(dirname($_SERVER["SCRIPT_NAME"] ?? "/chat/index.php")) . "/ayuda.php?c=" . rawurlencode($cliente["slug"]);
$enlace = str_replace("//ayuda.php", "/ayuda.php", $enlace);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat de ayuda</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.5.3/dist/css/bootstrap.min.css" integrity="sha384-TX8t27EcRE3e/ihU7zmQxVncDAy5uIKz4rEkgIXeMed4M0jlfIDPvg6uqKI2xXr2" crossorigin="anonymous">
    <link rel="stylesheet" href="../assets/app.css">
</head>
<body class="parking-app">
    <nav class="navbar navbar-dark parking-navbar justify-content-between">
        <span class="navbar-brand text-white">Chat de ayuda - <?php echo h($cliente["nombre"]); ?></span>
        <a class="btn btn-outline-light" href="../index.php">Regresar</a>
    </nav>
    <div class="container-fluid p-3">
        <?php if ($soloLectura) { ?>
            <form method="GET" action="index.php" class="form-inline mb-3">
                <label class="mr-2 me-2" for="cliente">Cliente</label>
                <select class="form-control form-select w-auto" name="cliente" id="cliente" onchange="this.form.submit()">
                    <?php foreach ($clientes as $c) { ?>
                        <option value="<?php echo (int) $c["id"]; ?>" <?php echo (int) $c["id"] === $clienteId ? "selected" : ""; ?>><?php echo h($c["nombre"]); ?></option>
                    <?php } ?>
                </select>
                <span class="ml-2 ms-2 text-muted">Solo lectura</span>
            </form>
        <?php } ?>
        <p class="text-muted small">Enlace de ayuda para los clientes finales: <code><?php echo h($enlace); ?></code></p>
        <div id="chat-personal" class="row"
             data-api="api.php"
             data-csrf="<?php echo h(csrf_token()); ?>"
             data-cliente="<?php echo (int) $clienteId; ?>"
             data-lectura="<?php echo $soloLectura ? "1" : "0"; ?>">
            <div class="col-md-4 mb-3">
                <div class="card parking-card">
                    <div class="card-body">
                        <h5>Conversaciones</h5>
                        <div id="bandeja" class="list-group"></div>
                    </div>
                </div>
            </div>
            <div class="col-md-8 mb-3">
                <div class="card parking-card">
                    <div class="card-body">
                        <h5 id="titulo-conv">Selecciona una conversacion</h5>
                        <div id="mensajes" class="mb-3" style="max-height: 50vh; overflow-y: auto;"></div>
                        <div id="aviso" class="text-muted small mb-2"></div>
                        <?php if (!$soloLectura) { ?>
                            <form id="form-responder" style="display:none;">
                                <div class="form-group mb-3">
                                    <textarea class="form-control" id="respuesta" rows="3" maxlength="1000" required></textarea>
                                </div>
                                <button class="btn btn-parking" type="submit">Responder</button>
                                <button class="btn btn-outline-danger" type="button" id="cerrar">Cerrar conversacion</button>
                            </form>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="../assets/chat_personal.js"></script>
</body>
</html>
