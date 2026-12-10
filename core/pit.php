<?php
/*=========================================================
    SIST - PIT (Programa Institucional de Tutorías)

    El administrador publica actividades (con semestre y fecha límite)
    y cada tutor las reporta con evidencia (obligatoria) y observaciones.
    El administrador revisa cada reporte: lo ACEPTA o lo DEVUELVE con
    un comentario para que el tutor lo corrija.

    El SEMÁFORO (verde / amarillo / rojo) es SOLO para el
    administrador. Al tutor se le muestra únicamente si la
    actividad está pendiente, en revisión, aceptada o devuelta.

    Requiere las migraciones 006 y 008.
=========================================================*/

/* Días antes de la fecha límite en que una actividad pendiente pasa a amarillo */
if (!defined('SIST_PIT_DIAS_ALERTA')) {
    define('SIST_PIT_DIAS_ALERTA', 5);
}

/* Carpeta (no pública) de evidencias del PIT */
function sist_pit_carpeta(): string
{
    $dir = SIST_ROOT . '/portal/uploads/pit';

    /* Si la carpeta no existe (instalación nueva) se crea ya bloqueada para la web */
    if (!is_file($dir . '/.htaccess')) {
        @mkdir($dir, 0755, true);
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }

    return $dir;
}

/** ¿Están aplicadas las migraciones 006 y 008? */
function sist_pit_listo(mysqli $conn): bool
{
    static $listo = null;

    if ($listo === null) {
        try {
            $r = $conn->query("SHOW COLUMNS FROM pit_reportes LIKE 'revision'");
            $listo = $r && $r->num_rows > 0;
        } catch (Throwable $e) {
            $listo = false;
        }
    }

    return $listo;
}

/** ¿La migración 006 ya agregó personal_academico.tipo_cuenta? */
function sist_cuentas_tutor_listas(mysqli $conn): bool
{
    static $listo = null;

    if ($listo === null) {
        try {
            $r = $conn->query("SHOW COLUMNS FROM personal_academico LIKE 'tipo_cuenta'");
            $listo = $r && $r->num_rows > 0;
        } catch (Throwable $e) {
            $listo = false;
        }
    }

    return $listo;
}

/* ---------------------------------------------------------
   Semestres (periodos del TecNM: Ene-Jun y Ago-Dic)
--------------------------------------------------------- */

function sist_pit_periodo_de(string $fecha): string
{
    $t = strtotime($fecha) ?: time();

    return ((int) date('n', $t) <= 7 ? 'Ene-Jun ' : 'Ago-Dic ') . date('Y', $t);
}

function sist_pit_periodo_actual(): string
{
    return sist_pit_periodo_de(date('Y-m-d'));
}

/** Semestre anterior, actual y siguiente (para el formulario) */
function sist_pit_periodos_sugeridos(): array
{
    $y = (int) date('Y');
    $todos = [];
    foreach ([$y - 1, $y, $y + 1] as $a) {
        $todos[] = 'Ene-Jun ' . $a;
        $todos[] = 'Ago-Dic ' . $a;
    }
    $i = array_search(sist_pit_periodo_actual(), $todos, true);

    return array_slice($todos, max(0, $i - 1), 3);
}

/** Semestres que tienen actividades activas (más reciente primero) */
function sist_pit_periodos(mysqli $conn): array
{
    $filas = sist_db_filas(
        $conn,
        "SELECT periodo, MAX(fecha_limite) AS orden FROM pit_actividades
         WHERE estado = 'ACTIVA' AND periodo <> '' GROUP BY periodo ORDER BY orden DESC"
    );

    return array_map(fn($f) => $f['periodo'], $filas);
}

/* ---------------------------------------------------------
   Estado del reporte
--------------------------------------------------------- */

/** ¿Cuenta como entregada? (un reporte DEVUELTO vuelve a estar pendiente) */
function sist_pit_entregada(?array $rep): bool
{
    return $rep && !empty($rep['id_reporte']) && ($rep['revision'] ?? 'PENDIENTE') !== 'DEVUELTO';
}

/** Texto neutro (sin colores) del estado para el tutor */
function sist_pit_estado_tutor(?array $rep): string
{
    if (!$rep || empty($rep['id_reporte'])) {
        return 'Pendiente';
    }

    return [
        'PENDIENTE' => 'Enviada · en revisión',
        'ACEPTADO'  => 'Aceptada',
        'DEVUELTO'  => 'Devuelta para corregir',
    ][$rep['revision'] ?? 'PENDIENTE'] ?? 'Enviada';
}

/**
 * Semáforo de una actividad para un tutor (SOLO administrador).
 * @return array ['color' => verde|amarillo|rojo|gris, 'texto' => ...]
 */
function sist_pit_semaforo(string $fechaLimite, ?string $fechaReporte, ?int $hoy = null, string $revision = 'PENDIENTE'): array
{
    $hoy    = $hoy ?? strtotime(date('Y-m-d'));
    $limite = strtotime($fechaLimite);

    if ($fechaReporte && $revision !== 'DEVUELTO') {
        $aTiempo = strtotime(substr($fechaReporte, 0, 10)) <= $limite;

        if ($revision === 'ACEPTADO') {
            return $aTiempo
                ? ['color' => 'verde', 'texto' => 'Aceptada']
                : ['color' => 'rojo',  'texto' => 'Aceptada (entregó tarde)'];
        }

        return $aTiempo
            ? ['color' => 'verde', 'texto' => 'Reportada a tiempo (por revisar)']
            : ['color' => 'rojo',  'texto' => 'Reportada tarde (por revisar)'];
    }

    $pre = $revision === 'DEVUELTO' && $fechaReporte ? 'Devuelta · ' : '';

    if ($hoy > $limite) {
        return ['color' => 'rojo', 'texto' => $pre . 'Vencida sin reportar'];
    }

    $dias = (int) round(($limite - $hoy) / 86400);

    if ($dias <= SIST_PIT_DIAS_ALERTA) {
        return ['color' => 'amarillo', 'texto' => $pre . ($dias === 0 ? 'Vence hoy' : 'Vence en ' . $dias . ' día' . ($dias === 1 ? '' : 's'))];
    }

    return ['color' => 'gris', 'texto' => $pre . 'Pendiente (en plazo)'];
}

/* ---------------------------------------------------------
   Consultas
--------------------------------------------------------- */

/** Cuentas de tutor activas, con nombre y carrera */
function sist_pit_tutores(mysqli $conn): array
{
    return sist_db_filas(
        $conn,
        "SELECT DISTINCT u.id_usuario, COALESCE(" . sist_sql_nombre('pa') . ", u.usuario) AS tutor, COALESCE(pa.carrera, '') AS carrera
         FROM usuarios u
         JOIN usuario_tipo ut ON ut.id_usuario = u.id_usuario AND ut.activo = 1
         JOIN tipos t         ON t.id_tipo = ut.id_tipo AND t.nombre = 'TUTOR'
         LEFT JOIN personal_academico pa ON pa.id_usuario = u.id_usuario
         WHERE u.activo = 1
         ORDER BY pa.carrera, tutor"
    );
}

/** Actividades activas del PIT (opcional: de un semestre) */
function sist_pit_actividades(mysqli $conn, string $periodo = ''): array
{
    $sql = "SELECT id_actividad, titulo, descripcion, fecha_limite, periodo, fecha_creacion
            FROM pit_actividades
            WHERE estado = 'ACTIVA'";

    if ($periodo !== '') {
        return sist_db_filas($conn, $sql . " AND periodo = ? ORDER BY fecha_limite ASC, id_actividad ASC", 's', [$periodo]);
    }

    return sist_db_filas($conn, $sql . " ORDER BY fecha_limite ASC, id_actividad ASC");
}

/** Actividades del PIT con el reporte (si existe) de un tutor. Primero las que debe hacer. */
function sist_pit_actividades_de_tutor(mysqli $conn, int $idTutor): array
{
    return sist_db_filas(
        $conn,
        "SELECT a.id_actividad, a.titulo, a.descripcion, a.fecha_limite, a.periodo,
                r.id_reporte, r.evidencia_nombre, r.observaciones, r.fecha_reporte,
                r.revision, r.comentario_revision, r.fecha_revision
         FROM pit_actividades a
         LEFT JOIN pit_reportes r ON r.id_actividad = a.id_actividad AND r.id_tutor = ?
         WHERE a.estado = 'ACTIVA'
         ORDER BY (r.id_reporte IS NOT NULL AND r.revision <> 'DEVUELTO'), a.fecha_limite ASC, a.id_actividad ASC",
        'i',
        [$idTutor]
    );
}

/** Todos los reportes de actividades activas, indexados [id_actividad][id_tutor] */
function sist_pit_reportes_mapa(mysqli $conn): array
{
    $mapa = [];
    $filas = sist_db_filas(
        $conn,
        "SELECT r.id_reporte, r.id_actividad, r.id_tutor, r.evidencia_nombre, r.observaciones, r.fecha_reporte,
                r.revision, r.comentario_revision, r.fecha_revision
         FROM pit_reportes r
         JOIN pit_actividades a ON a.id_actividad = r.id_actividad AND a.estado = 'ACTIVA'"
    );

    foreach ($filas as $f) {
        $mapa[(int) $f['id_actividad']][(int) $f['id_tutor']] = $f;
    }

    return $mapa;
}

/**
 * Matriz de seguimiento (admin y exportación).
 * @return array ['actividades' => [...], 'tutores' => [...], 'celdas' => [idA][idT] => ['sem','rep'], 'totales' => [...]]
 */
function sist_pit_seguimiento(mysqli $conn, string $periodo = '', string $carrera = ''): array
{
    $actividades = sist_pit_actividades($conn, $periodo);
    $tutores     = sist_pit_tutores($conn);
    $reportes    = sist_pit_reportes_mapa($conn);

    if ($carrera !== '') {
        $tutores = array_values(array_filter($tutores, fn($t) => $t['carrera'] === $carrera));
    }

    $totales = ['verde' => 0, 'amarillo' => 0, 'rojo' => 0, 'gris' => 0, 'por_revisar' => 0];
    $celdas  = [];

    foreach ($actividades as $a) {
        $idA = (int) $a['id_actividad'];
        foreach ($tutores as $t) {
            $idT = (int) $t['id_usuario'];
            $rep = $reportes[$idA][$idT] ?? null;
            $sem = sist_pit_semaforo($a['fecha_limite'], $rep['fecha_reporte'] ?? null, null, $rep['revision'] ?? 'PENDIENTE');
            $celdas[$idA][$idT] = ['sem' => $sem, 'rep' => $rep];
            $totales[$sem['color']]++;
            if ($rep && $rep['revision'] === 'PENDIENTE') {
                $totales['por_revisar']++;
            }
        }
    }

    return compact('actividades', 'tutores', 'celdas', 'totales');
}

/* ---------------------------------------------------------
   Acciones
--------------------------------------------------------- */

/**
 * Publica una actividad del PIT y avisa a todos los tutores (campanita + correo).
 * @return array ['ok' => bool, 'error' => string, 'id' => int]
 */
function sist_pit_crear(mysqli $conn, int $idAdmin, string $titulo, string $descripcion, string $fechaLimite, string $periodo = ''): array
{
    $titulo      = trim($titulo);
    $descripcion = trim($descripcion);
    $periodo     = trim($periodo);
    $fecha       = DateTime::createFromFormat('Y-m-d', $fechaLimite);

    if ($titulo === '' || $descripcion === '') {
        return ['ok' => false, 'error' => 'El título y la descripción son obligatorios.'];
    }
    if (mb_strlen($titulo) > 200) {
        return ['ok' => false, 'error' => 'El título supera los 200 caracteres.'];
    }
    if (mb_strlen($descripcion) > 3000) {
        return ['ok' => false, 'error' => 'La descripción supera los 3000 caracteres.'];
    }
    if (!$fecha || $fecha->format('Y-m-d') !== $fechaLimite) {
        return ['ok' => false, 'error' => 'La fecha límite no es válida.'];
    }
    if ($fechaLimite < date('Y-m-d')) {
        return ['ok' => false, 'error' => 'La fecha límite no puede ser anterior a hoy.'];
    }
    if ($periodo === '') {
        $periodo = sist_pit_periodo_de($fechaLimite);
    }
    if (mb_strlen($periodo) > 30) {
        return ['ok' => false, 'error' => 'El semestre es demasiado largo (máximo 30 caracteres).'];
    }

    $conn->begin_transaction();

    try {
        $st = sist_db_preparar(
            $conn,
            "INSERT INTO pit_actividades (titulo, descripcion, fecha_limite, periodo, creado_por) VALUES (?, ?, ?, ?, ?)"
        );
        $st->bind_param('ssssi', $titulo, $descripcion, $fechaLimite, $periodo, $idAdmin);
        sist_db_ejecutar($st, 'crear actividad PIT');
        $id = (int) $conn->insert_id;
        $st->close();

        $ids = array_map(fn($t) => (int) $t['id_usuario'], sist_pit_tutores($conn));

        if (sist_asesorias_listo($conn)) {
            sist_notificar(
                $conn,
                $ids,
                'PIT_ACTIVIDAD',
                'Nueva actividad del PIT',
                'Se publicó la actividad "' . $titulo . '" (' . $periodo . '). Fecha límite para reportarla: '
                    . sist_fecha_corta($fechaLimite) . '.',
                'MOD_TUTOR/pit/index.php?id=' . $id
            );
        }

        $conn->commit();

        return ['ok' => true, 'error' => '', 'id' => $id, 'avisados' => count($ids)];
    } catch (Throwable $e) {
        $conn->rollback();
        sist_log('PIT crear: ' . $e->getMessage());

        return ['ok' => false, 'error' => 'No se pudo guardar la actividad.'];
    }
}

/**
 * Activa o desactiva una actividad del PIT. Nunca se borra nada: desactivada,
 * los tutores dejan de verla y se conservan sus reportes y evidencias.
 * ('ELIMINADA' es el valor interno de "desactivada").
 */
function sist_pit_cambiar_estado(mysqli $conn, int $idActividad, bool $activa): bool
{
    $estado = $activa ? 'ACTIVA' : 'ELIMINADA';
    $st = sist_db_preparar($conn, "UPDATE pit_actividades SET estado = ? WHERE id_actividad = ?");
    $st->bind_param('si', $estado, $idActividad);
    sist_db_ejecutar($st, 'estado actividad PIT');

    return (int) sist_db_valor($conn, "SELECT COUNT(*) FROM pit_actividades WHERE id_actividad = ?", 'i', [$idActividad]) > 0;
}

/** Actividades desactivadas (opcional: de un semestre), con cuántos reportes conservan */
function sist_pit_desactivadas(mysqli $conn, string $periodo = ''): array
{
    $sql = "SELECT a.id_actividad, a.titulo, a.periodo, a.fecha_limite,
                   (SELECT COUNT(*) FROM pit_reportes r WHERE r.id_actividad = a.id_actividad) AS reportes
            FROM pit_actividades a
            WHERE a.estado = 'ELIMINADA'";

    if ($periodo !== '') {
        return sist_db_filas($conn, $sql . " AND a.periodo = ? ORDER BY a.fecha_limite DESC", 's', [$periodo]);
    }

    return sist_db_filas($conn, $sql . " ORDER BY a.fecha_limite DESC");
}

/**
 * El tutor reporta una actividad: evidencia obligatoria + observaciones.
 * Si ya la había reportado (y no está aceptada), se reemplaza el reporte y vuelve a revisión.
 * @param array $archivo elemento de $_FILES
 */
function sist_pit_reportar(mysqli $conn, int $idTutor, int $idActividad, array $archivo, string $observaciones): array
{
    $observaciones = trim($observaciones);

    if (mb_strlen($observaciones) > 2000) {
        return ['ok' => false, 'error' => 'Las observaciones superan los 2000 caracteres.'];
    }

    $act = sist_db_filas(
        $conn,
        "SELECT id_actividad, titulo FROM pit_actividades WHERE id_actividad = ? AND estado = 'ACTIVA'",
        'i',
        [$idActividad]
    );
    if (!$act) {
        return ['ok' => false, 'error' => 'La actividad no existe o fue desactivada por el administrador.'];
    }

    $previo = sist_db_filas(
        $conn,
        "SELECT evidencia, revision FROM pit_reportes WHERE id_actividad = ? AND id_tutor = ?",
        'ii',
        [$idActividad, $idTutor]
    )[0] ?? null;

    if ($previo && $previo['revision'] === 'ACEPTADO') {
        return ['ok' => false, 'error' => 'Esta actividad ya fue aceptada; ya no se puede cambiar el reporte.'];
    }

    if (empty($archivo['name']) || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'La evidencia es obligatoria.'];
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'No se pudo subir la evidencia (máximo ' . (SIST_MAX_SUBIDA / 1048576) . ' MB).'];
    }

    $original = sist_nombre_subida($archivo['name']);
    $ext      = strtolower(pathinfo($original, PATHINFO_EXTENSION));

    if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true)) {
        return ['ok' => false, 'error' => 'La evidencia debe ser PDF o imagen (JPG, PNG, WEBP).'];
    }

    $nombre  = 'pit_' . $idActividad . '_' . $idTutor . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $destino = sist_pit_carpeta() . '/' . $nombre;

    if (!sist_mover_subida($archivo['tmp_name'], $destino)) {
        return ['ok' => false, 'error' => 'El archivo no es válido. Sube un PDF o una imagen de hasta ' . (SIST_MAX_SUBIDA / 1048576) . ' MB.'];
    }

    try {
        /* Un reporte nuevo o corregido vuelve a quedar "en revisión" */
        $st = sist_db_preparar(
            $conn,
            "INSERT INTO pit_reportes (id_actividad, id_tutor, evidencia, evidencia_nombre, observaciones, fecha_reporte, revision)
             VALUES (?, ?, ?, ?, ?, NOW(), 'PENDIENTE')
             ON DUPLICATE KEY UPDATE evidencia = VALUES(evidencia), evidencia_nombre = VALUES(evidencia_nombre),
                                     observaciones = VALUES(observaciones), fecha_reporte = NOW(),
                                     revision = 'PENDIENTE', fecha_revision = NULL, id_revisor = NULL"
        );
        $st->bind_param('iisss', $idActividad, $idTutor, $nombre, $original, $observaciones);
        sist_db_ejecutar($st, 'reportar PIT');
        $st->close();
    } catch (Throwable $e) {
        @unlink($destino);
        sist_log('PIT reportar: ' . $e->getMessage());

        return ['ok' => false, 'error' => 'No se pudo guardar el reporte.'];
    }

    if ($previo && $previo['evidencia'] && $previo['evidencia'] !== $nombre) {
        @unlink(sist_pit_carpeta() . '/' . basename((string) $previo['evidencia']));
    }

    return ['ok' => true, 'error' => '', 'reemplazo' => (bool) $previo];
}

/**
 * El administrador acepta o devuelve un reporte. Al devolverlo el comentario es obligatorio.
 * Se avisa al tutor (campanita + correo).
 */
function sist_pit_revisar(mysqli $conn, int $idRevisor, int $idReporte, string $decision, string $comentario): array
{
    $comentario = trim($comentario);

    if (!in_array($decision, ['ACEPTADO', 'DEVUELTO'], true)) {
        return ['ok' => false, 'error' => 'Decisión no válida.'];
    }
    if ($decision === 'DEVUELTO' && $comentario === '') {
        return ['ok' => false, 'error' => 'Escribe qué debe corregir el tutor.'];
    }
    if (mb_strlen($comentario) > 1000) {
        return ['ok' => false, 'error' => 'El comentario supera los 1000 caracteres.'];
    }

    $rep = sist_db_filas(
        $conn,
        "SELECT r.id_reporte, r.id_tutor, r.id_actividad, a.titulo
         FROM pit_reportes r JOIN pit_actividades a ON a.id_actividad = r.id_actividad
         WHERE r.id_reporte = ?",
        'i',
        [$idReporte]
    )[0] ?? null;

    if (!$rep) {
        return ['ok' => false, 'error' => 'El reporte no existe.'];
    }

    $conn->begin_transaction();

    try {
        $com = $comentario !== '' ? $comentario : null;
        $st  = sist_db_preparar(
            $conn,
            "UPDATE pit_reportes SET revision = ?, comentario_revision = ?, fecha_revision = NOW(), id_revisor = ?
             WHERE id_reporte = ?"
        );
        $st->bind_param('ssii', $decision, $com, $idRevisor, $idReporte);
        sist_db_ejecutar($st, 'revisar PIT');
        $st->close();

        if (sist_asesorias_listo($conn)) {
            $devuelto = $decision === 'DEVUELTO';
            sist_notificar(
                $conn,
                [(int) $rep['id_tutor']],
                $devuelto ? 'PIT_DEVUELTO' : 'PIT_ACEPTADO',
                $devuelto ? 'Tu reporte del PIT fue devuelto' : 'Tu reporte del PIT fue aceptado',
                $devuelto
                    ? 'Corrige la actividad "' . $rep['titulo'] . '" y vuelve a enviarla. Comentario: ' . $comentario
                    : 'La actividad "' . $rep['titulo'] . '" quedó aceptada.' . ($comentario !== '' ? ' Comentario: ' . $comentario : ''),
                'MOD_TUTOR/pit/index.php?id=' . (int) $rep['id_actividad']
            );
        }

        $conn->commit();

        return ['ok' => true, 'error' => '', 'id_actividad' => (int) $rep['id_actividad']];
    } catch (Throwable $e) {
        $conn->rollback();
        sist_log('PIT revisar: ' . $e->getMessage());

        return ['ok' => false, 'error' => 'No se pudo guardar la revisión.'];
    }
}

/** Datos de un reporte (para descargar la evidencia) */
function sist_pit_reporte(mysqli $conn, int $idReporte): ?array
{
    $f = sist_db_filas(
        $conn,
        "SELECT id_reporte, id_actividad, id_tutor, evidencia, evidencia_nombre FROM pit_reportes WHERE id_reporte = ?",
        'i',
        [$idReporte]
    );

    return $f[0] ?? null;
}
