<?php
/*=========================================================
    TUTOR · INICIO
    1) Avisos: canalizaciones pendientes y asesorías.
    2) Perfiles de mis tutorados.
    3) PIT: actividades por realizar (con botón Reportar).
    4) Acceso al PAT.
    Sin semáforo de colores: eso es solo para el administrador.
=========================================================*/

require_once __DIR__ . '/../../core/bootstrap.php';
require_once __DIR__ . '/../sesion.php';
requerir_rol('TUTOR');
include __DIR__ . '/../base_pit/conect_pit.php';
require_once __DIR__ . '/../includes_pit/asesorias_vista.php';

$idUsuario = (int) $_SESSION['id_usuario'];

/** Ejecuta un conteo sin romper la página si falta alguna tabla o migración */
function tut_contar(mysqli $conn, string $sql, string $tipos, array $params): int
{
    try {
        return (int) sist_db_valor($conn, $sql, $tipos, $params);
    } catch (Throwable $e) {
        return 0;
    }
}

$nombre = sist_nombre_personal($conn, $idUsuario);

/* 1) Avisos */
$sinLeer = sist_asesorias_listo($conn) ? sist_notificaciones_no_leidas($conn, $idUsuario) : 0;

$canalizacionesPend = tut_contar(
    $conn,
    "SELECT COUNT(*) FROM canalizaciones c
     JOIN personal_academico pa ON pa.id_personal = c.id_tutor
     WHERE pa.id_usuario = ? AND c.estado IN ('PENDIENTE', 'EN PROCESO')",
    'i',
    [$idUsuario]
);

$psicoAvisos = sist_psico_listo($conn)
    ? tut_contar($conn, "SELECT COUNT(*) FROM psico_canalizaciones WHERE id_tutor = ? AND estado = 'AVISO'", 'i', [$idUsuario])
    : 0;

$asesoriasAbiertas = sist_asesorias_listo($conn)
    ? tut_contar(
        $conn,
        "SELECT COUNT(*) FROM asesorias_canalizaciones WHERE id_tutor = ? AND estado IN ('PENDIENTE','ASIGNADA','EN_SEGUIMIENTO')",
        'i',
        [$idUsuario]
    )
    : 0;

/* 2) Perfiles de mis tutorados */
$tutorados = [];
try {
    $tutorados = sist_db_filas(
        $conn,
        "SELECT t.id_tutorado, t.matricula, " . sist_sql_nombre('t') . " AS alumno, t.grupo, t.carrera, u.correo
         FROM tutorados t
         JOIN usuarios u ON u.id_usuario = t.id_usuario
         WHERE t.id_tutor = ? AND t.activo = 1
         ORDER BY t.grupo, alumno",
        'i',
        [$idUsuario]
    );
} catch (Throwable $e) {
    $tutorados = [];
}

/* 3) PIT */
$pitListo     = sist_pit_listo($conn) && tiene_permiso('pit.reportar');
$pitPend      = [];
$pitTotal     = 0;
if ($pitListo) {
    /* Solo el semestre actual */
    $periodoActual = sist_pit_periodo_actual();
    $acts     = array_values(array_filter(sist_pit_actividades_de_tutor($conn, $idUsuario), fn($a) => $a['periodo'] === $periodoActual));
    $pitTotal = count($acts);
    $pitPend  = array_values(array_filter($acts, fn($a) => !sist_pit_entregada($a)));
}

as_cabecera('Inicio · Tutor');
include __DIR__ . '/../includes_pit/sidebar_tutor.php';
?>
<link rel="stylesheet" href="pit/assets/pit.css?v=<?= (int) @filemtime(__DIR__ . '/pit/assets/pit.css') ?>">

<div class="as-contenedor">
    <h1>Hola<?= $nombre !== '' ? ', ' . e($nombre) : '' ?></h1>
    <p class="as-sub">Este es tu panel de tutor. Aquí ves tus pendientes, a tus tutorados y las actividades del PIT.</p>

    <?php as_mensajes(); ?>

    <!-- 1) AVISOS -->
    <div class="pit-resumen">
        <a class="pit-tarjeta" href="<?= e(PORTAL_URL) ?>/notificaciones/index.php">
            <i class="fas fa-bell"></i>
            <div><b><?= (int) $sinLeer ?></b><span>Notificaciones sin leer</span></div>
        </a>
        <a class="pit-tarjeta" href="canalizaciones/index.php">
            <i class="fas fa-handshake"></i>
            <div><b><?= (int) $canalizacionesPend ?></b><span>Canalizaciones pendientes</span></div>
        </a>
        <?php if (tiene_permiso('psicologia.canalizar')): ?>
        <a class="pit-tarjeta" href="psicologia/index.php">
            <i class="fas fa-brain"></i>
            <div><b><?= (int) $psicoAvisos ?></b><span>Avisos de psicología por revisar</span></div>
        </a>
        <?php endif; ?>
        <?php if (tiene_permiso('asesorias.canalizar')): ?>
        <a class="pit-tarjeta" href="asesorias/index.php">
            <i class="fas fa-book-open-reader"></i>
            <div><b><?= (int) $asesoriasAbiertas ?></b><span>Asesorías en curso</span></div>
        </a>
        <?php endif; ?>
    </div>

    <!-- 3 y 4) PIT: ACTIVIDADES POR REALIZAR -->
    <div class="as-card">
        <h2><i class="fa-solid fa-flag-checkered"></i> PIT · Actividades por realizar<?= $pitListo ? ' (' . e($periodoActual) . ')' : '' ?></h2>
        <?php if (!$pitListo): ?>
            <div class="as-vacio">El módulo PIT aún no está disponible.</div>
        <?php elseif (!$pitPend): ?>
            <div class="as-vacio">
                <?= $pitTotal ? 'Ya reportaste todas las actividades del PIT. 🎉' : 'El administrador aún no ha publicado actividades del PIT para este semestre.' ?>
            </div>
        <?php else: ?>
            <ul class="pit-lista">
                <?php foreach ($pitPend as $i => $a): ?>
                    <li>
                        <div>
                            <div class="pit-titulo">Act. <?= $i + 1 ?> · <?= e($a['titulo']) ?><?= ($a['revision'] ?? '') === 'DEVUELTO' ? ' <span class="pit-estado-neutro">Devuelta para corregir</span>' : '' ?></div>
                            <span class="pit-fecha">Fecha límite: <b><?= e(sist_fecha_corta($a['fecha_limite'])) ?></b></span>
                        </div>
                        <a class="as-btn chico" href="pit/index.php?id=<?= (int) $a['id_actividad'] ?>#act-<?= (int) $a['id_actividad'] ?>">
                            <i class="fa-solid fa-upload"></i> Reportar
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p style="margin:12px 0 0">
            <?php if ($pitListo): ?><a href="pit/index.php">Ver todo el PIT</a> · <?php endif; ?>
            <a href="actividades/index.php">Ir a mi PAT (Plan de Acción Tutorial)</a>
        </p>
    </div>

    <!-- 2) PERFILES DE MIS TUTORADOS -->
    <div class="as-card">
        <h2><i class="fa-solid fa-users"></i> Mis tutorados (<?= count($tutorados) ?>)</h2>
        <?php if ($tutorados): ?><p class="as-sub" style="margin-top:-6px">Toca el nombre de un alumno para ver su expediente.</p><?php endif; ?>
        <?php if (!$tutorados): ?>
            <div class="as-vacio">Aún no tienes tutorados asignados.</div>
        <?php else: ?>
            <div class="pit-tabla-wrap">
                <table class="pit-tabla">
                    <thead><tr><th>Matrícula</th><th>Alumno</th><th>Grupo</th><th>Carrera</th><th>Correo</th></tr></thead>
                    <tbody>
                    <?php foreach ($tutorados as $t): ?>
                        <tr>
                            <td><?= e($t['matricula']) ?></td>
                            <td><a href="tutorado.php?id=<?= (int) $t['id_tutorado'] ?>" title="Ver expediente"><?= e($t['alumno']) ?></a></td>
                            <td><?= e($t['grupo']) ?></td>
                            <td><?= e($t['carrera']) ?></td>
                            <td><?= e($t['correo'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php as_pie(); ?>
