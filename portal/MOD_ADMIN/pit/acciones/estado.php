<?php
/*=========================================================
    ADMINISTRADOR · desactivar / activar una actividad del PIT (solo POST)
    Nunca se borra nada: desactivada, los tutores dejan de verla y se
    conservan sus reportes y evidencias. Se puede volver a activar.
=========================================================*/

require_once __DIR__ . '/../../../../core/bootstrap.php';
require_once __DIR__ . '/../../../sesion.php';
requerir_permiso('pit.gestionar');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit();
}
sist_requerir_csrf();

include __DIR__ . '/../../../base_pit/conect_pit.php';

/* Conserva los filtros de la pantalla (solo semestre, carrera e id) */
parse_str((string) ($_POST['volver'] ?? ''), $v);
$volver = http_build_query(array_intersect_key(is_array($v) ? $v : [], array_flip(['periodo', 'carrera', 'id'])));
$volver = $volver !== '' ? $volver . '&' : '';

if (!sist_pit_listo($conn)) {
    header('Location: ../index.php');
    exit();
}

$activar = ($_POST['accion'] ?? '') === 'activar';

try {
    $ok = sist_pit_cambiar_estado($conn, (int) ($_POST['id_actividad'] ?? 0), $activar);
} catch (Throwable $e) {
    sist_log('PIT estado: ' . $e->getMessage());
    $ok = false;
}

if (!$ok) {
    header('Location: ../index.php?' . $volver . 'error=' . urlencode('La actividad no existe.'));
    exit();
}

$msg = $activar
    ? 'Actividad activada: los tutores la vuelven a ver.'
    : 'Actividad desactivada: los tutores ya no la ven. No se borró nada; está abajo, en "Actividades desactivadas".';
$ancla = $activar && isset($v['id']) ? '#act-' . (int) $v['id'] : ($activar ? '' : '#desactivadas');

header('Location: ../index.php?' . $volver . 'ok=' . urlencode($msg) . $ancla);
exit();
