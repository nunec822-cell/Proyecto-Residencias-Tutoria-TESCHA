<?php
/*=========================================================
    TUTOR · PIT (Programa Institucional de Tutorías)
    Actividades que publica el administrador, del semestre actual
    (con selector para ver otros semestres). El tutor las reporta con
    evidencia (obligatoria) y observaciones. Si el administrador
    devuelve un reporte, vuelve a "Por realizar" con su comentario.
    Aquí NO se muestra el semáforo de colores: es solo para el administrador.
=========================================================*/

require_once __DIR__ . '/../../../core/bootstrap.php';
require_once __DIR__ . '/../../sesion.php';
requerir_permiso('pit.reportar');
include __DIR__ . '/../../base_pit/conect_pit.php';
require_once __DIR__ . '/../../includes_pit/asesorias_vista.php';

$idTutor  = (int) $_SESSION['id_usuario'];
$listo    = sist_pit_listo($conn);
$idFiltro = (int) ($_GET['id'] ?? 0);

$todas    = $listo ? sist_pit_actividades_de_tutor($conn, $idTutor) : [];
$actual   = sist_pit_periodo_actual();
$periodos = array_values(array_unique(array_map(fn($a) => $a['periodo'], $todas)));

/* Si llega con ?id= (desde una notificación), se abre el semestre de esa actividad */
$periodo = isset($_GET['periodo']) ? (string) $_GET['periodo'] : $actual;
foreach ($todas as $a) {
    if ($idFiltro && (int) $a['id_actividad'] === $idFiltro && !isset($_GET['periodo'])) {
        $periodo = $a['periodo'];
    }
}

$actividades = $periodo === '' ? $todas : array_values(array_filter($todas, fn($a) => $a['periodo'] === $periodo));
$pendientes  = array_values(array_filter($actividades, fn($a) => !sist_pit_entregada($a)));
$enviadas    = array_values(array_filter($actividades, fn($a) => sist_pit_entregada($a)));

/* Pendientes de otros semestres (para avisar que existen) */
$pendOtros = count(array_filter($todas, fn($a) => !sist_pit_entregada($a) && $a['periodo'] !== $periodo && $periodo !== ''));

as_cabecera('PIT · Actividades');
include __DIR__ . '/../../includes_pit/sidebar_tutor.php';
?>
<link rel="stylesheet" href="assets/pit.css?v=<?= (int) @filemtime(__DIR__ . '/assets/pit.css') ?>">

<div class="as-contenedor">
    <h1>PIT · Programa Institucional de Tutorías</h1>
    <p class="as-sub">
        Actividades del programa institucional que debes realizar. Al terminar cada una, presiona
        <b>Reportar</b>, adjunta la evidencia y envíala.
    </p>

    <?php as_mensajes(); ?>

    <?php if (!$listo): ?>
        <div class="as-card"><div class="as-vacio">El módulo PIT aún no está instalado. Pide al administrador que aplique
            las migraciones 006 y 008.</div></div>
    <?php else: ?>

    <form method="GET" class="pit-filtros">
        <label>Semestre
            <select name="periodo" onchange="this.form.submit()">
                <?php if (!in_array($actual, $periodos, true)): ?>
                    <option value="<?= e($actual) ?>" <?= $periodo === $actual ? 'selected' : '' ?>><?= e($actual) ?> (actual)</option>
                <?php endif; ?>
                <?php foreach ($periodos as $p): ?>
                    <option value="<?= e($p) ?>" <?= $p === $periodo ? 'selected' : '' ?>><?= e($p) ?><?= $p === $actual ? ' (actual)' : '' ?></option>
                <?php endforeach; ?>
                <option value="" <?= $periodo === '' ? 'selected' : '' ?>>Todos los semestres</option>
            </select>
        </label>
    </form>

    <?php if ($pendOtros): ?>
        <div class="as-msg aviso">⚠ Tienes <?= $pendOtros ?> actividad<?= $pendOtros === 1 ? '' : 'es' ?> pendiente<?= $pendOtros === 1 ? '' : 's' ?> de otro semestre.
            <a href="?periodo=">Ver todas</a></div>
    <?php endif; ?>

    <h2>Por realizar (<?= count($pendientes) ?>)</h2>
    <?php if (!$pendientes): ?>
        <div class="as-card"><div class="as-vacio">No tienes actividades del PIT pendientes en este semestre. 🎉</div></div>
    <?php endif; ?>

    <?php foreach ($pendientes as $i => $a): $id = (int) $a['id_actividad']; $devuelta = ($a['revision'] ?? '') === 'DEVUELTO'; ?>
        <div class="as-item pit-item <?= $idFiltro === $id ? 'destacada' : '' ?>" id="act-<?= $id ?>">
            <header>
                <h3>Act. <?= $i + 1 ?> · <?= e($a['titulo']) ?></h3>
                <span class="pit-fecha"><i class="fa-regular fa-calendar"></i> Fecha límite: <b><?= e(sist_fecha_corta($a['fecha_limite'])) ?></b></span>
            </header>
            <div class="as-motivo"><?= e($a['descripcion']) ?></div>

            <?php if ($devuelta): ?>
                <div class="pit-devuelto">
                    <b>Devuelta para corregir<?= $a['fecha_revision'] ? ' el ' . e(sist_fecha_corta($a['fecha_revision'])) : '' ?>:</b>
                    <?= e($a['comentario_revision'] ?? '') ?>
                </div>
            <?php endif; ?>

            <details class="pit-reportar" <?= $idFiltro === $id ? 'open' : '' ?>>
                <summary class="as-btn"><i class="fa-solid fa-upload"></i> <?= $devuelta ? 'Corregir y reenviar' : 'Reportar' ?></summary>
                <?php pit_formulario($id, $devuelta); ?>
            </details>
        </div>
    <?php endforeach; ?>

    <h2>Enviadas (<?= count($enviadas) ?>)</h2>
    <?php if (!$enviadas): ?>
        <div class="as-card"><div class="as-vacio">Aún no has enviado actividades en este semestre.</div></div>
    <?php endif; ?>

    <?php foreach ($enviadas as $a): $id = (int) $a['id_actividad']; ?>
        <div class="as-item pit-item <?= $idFiltro === $id ? 'destacada' : '' ?>" id="act-<?= $id ?>">
            <header>
                <h3><?= e($a['titulo']) ?></h3>
                <span class="pit-estado-neutro"><i class="fa-solid fa-check"></i> <?= e(sist_pit_estado_tutor($a)) ?></span>
            </header>
            <div class="as-datos">
                <div><b>Fecha límite:</b> <?= e(sist_fecha_corta($a['fecha_limite'])) ?></div>
                <div><b>Reportada el:</b> <?= e(sist_fecha_corta($a['fecha_reporte'])) ?></div>
                <div><b>Evidencia:</b>
                    <a href="evidencia.php?id=<?= (int) $a['id_reporte'] ?>" target="_blank" rel="noopener"><?= e($a['evidencia_nombre'] ?: 'Ver archivo') ?></a>
                </div>
            </div>
            <?php if (trim((string) $a['observaciones']) !== ''): ?>
                <div class="as-motivo"><b>Tus observaciones:</b> <?= e($a['observaciones']) ?></div>
            <?php endif; ?>
            <?php if ($a['revision'] === 'ACEPTADO' && !empty($a['comentario_revision'])): ?>
                <div class="as-motivo"><b>Comentario del administrador:</b> <?= e($a['comentario_revision']) ?></div>
            <?php endif; ?>

            <?php if ($a['revision'] !== 'ACEPTADO'): ?>
            <details class="pit-reportar">
                <summary class="as-btn sec chico"><i class="fa-solid fa-rotate"></i> Corregir reporte</summary>
                <?php pit_formulario($id, true); ?>
            </details>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <?php endif; ?>
</div>
<?php
as_pie();

/** Formulario de reporte: Evidencia * + Observaciones + Enviar */
function pit_formulario(int $idActividad, bool $corregir): void
{
    ?>
    <form class="as-form pit-form" method="POST" action="acciones/reportar.php" enctype="multipart/form-data">
        <?= sist_csrf_campo() ?>
        <?php if ($corregir): ?>
            <div class="as-ancho pit-ayuda">Al enviar se reemplazan la evidencia y las observaciones anteriores.</div>
        <?php endif; ?>
        <input type="hidden" name="id_actividad" value="<?= $idActividad ?>">
        <div class="as-ancho">
            <label for="evidencia-<?= $idActividad ?>">Evidencia *</label>
            <input type="file" id="evidencia-<?= $idActividad ?>" name="evidencia" required accept=".pdf,.jpg,.jpeg,.png,.webp">
            <small class="pit-ayuda">PDF o imagen (JPG, PNG, WEBP) · máximo <?= (int) (SIST_MAX_SUBIDA / 1048576) ?> MB</small>
        </div>
        <div class="as-ancho">
            <label for="obs-<?= $idActividad ?>">Observaciones</label>
            <textarea id="obs-<?= $idActividad ?>" name="observaciones" maxlength="2000" placeholder="Comentarios sobre cómo se realizó la actividad..."></textarea>
        </div>
        <div class="as-ancho">
            <button type="submit" class="as-btn verde"><i class="fa-solid fa-paper-plane"></i> Enviar</button>
        </div>
    </form>
    <?php
}
