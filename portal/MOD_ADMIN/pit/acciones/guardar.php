<?php
/*=========================================================
    ADMINISTRADOR · publicar una actividad del PIT (solo POST)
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

if (!sist_pit_listo($conn)) {
    header('Location: ../index.php?error=' . urlencode('Falta aplicar la migración 006 en la base de datos.'));
    exit();
}

$r = sist_pit_crear(
    $conn,
    (int) $_SESSION['id_usuario'],
    (string) ($_POST['titulo'] ?? ''),
    (string) ($_POST['descripcion'] ?? ''),
    (string) ($_POST['fecha_limite'] ?? ''),
    (string) ($_POST['periodo'] ?? '')
);

if (!$r['ok']) {
    header('Location: ../index.php?error=' . urlencode($r['error']));
    exit();
}

sist_correos_procesar($conn);   /* después del commit; un fallo de correo no deshace nada */

header('Location: ../index.php?periodo=' . urlencode((string) ($_POST['periodo'] ?? '')) . '&id=' . (int) $r['id'] . '&ok=' . urlencode('Actividad publicada. Se avisó a ' . (int) $r['avisados'] . ' tutores.') . '#act-' . (int) $r['id']);
exit();
