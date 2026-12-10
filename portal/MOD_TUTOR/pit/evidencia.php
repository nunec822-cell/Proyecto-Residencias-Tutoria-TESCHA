<?php
/*=========================================================
    PIT · ver / descargar una evidencia
    Solo la puede abrir el tutor que la subió o quien tenga pit.gestionar (administrador).
    Los archivos viven en portal/uploads/pit/ (bloqueada para acceso directo).
=========================================================*/

require_once __DIR__ . '/../../../core/bootstrap.php';
require_once __DIR__ . '/../../sesion.php';
include __DIR__ . '/../../base_pit/conect_pit.php';

if (!sist_pit_listo($conn)) {
    sist_denegar(404, 'Módulo no instalado.');
}

$rep = sist_pit_reporte($conn, (int) ($_GET['id'] ?? 0));

$esDueno = $rep && (int) $rep['id_tutor'] === (int) $_SESSION['id_usuario'] && tiene_permiso('pit.reportar');

if (!$rep || (!$esDueno && !tiene_permiso('pit.gestionar'))) {
    sist_denegar(404, 'Evidencia no encontrada.');
}

$ruta = sist_pit_carpeta() . '/' . basename((string) $rep['evidencia']);

if (!is_file($ruta)) {
    sist_denegar(404, 'El archivo de la evidencia ya no existe.');
}

$tipos = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$ext   = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));

if (!isset($tipos[$ext])) {
    sist_denegar(404, 'Tipo de archivo no permitido.');
}

$nombre = $rep['evidencia_nombre'] !== '' ? $rep['evidencia_nombre'] : basename($ruta);
$nombre = str_replace(['"', "\r", "\n"], '', $nombre);

header('Content-Type: ' . $tipos[$ext]);
header('Content-Length: ' . filesize($ruta));
header('Content-Disposition: inline; filename="' . $nombre . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($ruta);
exit();
