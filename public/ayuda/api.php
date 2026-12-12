<?php
// API publica del chat de ayuda (sin login). Responde solo JSON.
define("ESTACIONAMIENTO_SIN_SESION", true);
require_once __DIR__ . "/../../conexion.php";
require_once __DIR__ . "/../../chat_lib.php";

$cliente = chat_cliente_por_slug((string) ($_GET["c"] ?? ""));
if (!$cliente) {
    chat_json(404, ["error" => "No encontrado"]);
}
$clienteId = (int) $cliente["id"];
$metodo = $_SERVER["REQUEST_METHOD"] ?? "GET";

if ($metodo === "GET") {
    // Solo lee la conversacion de la cookie de este cliente; un visitante sin cookie no recibe nada.
    $conv = chat_conversacion_visitante($clienteId, false);
    if (!$conv) {
        chat_json(200, ["conversacion" => false, "estado" => "", "mensajes" => []]);
    }

    $despues = max(0, (int) ($_GET["despues"] ?? 0));
    chat_json(200, [
        "conversacion" => true,
        "estado" => $conv["estado"],
        "mensajes" => chat_mensajes_desde((int) $conv["id"], $clienteId, $despues),
    ]);
}

if ($metodo !== "POST") {
    header("Allow: GET, POST");
    chat_json(405, ["error" => "Metodo no permitido"]);
}

$body = chat_leer_post_publico();

// Campo trampa: un humano nunca lo llena; al bot se le responde "ok" sin guardar nada.
if (isset($body["web"]) && $body["web"] !== "") {
    chat_json(200, ["ok" => true]);
}

$texto = chat_limpiar_texto(is_string($body["texto"] ?? null) ? $body["texto"] : "", CHAT_MAX_TEXTO, true);
if ($texto === null || $texto === "") {
    chat_json(422, ["error" => "Escribe un mensaje de hasta " . CHAT_MAX_TEXTO . " caracteres"]);
}

$nombre = null;
if (isset($body["nombre"]) && is_string($body["nombre"]) && trim($body["nombre"]) !== "") {
    $nombre = chat_limpiar_texto($body["nombre"], CHAT_MAX_NOMBRE, false);
    if ($nombre === null) {
        chat_json(422, ["error" => "El nombre admite hasta " . CHAT_MAX_NOMBRE . " caracteres"]);
    }
}

$conv = chat_conversacion_visitante($clienteId, true);

if (!$conv) {
    // Conversacion nueva: maximo 5 por hora por IP y cliente.
    $ipHash = chat_ip_hash((string) ($_SERVER["REMOTE_ADDR"] ?? ""));
    $recientes = db_one(
        "SELECT COUNT(*) AS n FROM chat_conversaciones
          WHERE cliente_id = ? AND ip_hash = ? AND creado_en >= NOW() - INTERVAL 1 HOUR",
        "is",
        $clienteId,
        $ipHash
    );
    if ((int) $recientes["n"] >= CHAT_MAX_CONV_IP_HORA) {
        chat_json(429, ["error" => "Demasiadas conversaciones nuevas. Intenta mas tarde."]);
    }

    $token = bin2hex(random_bytes(32));
    db_query(
        "INSERT INTO chat_conversaciones (cliente_id, token_hash, nombre_visitante, ip_hash) VALUES (?, ?, ?, ?)",
        "isss",
        $clienteId,
        chat_token_hash($token),
        $nombre,
        $ipHash
    );
    $convId = (int) mysqli_insert_id($conexion);
    chat_set_cookie($clienteId, $token);
} else {
    $convId = (int) $conv["id"];

    // Un mensaje cada 3 segundos (las fechas tienen resolucion de 1 s, tolerancia de +-1 s) y 30 por hora por conversacion.
    $limites = db_one(
        "SELECT SUM(creado_en > NOW() - INTERVAL " . CHAT_MIN_SEGUNDOS . " SECOND) AS recientes,
                COUNT(*) AS hora
           FROM chat_mensajes
          WHERE conversacion_id = ? AND cliente_id = ? AND autor = 'visitante'
            AND creado_en >= NOW() - INTERVAL 1 HOUR",
        "ii",
        $convId,
        $clienteId
    );
    if ((int) $limites["recientes"] > 0 || (int) $limites["hora"] >= CHAT_MAX_MSG_HORA) {
        chat_json(429, ["error" => "Espera unos segundos antes de enviar otro mensaje."]);
    }
}

$id = chat_insertar_mensaje($convId, $clienteId, "visitante", null, $texto);
chat_json(200, ["ok" => true, "id" => $id]);
