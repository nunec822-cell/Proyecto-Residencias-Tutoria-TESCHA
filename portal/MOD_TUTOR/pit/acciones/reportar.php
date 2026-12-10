<?php
/*=========================================================
    TUTOR · reportar una actividad del PIT (solo POST)
    Evidencia obligatoria + observaciones opcionales.
=========================================================*/

require_once __DIR__ . '/../../../../core/bootstrap.php';
require_once __DIR__ . '/../../../sesion.php';
requerir_permiso('pit.reportar');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit();
}

/* Si el archivo supera post_max_size, PHP descarta TODO el POST (también el token CSRF) */
if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    header('Location: ../index.php?error=' . urlencode('El archivo es demasiado grande.'));
    exit();
}

sist_requerir_csrf();

include __DIR__ . '/../../../base_pit/conect_pit.php';

if (!sist_pit_listo($conn)) {
    header('Location: ../index.php?error=' . urlencode('Falta aplicar la migración 006 en la base de datos.'));
    exit();
}

$idActividad = (int) ($_POST['id_actividad'] ?? 0);

$r = sist_pit_reportar(
    $conn,
    (int) $_SESSION['id_usuario'],
    $idActividad,
    $_FILES['evidencia'] ?? [],
    (string) ($_POST['observaciones'] ?? '')
);

if (!$r['ok']) {
    header('Location: ../index.php?id=' . $idActividad . '&error=' . urlencode($r['error']) . '#act-' . $idActividad);
    exit();
}

$msg = $r['reemplazo'] ? 'Reporte actualizado.' : 'Actividad reportada. ¡Gracias!';
header('Location: ../index.php?id=' . $idActividad . '&ok=' . urlencode($msg) . '#act-' . $idActividad);
exit();
