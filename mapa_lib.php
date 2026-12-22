<?php
// Funciones del mapa del terreno (imagen por cliente y cajones colocados encima). Cargar despues de conexion.php.

const MAPA_MAX_BYTES = 5 * 1024 * 1024;
const MAPA_MAX_PX = 4000;
const MAPA_MIN_LADO = 0.005;

// Mapa activo del cliente (o null si no tiene).
function mapa_activo(int $clienteId): ?array
{
    return db_one("SELECT id, archivo, ancho_px, alto_px FROM terreno_mapas WHERE cliente_id = ? AND activo = 1 ORDER BY id DESC LIMIT 1", "i", $clienteId);
}

// Cajones del cliente que ya tienen posicion en el mapa.
function mapa_cajones_colocados(int $clienteId): array
{
    return db_all(
        "SELECT id, area, situacion, bloqueado, mapa_x, mapa_y, mapa_w, mapa_h, etiqueta, tamano
           FROM cajon WHERE cliente_id = ? AND mapa_x IS NOT NULL AND mapa_y IS NOT NULL AND mapa_w IS NOT NULL AND mapa_h IS NOT NULL ORDER BY id",
        "i",
        $clienteId
    );
}

// Valida y guarda la imagen del terreno en storage/terrenos/<cliente_id>/ (fuera de public/).
// Devuelve ["archivo" => "terrenos/<cliente_id>/<nombre>", "ancho" => int, "alto" => int] o lanza RuntimeException con el motivo.
function mapa_guardar_imagen(array $archivo, int $clienteId): array
{
    $tipos = ["image/jpeg" => "jpg", "image/png" => "png"];
    $tmp = (string) ($archivo["tmp_name"] ?? "");

    $error = $archivo["error"] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException("La imagen pesa mas de 5 MB.");
    }
    if ($error !== UPLOAD_ERR_OK || $tmp === "" || !is_uploaded_file($tmp)) {
        throw new RuntimeException("No se pudo recibir la imagen.");
    }
    if ((int) ($archivo["size"] ?? 0) > MAPA_MAX_BYTES || filesize($tmp) > MAPA_MAX_BYTES) {
        throw new RuntimeException("La imagen pesa mas de 5 MB.");
    }

    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $info = @getimagesize($tmp);
    if (!isset($tipos[$mime]) || $info === false || ($info["mime"] ?? "") !== $mime) {
        throw new RuntimeException("El archivo debe ser una imagen JPG o PNG valida.");
    }
    $ancho = (int) $info[0];
    $alto = (int) $info[1];
    if ($ancho < 1 || $alto < 1 || $ancho > MAPA_MAX_PX || $alto > MAPA_MAX_PX) {
        throw new RuntimeException("La imagen no puede medir mas de " . MAPA_MAX_PX . " x " . MAPA_MAX_PX . " pixeles.");
    }

    $dir = __DIR__ . "/storage/terrenos/" . $clienteId;
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException("No se pudo guardar la imagen.");
    }
    @chmod($dir, 0750);

    $nombre = bin2hex(random_bytes(16)) . "." . $tipos[$mime];
    if (!move_uploaded_file($tmp, $dir . "/" . $nombre)) {
        throw new RuntimeException("No se pudo guardar la imagen.");
    }
    chmod($dir . "/" . $nombre, 0640);

    return ["archivo" => "terrenos/" . $clienteId . "/" . $nombre, "ancho" => $ancho, "alto" => $alto];
}

// Numero de una proporcion 0 a 1 (acepta numeros o texto numerico); null si no es valido.
function mapa_numero($valor): ?float
{
    if (is_bool($valor) || !(is_int($valor) || is_float($valor) || (is_string($valor) && is_numeric($valor)))) {
        return null;
    }
    $n = (float) $valor;
    return is_finite($n) ? $n : null;
}

// Valida la lista de cajones del editor. Devuelve la lista limpia (id, x, y, w, h con 4 decimales, etiqueta, tamano)
// o lanza RuntimeException con el motivo. Cada cajon debe existir en el cliente indicado.
function mapa_validar_cajones($lista, int $clienteId): array
{
    if (!is_array($lista) || count($lista) > 255) {
        throw new RuntimeException("La lista de cajones no es valida.");
    }
    $validos = [];
    foreach (db_all("SELECT id FROM cajon WHERE cliente_id = ?", "i", $clienteId) as $fila) {
        $validos[(int) $fila["id"]] = true;
    }

    $limpia = [];
    $vistos = [];
    foreach ($lista as $item) {
        if (!is_array($item)) {
            throw new RuntimeException("La lista de cajones no es valida.");
        }
        $idRaw = $item["id"] ?? null;
        $id = (is_int($idRaw) || (is_string($idRaw) && ctype_digit($idRaw))) ? (int) $idRaw : 0;
        if ($id < 1 || !isset($validos[$id])) {
            throw new RuntimeException("El cajon " . (is_scalar($idRaw) ? clean_text((string) $idRaw, 10) : "?") . " no pertenece a este cliente.");
        }
        if (isset($vistos[$id])) {
            throw new RuntimeException("El cajon " . $id . " esta repetido.");
        }
        $vistos[$id] = true;

        $x = mapa_numero($item["x"] ?? null);
        $y = mapa_numero($item["y"] ?? null);
        $w = mapa_numero($item["w"] ?? null);
        $h = mapa_numero($item["h"] ?? null);
        if ($x === null || $y === null || $w === null || $h === null) {
            throw new RuntimeException("El cajon " . $id . " tiene posicion o tamano no numericos.");
        }
        $x = round($x, 4);
        $y = round($y, 4);
        $w = round($w, 4);
        $h = round($h, 4);
        if ($x < 0 || $x > 1 || $y < 0 || $y > 1 || $w < MAPA_MIN_LADO || $w > 1 || $h < MAPA_MIN_LADO || $h > 1) {
            throw new RuntimeException("El cajon " . $id . " esta fuera del rango 0 a 1.");
        }
        // El redondeo a 4 decimales puede pasarse un poco del borde: se recorta; mas que eso es un cajon fuera del mapa.
        if ($x + $w > 1.0002 || $y + $h > 1.0002) {
            throw new RuntimeException("El cajon " . $id . " se sale del mapa.");
        }
        $w = min($w, round(1 - $x, 4));
        $h = min($h, round(1 - $y, 4));

        $etiqueta = $item["etiqueta"] ?? "";
        if (!is_string($etiqueta) && !is_int($etiqueta)) {
            throw new RuntimeException("La etiqueta del cajon " . $id . " no es valida.");
        }
        $etiqueta = trim((string) $etiqueta);
        if (preg_match('/[\x00-\x1f\x7f]/', $etiqueta) || mb_strlen($etiqueta, "UTF-8") > 10) {
            throw new RuntimeException("La etiqueta del cajon " . $id . " debe tener maximo 10 caracteres.");
        }
        if ($etiqueta === "") {
            $etiqueta = (string) $id;
        }

        $tamano = $item["tamano"] ?? null;
        if ($tamano === "" || $tamano === null) {
            $tamano = null;
        } elseif ($tamano !== "chico" && $tamano !== "grande") {
            throw new RuntimeException("El tamano del cajon " . $id . " debe ser chico o grande.");
        }

        $limpia[] = ["id" => $id, "x" => $x, "y" => $y, "w" => $w, "h" => $h, "etiqueta" => $etiqueta, "tamano" => $tamano];
    }
    return $limpia;
}

// Dibuja el mapa con los cajones coloreados. Devuelve false (y no dibuja nada) si el cliente no tiene mapa
// o no ha colocado cajones. Con $selectName, tocar un cajon elegible llena ese select; $elegibles son los ids tocables.
function mapa_render(int $clienteId, string $selectName = "", array $elegibles = []): bool
{
    $mapa = mapa_activo($clienteId);
    $cajones = $mapa ? mapa_cajones_colocados($clienteId) : [];
    if (!$mapa || !$cajones) {
        return false;
    }
    $interactivo = $selectName !== "";
    $elegibles = array_map("intval", $elegibles);

    echo '<div id="mapa-terreno" class="mapa-terreno"' . ($interactivo ? ' data-select="' . h($selectName) . '"' : '') . '>';
    echo '<div class="mapa-lienzo" style="aspect-ratio: ' . (int) $mapa["ancho_px"] . ' / ' . (int) $mapa["alto_px"] . '">';
    echo '<img src="terreno.php?id=' . (int) $mapa["id"] . '" alt="Mapa del terreno" draggable="false">';
    foreach ($cajones as $c) {
        $estado = (int) $c["bloqueado"] === 1 ? "bloqueado" : (string) $c["situacion"];
        $texto = "Cajon " . $c["id"] . ": " . $estado . ($c["tamano"] ? " (" . $c["tamano"] . ")" : "");
        $estilo = sprintf(
            'left:%s%%;top:%s%%;width:%s%%;height:%s%%',
            round((float) $c["mapa_x"] * 100, 2),
            round((float) $c["mapa_y"] * 100, 2),
            round((float) $c["mapa_w"] * 100, 2),
            round((float) $c["mapa_h"] * 100, 2)
        );
        $etiqueta = $c["etiqueta"] !== null && $c["etiqueta"] !== "" ? $c["etiqueta"] : (string) $c["id"];
        if ($interactivo) {
            $elegible = in_array((int) $c["id"], $elegibles, true);
            echo '<button type="button" class="cajon-mapa ' . h($estado) . '" data-id="' . (int) $c["id"] . '" data-elegible="' . ($elegible ? '1' : '0') . '"'
                . ($elegible ? '' : ' disabled') . ' style="' . $estilo . '" title="' . h($texto) . '" aria-label="' . h($texto) . '">' . h($etiqueta) . '</button>';
        } else {
            echo '<div class="cajon-mapa ' . h($estado) . '" data-id="' . (int) $c["id"] . '" style="' . $estilo . '" title="' . h($texto) . '">' . h($etiqueta) . '</div>';
        }
    }
    echo '</div>';
    if ($interactivo) {
        echo '<div class="small text-muted mt-1">Toca un cajon verde (o amarillo si es tu reserva) para elegirlo; tambien puedes usar la lista.</div>';
        echo '<script>(function(){var m=document.getElementById("mapa-terreno");var s=document.querySelector("select[name=\'"+m.getAttribute("data-select")+"\']");'
            . 'if(!s){return;}function marca(){var a=m.querySelectorAll(".cajon-mapa");for(var i=0;i<a.length;i++){'
            . 'a[i].classList.toggle("seleccionado",a[i].getAttribute("data-id")===s.value);}}'
            . 'm.addEventListener("click",function(e){var b=e.target.closest("button.cajon-mapa");'
            . 'if(!b||b.getAttribute("data-elegible")!=="1"){return;}s.value=b.getAttribute("data-id");'
            . 's.dispatchEvent(new Event("change",{bubbles:true}));marca();});s.addEventListener("change",marca);marca();})();</script>';
    }
    echo '</div>';
    return true;
}
