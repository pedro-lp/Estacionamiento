<?php
// Funciones del chat de ayuda (MySQL). Cargar despues de conexion.php.

const CHAT_MAX_TEXTO = 1000;
const CHAT_MAX_NOMBRE = 60;
const CHAT_COOKIE_DIAS = 30;
const CHAT_MAX_MSG_HORA = 30;
const CHAT_MAX_CONV_IP_HORA = 5;
const CHAT_MIN_SEGUNDOS = 3;
const CHAT_INACTIVA_DIAS = 30;

function chat_json(int $codigo, array $datos): void
{
    http_response_code($codigo);
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    header("X-Content-Type-Options: nosniff");
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit();
}

function chat_secret(): string
{
    $secret = (string) config_value("APP_SECRET", "");
    if (strlen($secret) < 32 || $secret === "cambia-este-valor") {
        error_log("Chat: APP_SECRET no configurado");
        chat_json(503, ["error" => "Chat no disponible"]);
    }

    return $secret;
}

// La IP nunca se guarda en claro: solo su HMAC.
function chat_ip_hash(string $ip): string
{
    return hash_hmac("sha256", $ip, chat_secret());
}

function chat_token_hash(string $token): string
{
    return hash("sha256", $token);
}

function chat_es_https(): bool
{
    return (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
        || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https");
}

function chat_limpiar_texto(string $valor, int $max, bool $saltos): ?string
{
    if (!mb_check_encoding($valor, "UTF-8")) {
        return null;
    }

    // Quita caracteres de control (se conserva el salto de linea si se permite).
    $valor = preg_replace($saltos ? '/[^\P{Cc}\n]+/u' : '/\p{Cc}+/u', "", str_replace("\r", "", $valor));
    if ($valor === null) {
        return null;
    }

    $valor = trim($valor);
    return mb_strlen($valor, "UTF-8") > $max ? null : $valor;
}

function chat_cliente_por_slug(string $slug): ?array
{
    if (!preg_match('/^[a-z0-9-]{1,80}$/', $slug)) {
        return null;
    }

    return db_one("SELECT id, nombre, slug FROM clientes WHERE slug = ? AND activo = 1", "s", $slug);
}

function chat_cookie_nombre(int $clienteId): string
{
    return "ayuda_" . $clienteId;
}

// Token que trae el navegador para este cliente (solo si tiene el formato esperado).
function chat_token_cookie(int $clienteId): ?string
{
    $token = $_COOKIE[chat_cookie_nombre($clienteId)] ?? "";
    return (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) ? $token : null;
}

function chat_set_cookie(int $clienteId, string $token): void
{
    $ruta = rtrim(dirname($_SERVER["SCRIPT_NAME"] ?? "/ayuda/api.php"), "/\\");
    setcookie(chat_cookie_nombre($clienteId), $token, [
        "expires" => time() + CHAT_COOKIE_DIAS * 86400,
        "path" => $ruta === "" ? "/" : $ruta,
        "secure" => chat_es_https(),
        "httponly" => true,
        "samesite" => "Lax",
    ]);
}

// Conversacion del visitante: se busca siempre por token_hash Y cliente_id, nunca por un id del navegador.
function chat_conversacion_visitante(int $clienteId, bool $soloAbierta): ?array
{
    $token = chat_token_cookie($clienteId);
    if ($token === null) {
        return null;
    }

    $sql = "SELECT id, cliente_id, estado, nombre_visitante,
                   (ultimo_mensaje_en < NOW() - INTERVAL " . CHAT_INACTIVA_DIAS . " DAY) AS inactiva
              FROM chat_conversaciones
             WHERE token_hash = ? AND cliente_id = ?";
    $conv = db_one($sql, "si", chat_token_hash($token), $clienteId);
    if (!$conv) {
        return null;
    }

    // Inactiva por mas de 30 dias: se considera cerrada.
    if ((int) $conv["inactiva"] === 1) {
        $conv["estado"] = "cerrada";
    }
    if ($soloAbierta && $conv["estado"] !== "abierta") {
        return null;
    }

    return $conv;
}

function chat_mensajes_desde(int $conversacionId, int $clienteId, int $despues, bool $conUsuario = false): array
{
    $rows = db_all(
        "SELECT m.id, m.autor, m.texto, m.creado_en, u.Usuario AS usuario
           FROM chat_mensajes m
           LEFT JOIN usuarios u ON u.id = m.usuario_id
          WHERE m.conversacion_id = ? AND m.cliente_id = ? AND m.id > ?
          ORDER BY m.id ASC
          LIMIT 200",
        "iii",
        $conversacionId,
        $clienteId,
        $despues
    );

    $out = [];
    foreach ($rows as $row) {
        $item = [
            "id" => (int) $row["id"],
            "autor" => $row["autor"],
            "texto" => $row["texto"],
            "creado_en" => $row["creado_en"],
        ];
        if ($conUsuario && $row["autor"] === "personal") {
            $item["usuario"] = $row["usuario"];
        }
        $out[] = $item;
    }

    return $out;
}

// Inserta el mensaje y actualiza la actividad de la conversacion en una transaccion.
function chat_insertar_mensaje(int $conversacionId, int $clienteId, string $autor, ?int $usuarioId, string $texto): int
{
    global $conexion;

    mysqli_begin_transaction($conexion);
    try {
        db_query(
            "INSERT INTO chat_mensajes (conversacion_id, cliente_id, autor, usuario_id, texto) VALUES (?, ?, ?, ?, ?)",
            "iisis",
            $conversacionId,
            $clienteId,
            $autor,
            $usuarioId,
            $texto
        );
        $id = (int) mysqli_insert_id($conexion);
        db_query(
            "UPDATE chat_conversaciones SET ultimo_mensaje_en = NOW() WHERE id = ? AND cliente_id = ?",
            "ii",
            $conversacionId,
            $clienteId
        );
        mysqli_commit($conexion);
        return $id;
    } catch (Throwable $e) {
        mysqli_rollback($conexion);
        throw $e;
    }
}

// Proteccion de los POST publicos (sin sesion): Origin igual al host y cuerpo JSON obligatorio.
function chat_leer_post_publico(): array
{
    $origin = (string) ($_SERVER["HTTP_ORIGIN"] ?? "");
    $partes = parse_url($origin);
    $hostOrigin = "";
    if ($partes && isset($partes["scheme"], $partes["host"]) && in_array($partes["scheme"], ["http", "https"], true)) {
        $hostOrigin = strtolower($partes["host"] . (isset($partes["port"]) ? ":" . $partes["port"] : ""));
    }
    if ($hostOrigin === "" || $hostOrigin !== strtolower((string) ($_SERVER["HTTP_HOST"] ?? ""))) {
        chat_json(403, ["error" => "Origen no permitido"]);
    }

    if (stripos((string) ($_SERVER["CONTENT_TYPE"] ?? ""), "application/json") !== 0) {
        chat_json(415, ["error" => "Se requiere JSON"]);
    }

    $raw = (string) file_get_contents("php://input", false, null, 0, 8192);
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        chat_json(400, ["error" => "Cuerpo invalido"]);
    }

    return $body;
}

// Estado efectivo de una conversacion: abierta e inactiva por mas de 30 dias cuenta como cerrada.
function chat_sql_estado(string $alias = "c"): string
{
    return "IF($alias.estado = 'abierta' AND $alias.ultimo_mensaje_en < NOW() - INTERVAL " . CHAT_INACTIVA_DIAS . " DAY, 'cerrada', $alias.estado)";
}

// Acceso del personal a la API: sesion, horario y permiso chat.atender (respuestas JSON, sin redirecciones).
function chat_personal_requerir(): void
{
    if (!isset($_SESSION["usuario"], $_SESSION["rol"], $_SESSION["usuario_id"])) {
        chat_json(401, ["error" => "Sesion requerida"]);
    }
    if (!refrescar_sesion_usuario()) {
        chat_json(401, ["error" => "Sesion requerida"]);
    }
    if (!user_is_within_schedule($_SESSION["horario_inicio"] ?? null, $_SESSION["horario_fin"] ?? null) || !can("chat.atender")) {
        chat_json(403, ["error" => "Sin permiso"]);
    }
}

// Cliente cuyos chats se consultan. Un usuario normal siempre ve solo el suyo (se ignora cualquier parametro).
// El administrador general elige cliente y queda en solo lectura. Devuelve [cliente_id, solo_lectura].
function chat_personal_cliente(): array
{
    if (is_general_admin()) {
        $id = (int) ($_GET["cliente"] ?? $_POST["cliente"] ?? 0);
        if (!db_one("SELECT id FROM clientes WHERE id = ?", "i", $id)) {
            chat_json(404, ["error" => "Cliente no encontrado"]);
        }
        return [$id, true];
    }

    $id = current_client_id();
    if (!$id) {
        chat_json(403, ["error" => "Sin cliente asignado"]);
    }

    return [$id, false];
}
