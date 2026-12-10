<?php
/*=========================================================
    TUTOR · EXPEDIENTE DEL TUTORADO
    Todo lo de un alumno en una sola pantalla: datos, asesorías,
    canalizaciones (Anexo 14), reportes del Anexo 14, atención
    psicológica (solo estado y fechas) y entregas del PAT.
    Solo para el tutor asignado del alumno.
=========================================================*/

require_once __DIR__ . '/../../core/bootstrap.php';
require_once __DIR__ . '/../sesion.php';
requerir_rol('TUTOR');
include __DIR__ . '/../base_pit/conect_pit.php';
require_once __DIR__ . '/../includes_pit/psico_vista.php';

$idTutor    = (int) $_SESSION['id_usuario'];
$idTutorado = (int) ($_GET['id'] ?? 0);

$al = sist_db_filas(
    $conn,
    "SELECT t.id_tutorado, t.id_usuario, t.matricula, " . sist_sql_nombre('t') . " AS alumno, t.carrera, t.grupo, t.activo, u.correo
     FROM tutorados t JOIN usuarios u ON u.id_usuario = t.id_usuario
     WHERE t.id_tutorado = ? AND t.id_tutor = ?",
    'ii',
    [$idTutorado, $idTutor]
)[0] ?? null;

if (!$al) {
    sist_denegar(404, 'Este alumno no es tu tutorado.');
}

/** Consulta tolerante: si un módulo no está instalado, esa sección sale vacía */
function exp_filas(mysqli $conn, string $sql, string $tipos, array $params): array
{
    try {
        return sist_db_filas($conn, $sql, $tipos, $params);
    } catch (Throwable $e) {
        return [];
    }
}

$asesorias = exp_filas(
    $conn,
    "SELECT a.id_asesoria, a.estado, a.motivo, a.fecha_creacion, a.fecha_asesoria, a.hora_inicio, a.hora_fin, a.lugar,
            m.nombre_materia, " . sist_sql_nombre('pp') . " AS profesor
     FROM asesorias_canalizaciones a
     LEFT JOIN materias m ON m.id_materia = a.id_materia
     LEFT JOIN personal_academico pp ON pp.id_usuario = a.id_profesor
     WHERE a.id_tutorado = ?
     ORDER BY a.fecha_creacion DESC",
    'i',
    [$idTutorado]
);

$canalizaciones = exp_filas(
    $conn,
    "SELECT id_canalizacion, estado, observaciones, fecha_canalizacion, fecha_cierre
     FROM canalizaciones WHERE id_tutorado = ? ORDER BY fecha_canalizacion DESC",
    'i',
    [$idTutorado]
);

$anexo = exp_filas(
    $conn,
    "SELECT r.fecha_reporte, r.unidad, r.estado, r.competencia_no_alcanzada, r.inasistencias, r.indisciplina,
            r.no_entrega_trabajos, r.apoyo_psicologico, r.apoyo_economico, r.otro, r.observaciones,
            m.nombre_materia, " . sist_sql_nombre('pd') . " AS docente
     FROM anexo14_reportes r
     LEFT JOIN materias m ON m.id_materia = r.id_materia
     LEFT JOIN personal_academico pd ON pd.id_personal = r.id_docente
     WHERE r.id_tutorado = ?
     ORDER BY r.fecha_reporte DESC
     LIMIT 50",
    'i',
    [$idTutorado]
);

$psico = sist_psico_listo($conn)
    ? sist_psico_listar($conn, 'publico', ['id_tutor' => $idTutor, 'id_usuario_alumno' => (int) $al['id_usuario']], 20, 0)['filas']
    : [];

/* PAT: actividades que este tutor publicó para el grupo del alumno, y si las entregó */
$pat = exp_filas(
    $conn,
    "SELECT a.id_actividad, a.titulo, a.fecha_publicacion, MAX(e.fecha_entrega) AS entregada
     FROM actividades_tutor a
     JOIN personal_academico pa ON pa.id_personal = a.id_tutor AND pa.id_usuario = ?
     LEFT JOIN evidencias_actividades e ON e.id_actividad = a.id_actividad AND e.id_tutorado = ?
     WHERE a.grupo = ? AND a.estado = 'ACTIVA'
     GROUP BY a.id_actividad
     ORDER BY a.fecha_publicacion DESC",
    'iis',
    [$idTutor, $idTutorado, $al['grupo']]
);
$patEntregadas = count(array_filter($pat, fn($p) => !empty($p['entregada'])));

$motivosAnexo = [
    'competencia_no_alcanzada' => 'Competencia no alcanzada',
    'inasistencias'            => 'Inasistencias',
    'indisciplina'             => 'Indisciplina',
    'no_entrega_trabajos'      => 'No entrega trabajos',
    'apoyo_psicologico'        => 'Requiere apoyo psicológico',
    'apoyo_economico'          => 'Requiere apoyo económico',
];

as_cabecera('Expediente · ' . $al['alumno']);
include __DIR__ . '/../includes_pit/sidebar_tutor.php';
?>
<link rel="stylesheet" href="pit/assets/pit.css?v=<?= (int) @filemtime(__DIR__ . '/pit/assets/pit.css') ?>">

<div class="as-contenedor">
    <p style="margin:0 0 8px"><a href="inicio.php">← Mis tutorados</a></p>
    <h1><?= e($al['alumno']) ?></h1>
    <p class="as-sub">Expediente del tutorado: todo su seguimiento en un solo lugar.</p>

    <div class="as-card">
        <div class="as-datos">
            <div><b>Matrícula:</b> <?= e($al['matricula']) ?></div>
            <div><b>Carrera:</b> <?= e($al['carrera']) ?></div>
            <div><b>Grupo:</b> <?= e($al['grupo']) ?></div>
            <div><b>Correo:</b> <?= e($al['correo'] ?? '—') ?></div>
            <div><b>Estado:</b> <?= (int) $al['activo'] === 1 ? 'Activo' : 'Inactivo' ?></div>
        </div>
        <div class="pit-filtros" style="margin:12px 0 0">
            <?php if (tiene_permiso('asesorias.canalizar')): ?>
                <a class="as-btn chico" href="asesorias/index.php"><i class="fa-solid fa-book-open-reader"></i> Canalizar a asesoría</a>
            <?php endif; ?>
            <?php if (tiene_permiso('psicologia.canalizar')): ?>
                <a class="as-btn chico" href="psicologia/index.php"><i class="fa-solid fa-brain"></i> Canalizar a psicología</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="pit-resumen">
        <a class="pit-tarjeta" href="#asesorias"><i class="fas fa-book-open-reader"></i><div><b><?= count($asesorias) ?></b><span>Asesorías</span></div></a>
        <a class="pit-tarjeta" href="#canalizaciones"><i class="fas fa-handshake"></i><div><b><?= count($canalizaciones) ?></b><span>Canalizaciones</span></div></a>
        <a class="pit-tarjeta" href="#anexo"><i class="fas fa-clipboard-list"></i><div><b><?= count($anexo) ?></b><span>Reportes Anexo 14</span></div></a>
        <a class="pit-tarjeta" href="#pat"><i class="fas fa-calendar-check"></i><div><b><?= $patEntregadas ?>/<?= count($pat) ?></b><span>Entregas del PAT</span></div></a>
    </div>

    <div class="as-card" id="asesorias">
        <h2>Asesorías</h2>
        <?php if (!$asesorias): ?><div class="as-vacio">Sin asesorías.</div><?php endif; ?>
        <?php foreach ($asesorias as $a): ?>
            <div class="as-item">
                <header>
                    <h3>Folio <?= (int) $a['id_asesoria'] ?> · <?= e($a['nombre_materia'] ?? '—') ?></h3>
                    <span class="as-estado <?= e($a['estado']) ?>"><?= e(as_estado_texto($a['estado'])) ?></span>
                </header>
                <div class="as-datos">
                    <div><b>Canalizada el:</b> <?= e(sist_fecha_corta($a['fecha_creacion'])) ?></div>
                    <?php if (!empty($a['profesor'])): ?><div><b>Profesor:</b> <?= e($a['profesor']) ?></div><?php endif; ?>
                    <?php if (!empty($a['fecha_asesoria'])): ?>
                        <div><b>Fecha:</b> <?= e(sist_fecha_corta($a['fecha_asesoria'])) ?> · <?= e(sist_hora_corta($a['hora_inicio'])) ?>–<?= e(sist_hora_corta($a['hora_fin'])) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($a['lugar'])): ?><div><b>Lugar:</b> <?= e($a['lugar']) ?></div><?php endif; ?>
                </div>
                <?php if (!empty($a['motivo'])): ?><div class="as-motivo"><b>Motivo:</b> <?= e($a['motivo']) ?></div><?php endif; ?>
                <?php as_notas($conn, (int) $a['id_asesoria']); ?>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="as-card" id="canalizaciones">
        <h2>Canalizaciones (Anexo 14)</h2>
        <?php if (!$canalizaciones): ?><div class="as-vacio">Sin canalizaciones.</div><?php endif; ?>
        <?php foreach ($canalizaciones as $c): ?>
            <div class="as-item">
                <header>
                    <h3>Canalización <?= (int) $c['id_canalizacion'] ?></h3>
                    <span class="pit-estado-neutro"><?= e($c['estado']) ?></span>
                </header>
                <div class="as-datos">
                    <div><b>Fecha:</b> <?= e(sist_fecha_corta($c['fecha_canalizacion'])) ?></div>
                    <?php if (!empty($c['fecha_cierre'])): ?><div><b>Cierre:</b> <?= e(sist_fecha_corta($c['fecha_cierre'])) ?></div><?php endif; ?>
                </div>
                <?php if (!empty($c['observaciones'])): ?><div class="as-motivo"><?= e($c['observaciones']) ?></div><?php endif; ?>
            </div>
        <?php endforeach; ?>
        <p><a href="canalizaciones/index.php">Ir a mis canalizaciones</a></p>
    </div>

    <div class="as-card" id="anexo">
        <h2>Reportes del Anexo 14 (docentes)</h2>
        <?php if (!$anexo): ?>
            <div class="as-vacio">Ningún docente ha reportado al alumno.</div>
        <?php else: ?>
            <div class="pit-tabla-wrap">
                <table class="pit-tabla">
                    <thead><tr><th>Fecha</th><th>Materia</th><th>Unidad</th><th>Docente</th><th>Motivos</th><th>Observaciones</th></tr></thead>
                    <tbody>
                    <?php foreach ($anexo as $r):
                        $mot = [];
                        foreach ($motivosAnexo as $k => $txt) { if ((int) $r[$k] === 1) { $mot[] = $txt; } }
                        if (trim((string) $r['otro']) !== '') { $mot[] = 'Otro: ' . $r['otro']; } ?>
                        <tr>
                            <td><?= e(sist_fecha_corta($r['fecha_reporte'])) ?></td>
                            <td><?= e($r['nombre_materia'] ?? '—') ?></td>
                            <td><?= (int) $r['unidad'] ?></td>
                            <td><?= e($r['docente'] ?? '—') ?></td>
                            <td><?= e(implode(', ', $mot) ?: '—') ?></td>
                            <td><?= e($r['observaciones'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="as-card" id="psicologia">
        <h2>Atención psicológica</h2>
        <div class="as-aviso-conf">🔒 Por confidencialidad aquí solo se muestran el estado y las fechas.
            El detalle de lo que canalizaste está en <a href="psicologia/index.php">Canalizar a psicología</a>.</div>
        <?php if (!$psico): ?><div class="as-vacio">Sin canalizaciones psicológicas.</div><?php endif; ?>
        <?php foreach ($psico as $c): ?>
            <div class="as-item">
                <?php ps_titulo($c); ?>
                <?php if ($c['estado'] !== 'AVISO' && $c['estado'] !== 'DESCARTADA'): ps_datos_publicos($c); ?>
                    <?php ps_historial($conn, (int) $c['id_psico']); ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="as-card" id="pat">
        <h2>Entregas del PAT (grupo <?= e($al['grupo']) ?>)</h2>
        <?php if (!$pat): ?>
            <div class="as-vacio">Aún no publicas actividades del PAT para este grupo.</div>
        <?php else: ?>
            <ul class="pit-lista">
                <?php foreach ($pat as $p): ?>
                    <li>
                        <div>
                            <div class="pit-titulo"><?= e($p['titulo']) ?></div>
                            <span class="pit-fecha">Publicada el <?= e(sist_fecha_corta($p['fecha_publicacion'])) ?></span>
                        </div>
                        <span class="pit-estado-neutro"><?= $p['entregada'] ? 'Entregó el ' . e(sist_fecha_corta($p['entregada'])) : 'Sin entregar' ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
<?php as_pie(); ?>
