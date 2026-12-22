<?php
#solo se acepta POST con token CSRF
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header("Allow: POST");
    exit("Metodo no permitido");
}
#se incluye la conexion
require __DIR__ . '/../conexion.php';
require_permission("vehiculos.eliminar");
verify_csrf();
$id = (int) ($_POST['id'] ?? 0);
#un vehiculo con resguardo abierto no se elimina: su cajon quedaria ocupado sin poder cobrarse
$abierto = db_one(
    "SELECT r.id FROM resguardo r INNER JOIN vehiculo v ON v.cliente_id = r.cliente_id AND v.placas = r.placas
      WHERE v.id = ? AND r.hora_salida IS NULL",
    "i",
    $id
);
if ($abierto) {
    flash("El vehiculo tiene un resguardo abierto: cobra su salida antes de eliminarlo.", "warning");
    mysqli_close($conexion);
    header("Location: adminCon.php");
    exit();
}
#se ejecuta la sentencia sql: la reserva activa del vehiculo se cancela y su cajon se libera (salvo que haya otro auto adentro)
try {
    mysqli_begin_transaction($conexion);
    $reservas = db_all(
        "SELECT r.id, r.cliente_id, r.cajon_id, r.placas FROM reservas r INNER JOIN vehiculo v ON v.cliente_id = r.cliente_id AND v.placas = r.placas
          WHERE v.id = ? AND r.estado = 'activa' FOR UPDATE",
        "i",
        $id
    );
    if (is_general_admin()) {
        $stmt = db_query("DELETE FROM vehiculo WHERE id = ?", "i", $id);
    } else {
        $stmt = db_query("DELETE FROM vehiculo WHERE id = ? AND cliente_id = ?", "ii", $id, current_client_id());
    }
    if (mysqli_stmt_affected_rows($stmt) > 0) {
        audit_log("vehiculos.eliminar", "vehiculo", $id, "Vehiculo eliminado");
        foreach ($reservas as $r) {
            $cli = (int) $r['cliente_id'];
            $cajonRes = (int) $r['cajon_id'];
            db_query("UPDATE reservas SET estado = 'cancelada' WHERE id = ? AND estado = 'activa'", "i", (int) $r['id']);
            db_query(
                "UPDATE cajon SET situacion = 'disponible'
                  WHERE cliente_id = ? AND id = ? AND situacion = 'reservado'
                    AND NOT EXISTS (SELECT 1 FROM resguardo WHERE cliente_id = ? AND id_cajon = ? AND hora_salida IS NULL)",
                "iiii",
                $cli,
                $cajonRes,
                $cli,
                $cajonRes
            );
            audit_log("reservas.cancelar", "cajon", $cajonRes, "Reserva cancelada al eliminar el vehiculo: " . $r['placas']);
        }
    }
    mysqli_commit($conexion);
} catch (Throwable $e) {
    mysqli_rollback($conexion);
    error_log("No se pudo eliminar el vehiculo: " . $e->getMessage());
    flash("No se pudo eliminar el vehiculo.", "danger");
}
#se cierra la conexion
mysqli_close($conexion);
#se regresa a la pagina de administracion
header("Location: adminCon.php");
exit();
