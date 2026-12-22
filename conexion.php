<?php
// Toda la app opera en hora de Monterrey (horarios de usuarios, llegada, salida y cortes de caja).
date_default_timezone_set("America/Monterrey");
// Cabeceras de seguridad basicas (sin CSP: hay scripts en linea, ver docs/DESPLIEGUE.md).
if (PHP_SAPI !== "cli" && !headers_sent()) {
    header("X-Frame-Options: DENY");
    header("X-Content-Type-Options: nosniff");
    header("Referrer-Policy: same-origin");
    // Sistema interno con datos privados: ningun buscador debe indexarlo.
    header("X-Robots-Tag: noindex, nofollow");
}

// Las paginas publicas (chat de ayuda) definen esta constante para no abrir sesion.
if (!defined("ESTACIONAMIENTO_SIN_SESION") && session_status() === PHP_SESSION_NONE) {
    $esHttps = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
        || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https");
    ini_set("session.use_strict_mode", "1");
    ini_set("session.use_only_cookies", "1");
    ini_set("session.use_trans_sid", "0");
    // Con HTTPS la cookie lleva prefijo __Host- (sin Domain, Path=/, Secure).
    if ($esHttps) {
        session_name("__Host-PHPSESSID");
    }
    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => $esHttps,
        "httponly" => true,
        "samesite" => "Lax",
    ]);
    session_start();
    // Expira la sesion tras 30 minutos de inactividad.
    if (isset($_SESSION["ultimo"]) && time() - (int) $_SESSION["ultimo"] > 1800) {
        session_unset();
        session_destroy();
        session_start();
    }
    // El polling del chat del personal define la constante para no renovar la marca de actividad.
    if (!defined("ESTACIONAMIENTO_NO_RENOVAR_SESION")) {
        $_SESSION["ultimo"] = time();
    }
}

// Dependencias de Composer (FPDF). vendor/ no se versiona: se instala con composer install.
$autoloadPath = __DIR__ . "/vendor/autoload.php";
if (is_file($autoloadPath)) {
    require_once $autoloadPath;
}

$localConfig = [];
$localConfigPath = __DIR__ . "/config.local.php";
if (is_file($localConfigPath)) {
    $localConfig = require $localConfigPath;
}

$host     = getenv("DB_HOST") ?: ($localConfig["DB_HOST"] ?? "localhost");
$db       = getenv("DB_NAME") ?: ($localConfig["DB_NAME"] ?? "estacionamiento_dev");
$user     = getenv("DB_USER") ?: ($localConfig["DB_USER"] ?? "root");
$password = getenv("DB_PASSWORD") ?: ($localConfig["DB_PASSWORD"] ?? "");

$conexion = mysqli_connect($host, $user, $password, $db);

if (!$conexion) {
    die("Error de conexión: " . mysqli_connect_error());
}

mysqli_set_charset($conexion, "utf8mb4");

if (!defined('ESTACIONAMIENTO_HELPERS_LOADED')) {
define('ESTACIONAMIENTO_HELPERS_LOADED', true);

// Lee un valor de configuracion: variable de entorno o config.local.php.
function config_value(string $key, $default = null)
{
    global $localConfig;

    $env = getenv($key);
    if ($env !== false && $env !== "") {
        return $env;
    }

    return $localConfig[$key] ?? $default;
}

function db_query(string $sql, string $types = "", ...$params)
{
    global $conexion;

    $stmt = mysqli_prepare($conexion, $sql);
    if (!$stmt) {
        throw new RuntimeException("Error preparando consulta: " . mysqli_error($conexion));
    }

    if ($types !== "") {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    if (!mysqli_stmt_execute($stmt)) {
        throw new RuntimeException("Error ejecutando consulta: " . mysqli_stmt_error($stmt));
    }

    return $stmt;
}

function db_result(string $sql, string $types = "", ...$params)
{
    $stmt = db_query($sql, $types, ...$params);
    return mysqli_stmt_get_result($stmt);
}

function db_one(string $sql, string $types = "", ...$params): ?array
{
    $result = db_result($sql, $types, ...$params);
    $row = mysqli_fetch_assoc($result);
    return $row ?: null;
}

function db_all(string $sql, string $types = "", ...$params): array
{
    $result = db_result($sql, $types, ...$params);
    return mysqli_fetch_all($result, MYSQLI_ASSOC);
}

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

function clean_text(string $value, int $maxLength = 100): string
{
    $value = trim($value);
    $value = preg_replace('/\s+/', ' ', $value);
    return substr($value, 0, $maxLength);
}

function clean_plate(string $value): string
{
    $value = strtoupper(clean_text($value, 20));
    return preg_replace('/[^A-Z0-9-]/', '', $value);
}

function clean_role($value): int
{
    $role = (int) $value;
    $exists = db_one("SELECT rol_id, es_admin_general FROM roles WHERE rol_id = ? AND activo = 1", "i", $role);
    // Solo el administrador general puede asignar roles de administrador general.
    if ($exists && (int) $exists["es_admin_general"] === 1 && !is_general_admin()) {
        return lowest_role_id();
    }
    return $exists ? $role : lowest_role_id();
}

// true si el cambio dejaria al sistema sin ningun administrador general activo (el usuario $id sigue siendo uno solo si conserva rol y estado).
function dejaria_sin_admin_general(int $id, bool $seguiraSiendoAdmin): bool
{
    if ($seguiraSiendoAdmin) {
        return false;
    }
    $otros = db_one(
        "SELECT COUNT(*) AS n FROM usuarios u INNER JOIN roles r ON r.rol_id = u.rol_id
          WHERE r.es_admin_general = 1 AND u.activo = 1 AND r.activo = 1 AND u.id <> ?",
        "i",
        $id
    );
    return (int) ($otros["n"] ?? 0) === 0;
}

// Rol activo no administrador con menos permisos: el que reciben las cuentas nuevas por omision.
function lowest_role_id(): int
{
    $row = db_one(
        "SELECT r.rol_id
           FROM roles r
          WHERE r.activo = 1 AND r.es_admin_general = 0
          ORDER BY (SELECT COUNT(*) FROM rol_permisos rp WHERE rp.rol_id = r.rol_id) ASC, r.rol_id DESC
          LIMIT 1"
    );
    return $row ? (int) $row["rol_id"] : 4;
}

// Convierte texto UTF-8 a la codificacion que espera FPDF.
function pdf_text($value): string
{
    $out = @iconv("UTF-8", "windows-1252//TRANSLIT", (string) $value);
    return $out === false ? "" : $out;
}

function clean_tamano(string $value): string
{
    return $value === 'Grande' ? 'Grande' : 'Chico';
}

function clean_cajon_id($value): int
{
    $id = (int) $value;
    return ($id >= 1 && $id <= 24) ? $id : 0;
}

// Minutos que dura una reserva antes de expirar (configurable por ahora aqui).
define('RESERVA_MINUTOS', 30);

// Vehiculo grande no cabe en cajon de 10 m2; chico va en cualquiera.
function cajon_compatible(string $tamano, string $area): bool
{
    return !($tamano === 'Grande' && $area === '10m2');
}

// Marca como expiradas las reservas vencidas del cliente y libera el cajon si sigue 'reservado' sin resguardo abierto.
function expirar_reservas(int $clienteId): void
{
    global $conexion;
    try {
        mysqli_begin_transaction($conexion);
        $ahora = date('Y-m-d H:i:s');
        $vencidas = db_all("SELECT id, cajon_id FROM reservas WHERE cliente_id = ? AND estado = 'activa' AND expira_en < ? FOR UPDATE", "is", $clienteId, $ahora);
        foreach ($vencidas as $r) {
            db_query("UPDATE reservas SET estado = 'expirada' WHERE id = ? AND estado = 'activa'", "i", (int) $r['id']);
            db_query(
                "UPDATE cajon SET situacion = 'disponible'
                  WHERE cliente_id = ? AND id = ? AND situacion = 'reservado'
                    AND NOT EXISTS (SELECT 1 FROM resguardo WHERE cliente_id = ? AND id_cajon = ? AND hora_salida IS NULL)",
                "iiii",
                $clienteId,
                (int) $r['cajon_id'],
                $clienteId,
                (int) $r['cajon_id']
            );
        }
        mysqli_commit($conexion);
    } catch (Throwable $e) {
        mysqli_rollback($conexion);
        error_log("No se pudieron expirar las reservas: " . $e->getMessage());
    }
}

function clean_datetime_local(string $value): string
{
    $date = DateTime::createFromFormat('Y-m-d\TH:i', $value);
    return $date ? $date->format('Y-m-d H:i:s') : date('Y-m-d H:i:s');
}

// Rango de fechas de los reportes: vacio = hoy completo; si vienen al reves se acomodan; el fin incluye el ultimo minuto.
function rango_reporte(string $inicio, string $fin): array
{
    $ini = DateTime::createFromFormat('Y-m-d\TH:i', $inicio) ?: new DateTime(date('Y-m-d 00:00:00'));
    $fi = DateTime::createFromFormat('Y-m-d\TH:i', $fin) ?: new DateTime(date('Y-m-d 23:59:59'));
    if ($ini > $fi) {
        $tmp = $ini;
        $ini = $fi;
        $fi = $tmp;
    }
    if ($fi->format('s') === '00' && DateTime::createFromFormat('Y-m-d\TH:i', $fin)) {
        $fi->setTime((int) $fi->format('H'), (int) $fi->format('i'), 59);
    }
    return [$ini->format('Y-m-d H:i:s'), $fi->format('Y-m-d H:i:s')];
}

function flash(string $message, string $type = "info"): void
{
    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $type;
}

function csrf_token(): string
{
    if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
    }

    return $_SESSION["csrf_token"];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf(?string $token = null): void
{
    $token = $token ?? ($_POST["csrf_token"] ?? "");
    if (!hash_equals($_SESSION["csrf_token"] ?? "", (string) $token)) {
        http_response_code(419);
        exit("Sesion invalida. Regresa e intenta de nuevo.");
    }
}

function user_is_within_schedule(?string $inicio, ?string $fin): bool
{
    if (!$inicio || !$fin) {
        return true;
    }

    $now = date("H:i:s");
    if ($inicio <= $fin) {
        return $now >= $inicio && $now <= $fin;
    }

    return $now >= $inicio || $now <= $fin;
}

function set_login_session(array $user): void
{
    // Evita fijacion de sesion y entrega un token CSRF nuevo al entrar.
    session_regenerate_id(true);
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
    $_SESSION["usuario_id"] = (int) $user["id"];
    $_SESSION["usuario"] = $user["Usuario"];
    $_SESSION["rol"] = (int) $user["rol_id"];
    $_SESSION["rol_nombre"] = $user["rol_nombre"] ?? "Usuario";
    $_SESSION["cliente_id"] = isset($user["cliente_id"]) ? (int) $user["cliente_id"] : null;
    $_SESSION["cliente_nombre"] = $user["cliente_nombre"] ?? "General";
    $_SESSION["admin_general"] = (int) ($user["es_admin_general"] ?? 0);
    $_SESSION["horario_inicio"] = $user["horario_inicio"] ?? null;
    $_SESSION["horario_fin"] = $user["horario_fin"] ?? null;
    $_SESSION["permissions"] = load_permissions((int) $user["rol_id"]);
}

function load_permissions(int $rolId): array
{
    $rows = db_all(
        "SELECT p.clave
           FROM rol_permisos rp
           INNER JOIN permisos p ON p.id = rp.permiso_id
          WHERE rp.rol_id = ?",
        "i",
        $rolId
    );

    return array_column($rows, "clave");
}

function current_user_id(): ?int
{
    return isset($_SESSION["usuario_id"]) ? (int) $_SESSION["usuario_id"] : null;
}

function current_client_id(): ?int
{
    return isset($_SESSION["cliente_id"]) ? (int) $_SESSION["cliente_id"] : null;
}

function active_client_id(): int
{
    if (is_general_admin() && isset($_GET["cliente_id"])) {
        $clienteId = (int) $_GET["cliente_id"];
        $cliente = db_one("SELECT id, nombre FROM clientes WHERE id = ? AND activo = 1", "i", $clienteId);
        if ($cliente) {
            $_SESSION["cliente_id"] = (int) $cliente["id"];
            $_SESSION["cliente_nombre"] = $cliente["nombre"];
        }
    }

    $actual = current_client_id();
    if ($actual) {
        return $actual;
    }
    // Un usuario sin cliente no puede caer en el cliente 1; solo el admin general usa uno por omision.
    if (!is_general_admin()) {
        http_response_code(403);
        exit("Tu cuenta no tiene un cliente asignado.");
    }
    // Por omision, el primer cliente activo (el 1 puede estar desactivado).
    $primero = db_one("SELECT id, nombre FROM clientes WHERE activo = 1 ORDER BY id LIMIT 1");
    if ($primero) {
        $_SESSION["cliente_id"] = (int) $primero["id"];
        $_SESSION["cliente_nombre"] = $primero["nombre"];
        return (int) $primero["id"];
    }
    return 1;
}

// Tipo de alerta Bootstrap permitido para los mensajes flash.
function alert_type($type): string
{
    $type = (string) $type;
    return in_array($type, ["success", "info", "warning", "danger"], true) ? $type : "info";
}

// Ids de roles de administrador general (un usuario de cliente no debe verlos ni editarlos).
function sql_roles_admin_general(): string
{
    return "(SELECT rol_id FROM roles WHERE es_admin_general = 1)";
}

function is_general_admin(): bool
{
    return !empty($_SESSION["admin_general"]);
}

function can(string $permission): bool
{
    if (is_general_admin()) {
        return true;
    }

    return in_array($permission, $_SESSION["permissions"] ?? [], true);
}

function require_permission(string $permission): void
{
    require_login();

    if (!user_is_within_schedule($_SESSION["horario_inicio"] ?? null, $_SESSION["horario_fin"] ?? null)) {
        audit_log("access.denied", "sesion", current_user_id(), "Acceso fuera de horario");
        session_unset();
        session_destroy();
        header("Location: login.php?error=horario");
        exit();
    }

    if (!can($permission)) {
        http_response_code(403);
        exit("No tienes permiso para acceder a esta seccion.");
    }
}

function tenant_clause(string $column = "cliente_id", string $prefix = " WHERE "): string
{
    if (is_general_admin()) {
        return "";
    }

    return $prefix . $column . " = ?";
}

function tenant_types(string $types = ""): string
{
    return is_general_admin() ? $types : $types . "i";
}

function tenant_params(array $params = []): array
{
    if (!is_general_admin()) {
        $params[] = current_client_id() ?? 0;
    }

    return $params;
}

function tenant_query(string $sql, string $types = "", array $params = [])
{
    return db_query($sql, tenant_types($types), ...tenant_params($params));
}

function tenant_result(string $sql, string $types = "", array $params = [])
{
    $stmt = tenant_query($sql, $types, $params);
    return mysqli_stmt_get_result($stmt);
}

function tenant_one(string $sql, string $types = "", array $params = []): ?array
{
    $result = tenant_result($sql, $types, $params);
    $row = mysqli_fetch_assoc($result);
    return $row ?: null;
}

function tenant_all(string $sql, string $types = "", array $params = []): array
{
    $result = tenant_result($sql, $types, $params);
    return mysqli_fetch_all($result, MYSQLI_ASSOC);
}

function audit_log(string $accion, string $entidad = "", $entidadId = null, string $descripcion = ""): void
{
    try {
        db_query(
            "INSERT INTO bitacora (cliente_id, usuario_id, accion, entidad, entidad_id, descripcion, ip, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            "iississs",
            current_client_id(),
            current_user_id(),
            $accion,
            $entidad,
            $entidadId !== null ? (int) $entidadId : null,
            clean_text($descripcion, 255),
            $_SERVER["REMOTE_ADDR"] ?? "",
            substr($_SERVER["HTTP_USER_AGENT"] ?? "", 0, 255)
        );
    } catch (Throwable $e) {
        error_log("No se pudo escribir bitacora: " . $e->getMessage());
    }
}

// Guarda el hash de la clave. Si la columna aun es corta (falta la migracion password_255) no se rompe el login.
function save_password_hash(int $userId, string $clave): void
{
    try {
        db_query("UPDATE usuarios SET password = ? WHERE id = ?", "si", password_hash($clave, PASSWORD_DEFAULT), $userId);
    } catch (Throwable $e) {
        error_log("No se pudo actualizar el hash de la clave: " . $e->getMessage());
    }
}

function authenticate_user(string $usuario, string $clave): ?array
{
    $user = db_one(
        "SELECT u.*, r.nombre AS rol_nombre, r.es_admin_general, c.nombre AS cliente_nombre
           FROM usuarios u
           INNER JOIN roles r ON r.rol_id = u.rol_id
           LEFT JOIN clientes c ON c.id = u.cliente_id
          WHERE u.Usuario = ? AND u.activo = 1 AND r.activo = 1
            AND (r.es_admin_general = 1 OR c.activo = 1)",
        "s",
        $usuario
    );

    if (!$user) {
        return null;
    }

    if (!user_is_within_schedule($user["horario_inicio"] ?? null, $user["horario_fin"] ?? null)) {
        return null;
    }

    $storedPassword = (string) $user['password'];
    $info = password_get_info($storedPassword);

    // Valor reconocido como hash: solo se acepta con password_verify, nunca el hash como clave.
    if (!empty($info["algo"])) {
        if (!password_verify($clave, $storedPassword)) {
            return null;
        }
        if (password_needs_rehash($storedPassword, PASSWORD_DEFAULT)) {
            save_password_hash((int) $user["id"], $clave);
        }
        return $user;
    }

    // Compatibilidad temporal con cuentas antiguas guardadas en texto plano.
    if ($storedPassword !== "" && hash_equals($storedPassword, $clave)) {
        save_password_hash((int) $user["id"], $clave);
        return $user;
    }

    return null;
}

// Vuelve a leer usuario, rol, cliente y permisos desde la base en cada pagina protegida.
// Devuelve false si la cuenta o el rol ya no estan activos.
function refrescar_sesion_usuario(): bool
{
    static $listo = false;
    if ($listo) {
        return true;
    }

    $user = db_one(
        "SELECT u.id, u.Usuario, u.rol_id, u.cliente_id, u.horario_inicio, u.horario_fin, r.nombre AS rol_nombre, r.es_admin_general
           FROM usuarios u
           INNER JOIN roles r ON r.rol_id = u.rol_id
           LEFT JOIN clientes c ON c.id = u.cliente_id
          WHERE u.id = ? AND u.activo = 1 AND r.activo = 1
            AND (r.es_admin_general = 1 OR c.activo = 1)",
        "i",
        (int) ($_SESSION["usuario_id"] ?? 0)
    );
    if (!$user) {
        return false;
    }

    $_SESSION["usuario"] = $user["Usuario"];
    $_SESSION["rol"] = (int) $user["rol_id"];
    $_SESSION["rol_nombre"] = $user["rol_nombre"];
    $_SESSION["admin_general"] = (int) $user["es_admin_general"];
    $_SESSION["horario_inicio"] = $user["horario_inicio"];
    $_SESSION["horario_fin"] = $user["horario_fin"];
    // El admin general cambia de cliente con el selector; el resto queda fijo al de su cuenta.
    if (!(int) $user["es_admin_general"]) {
        $_SESSION["cliente_id"] = $user["cliente_id"] !== null ? (int) $user["cliente_id"] : null;
    } elseif (!empty($_SESSION["cliente_id"])) {
        // Si el cliente elegido se desactivo, se suelta para volver al primer cliente activo.
        $activo = db_one("SELECT id FROM clientes WHERE id = ? AND activo = 1", "i", (int) $_SESSION["cliente_id"]);
        if (!$activo) {
            unset($_SESSION["cliente_id"]);
            $_SESSION["cliente_nombre"] = "General";
        }
    }
    $_SESSION["permissions"] = load_permissions((int) $user["rol_id"]);
    $listo = true;
    return true;
}

function require_login(): void
{
    if (!isset($_SESSION['usuario'], $_SESSION['rol'], $_SESSION["usuario_id"])) {
        header("Location: login.php");
        exit();
    }

    if (!refrescar_sesion_usuario()) {
        session_unset();
        session_destroy();
        header("Location: login.php");
        exit();
    }
}

// HMAC de la IP con APP_SECRET (nunca se guarda la IP en claro). Vacio si no hay secreto.
function login_ip_hash(): string
{
    $secret = (string) config_value("APP_SECRET", "");
    if ($secret === "" || $secret === "cambia-este-valor") {
        return "";
    }
    return hash_hmac("sha256", (string) ($_SERVER["REMOTE_ADDR"] ?? ""), $secret);
}

// true si hay 5 o mas fallos en los ultimos 15 minutos para esta IP y usuario.
function login_bloqueado(string $usuario): bool
{
    $ip = login_ip_hash();
    if ($ip === "") {
        error_log("Login: APP_SECRET no configurado, sin limite de intentos");
        return false;
    }
    try {
        $row = db_one(
            "SELECT COUNT(*) AS n FROM login_intentos WHERE ip_hash = ? AND usuario = ? AND creado_en > (NOW() - INTERVAL 15 MINUTE)",
            "ss",
            $ip,
            strtolower($usuario)
        );
        return $row && (int) $row["n"] >= 5;
    } catch (Throwable $e) {
        error_log("Login: tabla login_intentos no disponible: " . $e->getMessage());
        return false;
    }
}

function login_registrar_fallo(string $usuario): void
{
    $ip = login_ip_hash();
    if ($ip === "") {
        return;
    }
    try {
        db_query("INSERT INTO login_intentos (ip_hash, usuario, creado_en) VALUES (?, ?, NOW())", "ss", $ip, strtolower($usuario));
        db_query("DELETE FROM login_intentos WHERE creado_en < (NOW() - INTERVAL 1 DAY)");
    } catch (Throwable $e) {
        error_log("Login: no se pudo registrar el intento: " . $e->getMessage());
    }
}

function login_limpiar_fallos(string $usuario): void
{
    $ip = login_ip_hash();
    if ($ip === "") {
        return;
    }
    try {
        db_query("DELETE FROM login_intentos WHERE ip_hash = ? AND usuario = ?", "ss", $ip, strtolower($usuario));
    } catch (Throwable $e) {
        error_log("Login: no se pudo limpiar intentos: " . $e->getMessage());
    }
}

// Valida y guarda una foto subida en storage/fotos/<cliente_id>/ (fuera de public/).
// Devuelve la ruta relativa "fotos/<cliente_id>/<nombre>" o lanza RuntimeException con el motivo.
function guardar_foto_subida(array $archivo, int $clienteId): string
{
    $mapa = ["image/jpeg" => "jpg", "image/png" => "png", "image/gif" => "gif"];
    $tmp = (string) ($archivo["tmp_name"] ?? "");

    $error = $archivo["error"] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException("La foto pesa mas de 5 MB.");
    }
    if ($error !== UPLOAD_ERR_OK || $tmp === "" || !is_uploaded_file($tmp)) {
        throw new RuntimeException("No se pudo recibir la foto.");
    }
    if ((int) ($archivo["size"] ?? 0) > 5 * 1024 * 1024 || filesize($tmp) > 5 * 1024 * 1024) {
        throw new RuntimeException("La foto pesa mas de 5 MB.");
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmp);
    $info = @getimagesize($tmp);
    if (!isset($mapa[$mime]) || $info === false || ($info["mime"] ?? "") !== $mime) {
        throw new RuntimeException("La foto debe ser una imagen JPG, PNG o GIF valida.");
    }

    $dir = __DIR__ . "/storage/fotos/" . $clienteId;
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException("No se pudo guardar la foto.");
    }
    @chmod($dir, 0750);

    $nombre = bin2hex(random_bytes(16)) . "." . $mapa[$mime];
    if (!move_uploaded_file($tmp, $dir . "/" . $nombre)) {
        throw new RuntimeException("No se pudo guardar la foto.");
    }
    chmod($dir . "/" . $nombre, 0640);

    return "fotos/" . $clienteId . "/" . $nombre;
}
}
?>
