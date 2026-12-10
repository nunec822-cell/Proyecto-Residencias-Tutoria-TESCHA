<?php
/*=========================================================
    TUTOR · PAT · desactivar / activar una actividad (solo POST)

    Las actividades NUNCA se borran: se desactivan. Una actividad
    desactivada deja de verla el alumno, pero se conservan sus
    archivos y las evidencias que ya entregaron los tutorados.
    Se puede volver a activar cuando se quiera.

    Responde "OK" o un mensaje de error en texto.
=========================================================*/

require_once __DIR__ . '/../../../core/bootstrap.php';
require_once __DIR__ . '/../../sesion.php';
requerir_rol('TUTOR');
sist_requerir_csrf_post();

include __DIR__ . '/../../base_pit/conect_pit.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Solicitud no válida.');
}

$idActividad = (int) ($_POST['id_actividad'] ?? 0);
$accion      = (string) ($_POST['accion'] ?? '');

if ($idActividad <= 0 || !in_array($accion, ['desactivar', 'activar'], true)) {
    exit('Solicitud no válida.');
}

/* 'ELIMINADA' es el valor interno de "desactivada" (no se borra nada) */
$estado = $accion === 'activar' ? 'ACTIVA' : 'ELIMINADA';

try {
    /* Solo sus propias actividades */
    $st = sist_db_preparar(
        $conn,
        "UPDATE actividades_tutor a
         JOIN personal_academico pa ON pa.id_personal = a.id_tutor
         SET a.estado = ?
         WHERE a.id_actividad = ? AND pa.id_usuario = ?"
    );
    $idUsuario = (int) $_SESSION['id_usuario'];
    $st->bind_param('sii', $estado, $idActividad, $idUsuario);
    sist_db_ejecutar($st, 'cambiar estado PAT');
    $existe = (int) sist_db_valor(
        $conn,
        "SELECT COUNT(*) FROM actividades_tutor a JOIN personal_academico pa ON pa.id_personal = a.id_tutor
         WHERE a.id_actividad = ? AND pa.id_usuario = ?",
        'ii',
        [$idActividad, $idUsuario]
    );
} catch (Throwable $e) {
    sist_log('PAT cambiar estado: ' . $e->getMessage());
    exit('No se pudo cambiar el estado de la actividad.');
}

echo $existe ? 'OK' : 'La actividad no existe.';
