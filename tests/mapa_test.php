<?php
// Pruebas del mapa del terreno contra una base LOCAL temporal (est_mapa). No usar con datos reales.
//
// Uso (desde la raiz del repo, con MariaDB local escuchando en el socket indicado):
//   DB_SOCKET=/tmp/est_mapa.sock DB_NAME=est_mapa php tests/mapa_test.php
// El script borra y vuelve a cargar database.sql en esa base; se niega a correr si DB_NAME no es est_mapa.
// Crea archivos de prueba en storage/terrenos/ y los borra al terminar.

$dbName = getenv("DB_NAME") ?: "";
$socket = getenv("DB_SOCKET") ?: "";
if ($dbName !== "est_mapa" || $socket === "") {
    fwrite(STDERR, "Define DB_NAME=est_mapa y DB_SOCKET.\n");
    exit(2);
}
date_default_timezone_set("America/Monterrey");
$raiz = dirname(__DIR__);
$puerto = 8456;
$base = "http://127.0.0.1:$puerto/";

$db = new mysqli("localhost", "root", "", "", 0, $socket);
$db->query("DROP DATABASE IF EXISTS $dbName");
$db->query("CREATE DATABASE $dbName CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$db->select_db($dbName);
function cargar_sql($archivo)
{
    global $db;
    $db->multi_query(file_get_contents($archivo));
    do {
        if ($res = $db->store_result()) {
            $res->free();
        }
    } while ($db->more_results() && $db->next_result());
    if ($db->errno) {
        fwrite(STDERR, "Error cargando $archivo: " . $db->error . "\n");
        exit(2);
    }
}
$sqls = array_merge([$raiz . "/database.sql"], array_filter(glob($raiz . "/database/migrations/*.sql"), function ($f) {
    return substr($f, -9) !== "_down.sql";
}));
foreach ($sqls as $f) {
    cargar_sql($f);
}

// Datos de prueba: dos clientes; un cajon 30 que solo existe en el cliente 2.
$hash = password_hash("claveprueba1", PASSWORD_DEFAULT);
$db->query("UPDATE usuarios SET password = '" . $db->real_escape_string($hash) . "' WHERE Usuario = 'admin'");
$db->query("INSERT INTO clientes (id, nombre, slug) VALUES (2, 'Otro', 'otro')");
for ($i = 1; $i <= 24; $i++) {
    $db->query("INSERT INTO cajon (cliente_id, id, area) VALUES (2, $i, '10m2')");
}
$db->query("INSERT INTO cajon (cliente_id, id, area) VALUES (2, 30, '10m2')");
foreach ([["cajero1", 2, 1], ["cajero2", 2, 2], ["adminc1", 5, 1], ["adminc2", 5, 2]] as $u) {
    $db->query("INSERT INTO usuarios (Usuario, password, rol_id, cliente_id) VALUES ('$u[0]', '" . $db->real_escape_string($hash) . "', $u[1], $u[2])");
}
$db->query("INSERT INTO vehiculo (cliente_id, marca, modelo, placas, color, tamano, nombredue) VALUES (1,'M','X','AAA1','rojo','Chico','Ana')");

// Archivos de prueba.
$tmpDir = sys_get_temp_dir() . "/est_mapa_" . getmypid();
mkdir($tmpDir);
function crear_png($ruta, $w, $h)
{
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 220, 200));
    imagepng($im, $ruta);
}
crear_png("$tmpDir/ok.png", 800, 500);
$im = imagecreatetruecolor(600, 400);
imagejpeg($im, "$tmpDir/ok.jpg");
file_put_contents("$tmpDir/falso.png", "esto no es una imagen, es texto " . str_repeat("a", 500));
file_put_contents("$tmpDir/script.png", "<?php echo 'x'; ?>");
copy("$tmpDir/ok.png", "$tmpDir/pesado.png");
file_put_contents("$tmpDir/pesado.png", str_repeat("\0", 6 * 1024 * 1024), FILE_APPEND);
crear_png("$tmpDir/enorme.png", 4001, 10);
$gif = imagecreate(50, 50);
imagegif($gif, "$tmpDir/ok.gif");

putenv("DB_HOST=localhost");
putenv("DB_USER=root");
putenv("DB_PASSWORD=");
$cmd = sprintf(
    "%s -d mysqli.default_socket=%s -d upload_max_filesize=8M -d post_max_size=10M -S 127.0.0.1:%d -t %s > /tmp/est_mapa_php.log 2>&1 & echo $!",
    escapeshellarg(PHP_BINARY),
    escapeshellarg($socket),
    $puerto,
    escapeshellarg($raiz . "/public")
);
$pid = (int) trim(shell_exec($cmd));
$limpiar = function () use ($pid, $tmpDir, $raiz) {
    if ($pid > 0) {
        posix_kill($pid, 15);
    }
    foreach (glob($tmpDir . "/*") as $f) {
        unlink($f);
    }
    @rmdir($tmpDir);
    // Solo se borra lo que creo la prueba: storage/terrenos/1 y 2 (en un equipo de pruebas).
    foreach (["1", "2"] as $c) {
        foreach (glob($raiz . "/storage/terrenos/$c/*") ?: [] as $f) {
            unlink($f);
        }
        @rmdir($raiz . "/storage/terrenos/$c");
    }
    @rmdir($raiz . "/storage/terrenos");
};
register_shutdown_function($limpiar);
usleep(700000);

$fallas = 0;
$total = 0;
function ok($cond, $nombre)
{
    global $fallas, $total;
    $total++;
    if (!$cond) {
        $fallas++;
    }
    echo ($cond ? "OK    " : "FALLA ") . $nombre . "\n";
}

class Cliente
{
    public $jar;
    public $ultimo = "";
    public $codigo = 0;
    public $tipo = "";
    function __construct()
    {
        $this->jar = tempnam(sys_get_temp_dir(), "jar");
    }
    function pedir($ruta, $post = null, $json = null)
    {
        global $base;
        $ch = curl_init($base . $ruta);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_FOLLOWLOCATION => false]);
        if ($json !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
        } elseif ($post !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        }
        $this->ultimo = (string) curl_exec($ch);
        $this->codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $this->tipo = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        return $this->ultimo;
    }
    function token($ruta)
    {
        $html = $this->pedir($ruta);
        preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $html, $m);
        return $m[1] ?? "";
    }
    function enviar($rutaForm, $rutaPost, array $campos)
    {
        $campos["csrf_token"] = $this->token($rutaForm);
        return $this->pedir($rutaPost, $campos);
    }
    function login($u)
    {
        $this->enviar("login.php", "login.php", ["usuario" => $u, "clave" => "claveprueba1", "enviar" => 1]);
        return $this->codigo === 302;
    }
    // Sube una imagen a mapa.php (formulario multipart con CSRF).
    function subir($archivo, $nombre = null)
    {
        $campos = ["csrf_token" => $this->token("mapa.php"), "accion" => "subir"];
        $campos["imagen"] = new CURLFile($archivo, "application/octet-stream", $nombre ?? basename($archivo));
        return $this->pedir("mapa.php", $campos);
    }
    // Guarda la distribucion de cajones (JSON con token CSRF). $token: null = el de la sesion.
    function guardar(array $cajones, $token = null)
    {
        $t = $token ?? $this->token("mapa.php");
        $this->pedir("mapa.php?accion=guardar", null, json_encode(["csrf_token" => $t, "cajones" => $cajones]));
        return json_decode($this->ultimo, true);
    }
}

function q($sql)
{
    global $db;
    return $db->query($sql);
}
function uno($sql)
{
    $r = q($sql);
    $f = $r ? $r->fetch_row() : null;
    return $f ? $f[0] : null;
}
function cuadro($id, $x, $y, $w, $h, $extra = [])
{
    return array_merge(["id" => $id, "x" => $x, "y" => $y, "w" => $w, "h" => $h, "etiqueta" => (string) $id], $extra);
}

$c1 = new Cliente();
ok($c1->login("cajero1"), "login cajero1");
$a1 = new Cliente();
ok($a1->login("adminc1"), "login administrador del cliente 1");
$a2 = new Cliente();
ok($a2->login("adminc2"), "login administrador del cliente 2");
$c2 = new Cliente();
ok($c2->login("cajero2"), "login cajero2");
$anon = new Cliente();

// ---- Migracion ----
ok(uno("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cajon' AND COLUMN_NAME IN ('mapa_x','mapa_y','mapa_w','mapa_h','etiqueta','tamano')") == 6, "migracion: cajon tiene las 6 columnas nuevas");
ok(uno("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'terreno_mapas'") == 1, "migracion: existe la tabla terreno_mapas");

// ---- Subida de imagen ----
$c1->subir("$tmpDir/ok.png");
ok($c1->codigo === 403 && uno("SELECT COUNT(*) FROM terreno_mapas") == 0, "subir: quien no puede configurar cajones (cajero) no sube mapa");
$a1->subir("$tmpDir/falso.png");
ok(uno("SELECT COUNT(*) FROM terreno_mapas") == 0 && $a1->codigo < 500, "subir: un texto con extension .png se rechaza");
$a1->subir("$tmpDir/script.png");
ok(uno("SELECT COUNT(*) FROM terreno_mapas") == 0, "subir: un script PHP renombrado a .png se rechaza");
$a1->subir("$tmpDir/pesado.png");
ok(uno("SELECT COUNT(*) FROM terreno_mapas") == 0 && $a1->codigo < 500, "subir: una imagen de mas de 5 MB se rechaza");
$a1->subir("$tmpDir/enorme.png");
ok(uno("SELECT COUNT(*) FROM terreno_mapas") == 0 && $a1->codigo < 500, "subir: una imagen de mas de 4000 px se rechaza");
$a1->subir("$tmpDir/ok.gif");
ok(uno("SELECT COUNT(*) FROM terreno_mapas") == 0, "subir: un GIF no se acepta (solo JPG o PNG)");
$tok = $a1->token("mapa.php");
$a1->pedir("mapa.php", ["accion" => "subir", "imagen" => new CURLFile("$tmpDir/ok.png")]);
ok(uno("SELECT COUNT(*) FROM terreno_mapas") == 0 && $a1->codigo === 419, "subir: sin token CSRF se rechaza");
$a1->subir("$tmpDir/ok.png");
ok(uno("SELECT COUNT(*) FROM terreno_mapas WHERE cliente_id = 1 AND activo = 1") == 1, "subir: un PNG valido se guarda y queda activo");
$fila = q("SELECT * FROM terreno_mapas WHERE cliente_id = 1")->fetch_assoc();
ok($fila && (int) $fila["ancho_px"] === 800 && (int) $fila["alto_px"] === 500 && (int) $fila["subido_por"] > 0, "subir: guarda ancho, alto y quien lo subio");
$ruta = $fila ? $raiz . "/storage/" . $fila["archivo"] : "";
ok($fila && preg_match('#^terrenos/1/[a-f0-9]{32}\.png$#', $fila["archivo"]) && is_file($ruta), "subir: nombre aleatorio en storage/terrenos/<cliente_id>/");
ok($fila && substr(sprintf("%o", fileperms($ruta)), -4) === "0640" && substr(sprintf("%o", fileperms(dirname($ruta))), -4) === "0750", "subir: permisos 0640 en el archivo y 0750 en la carpeta");
ok(strpos(realpath($ruta) ?: "", realpath($raiz . "/public")) !== 0, "subir: el archivo queda fuera de public/");
$id1 = (int) ($fila["id"] ?? 0);
$a1->subir("$tmpDir/ok.jpg");
ok(uno("SELECT COUNT(*) FROM terreno_mapas WHERE cliente_id = 1") == 2 && uno("SELECT COUNT(*) FROM terreno_mapas WHERE cliente_id = 1 AND activo = 1") == 1, "subir: un JPG nuevo reemplaza al activo y el anterior queda inactivo");
$id1jpg = (int) uno("SELECT id FROM terreno_mapas WHERE cliente_id = 1 AND activo = 1");
$a2->subir("$tmpDir/ok.png");
$id2 = (int) uno("SELECT id FROM terreno_mapas WHERE cliente_id = 2 AND activo = 1");
ok($id2 > 0 && uno("SELECT COUNT(*) FROM terreno_mapas WHERE cliente_id = 1 AND activo = 1") == 1, "subir: el mapa del cliente 2 no toca el del cliente 1");

// ---- terreno.php ----
$anon->pedir("terreno.php?id=$id1jpg");
ok($anon->codigo === 302 && stripos($anon->ultimo, "<img") === false, "terreno.php: sin sesion redirige al login");
$c2->pedir("terreno.php?id=$id1jpg");
ok($c2->codigo === 404, "terreno.php: el mapa de otro cliente da 404");
$a2->pedir("terreno.php?id=$id1jpg");
ok($a2->codigo === 404, "terreno.php: el administrador de otro cliente tambien da 404");
$c1->pedir("terreno.php?id=$id1jpg");
ok($c1->codigo === 200 && strpos($c1->tipo, "image/jpeg") === 0 && strlen($c1->ultimo) > 100, "terreno.php: el cliente propio recibe 200 image/jpeg");
$c1->pedir("terreno.php?id=$id2");
ok($c1->codigo === 404, "terreno.php: pedir por id el mapa del cliente 2 desde el cliente 1 da 404");
$c1->pedir("terreno.php?id=999999");
ok($c1->codigo === 404, "terreno.php: un id inexistente da 404");
$c1->pedir("terreno.php");
ok($c1->codigo === 404, "terreno.php: sin id da 404");
$c1->pedir("storage/" . ($fila["archivo"] ?? "x"));
$directo1 = strpos($c1->tipo, "image") !== 0;
$c1->pedir("terrenos/" . substr($fila["archivo"] ?? "x", 9));
ok($directo1 && strpos($c1->tipo, "image") !== 0, "terreno: no hay acceso directo al archivo guardado por URL");

// El mapa activo de cada cliente.
q("UPDATE terreno_mapas SET activo = 0 WHERE cliente_id = 1");
q("UPDATE terreno_mapas SET activo = 1 WHERE id = $id1");
$c1->pedir("terreno.php?id=$id1");
ok($c1->codigo === 200 && strpos($c1->tipo, "image/png") === 0, "terreno.php: sirve la imagen PNG cuando es el mapa activo");
$c1->pedir("terreno.php?id=$id1jpg");
ok($c1->codigo === 404, "terreno.php: un mapa inactivo ya no se sirve");
q("UPDATE terreno_mapas SET activo = 0 WHERE cliente_id = 1");
q("UPDATE terreno_mapas SET activo = 1 WHERE id = $id1jpg");

// ---- Pantallas sin cajones en el mapa: se ven como antes ----
foreach (["index.php", "resguardar.php", "resguardarRes.php"] as $p) {
    $c1->pedir($p);
    ok($c1->codigo === 200 && strpos($c1->ultimo, 'id="mapa-terreno"') === false, "$p: mapa sin cajones colocados se ve como antes (sin mapa)");
}
$c1->pedir("index.php");
ok(strpos($c1->ultimo, "Estado de los Cajones") !== false, "index.php: la cuadricula actual sigue presente");
$a2->pedir("index.php");
ok(strpos($a2->ultimo, 'id="mapa-terreno"') === false, "index.php: cliente 2 con mapa sin cajones tampoco muestra mapa");
$c2->pedir("index.php");
ok(strpos($c2->ultimo, "mapa.php") === false, "index.php: quien no configura cajones no ve el enlace al editor");
$a1->pedir("index.php");
ok(strpos($a1->ultimo, "mapa.php") !== false, "index.php: quien configura cajones ve el enlace al editor");

// ---- Guardar distribucion ----
$antes = uno("SELECT COUNT(*) FROM cajon WHERE mapa_x IS NOT NULL");
$r = $c1->guardar([cuadro(1, 0.1, 0.1, 0.1, 0.1)]);
ok($c1->codigo === 403 && $antes == 0, "guardar: quien no configura cajones no puede guardar");
$r = $a1->guardar([cuadro(1, 0.1, 0.1, 0.1, 0.1)], "malo");
ok($a1->codigo === 419 && uno("SELECT COUNT(*) FROM cajon WHERE mapa_x IS NOT NULL") == 0, "guardar: token CSRF malo se rechaza");
$casos = [
    "x mayor a 1" => [cuadro(1, 1.2, 0.1, 0.1, 0.1)],
    "x negativa" => [cuadro(1, -0.1, 0.1, 0.1, 0.1)],
    "y mayor a 1" => [cuadro(1, 0.1, 1.5, 0.1, 0.1)],
    "ancho cero" => [cuadro(1, 0.1, 0.1, 0, 0.1)],
    "alto mayor a 1" => [cuadro(1, 0, 0, 0.5, 1.01)],
    "se sale por la derecha (x + ancho > 1)" => [cuadro(1, 0.95, 0.1, 0.2, 0.1)],
    "valor no numerico" => [cuadro(1, "abc", 0.1, 0.1, 0.1)],
    "etiqueta de mas de 10 caracteres" => [cuadro(1, 0.1, 0.1, 0.1, 0.1, ["etiqueta" => "12345678901"])],
    "tamano invalido" => [cuadro(1, 0.1, 0.1, 0.1, 0.1, ["tamano" => "enorme"])],
    "cajon repetido" => [cuadro(1, 0.1, 0.1, 0.1, 0.1), cuadro(1, 0.3, 0.3, 0.1, 0.1)],
    "cajon fuera de 1 a 24" => [cuadro(99, 0.1, 0.1, 0.1, 0.1)],
    "cajon de otro cliente (30 solo existe en el cliente 2)" => [cuadro(30, 0.1, 0.1, 0.1, 0.1)],
    "una lista buena con un cajon malo" => [cuadro(2, 0.1, 0.1, 0.1, 0.1), cuadro(3, 2, 0.1, 0.1, 0.1)],
];
foreach ($casos as $nombre => $lista) {
    $r = $a1->guardar($lista);
    ok($a1->codigo >= 400 && $a1->codigo < 500 && is_array($r) && empty($r["ok"]) && uno("SELECT COUNT(*) FROM cajon WHERE mapa_x IS NOT NULL") == 0, "guardar: se rechaza $nombre");
}
ok(uno("SELECT mapa_x FROM cajon WHERE cliente_id = 2 AND id = 30") === null, "guardar: el cajon 30 del cliente 2 no se toco");
$r = $a1->pedir("mapa.php?accion=guardar", null, "esto no es json");
ok($a1->codigo >= 400 && $a1->codigo < 500, "guardar: un cuerpo que no es JSON se rechaza");
$r = $a1->guardar([cuadro(1, 0.1, 0.2, 0.15, 0.1, ["tamano" => "chico"]), cuadro(2, 0.5, 0.2, 0.2, 0.3, ["etiqueta" => "A2", "tamano" => "grande"]), cuadro(3, 0.8, 0.8, 0.2, 0.2)]);
ok($a1->codigo === 200 && !empty($r["ok"]), "guardar: una distribucion valida se acepta");
ok(uno("SELECT COUNT(*) FROM cajon WHERE cliente_id = 1 AND mapa_x IS NOT NULL") == 3, "guardar: quedan 3 cajones colocados en el cliente 1");
ok(abs(uno("SELECT mapa_x FROM cajon WHERE cliente_id = 1 AND id = 1") - 0.1) < 0.00001 && uno("SELECT etiqueta FROM cajon WHERE cliente_id = 1 AND id = 2") === "A2" && uno("SELECT tamano FROM cajon WHERE cliente_id = 1 AND id = 2") === "grande", "guardar: posicion, etiqueta y tamano quedan guardados");
ok(uno("SELECT etiqueta FROM cajon WHERE cliente_id = 1 AND id = 3") === "3" && uno("SELECT tamano FROM cajon WHERE cliente_id = 1 AND id = 3") === null, "guardar: sin etiqueta usa el numero del cajon y sin tamano queda NULL");
ok(uno("SELECT COUNT(*) FROM cajon WHERE cliente_id = 2 AND mapa_x IS NOT NULL") == 0, "guardar: no cambia cajones de otro cliente");
$r = $a1->guardar([cuadro(1, 0.1, 0.2, 0.15, 0.1)]);
ok(uno("SELECT COUNT(*) FROM cajon WHERE cliente_id = 1 AND mapa_x IS NOT NULL") == 1, "guardar: los cajones que ya no estan en la lista salen del mapa");
$r = $a1->guardar([cuadro(1, 0, 0, 1, 1)]);
ok($a1->codigo === 200 && abs(uno("SELECT mapa_w FROM cajon WHERE cliente_id = 1 AND id = 1") - 1) < 0.00001, "guardar: los limites 0 y 1 exactos se aceptan");
$a1->guardar([cuadro(1, 0.1, 0.2, 0.15, 0.1, ["tamano" => "chico"]), cuadro(2, 0.5, 0.2, 0.2, 0.3, ["etiqueta" => "A<2>", "tamano" => "grande"]), cuadro(3, 0.8, 0.8, 0.2, 0.2)]);
// El cliente 2 guarda en su propio mapa su cajon 30.
$r = $a2->guardar([cuadro(30, 0.1, 0.1, 0.2, 0.2)]);
ok($a2->codigo === 200 && uno("SELECT COUNT(*) FROM cajon WHERE cliente_id = 2 AND mapa_x IS NOT NULL") == 1 && uno("SELECT COUNT(*) FROM cajon WHERE cliente_id = 1 AND mapa_x IS NOT NULL") == 3, "guardar: el cliente 2 guarda su cajon 30 sin afectar al cliente 1");
$a2->guardar([]);
ok(uno("SELECT COUNT(*) FROM bitacora WHERE accion LIKE 'mapa.%'") >= 2, "bitacora: se registran la subida y el guardado del mapa");

// ---- Pantallas con cajones en el mapa ----
q("UPDATE cajon SET situacion = 'ocupado' WHERE cliente_id = 1 AND id = 1");
q("UPDATE cajon SET situacion = 'reservado' WHERE cliente_id = 1 AND id = 2");
q("UPDATE cajon SET bloqueado = 1 WHERE cliente_id = 1 AND id = 3");
$c1->pedir("index.php");
ok($c1->codigo === 200 && strpos($c1->ultimo, 'id="mapa-terreno"') !== false && strpos($c1->ultimo, "terreno.php?id=$id1jpg") !== false, "index.php: con cajones colocados se muestra el mapa con la imagen por terreno.php");
ok(strpos($c1->ultimo, "cajon-mapa ocupado") !== false && strpos($c1->ultimo, "cajon-mapa reservado") !== false && strpos($c1->ultimo, "cajon-mapa bloqueado") !== false, "index.php: los cajones del mapa se colorean ocupado, reservado y bloqueado");
ok(strpos($c1->ultimo, "A&lt;2&gt;") !== false && strpos($c1->ultimo, "A<2>") === false, "index.php: la etiqueta se escapa");
ok(strpos($c1->ultimo, "Estado de los Cajones") !== false, "index.php: la cuadricula actual se conserva debajo del mapa");
q("UPDATE cajon SET situacion = 'disponible' WHERE cliente_id = 1 AND id = 1");
q("UPDATE cajon SET bloqueado = 0 WHERE cliente_id = 1 AND id = 3");
$c1->pedir("index.php");
ok(strpos($c1->ultimo, "cajon-mapa disponible") !== false, "index.php: un cajon libre sale como disponible");
$c1->pedir("resguardar.php");
ok($c1->codigo === 200 && strpos($c1->ultimo, 'id="mapa-terreno"') !== false && strpos($c1->ultimo, 'data-select="id_cajon"') !== false, "resguardar.php: muestra el mapa ligado al select de cajon");
ok(preg_match('/data-id="1"[^>]*data-elegible="1"/', $c1->ultimo) && preg_match('/data-id="2"[^>]*data-elegible="1"/', $c1->ultimo), "resguardar.php: cajones disponible y reservado se pueden tocar");
$c1->pedir("resguardarRes.php");
ok($c1->codigo === 200 && strpos($c1->ultimo, 'id="mapa-terreno"') !== false, "resguardarRes.php: muestra el mapa");
ok(preg_match('/data-id="1"[^>]*data-elegible="1"/', $c1->ultimo) && preg_match('/data-id="2"[^>]*data-elegible="0"/', $c1->ultimo), "resguardarRes.php: solo el cajon disponible se puede tocar (el reservado no)");
q("UPDATE cajon SET situacion = 'ocupado' WHERE cliente_id = 1 AND id = 1");
$c1->pedir("resguardar.php");
ok(preg_match('/data-id="1"[^>]*data-elegible="0"/', $c1->ultimo), "resguardar.php: un cajon ocupado no se puede tocar");
$c1->pedir("resguardarRes.php");
ok(strpos($c1->ultimo, "mapa_editor.js") === false, "resguardarRes.php: el editor no se carga en las pantallas de operacion");
$a1->pedir("mapa.php");
ok($a1->codigo === 200 && strpos($a1->ultimo, "mapa_editor.js") !== false && strpos($a1->ultimo, "terreno.php?id=$id1jpg") !== false, "mapa.php: el editor muestra la imagen y carga mapa_editor.js");
$c1->pedir("mapa.php");
ok($c1->codigo === 403, "mapa.php: el cajero no entra al editor");
$anon->pedir("mapa.php");
ok($anon->codigo === 302, "mapa.php: sin sesion redirige al login");
ok(is_file($raiz . "/public/assets/mapa_editor.js") && strpos((string) @file_get_contents($raiz . "/public/assets/mapa_editor.js"), "pointerdown") !== false, "mapa_editor.js existe y usa pointer events");

// Un cliente sin mapa ve la cuadricula de siempre.
$a2->pedir("index.php");
ok(strpos($a2->ultimo, 'id="mapa-terreno"') === false && strpos($a2->ultimo, "Estado de los Cajones") !== false, "index.php: cliente sin cajones en el mapa ve solo la cuadricula");

// ---- Reverso de la migracion ----
q("UPDATE cajon SET situacion = 'disponible'");
$antesCajones = uno("SELECT COUNT(*) FROM cajon");
cargar_sql($raiz . "/database/migrations/2027_02_mapa_terreno_down.sql");
ok(uno("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cajon' AND COLUMN_NAME IN ('mapa_x','mapa_y','mapa_w','mapa_h','etiqueta','tamano')") == 0 && uno("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'terreno_mapas'") == 0, "reverso: quita las columnas y la tabla");
ok(uno("SELECT COUNT(*) FROM cajon") == $antesCajones, "reverso: los cajones no se pierden");
cargar_sql($raiz . "/database/migrations/2027_02_mapa_terreno_down.sql");
ok(true, "reverso: se puede ejecutar dos veces sin error");
cargar_sql($raiz . "/database/migrations/2027_02_mapa_terreno.sql");
cargar_sql($raiz . "/database/migrations/2027_02_mapa_terreno.sql");
ok(uno("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cajon' AND COLUMN_NAME IN ('mapa_x','mapa_y','mapa_w','mapa_h','etiqueta','tamano')") == 6 && uno("SELECT COUNT(*) FROM cajon") == $antesCajones, "migracion: se puede aplicar dos veces y no cambia los cajones");

echo "\n$total pruebas, $fallas fallas\n";
exit($fallas ? 1 : 0);
