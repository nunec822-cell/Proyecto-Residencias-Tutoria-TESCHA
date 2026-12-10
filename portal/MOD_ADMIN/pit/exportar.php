<?php
/*=========================================================
    ADMINISTRADOR · exportar el seguimiento del PIT a Excel (CSV)
    Respeta los filtros de la pantalla (semestre y carrera).
    Una fila por tutor y actividad.
=========================================================*/

require_once __DIR__ . '/../../../core/bootstrap.php';
require_once __DIR__ . '/../../sesion.php';
requerir_permiso('pit.gestionar');
include __DIR__ . '/../../base_pit/conect_pit.php';

if (!sist_pit_listo($conn)) {
    header('Location: index.php');
    exit();
}

$periodo = (string) ($_GET['periodo'] ?? '');
$carrera = (string) ($_GET['carrera'] ?? '');
$seg     = sist_pit_seguimiento($conn, $periodo, $carrera);

$nombre = 'PIT_seguimiento_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $periodo !== '' ? $periodo : 'todos') . '_' . date('Ymd') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Cache-Control: private, no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");   /* BOM: Excel muestra bien los acentos */

/** Evita que Excel interprete un texto como fórmula */
$celda = function ($v): string {
    $v = (string) $v;
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
};

fputcsv($out, ['Semestre', 'Actividad', 'Fecha límite', 'Tutor', 'Carrera', 'Semáforo', 'Estado',
               'Fecha de envío', 'Revisión', 'Comentario de revisión', 'Observaciones del tutor']);

foreach ($seg['actividades'] as $a) {
    foreach ($seg['tutores'] as $t) {
        $c   = $seg['celdas'][(int) $a['id_actividad']][(int) $t['id_usuario']];
        $rep = $c['rep'];
        fputcsv($out, array_map($celda, [
            $a['periodo'],
            $a['titulo'],
            sist_fecha_corta($a['fecha_limite']),
            $t['tutor'],
            $t['carrera'],
            ['verde' => 'Verde', 'amarillo' => 'Amarillo', 'rojo' => 'Rojo', 'gris' => 'Gris'][$c['sem']['color']],
            $c['sem']['texto'],
            $rep ? date('d/m/Y H:i', strtotime($rep['fecha_reporte'])) : '',
            $rep ? ['PENDIENTE' => 'Por revisar', 'ACEPTADO' => 'Aceptado', 'DEVUELTO' => 'Devuelto'][$rep['revision']] : '',
            $rep['comentario_revision'] ?? '',
            $rep['observaciones'] ?? '',
        ]));
    }
}

fclose($out);
exit();
