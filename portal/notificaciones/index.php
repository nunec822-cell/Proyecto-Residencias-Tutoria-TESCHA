<?php
/*=========================================================
    BANDEJA DE NOTIFICACIONES (campanita)
    Cualquier persona con sesión ve SOLO sus propias notificaciones.
    Al abrirla, las nuevas se muestran resaltadas y quedan marcadas como
    leídas automáticamente (sin botón): la campanita vuelve a 0.
=========================================================*/

require_once __DIR__ . '/../../core/bootstrap.php';
require_once __DIR__ . '/../sesion.php';           // requiere inicio de sesión
include __DIR__ . '/../base_pit/conect_pit.php';
require_once __DIR__ . '/../includes_pit/asesorias_vista.php';

$idUsuario = (int) $_SESSION['id_usuario'];
$listo     = sist_asesorias_listo($conn);

/* Cada rol conserva su propio menú */
$sidebar = 'sidebar_docente.php';
foreach ([
    'ADMIN'        => 'sidebar_admin.php',
    'JEFE_CARRERA' => 'sidebar_jefescarrera.php',
    'DIRECTIVO'    => 'sidebar_directivos.php',
    'PSICOLOGO'    => 'sidebar_psicologos.php',
    'TUTORADO'     => 'sidebar_tutorado.php',
    'DOCENTE'      => 'sidebar_docente.php',
    'TUTOR'        => 'sidebar_tutor.php',
    'COORDINADOR'  => 'sidebar_docente.php',
] as $rol => $archivo) {
    if (tiene_rol($rol)) {
        $sidebar = $archivo;
        break;
    }
}

$lista  = [];
$p      = ['pagina' => 1, 'paginas' => 1];
$sinLeer = 0;

if ($listo) {
    $sinLeer = sist_notificaciones_no_leidas($conn, $idUsuario);
    $donde   = '';
    $total   = (int) sist_db_valor($conn, "SELECT COUNT(*) FROM notificaciones WHERE id_usuario = ?" . $donde, 'i', [$idUsuario]);
    $p       = sist_paginacion($total, 15);
    $lista   = sist_db_filas(
        $conn,
        "SELECT id_notificacion, titulo, mensaje, url, leida, fecha
         FROM notificaciones WHERE id_usuario = ?" . $donde . " ORDER BY id_notificacion DESC LIMIT ? OFFSET ?",
        'iii',
        [$idUsuario, $p['limite'], $p['offset']]
    );

    /* Ya las vio: se marcan como leídas (en esta vista siguen resaltadas como "nuevas") */
    if ($sinLeer > 0) {
        try {
            $st = sist_db_preparar($conn, "UPDATE notificaciones SET leida = 1 WHERE id_usuario = ? AND leida = 0");
            $st->bind_param('i', $idUsuario);
            sist_db_ejecutar($st, 'marcar leídas');
            $st->close();
        } catch (Throwable $e) {
            sist_log('notificaciones: ' . $e->getMessage());
        }
    }
}

as_cabecera('Notificaciones');
include __DIR__ . '/../includes_pit/' . $sidebar;
?>
<div class="separador"></div>

<div class="as-contenedor">
    <h1>Notificaciones</h1>
    <p class="as-sub">Avisos del sistema para ti.
        <?php if ($sinLeer > 0): ?>Tienes <b><?= (int) $sinLeer ?></b> nueva<?= $sinLeer === 1 ? '' : 's' ?> (resaltada<?= $sinLeer === 1 ? '' : 's' ?> abajo); al abrir esta página quedan marcadas como leídas.
        <?php else: ?>No tienes notificaciones nuevas.<?php endif; ?></p>

    <?php as_mensajes(); ?>

    <?php if (!$listo): ?>
        <div class="as-msg aviso">Las notificaciones aún no están instaladas (falta la migración 002).</div>
    <?php else: ?>

    <?php if (!$lista): ?>
        <div class="as-card"><div class="as-vacio">No hay notificaciones.</div></div>
    <?php endif; ?>

    <?php foreach ($lista as $n): ?>
        <div class="as-not <?= $n['leida'] ? '' : 'nueva' ?>">
            <div>
                <h3><?php if (!$n['leida']): ?><span class="as-estado PENDIENTE" style="margin-right:6px">Nueva</span><?php endif; ?><?= e($n['titulo']) ?></h3>
                <p><?= e($n['mensaje']) ?></p>
                <small><?= e(date('d/m/Y H:i', strtotime($n['fecha']))) ?></small>
            </div>
            <div class="acciones">
                <?php if ($n['url'] !== '' && $n['url'] !== 'notificaciones/index.php'): ?>
                    <a class="as-btn chico" href="<?= e(PORTAL_URL . '/' . ltrim($n['url'], '/')) ?>">Ver</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>

    <?php as_paginacion($p); ?>

    <?php endif; ?>
</div>
<?php as_pie(); ?>
