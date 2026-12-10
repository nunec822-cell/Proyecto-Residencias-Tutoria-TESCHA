<?php
/*=========================================================
    ADMINISTRADOR · PIT (Programa Institucional de Tutorías)
    1) Publicar actividades con semestre y fecha límite (se avisa a todos los tutores).
    2) Seguimiento por tutor con SEMÁFORO (solo el administrador lo ve):
         verde    = reportada a tiempo / aceptada
         amarillo = pendiente y la fecha límite está cerca
         rojo     = vencida sin reportar, o reportada tarde
         gris     = pendiente, aún con tiempo
    3) Revisar cada reporte: aceptar o devolver con comentario.
    4) Exportar el seguimiento a Excel (CSV).
    Por defecto se muestra el semestre actual.
=========================================================*/

require_once __DIR__ . '/../../../core/bootstrap.php';
require_once __DIR__ . '/../../sesion.php';
requerir_permiso('pit.gestionar');
include __DIR__ . '/../../base_pit/conect_pit.php';
require_once __DIR__ . '/../../includes_pit/asesorias_vista.php';

$listo = sist_pit_listo($conn);

/* Filtros: semestre (por defecto el actual) y carrera del tutor */
$periodos = $listo ? sist_pit_periodos($conn) : [];
$actual   = sist_pit_periodo_actual();
$periodo  = isset($_GET['periodo']) ? (string) $_GET['periodo'] : $actual;
if ($periodo !== '' && !in_array($periodo, $periodos, true) && $periodo !== $actual) {
    $periodo = $actual;
}

$todosTutores = $listo ? sist_pit_tutores($conn) : [];
$carreras = array_values(array_unique(array_filter(array_map(fn($t) => $t['carrera'], $todosTutores))));
sort($carreras);
$carrera = (string) ($_GET['carrera'] ?? '');
if (!in_array($carrera, $carreras, true)) {
    $carrera = '';
}

$seg = $listo ? sist_pit_seguimiento($conn, $periodo, $carrera)
              : ['actividades' => [], 'tutores' => [], 'celdas' => [], 'totales' => ['verde' => 0, 'amarillo' => 0, 'rojo' => 0, 'gris' => 0, 'por_revisar' => 0]];
['actividades' => $actividades, 'tutores' => $tutores, 'celdas' => $celdas, 'totales' => $totales] = $seg;

$idAbierta = (int) ($_GET['id'] ?? 0);
$filtros   = ['periodo' => $periodo, 'carrera' => $carrera];

as_cabecera('PIT · Seguimiento');
include __DIR__ . '/../../includes_pit/sidebar_admin.php';
?>
<link rel="stylesheet" href="<?= e(PORTAL_URL) ?>/MOD_TUTOR/pit/assets/pit.css?v=<?= (int) @filemtime(SIST_ROOT . '/portal/MOD_TUTOR/pit/assets/pit.css') ?>">

<div class="as-contenedor">
    <h1>PIT · Programa Institucional de Tutorías</h1>
    <p class="as-sub">
        Publica las actividades que deben realizar los tutores, revisa sus reportes y consulta quién va al corriente.
        El semáforo de colores solo lo ves tú; los tutores ven únicamente si su actividad está pendiente, en revisión, aceptada o devuelta.
    </p>

    <?php as_mensajes(); ?>

    <?php if (!$listo): ?>
        <div class="as-card"><div class="as-vacio">Faltan migraciones en la base de datos: aplica
            <code>006_pit_pat_cuentas_tutor.sql</code> y <code>008_pit_revision_periodo.sql</code>.</div></div>
    <?php else: ?>

    <div class="as-card">
        <h2><i class="fa-solid fa-file-circle-plus"></i> Nueva actividad del PIT</h2>
        <form class="as-form" method="POST" action="acciones/guardar.php">
            <?= sist_csrf_campo() ?>
            <div class="as-ancho">
                <label for="titulo">Título *</label>
                <input type="text" id="titulo" name="titulo" maxlength="200" required placeholder="Ej. Entrevista inicial con tutorados">
            </div>
            <div class="as-ancho">
                <label for="descripcion">Descripción / instrucciones *</label>
                <textarea id="descripcion" name="descripcion" maxlength="3000" required></textarea>
            </div>
            <div>
                <label for="periodo_nuevo">Semestre *</label>
                <select id="periodo_nuevo" name="periodo" required>
                    <?php foreach (sist_pit_periodos_sugeridos() as $p): ?>
                        <option value="<?= e($p) ?>" <?= $p === $actual ? 'selected' : '' ?>><?= e($p) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="fecha_limite">Fecha límite *</label>
                <input type="date" id="fecha_limite" name="fecha_limite" min="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="as-ancho">
                <button type="submit" class="as-btn"><i class="fa-solid fa-paper-plane"></i> Publicar y avisar a los tutores</button>
            </div>
        </form>
    </div>

    <div class="as-card">
        <h2><i class="fa-solid fa-traffic-light"></i> Seguimiento</h2>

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
            <?php if ($carreras): ?>
            <label>Carrera del tutor
                <select name="carrera" onchange="this.form.submit()">
                    <option value="">Todas</option>
                    <?php foreach ($carreras as $c): ?>
                        <option value="<?= e($c) ?>" <?= $c === $carrera ? 'selected' : '' ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php endif; ?>
            <a class="as-btn sec chico" href="exportar.php?<?= e(http_build_query($filtros)) ?>">
                <i class="fa-solid fa-file-excel"></i> Exportar a Excel
            </a>
        </form>

        <div class="pit-leyenda">
            <span class="pit-sem verde">A tiempo / aceptada · <?= $totales['verde'] ?></span>
            <span class="pit-sem amarillo">Por vencer (≤ <?= (int) SIST_PIT_DIAS_ALERTA ?> días) · <?= $totales['amarillo'] ?></span>
            <span class="pit-sem rojo">Vencida o tarde · <?= $totales['rojo'] ?></span>
            <span class="pit-sem gris">Pendiente en plazo · <?= $totales['gris'] ?></span>
            <?php if ($totales['por_revisar'] > 0): ?>
                <span class="pit-estado-neutro"><i class="fa-solid fa-magnifying-glass"></i> Reportes por revisar · <?= $totales['por_revisar'] ?></span>
            <?php endif; ?>
        </div>

        <?php if (!$actividades): ?>
            <div class="as-vacio">No hay actividades del PIT <?= $periodo !== '' ? 'en ' . e($periodo) : 'publicadas' ?>.</div>
        <?php elseif (!$tutores): ?>
            <div class="as-vacio">No hay cuentas de tutor activas<?= $carrera ? ' en esta carrera' : '' ?>.</div>
        <?php endif; ?>

        <?php foreach ($actividades as $i => $a):
            $idA = (int) $a['id_actividad'];
            $hechas = 0;
            $porRevisar = 0;
            foreach ($tutores as $t) {
                $rep = $celdas[$idA][(int) $t['id_usuario']]['rep'];
                if (sist_pit_entregada($rep)) { $hechas++; }
                if ($rep && $rep['revision'] === 'PENDIENTE') { $porRevisar++; }
            }
            $pct = $tutores ? (int) round($hechas * 100 / count($tutores)) : 0;
        ?>
            <details class="as-item" <?= $idAbierta === $idA ? 'open' : '' ?> id="act-<?= $idA ?>">
                <summary style="cursor:pointer">
                    <strong>Act. <?= $i + 1 ?> · <?= e($a['titulo']) ?></strong>
                    — <?= e($a['periodo']) ?> · límite <?= e(sist_fecha_corta($a['fecha_limite'])) ?>
                    · entregada por <?= $hechas ?> de <?= count($tutores) ?> tutores
                    <?php if ($porRevisar): ?> · <b><?= $porRevisar ?> por revisar</b><?php endif; ?>
                    <div class="pit-barra"><span style="width:<?= $pct ?>%"></span></div>
                </summary>

                <div class="as-motivo" style="margin-top:12px"><?= e($a['descripcion']) ?></div>

                <?php if ($tutores): ?>
                <div class="pit-tabla-wrap">
                    <table class="pit-tabla">
                        <thead><tr><th>Tutor</th><th>Carrera</th><th>Estado</th><th>Evidencia</th><th>Observaciones</th><th>Revisión</th></tr></thead>
                        <tbody>
                        <?php foreach ($tutores as $t):
                            $c = $celdas[$idA][(int) $t['id_usuario']];
                            $rep = $c['rep']; ?>
                            <tr>
                                <td><?= e($t['tutor']) ?></td>
                                <td><?= e($t['carrera']) ?></td>
                                <td>
                                    <span class="pit-sem <?= e($c['sem']['color']) ?>"><?= e($c['sem']['texto']) ?></span>
                                    <?php if ($rep): ?><small>Enviado <?= e(date('d/m/Y H:i', strtotime($rep['fecha_reporte']))) ?></small><?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($rep): ?>
                                        <a href="<?= e(PORTAL_URL) ?>/MOD_TUTOR/pit/evidencia.php?id=<?= (int) $rep['id_reporte'] ?>" target="_blank" rel="noopener">
                                            <?= e($rep['evidencia_nombre'] ?: 'Ver archivo') ?>
                                        </a>
                                    <?php else: ?>—<?php endif; ?>
                                </td>
                                <td><?= $rep ? e($rep['observaciones'] ?? '') : '' ?></td>
                                <td>
                                    <?php if (!$rep): ?>
                                        —
                                    <?php elseif ($rep['revision'] === 'PENDIENTE'): ?>
                                        <form method="POST" action="acciones/revisar.php" class="pit-revisar">
                                            <?= sist_csrf_campo() ?>
                                            <input type="hidden" name="id_reporte" value="<?= (int) $rep['id_reporte'] ?>">
                                            <input type="hidden" name="volver" value="<?= e(http_build_query($filtros + ['id' => $idA])) ?>">
                                            <input type="text" name="comentario" maxlength="1000" placeholder="Comentario (obligatorio si devuelves)">
                                            <div>
                                                <button type="submit" name="decision" value="ACEPTADO" class="as-btn verde chico">Aceptar</button>
                                                <button type="submit" name="decision" value="DEVUELTO" class="as-btn sec chico">Devolver</button>
                                            </div>
                                        </form>
                                    <?php else: ?>
                                        <b><?= $rep['revision'] === 'ACEPTADO' ? 'Aceptado' : 'Devuelto' ?></b>
                                        <?php if ($rep['fecha_revision']): ?><small><?= e(sist_fecha_corta($rep['fecha_revision'])) ?></small><?php endif; ?>
                                        <?php if (!empty($rep['comentario_revision'])): ?><small><?= e($rep['comentario_revision']) ?></small><?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

                <form method="POST" action="acciones/estado.php" style="margin-top:12px">
                    <?= sist_csrf_campo() ?>
                    <input type="hidden" name="id_actividad" value="<?= $idA ?>">
                    <input type="hidden" name="accion" value="desactivar">
                    <input type="hidden" name="volver" value="<?= e(http_build_query($filtros)) ?>">
                    <button type="submit" class="as-btn sec chico"><i class="fa-solid fa-eye-slash"></i> Desactivar actividad</button>
                    <small style="color:#64748b;margin-left:6px">Los tutores dejan de verla. No se borra nada y puedes activarla de nuevo.</small>
                </form>
            </details>
        <?php endforeach; ?>
    </div>

    <?php $desactivadas = sist_pit_desactivadas($conn, $periodo); ?>
    <?php if ($desactivadas): ?>
    <div class="as-card" id="desactivadas">
        <h2><i class="fa-solid fa-eye-slash"></i> Actividades desactivadas (<?= count($desactivadas) ?>)</h2>
        <p class="as-sub" style="margin-top:-6px">Los tutores no las ven. Se conservan sus reportes y evidencias; puedes activarlas de nuevo.</p>
        <ul class="pit-lista">
            <?php foreach ($desactivadas as $d): ?>
                <li>
                    <div>
                        <div class="pit-titulo"><?= e($d['titulo']) ?></div>
                        <span class="pit-fecha"><?= e($d['periodo']) ?> · límite <?= e(sist_fecha_corta($d['fecha_limite'])) ?>
                            · <?= (int) $d['reportes'] ?> reporte<?= (int) $d['reportes'] === 1 ? '' : 's' ?> guardado<?= (int) $d['reportes'] === 1 ? '' : 's' ?></span>
                    </div>
                    <form method="POST" action="acciones/estado.php">
                        <?= sist_csrf_campo() ?>
                        <input type="hidden" name="id_actividad" value="<?= (int) $d['id_actividad'] ?>">
                        <input type="hidden" name="accion" value="activar">
                        <input type="hidden" name="volver" value="<?= e(http_build_query($filtros + ['id' => (int) $d['id_actividad']])) ?>">
                        <button type="submit" class="as-btn verde chico"><i class="fa-solid fa-eye"></i> Activar</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <?php endif; ?>
</div>
<?php as_pie(); ?>
