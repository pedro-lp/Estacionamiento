<?php
// Pruebas de logica contra una base LOCAL temporal (est_logica). No usar con datos reales.
//
// Uso (desde la raiz del repo, con MariaDB local escuchando en el socket indicado):
//   DB_SOCKET=/tmp/est_logica.sock DB_NAME=est_logica php tests/logica_test.php
// El script borra y vuelve a cargar database.sql en esa base; se niega a correr si DB_NAME no es est_logica.

$dbName = getenv("DB_NAME") ?: "";
$socket = getenv("DB_SOCKET") ?: "";
if (!in_array($dbName, ["est_logica", "est_fase1"], true) || $socket === "") {
    fwrite(STDERR, "Define DB_NAME=est_logica (o est_fase1) y DB_SOCKET.\n");
    exit(2);
}
date_default_timezone_set("America/Monterrey");
$raiz = dirname(__DIR__);
$puerto = 8455;
$base = "http://127.0.0.1:$puerto/";

// Base limpia con el esquema y las migraciones del repo (sin los reversos _down).
$db = new mysqli("localhost", "root", "", "", 0, $socket);
$db->query("DROP DATABASE IF EXISTS $dbName");
$db->query("CREATE DATABASE $dbName CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$db->select_db($dbName);
$sqls = array_merge([$raiz . "/database.sql"], array_filter(glob($raiz . "/database/migrations/*.sql"), function ($f) {
    return substr($f, -9) !== "_down.sql";
}));
foreach ($sqls as $f) {
    $db->multi_query(file_get_contents($f));
    while ($db->more_results() && $db->next_result()) {
    }
    if ($db->errno) {
        fwrite(STDERR, "Error cargando $f: " . $db->error . "\n");
        exit(2);
    }
}

// Datos de prueba: dos clientes, cajero en cada uno, administrador general.
$hash = password_hash("claveprueba1", PASSWORD_DEFAULT);
$db->query("UPDATE usuarios SET password = '" . $db->real_escape_string($hash) . "' WHERE Usuario = 'admin'");
$db->query("INSERT INTO clientes (id, nombre, slug) VALUES (2, 'Otro', 'otro')");
for ($i = 1; $i <= 24; $i++) {
    $db->query("INSERT INTO cajon (cliente_id, id, area) VALUES (2, $i, '10m2')");
}
foreach ([["cajero1", 2, 1], ["cajero2", 2, 2], ["adminc1", 5, 1], ["valet1", 3, 1]] as $u) {
    $db->query("INSERT INTO usuarios (Usuario, password, rol_id, cliente_id) VALUES ('$u[0]', '" . $db->real_escape_string($hash) . "', $u[1], $u[2])");
}
$db->query("INSERT INTO vehiculo (cliente_id, marca, modelo, placas, color, tamano, nombredue) VALUES
  (1,'M','X','AAA1','rojo','Chico','Ana'), (1,'M','X','BBB2','azul','Grande','Beto'),
  (1,'M','X','CCC3','negro','Chico','Cris'), (1,'M','X','DDD4','gris','Chico','Dani'),
  (2,'M','X','AAA1','rojo','Chico','Ana otro')");

// Servidor PHP embebido con la base temporal.
putenv("DB_HOST=localhost");
putenv("DB_USER=root");
putenv("DB_PASSWORD=");
$cmd = sprintf(
    "%s -d mysqli.default_socket=%s -S 127.0.0.1:%d -t %s > /tmp/est_logica_php.log 2>&1 & echo $!",
    escapeshellarg(PHP_BINARY),
    escapeshellarg($socket),
    $puerto,
    escapeshellarg($raiz . "/public")
);
$pid = (int) trim(shell_exec($cmd));
register_shutdown_function(function () use ($pid) {
    if ($pid > 0) {
        posix_kill($pid, 15);
    }
});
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
    function __construct()
    {
        $this->jar = tempnam(sys_get_temp_dir(), "jar");
    }
    function pedir($ruta, $post = null)
    {
        global $base;
        $ch = curl_init($base . $ruta);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_FOLLOWLOCATION => false]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        }
        $this->ultimo = (string) curl_exec($ch);
        $this->codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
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
}

function fatal($c)
{
    return $c->codigo >= 500 || stripos($c->ultimo, "Fatal error") !== false || stripos($c->ultimo, "Uncaught") !== false;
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
function reset_op()
{
    q("DELETE FROM pagos");
    q("DELETE FROM resguardo");
    q("UPDATE cajon SET situacion = 'disponible'");
}

$c1 = new Cliente();
ok($c1->login("cajero1"), "login cajero1");
$adm = new Cliente();
ok($adm->login("admin"), "login admin general");

// ---- Resguardar (entrada) ----
function resguardar($c, $placas, $cajon, $extra = [])
{
    $c->enviar("resguardar.php", "resguardar.php", ["placas" => $placas, "verificar" => 1]);
    return $c->enviar("resguardar.php", "resguardar.php", array_merge(["placas" => $placas, "id_cajon" => $cajon, "lavado" => 0, "agregar" => 1], $extra));
}
reset_op();
resguardar($c1, "AAA1", 5);
ok(uno("SELECT COUNT(*) FROM resguardo WHERE cliente_id=1 AND id_cajon=5") == 1 && uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=5") === "ocupado", "resguardar: cajon libre queda ocupado y con 1 resguardo");
resguardar($c1, "BBB2", 5);
ok(uno("SELECT COUNT(*) FROM resguardo WHERE cliente_id=1 AND id_cajon=5 AND hora_salida IS NULL") == 1, "resguardar: no se acepta un segundo auto en un cajon ocupado");
resguardar($c1, "AAA1", 6);
ok(uno("SELECT COUNT(*) FROM resguardo WHERE cliente_id=1 AND placas='AAA1' AND hora_salida IS NULL") == 1 && uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=6") === "disponible", "resguardar: el mismo auto no entra dos veces sin salir");
resguardar($c1, "CCC3", 0);
ok(uno("SELECT COUNT(*) FROM resguardo WHERE placas='CCC3'") == 0 && !fatal($c1), "resguardar: cajon invalido se rechaza sin error 500");
resguardar($c1, "CCC3", 7, ["hora_llegada" => "01:00:00"]);
$hl = uno("SELECT hora_llegada FROM resguardo WHERE placas='CCC3'");
ok($hl !== null && abs(strtotime($hl) - time()) < 120, "resguardar: la hora de llegada la pone el servidor, no el formulario");
ok(uno("SELECT entidad_id FROM bitacora WHERE accion='resguardos.crear' ORDER BY id DESC LIMIT 1") > 0, "bitacora: resguardos.crear guarda el id del resguardo");

// ---- Reservar ----
reset_op();
resguardar($c1, "AAA1", 5);
$c1->enviar("resguardarRes.php", "resguardarRes.php", ["placas" => "BBB2", "verificar" => 1]);
$c1->enviar("resguardarRes.php", "resguardarRes.php", ["placas" => "BBB2", "id_cajon" => 5, "agregar" => 1]);
ok(uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=5") === "ocupado", "reservar: un cajon ocupado no se puede pasar a reservado");
$c1->enviar("resguardarRes.php", "resguardarRes.php", ["placas" => "BBB2", "id_cajon" => 9, "agregar" => 1]);
ok(uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=9") === "reservado", "reservar: cajon libre pasa a reservado");
resguardar($c1, "CCC3", 9);
ok(uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=9") === "ocupado" && uno("SELECT COUNT(*) FROM resguardo WHERE id_cajon=9") == 1, "resguardar sobre cajon reservado lo ocupa");

// ---- Pagar ----
function pagar($c, $placas, $extra = [])
{
    $c->enviar("pagar.php", "pagar.php", ["placas" => $placas, "verificar" => 1]);
    return $c->enviar("pagaradd.php", "pagaradd.php", array_merge(["placas" => $placas, "recibido" => 9999, "agregar" => 1], $extra));
}
reset_op();
resguardar($c1, "AAA1", 5);
pagar($c1, "AAA1", ["hora_salida" => "00:00:01"]);
$r = q("SELECT pago, hora_salida FROM resguardo WHERE placas='AAA1'")->fetch_assoc();
ok($r && (float) $r["pago"] == 12.0, "pagar: estancia menor a 1 hora cobra 1 hora (Chico 12)");
ok($r && abs(strtotime($r["hora_salida"]) - time()) < 120, "pagar: la hora de salida la pone el servidor, no el formulario");
ok(uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=5") === "disponible", "pagar: libera el cajon");
// Repetir el cobro (recargar el formulario) no debe liberar un cajon ya reocupado.
resguardar($c1, "BBB2", 5);
$c1->enviar("index.php", "pagaradd.php", ["placas" => "AAA1", "recibido" => 9999, "agregar" => 1]);
ok(uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=5") === "ocupado", "pagar: repetir un cobro no libera un cajon ocupado por otro auto");
ok((float) uno("SELECT pago FROM resguardo WHERE placas='AAA1'") == 12.0 && uno("SELECT COUNT(*) FROM bitacora WHERE accion='resguardos.cobrar'") == 1, "pagar: repetir un cobro no cambia el pago ni duplica la bitacora");

// Estancia que cruza la medianoche (26 h) con lavado: ceil(26)*12 + 30.
reset_op();
$ayer = date("Y-m-d H:i:s", time() - 26 * 3600);
q("INSERT INTO resguardo (cliente_id, placas, id_cajon, hora_llegada, fecha, lavado) VALUES (1,'AAA1',3,'" . date("H:i:s", time() - 26 * 3600) . "','$ayer',1)");
q("UPDATE cajon SET situacion='ocupado' WHERE cliente_id=1 AND id=3");
pagar($c1, "AAA1");
ok((float) uno("SELECT pago FROM resguardo WHERE placas='AAA1'") == 342.0, "pagar: 26 h Chico con lavado = 342 (30 + 26*12)");
q("INSERT INTO resguardo (cliente_id, placas, id_cajon, hora_llegada, fecha, lavado) VALUES (1,'BBB2',4,'" . date("H:i:s", time() - 90 * 60) . "','" . date("Y-m-d H:i:s", time() - 90 * 60) . "',0)");
q("UPDATE cajon SET situacion='ocupado' WHERE cliente_id=1 AND id=4");
pagar($c1, "BBB2");
ok((float) uno("SELECT pago FROM resguardo WHERE placas='BBB2'") == 36.0, "pagar: 90 min Grande = 2 h * 18 = 36");

// Entrar a pagaradd sin verificar placa antes no debe romper.
$c1b = new Cliente();
$c1b->login("cajero1");
$c1b->pedir("pagaradd.php");
ok(!fatal($c1b) && stripos($c1b->ultimo, "Warning") === false && stripos($c1b->ultimo, "Deprecated") === false, "pagaradd sin verificar placa: sin errores ni avisos PHP");

// ---- Cajon: edicion manual ----
reset_op();
resguardar($c1, "AAA1", 5);
$adm->enviar("index.php?cliente_id=1", "index.php", ["add" => 1, "id" => 5, "area" => "10m2", "situacion" => "disponible"]);
ok(uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=5") === "ocupado", "cajon: no se puede marcar disponible un cajon con un auto adentro");
$adm->enviar("index.php?cliente_id=1", "index.php", ["add" => 1, "id" => 8, "area" => "<b>x</b>", "situacion" => "reservado"]);
ok(uno("SELECT area FROM cajon WHERE cliente_id=1 AND id=8") === "10m2" && uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=8") === "disponible", "cajon: un area que no sea 10m2 o 15m2 se rechaza sin cambiar nada");
$adm->enviar("index.php?cliente_id=1", "index.php", ["add" => 1, "id" => 8, "area" => "10m2", "situacion" => "reservado"]);
ok(uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=8") === "reservado", "cajon: se puede reservar a mano un cajon libre");
$adm->pedir("editar.php?id=8");
ok(strpos($adm->ultimo, 'value="disponible"') !== false, "cajon: un cajon reservado se puede liberar desde la pantalla de edicion");
ok(strpos($adm->ultimo, 'Agregar Vehiculo') === false, "cajon: la pantalla de edicion no dice 'Agregar Vehiculo'");

// ---- Vehiculos ----
$c1->enviar("regvehiculo.php", "regvehiculo.php", ["agregar" => 1, "marca" => "m", "modelo" => "x", "placas" => "AAA1", "color" => "r", "tamano" => "Chico", "nombredue" => "d"]);
ok(!fatal($c1) && uno("SELECT COUNT(*) FROM vehiculo WHERE cliente_id=1 AND placas='AAA1'") == 1, "vehiculo: placas repetidas no dan error 500");
$c1->enviar("regvehiculo.php", "regvehiculo.php", ["agregar" => 1, "marca" => "m", "modelo" => "x", "placas" => "!!!", "color" => "r", "tamano" => "Chico", "nombredue" => "d"]);
ok(uno("SELECT COUNT(*) FROM vehiculo WHERE placas=''") == 0, "vehiculo: placas vacias tras limpiar se rechazan");
$c1->pedir("regvehiculo.php");
ok($c1->codigo == 200 && stripos($c1->ultimo, "<form") !== false && $c1->pedir("index.php") !== "" && $c1->codigo == 200, "vehiculo: despues de un aviso la sesion sigue activa");
$idA = uno("SELECT id FROM vehiculo WHERE cliente_id=1 AND placas='AAA1'");
$c1->enviar("editarCon.php?id=$idA", "editarCon.php", ["enviar" => 1, "id" => $idA, "marca" => "M", "modelo" => "X", "placas" => "ZZZ9", "color" => "rojo", "tamano" => "Chico", "nombredue" => "Ana"]);
ok(uno("SELECT COUNT(*) FROM resguardo WHERE placas='ZZZ9' AND hora_salida IS NULL") == 1, "vehiculo: cambiar placas actualiza el resguardo abierto (se puede cobrar)");
$c1->enviar("editarCon.php?id=$idA", "editarCon.php", ["enviar" => 1, "id" => $idA, "marca" => "M", "modelo" => "X", "placas" => "BBB2", "color" => "rojo", "tamano" => "Chico", "nombredue" => "Ana"]);
ok(!fatal($c1), "vehiculo: editar a placas ya existentes no da error 500");
$ac0 = new Cliente();
$ac0->login("adminc1");
$ac0->enviar("adminCon.php", "elimCon.php", ["id" => $idA]);
ok(uno("SELECT COUNT(*) FROM vehiculo WHERE id=$idA") == 1, "vehiculo: no se elimina con un resguardo abierto");
q("UPDATE vehiculo SET placas='AAA1' WHERE id=$idA");
q("UPDATE resguardo SET placas='AAA1'");

// ---- Usuarios ----
$ac = new Cliente();
$ac->login("adminc1");
$ac->enviar("adminUsu.php", "adminUsu.php", ["crear" => 1, "usuario" => "cajero1", "clave" => "otraclave123", "rol" => 2, "horario_inicio" => "", "horario_fin" => ""]);
ok(!fatal($ac) && uno("SELECT COUNT(*) FROM usuarios WHERE Usuario='cajero1'") == 1, "usuarios: nombre repetido no da error 500");
$adm->enviar("adminUsu.php", "adminUsu.php", ["crear" => 1, "usuario" => "nuevo9", "clave" => "otraclave123", "rol" => 2, "cliente_id" => 999, "horario_inicio" => "", "horario_fin" => ""]);
ok(!fatal($adm) && uno("SELECT COUNT(*) FROM usuarios WHERE Usuario='nuevo9'") == 0, "usuarios: cliente inexistente se rechaza");
$idV = uno("SELECT id FROM usuarios WHERE Usuario='valet1'");
$ac->enviar("editUsu.php?id=$idV", "editUsu.php", ["enviar" => 1, "id" => $idV, "usuario" => "valet1", "rol" => 3, "horario_inicio" => "", "horario_fin" => "", "activo" => 1, "clave" => "abc"]);
$v = new Cliente();
ok(!password_verify("abc", uno("SELECT password FROM usuarios WHERE id=$idV")), "usuarios: editar no acepta clave de menos de 7 caracteres");
$ac->enviar("editUsu.php?id=$idV", "editUsu.php", ["enviar" => 1, "id" => $idV, "usuario" => "cajero1", "rol" => 3, "horario_inicio" => "", "horario_fin" => "", "activo" => 1, "clave" => ""]);
ok(!fatal($ac) && uno("SELECT Usuario FROM usuarios WHERE id=$idV") === "valet1", "usuarios: renombrar a un nombre existente no da error 500");
$idAdm = uno("SELECT id FROM usuarios WHERE Usuario='admin'");
$adm->enviar("adminUsu.php", "elimUsu.php", ["id" => $idAdm]);
ok(uno("SELECT COUNT(*) FROM usuarios WHERE id=$idAdm") == 1, "usuarios: nadie puede eliminarse a si mismo / dejar sin administrador general");
$adm->enviar("editUsu.php?id=$idAdm", "editUsu.php", ["enviar" => 1, "id" => $idAdm, "usuario" => "admin", "rol" => 1, "cliente_id" => 1, "horario_inicio" => "", "horario_fin" => "", "clave" => ""]);
ok(uno("SELECT activo FROM usuarios WHERE id=$idAdm") == 1, "usuarios: nadie puede desactivarse a si mismo");
$n0 = uno("SELECT COUNT(*) FROM bitacora WHERE accion='usuarios.eliminar'");
$ac->enviar("adminUsu.php", "elimUsu.php", ["id" => $idAdm]);
ok(uno("SELECT COUNT(*) FROM bitacora WHERE accion='usuarios.eliminar'") == $n0, "bitacora: eliminar que no borra nada no deja registro de 'eliminado'");

// ---- Clientes ----
$adm->enviar("clientes.php", "clientes.php", ["crear" => 1, "nombre" => "Otro", "slug" => ""]);
ok(!fatal($adm) && uno("SELECT COUNT(*) FROM clientes WHERE slug='otro'") == 1, "clientes: nombre/slug repetido no da error 500");
$cj2 = new Cliente();
ok($cj2->login("cajero2"), "cliente 2 activo: su cajero entra");
$adm->enviar("clientes.php", "clientes.php", ["toggle" => 1, "id" => 2, "activo" => 1]);
$cj3 = new Cliente();
ok(!$cj3->login("cajero2"), "cliente desactivado: sus usuarios ya no pueden iniciar sesion");
$cj2->pedir("index.php");
ok($cj2->codigo == 302, "cliente desactivado: una sesion abierta de sus usuarios se cierra");
// El administrador general elige el cliente 2 y luego se desactiva: no debe seguir trabajando en el.
$adm->enviar("clientes.php", "clientes.php", ["toggle" => 1, "id" => 2, "activo" => 0]);
$adm->pedir("index.php?cliente_id=2");
ok(strpos($adm->ultimo, "Cliente: Otro") !== false, "clientes: el administrador general puede elegir un cliente activo");
$adm->enviar("clientes.php", "clientes.php", ["toggle" => 1, "id" => 2, "activo" => 1]);
$adm->pedir("index.php");
ok(strpos($adm->ultimo, "Cliente: Otro") === false, "clientes: el administrador general no queda trabajando en un cliente desactivado");
$adm->enviar("clientes.php", "clientes.php", ["toggle" => 1, "id" => 2, "activo" => 0]);

// ---- Reportes ----
reset_op();
$hoy = date("Y-m-d");
q("INSERT INTO resguardo (cliente_id, placas, id_cajon, hora_llegada, fecha, hora_salida, pago) VALUES
 (1,'AAA1',1,'10:00:00','$hoy 10:00:00','11:00:00',12), (1,'BBB2',2,'10:00:00','$hoy 10:00:00','12:00:00',36), (1,'CCC3',2,'10:00:00','$hoy 10:00:00',NULL,0)");
$adm->enviar("reporte.php?cliente_id=1", "reporte.php", ["agregar" => 1, "fecInicio" => "", "fecFin" => ""]);
$adm->pedir("reporteGraf.php");
ok(preg_match('/datos\.push\(12\);/', $adm->ultimo) && preg_match('/datos\.push\(36\);/', $adm->ultimo), "corte de caja: con fechas vacias muestra el dia de hoy, no ceros");
$adm->enviar("reporte.php", "reporte.php", ["agregar" => 1, "fecInicio" => date("Y-m-d") . "T23:59", "fecFin" => date("Y-m-d") . "T00:00"]);
$adm->pedir("reporteGraf.php");
ok(preg_match('/datos\.push\(36\);/', $adm->ultimo), "corte de caja: fechas invertidas se acomodan");
$adm->enviar("reporteFecGraf.php", "reporteFecGraf.php", ["agregar" => 1, "fecInicio" => "", "fecFin" => ""]);
$adm->pedir("graficas.php");
ok(preg_match('/datos\.push\(2\);/', $adm->ultimo), "ocupacion: cuenta los resguardos del dia (2 en el cajon 2)");

// ---- Caja: cobro en efectivo, folios y ticket (fase 1) ----
function abrir($c, $placas, $cajon)
{
    resguardar($c, $placas, $cajon);
    return (int) uno("SELECT id FROM resguardo WHERE cliente_id=1 AND placas='$placas' AND hora_salida IS NULL");
}
// Pasa por pagar.php (carga la sesion) y envia el formulario de cobro con el id de resguardo.
function cobrar($c, $placas, $recibido, $conId = true)
{
    $c->enviar("pagar.php", "pagar.php", ["placas" => $placas, "verificar" => 1]);
    $campos = ["placas" => $placas, "recibido" => $recibido, "agregar" => 1];
    if ($conId) {
        $campos["resguardo_id"] = (int) uno("SELECT id FROM resguardo WHERE cliente_id=1 AND placas='$placas' ORDER BY id DESC LIMIT 1");
    }
    return $c->enviar("pagaradd.php", "pagaradd.php", $campos);
}
reset_op();
q("UPDATE clientes SET ultimo_folio = 0");
// Pantalla de cobro muestra el total antes de confirmar.
$idA = abrir($c1, "AAA1", 5);
$c1->pedir("pagar.php");
$c1->enviar("pagar.php", "pagar.php", ["placas" => "AAA1", "verificar" => 1]);
$c1->pedir("pagaradd.php");
ok(strpos($c1->ultimo, 'id="total"') !== false && strpos($c1->ultimo, '$12.00') !== false && strpos($c1->ultimo, 'name="recibido"') !== false, "caja: la pantalla muestra el total y pide el monto recibido");
// Recibido menor: rechazado, sin cambios.
cobrar($c1, "AAA1", "10");
ok(uno("SELECT COUNT(*) FROM pagos") == 0 && uno("SELECT hora_salida FROM resguardo WHERE id=$idA") === null && (float) uno("SELECT pago FROM resguardo WHERE id=$idA") == 0.0 && uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=5") === "ocupado" && uno("SELECT ultimo_folio FROM clientes WHERE id=1") == 0, "caja: recibido menor se rechaza sin tocar resguardo, cajon, pagos ni folio");
cobrar($c1, "AAA1", "abc");
ok(uno("SELECT COUNT(*) FROM pagos") == 0, "caja: monto no numerico se rechaza");
// Cobro exacto.
cobrar($c1, "AAA1", "12");
$p = q("SELECT * FROM pagos WHERE resguardo_id=$idA")->fetch_assoc();
ok($p && (float) $p["importe"] == 12.0 && (float) $p["recibido"] == 12.0 && (float) $p["cambio"] == 0.0 && (int) $p["folio"] === 1 && $p["metodo"] === "efectivo", "caja: cobro exacto, cambio 0, folio 1");
ok($c1->codigo === 302 && uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=5") === "disponible" && (float) uno("SELECT pago FROM resguardo WHERE id=$idA") == 12.0, "caja: cobro marca el resguardo y libera el cajon");
// Doble envio del mismo formulario: un solo pago, mismo folio, redirige al ticket.
$c1->enviar("pagar.php", "pagar.php", ["placas" => "AAA1", "verificar" => 1]);
$c1->enviar("pagar.php", "pagaradd.php", ["placas" => "AAA1", "recibido" => 12, "agregar" => 1, "resguardo_id" => $idA]);
ok(uno("SELECT COUNT(*) FROM pagos WHERE resguardo_id=$idA") == 1 && uno("SELECT ultimo_folio FROM clientes WHERE id=1") == 1 && strpos($c1->ultimo, "ticket.php") === false && $c1->codigo === 302, "caja: doble envio no duplica el pago ni gasta otro folio");
// Recibido mayor: cambio correcto y folio consecutivo.
$idB = abrir($c1, "BBB2", 6);
cobrar($c1, "BBB2", "100.50");
$p2 = q("SELECT * FROM pagos WHERE resguardo_id=$idB")->fetch_assoc();
ok($p2 && (float) $p2["importe"] == 18.0 && abs((float) $p2["cambio"] - 82.5) < 0.001 && (int) $p2["folio"] === 2, "caja: recibido mayor da cambio correcto (100.50 - 18 = 82.50), folio 2");
// Cajon con otro auto encima: no se libera.
reset_op();
$idC = abrir($c1, "CCC3", 7);
q("INSERT INTO resguardo (cliente_id, placas, id_cajon, hora_llegada, fecha) VALUES (1,'DDD4',7,'" . date("H:i:s") . "','" . date("Y-m-d H:i:s") . "')");
cobrar($c1, "CCC3", "50");
ok(uno("SELECT COUNT(*) FROM pagos WHERE resguardo_id=$idC") == 1 && uno("SELECT situacion FROM cajon WHERE cliente_id=1 AND id=7") === "ocupado", "caja: un cajon con otro auto abierto no se libera al cobrar");
// Folios consecutivos por cliente, sin saltos ni repetidos.
reset_op();
q("UPDATE clientes SET ultimo_folio = 0");
foreach ([["AAA1", 1], ["BBB2", 2], ["CCC3", 3], ["DDD4", 4]] as $par) {
    abrir($c1, $par[0], $par[1]);
    cobrar($c1, $par[0], "100");
}
$folios = [];
$r = q("SELECT folio FROM pagos WHERE cliente_id=1 ORDER BY id");
while ($f = $r->fetch_row()) {
    $folios[] = (int) $f[0];
}
ok($folios === [1, 2, 3, 4] && uno("SELECT ultimo_folio FROM clientes WHERE id=1") == 4, "caja: folios consecutivos por cliente sin saltos ni repetidos (" . implode(",", $folios) . ")");
// Resguardo abierto previo a la migracion (pago=0, sin pagos): se cobra normal.
reset_op();
$ayer = date("Y-m-d H:i:s", time() - 3 * 3600);
q("INSERT INTO resguardo (cliente_id, placas, id_cajon, hora_llegada, fecha, pago) VALUES (1,'AAA1',3,'" . date("H:i:s", time() - 3 * 3600) . "','$ayer',0)");
q("UPDATE cajon SET situacion='ocupado' WHERE cliente_id=1 AND id=3");
cobrar($c1, "AAA1", "36");
$idPre = (int) uno("SELECT id FROM resguardo WHERE placas='AAA1'");
ok(uno("SELECT COUNT(*) FROM pagos WHERE resguardo_id=$idPre") == 1 && (float) uno("SELECT importe FROM pagos WHERE resguardo_id=$idPre") == 36.0, "caja: un resguardo abierto previo (pago=0) se cobra (3 h Chico = 36)");
// Folios por cliente: el cliente 2 empieza en 1 sin afectar al 1; consecutivos sin saltos.
q("INSERT INTO resguardo (cliente_id, placas, id_cajon, hora_llegada, fecha) VALUES (2,'AAA1',2,'" . date("H:i:s") . "','" . date("Y-m-d H:i:s") . "')");
$c2 = new Cliente();
$c2->login("cajero2");
$c2->enviar("pagar.php", "pagar.php", ["placas" => "AAA1", "verificar" => 1]);
$idOtro = (int) uno("SELECT id FROM resguardo WHERE cliente_id=2");
$c2->enviar("pagaradd.php", "pagaradd.php", ["placas" => "AAA1", "recibido" => 20, "agregar" => 1, "resguardo_id" => $idOtro]);
ok((int) uno("SELECT folio FROM pagos WHERE cliente_id=2") === 1, "caja: el folio es por cliente (el cliente 2 empieza en 1)");
// Cajero del cliente 1 no puede cobrar un resguardo del cliente 2 pasando su id.
q("INSERT INTO resguardo (cliente_id, placas, id_cajon, hora_llegada, fecha) VALUES (2,'ZZZ1',4,'" . date("H:i:s") . "','" . date("Y-m-d H:i:s") . "')");
$idAjeno = (int) uno("SELECT id FROM resguardo WHERE placas='ZZZ1'");
$c1->enviar("pagar.php", "pagaradd.php", ["placas" => "AAA1", "recibido" => 500, "agregar" => 1, "resguardo_id" => $idAjeno]);
ok(uno("SELECT COUNT(*) FROM pagos WHERE resguardo_id=$idAjeno") == 0 && uno("SELECT hora_salida FROM resguardo WHERE id=$idAjeno") === null, "caja: no se cobra un resguardo de otro cliente");
// Ticket.
$idPago1 = (int) uno("SELECT id FROM pagos WHERE resguardo_id=$idPre");
$c1->pedir("ticket.php?pago=$idPago1");
ok($c1->codigo === 200 && strpos($c1->ultimo, "@page { size: 80mm auto") !== false && strpos($c1->ultimo, "window.print()") !== false && strpos($c1->ultimo, "AAA1") !== false && strpos($c1->ultimo, "Cambio") !== false && strpos($c1->ultimo, "Cliente demo") !== false, "ticket: se muestra con hoja 80 mm, placas, nombre del estacionamiento, cambio y boton de imprimir");
$c1->pedir("ticket.php?pago=$idPago1&ancho=58");
ok(strpos($c1->ultimo, "size: 58mm auto") !== false, "ticket: variante de 58 mm");
$idPagoOtro = (int) uno("SELECT id FROM pagos WHERE cliente_id=2");
$c1->pedir("ticket.php?pago=$idPagoOtro");
ok($c1->codigo === 404, "ticket: de otro cliente responde 404");
$c1->pedir("ticket.php?pago=999999");
ok($c1->codigo === 404, "ticket: inexistente responde 404");
$anon = new Cliente();
$anon->pedir("ticket.php?pago=$idPago1");
ok($anon->codigo === 302 && $anon->ultimo === "", "ticket: sin sesion redirige al login");
$v = new Cliente();
$v->login("valet1");
$v->pedir("ticket.php?pago=$idPago1");
ok($v->codigo === 403, "ticket: sin permiso de cobrar responde 403");
// XSS en el nombre del estacionamiento se escapa.
q("UPDATE clientes SET nombre='<script>alert(1)</script>' WHERE id=1");
$c1->pedir("ticket.php?pago=$idPago1");
ok(strpos($c1->ultimo, "<script>alert(1)</script>") === false && strpos($c1->ultimo, "&lt;script&gt;") !== false, "ticket: escapa el nombre del estacionamiento");
q("UPDATE clientes SET nombre='Cliente demo' WHERE id=1");
// Historial.
$c1->pedir("pagos.php");
ok($c1->codigo === 200 && strpos($c1->ultimo, "ticket.php?pago=$idPago1") !== false && strpos($c1->ultimo, "ticket.php?pago=$idPagoOtro") === false, "historial: lista los cobros del cliente activo con enlace al ticket y sin los de otro cliente");
$anon->pedir("pagos.php");
ok($anon->codigo === 302, "historial: sin sesion redirige al login");
$c1->pedir("index.php");
ok(strpos($c1->ultimo, "pagos.php") !== false, "historial: enlace desde el menu");
reset_op();
echo "\n$total pruebas, $fallas fallas\n";
exit($fallas ? 1 : 0);
