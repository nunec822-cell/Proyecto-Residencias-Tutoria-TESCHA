<?php
/*=========================================================
    ADMINISTRADOR · aceptar o devolver un reporte del PIT (solo POST)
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

$decision = (string) ($_POST['decision'] ?? '');
$r = sist_pit_revisar(
    $conn,
    (int) $_SESSION['id_usuario'],
    (int) ($_POST['id_reporte'] ?? 0),
    $decision,
    (string) ($_POST['comentario'] ?? '')
);

$ancla = isset($v['id']) ? '#act-' . (int) $v['id'] : '';

if (!$r['ok']) {
    header('Location: ../index.php?' . $volver . 'error=' . urlencode($r['error']) . $ancla);
    exit();
}

sist_correos_procesar($conn);   /* después del commit; no hace esperar */

$msg = $decision === 'ACEPTADO' ? 'Reporte aceptado.' : 'Reporte devuelto. Se avisó al tutor para que lo corrija.';
header('Location: ../index.php?' . $volver . 'ok=' . urlencode($msg) . $ancla);
exit();
