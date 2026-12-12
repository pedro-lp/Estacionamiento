<?php
// Pagina publica del chat de ayuda: ayuda.php?c=<slug del cliente>. Sin login ni sesion.
define("ESTACIONAMIENTO_SIN_SESION", true);
require_once __DIR__ . "/../conexion.php";
require_once __DIR__ . "/../chat_lib.php";

$cliente = chat_cliente_por_slug((string) ($_GET["c"] ?? ""));
if (!$cliente) {
    http_response_code(404);
    exit("Pagina no encontrada");
}
header("Cache-Control: no-store");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Ayuda - <?php echo h($cliente["nombre"]); ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.5.3/dist/css/bootstrap.min.css" integrity="sha384-TX8t27EcRE3e/ihU7zmQxVncDAy5uIKz4rEkgIXeMed4M0jlfIDPvg6uqKI2xXr2" crossorigin="anonymous">
    <link rel="stylesheet" href="assets/app.css">
</head>
<body class="parking-app">
    <nav class="navbar navbar-dark parking-navbar">
        <span class="navbar-brand text-white">Ayuda - <?php echo h($cliente["nombre"]); ?></span>
    </nav>
    <div class="container p-3" style="max-width: 640px;">
        <div class="card parking-card">
            <div class="card-body">
                <div id="chat-estado" class="text-muted small mb-2"></div>
                <div id="chat-mensajes" class="mb-3" style="max-height: 50vh; overflow-y: auto;" aria-live="polite"></div>
                <form id="chat-form" autocomplete="off"
                      data-api="ayuda/api.php?c=<?php echo h(rawurlencode($cliente["slug"])); ?>">
                    <div class="form-group mb-3" id="grupo-nombre">
                        <label for="chat-nombre">Tu nombre (opcional)</label>
                        <input class="form-control" id="chat-nombre" maxlength="60" placeholder="Como te llamamos">
                    </div>
                    <!-- campo trampa: debe quedar vacio -->
                    <div style="position:absolute; left:-9999px;" aria-hidden="true">
                        <label for="chat-web">No llenar</label>
                        <input id="chat-web" tabindex="-1" autocomplete="off">
                    </div>
                    <div class="form-group mb-3">
                        <label for="chat-texto">Mensaje</label>
                        <textarea class="form-control" id="chat-texto" rows="3" maxlength="1000" required></textarea>
                    </div>
                    <button class="btn btn-parking w-100" type="submit" id="chat-enviar">Enviar</button>
                </form>
                <p class="text-muted small mt-3 mb-0">
                    Aviso de privacidad: tu mensaje y el nombre opcional se guardan solo para atender tu solicitud y
                    solo los ve el personal de <?php echo h($cliente["nombre"]); ?>. No pedimos tu correo. Se usa una
                    cookie tecnica en este dispositivo para recordar tu conversacion (30 dias; no hay enlace para
                    continuarla en otro dispositivo). Los datos se eliminan automaticamente a los 90 dias. No escribas
                    contrasenas ni datos bancarios.
                </p>
            </div>
        </div>
    </div>
    <script src="assets/ayuda.js"></script>
</body>
</html>
