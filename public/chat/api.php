<?php
// API del chat para el personal (con login y permiso chat.atender). Responde solo JSON.
// Las peticiones GET son polling: no renuevan la inactividad de la sesion (el permiso se sigue validando).
if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "GET") {
    define("ESTACIONAMIENTO_NO_RENOVAR_SESION", true);
}
require_once __DIR__ . "/../../conexion.php";
require_once __DIR__ . "/../../chat_lib.php";

chat_personal_requerir();
list($clienteId, $soloLectura) = chat_personal_cliente();
$metodo = $_SERVER["REQUEST_METHOD"] ?? "GET";

// Busca la conversacion por id Y cliente; si no pertenece al cliente responde 404.
function chat_conversacion_personal(int $id, int $clienteId): array
{
    $conv = db_one(
        "SELECT c.id, c.nombre_visitante, " . chat_sql_estado("c") . " AS estado
           FROM chat_conversaciones c
          WHERE c.id = ? AND c.cliente_id = ?",
        "ii",
        $id,
        $clienteId
    );
    if (!$conv) {
        chat_json(404, ["error" => "Conversacion no encontrada"]);
    }

    return $conv;
}

if ($metodo === "GET") {
    $accion = (string) ($_GET["accion"] ?? "");

    if ($accion === "bandeja") {
        $rows = db_all(
            "SELECT c.id, c.nombre_visitante, " . chat_sql_estado("c") . " AS estado, c.ultimo_mensaje_en,
                    (SELECT m.autor FROM chat_mensajes m WHERE m.conversacion_id = c.id AND m.cliente_id = c.cliente_id
                      ORDER BY m.id DESC LIMIT 1) AS ultimo_autor,
                    (SELECT LEFT(m.texto, 80) FROM chat_mensajes m WHERE m.conversacion_id = c.id AND m.cliente_id = c.cliente_id
                      ORDER BY m.id DESC LIMIT 1) AS vista_previa
               FROM chat_conversaciones c
              WHERE c.cliente_id = ?
              ORDER BY (c.estado = 'cerrada') ASC, c.ultimo_mensaje_en DESC
              LIMIT 100",
            "i",
            $clienteId
        );
        chat_json(200, ["solo_lectura" => $soloLectura, "conversaciones" => $rows]);
    }

    if ($accion === "mensajes") {
        $conv = chat_conversacion_personal((int) ($_GET["conversacion_id"] ?? 0), $clienteId);
        $despues = max(0, (int) ($_GET["despues"] ?? 0));
        chat_json(200, [
            "estado" => $conv["estado"],
            "nombre" => $conv["nombre_visitante"],
            "mensajes" => chat_mensajes_desde((int) $conv["id"], $clienteId, $despues, true),
        ]);
    }

    chat_json(400, ["error" => "Accion invalida"]);
}

if ($metodo !== "POST") {
    header("Allow: GET, POST");
    chat_json(405, ["error" => "Metodo no permitido"]);
}

// Responder o cerrar: solo personal del cliente (el administrador general es de solo lectura), con CSRF.
if ($soloLectura) {
    chat_json(403, ["error" => "Solo lectura"]);
}
verify_csrf();

$accion = (string) ($_POST["accion"] ?? "");
$conv = chat_conversacion_personal((int) ($_POST["conversacion_id"] ?? 0), $clienteId);

if ($accion === "responder") {
    if ($conv["estado"] !== "abierta") {
        chat_json(409, ["error" => "La conversacion esta cerrada"]);
    }
    $texto = chat_limpiar_texto((string) ($_POST["texto"] ?? ""), CHAT_MAX_TEXTO, true);
    if ($texto === null || $texto === "") {
        chat_json(422, ["error" => "Escribe un mensaje de hasta " . CHAT_MAX_TEXTO . " caracteres"]);
    }

    $id = chat_insertar_mensaje((int) $conv["id"], $clienteId, "personal", current_user_id(), $texto);
    audit_log("chat.responder", "chat_conversaciones", (int) $conv["id"], "Respuesta en chat de ayuda");
    chat_json(200, ["ok" => true, "id" => $id]);
}

if ($accion === "cerrar") {
    db_query(
        "UPDATE chat_conversaciones SET estado = 'cerrada' WHERE id = ? AND cliente_id = ?",
        "ii",
        (int) $conv["id"],
        $clienteId
    );
    audit_log("chat.cerrar", "chat_conversaciones", (int) $conv["id"], "Conversacion de chat cerrada");
    chat_json(200, ["ok" => true]);
}

chat_json(400, ["error" => "Accion invalida"]);
