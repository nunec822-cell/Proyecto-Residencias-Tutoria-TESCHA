<?php
/*=========================================================
    SIST - RECORDATORIOS AUTOMÁTICOS (campanita + correo)

    Mientras algo siga pendiente se le vuelve a recordar a quien
    le toca resolverlo:

      Cada SIST_RECORDATORIO_CANALIZACION_DIAS (7):
        - Asesoría sin profesor/horario asignado  -> jefe(s) de carrera (o admin si no hay)
        - Canalización (Anexo 14) sin tomar       -> tutor
        - Aviso de profesor sin resolver          -> tutor (canalizar o descartar)
        - Canalización psicológica sin psicólogo  -> psicólogos
      Cada SIST_RECORDATORIO_PIT_DIAS (3):
        - Actividad del PIT sin reportar          -> tutor

    El primer aviso (el que se manda al crear el pendiente) cuenta
    como punto de partida, así que el primer recordatorio llega N
    días después de ese aviso.

    ¿Cuándo se revisa?
      - Solo: cualquier página del portal que muestre la campanita
        lo revisa como máximo una vez por hora, DESPUÉS de entregar
        la página (nadie espera).
      - Opcional: tareas/recordatorios.php con el Programador de
        tareas de Windows / cron, para que corra aunque nadie entre.

    Requiere la migración 007 (y la 002 para notificar).
=========================================================*/

if (!defined('SIST_RECORDATORIO_CANALIZACION_DIAS')) {
    define('SIST_RECORDATORIO_CANALIZACION_DIAS', 7);
}
if (!defined('SIST_RECORDATORIO_PIT_DIAS')) {
    define('SIST_RECORDATORIO_PIT_DIAS', 3);
}
/* Tras la fecha límite se sigue recordando el PIT, pero no para siempre */
if (!defined('SIST_RECORDATORIO_PIT_MAX_DIAS_VENCIDA')) {
    define('SIST_RECORDATORIO_PIT_MAX_DIAS_VENCIDA', 30);
}
/* Cada cuánto (minutos) se revisa desde las páginas */
if (!defined('SIST_RECORDATORIO_REVISION_MIN')) {
    define('SIST_RECORDATORIO_REVISION_MIN', 60);
}

function sist_recordatorios_listo(mysqli $conn): bool
{
    static $listo = null;

    if ($listo === null) {
        try {
            $r = $conn->query("SHOW TABLES LIKE 'recordatorios_enviados'");
            $listo = $r && $r->num_rows > 0 && sist_asesorias_listo($conn);
        } catch (Throwable $e) {
            $listo = false;
        }
    }

    return $listo;
}

/**
 * Desde una página: si ya toca revisar, lo deja programado para DESPUÉS de
 * entregar la respuesta. Costo en la página: una consulta por clave primaria.
 */
function sist_recordatorios_programar(mysqli $conn): void
{
    static $hecho = false;

    if ($hecho || PHP_SAPI === 'cli' || defined('SIST_TESTING')) {
        return;
    }
    $hecho = true;

    try {
        if (!sist_recordatorios_listo($conn)) {
            return;
        }

        $ultima = sist_db_valor($conn, "SELECT ultima_ejecucion FROM tareas_programadas WHERE nombre = 'recordatorios'");

        if ($ultima && strtotime($ultima) > time() - SIST_RECORDATORIO_REVISION_MIN * 60) {
            return;
        }
    } catch (Throwable $e) {
        return;
    }

    register_shutdown_function(function () use ($conn) {
        $sePuedeCerrar = !headers_sent();   /* antes de terminar la respuesta */
        sist_respuesta_terminar();

        try {
            $conn->query('SELECT 1');
            $c = $conn;
        } catch (Throwable $e) {
            $c = sist_conectar('pit');
        }

        $r = sist_recordatorios_ejecutar($c);

        /* Los correos solo se envían aquí si la respuesta ya se pudo cerrar (redirecciones).
           En páginas normales el navegador seguiría "cargando" mientras se envían: se quedan
           en cola y salen con la siguiente acción de cualquier usuario o con la tarea programada. */
        if ($r['enviados'] > 0 && $sePuedeCerrar) {
            sist_correos_procesar($c, 20, false);
        }
    });
}

/**
 * Revisa todos los pendientes y manda los recordatorios que ya tocan.
 * @param bool $forzar ignora el "máximo una vez por hora" (lo usa la tarea programada)
 * @return array ['enviados' => n recordatorios, 'omitido' => bool]
 */
function sist_recordatorios_ejecutar(mysqli $conn, bool $forzar = false): array
{
    $r = ['enviados' => 0, 'omitido' => false];

    if (!sist_recordatorios_listo($conn)) {
        return ['enviados' => 0, 'omitido' => true];
    }

    /* Un solo proceso a la vez (dos páginas al mismo tiempo no duplican avisos) */
    $lock = $conn->query("SELECT GET_LOCK('sist_recordatorios', 0)");
    if (!$lock || (int) $lock->fetch_row()[0] !== 1) {
        return ['enviados' => 0, 'omitido' => true];
    }

    try {
        if (!$forzar) {
            $ultima = sist_db_valor($conn, "SELECT ultima_ejecucion FROM tareas_programadas WHERE nombre = 'recordatorios'");
            if ($ultima && strtotime($ultima) > time() - SIST_RECORDATORIO_REVISION_MIN * 60) {
                return ['enviados' => 0, 'omitido' => true];
            }
        }

        $conn->query("INSERT INTO tareas_programadas (nombre, ultima_ejecucion) VALUES ('recordatorios', NOW())
                      ON DUPLICATE KEY UPDATE ultima_ejecucion = NOW()");

        foreach (['sist_rec_asesorias', 'sist_rec_canalizaciones_tutor', 'sist_rec_psico_avisos',
                  'sist_rec_psico_sin_tomar', 'sist_rec_pit'] as $fn) {
            try {
                $r['enviados'] += $fn($conn);
            } catch (Throwable $e) {
                sist_log('recordatorios ' . $fn . ': ' . $e->getMessage());
            }
        }
    } finally {
        $conn->query("SELECT RELEASE_LOCK('sist_recordatorios')");
    }

    return $r;
}

/* ---------------------------------------------------------
   Piezas comunes
--------------------------------------------------------- */

/** Condición SQL "ya pasaron N días desde el último aviso" (o desde $base si nunca se recordó) */
function sist_rec_toca(string $base, int $dias): string
{
    return "COALESCE(re.ultimo_envio, $base) <= NOW() - INTERVAL $dias DAY";
}

/** Notifica y anota el recordatorio en una sola transacción */
function sist_rec_enviar(mysqli $conn, string $tipo, int $idRef, int $idUsuarioClave, array $destinatarios,
                         string $titulo, string $mensaje, string $ruta): int
{
    $conn->begin_transaction();

    try {
        $n = sist_notificar($conn, $destinatarios, 'RECORDATORIO', $titulo, $mensaje, $ruta);

        $st = sist_db_preparar(
            $conn,
            "INSERT INTO recordatorios_enviados (tipo, id_referencia, id_usuario, ultimo_envio)
             VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE ultimo_envio = NOW(), veces = veces + 1"
        );
        $st->bind_param('sii', $tipo, $idRef, $idUsuarioClave);
        sist_db_ejecutar($st, 'anotar recordatorio');
        $st->close();

        $conn->commit();

        return $n > 0 ? 1 : 0;
    } catch (Throwable $e) {
        $conn->rollback();
        sist_log('recordatorio ' . $tipo . ' ' . $idRef . ': ' . $e->getMessage());

        return 0;
    }
}

/** "hace 9 días" */
function sist_rec_hace(string $fecha): string
{
    $d = max(0, (int) floor((time() - strtotime($fecha)) / 86400));

    return $d === 0 ? 'hoy' : ($d === 1 ? 'hace 1 día' : "hace $d días");
}

/* ---------------------------------------------------------
   1) Asesorías sin asignar -> jefe(s) de carrera (o admin)
--------------------------------------------------------- */
function sist_rec_asesorias(mysqli $conn): int
{
    $dias  = (int) SIST_RECORDATORIO_CANALIZACION_DIAS;
    $filas = sist_db_filas(
        $conn,
        "SELECT a.id_asesoria, a.fecha_creacion, t.carrera, " . sist_sql_nombre('t') . " AS alumno, t.matricula
         FROM asesorias_canalizaciones a
         JOIN tutorados t ON t.id_tutorado = a.id_tutorado
         LEFT JOIN recordatorios_enviados re
                ON re.tipo = 'ASESORIA_SIN_ASIGNAR' AND re.id_referencia = a.id_asesoria AND re.id_usuario = 0
         WHERE a.estado = 'PENDIENTE' AND " . sist_rec_toca('a.fecha_creacion', $dias) . "
         LIMIT 200"
    );

    $n = 0;
    foreach ($filas as $f) {
        $jefes = sist_usuarios_por_rol($conn, 'JEFE_CARRERA', $f['carrera']);
        $ruta  = 'MOD_JEFESCARRERA/asesorias/index.php?id=' . (int) $f['id_asesoria'];
        if (!$jefes) {
            $jefes = sist_usuarios_por_rol($conn, 'ADMIN');
            $ruta  = 'MOD_ADMIN/asesorias/index.php?id=' . (int) $f['id_asesoria'];
        }

        $n += sist_rec_enviar(
            $conn, 'ASESORIA_SIN_ASIGNAR', (int) $f['id_asesoria'], 0, $jefes,
            'Recordatorio: asesoría pendiente de asignar',
            'Folio ' . (int) $f['id_asesoria'] . '. La asesoría de ' . $f['alumno'] . ' (' . $f['matricula'] . ') sigue sin '
                . 'profesor, fecha y hora. Se canalizó ' . sist_rec_hace($f['fecha_creacion']) . '.',
            $ruta
        );
    }

    return $n;
}

/* ---------------------------------------------------------
   2) Canalizaciones (Anexo 14) que el tutor no ha tomado -> tutor
--------------------------------------------------------- */
function sist_rec_canalizaciones_tutor(mysqli $conn): int
{
    $dias  = (int) SIST_RECORDATORIO_CANALIZACION_DIAS;
    $filas = sist_db_filas(
        $conn,
        "SELECT c.id_canalizacion, c.fecha_canalizacion, pa.id_usuario AS id_tutor,
                " . sist_sql_nombre('t') . " AS alumno, t.matricula
         FROM canalizaciones c
         JOIN personal_academico pa ON pa.id_personal = c.id_tutor
         JOIN tutorados t ON t.id_tutorado = c.id_tutorado
         LEFT JOIN recordatorios_enviados re
                ON re.tipo = 'CANALIZACION_PENDIENTE' AND re.id_referencia = c.id_canalizacion AND re.id_usuario = 0
         WHERE c.estado = 'PENDIENTE' AND " . sist_rec_toca('c.fecha_canalizacion', $dias) . "
         LIMIT 200"
    );

    $n = 0;
    foreach ($filas as $f) {
        $n += sist_rec_enviar(
            $conn, 'CANALIZACION_PENDIENTE', (int) $f['id_canalizacion'], 0, [(int) $f['id_tutor']],
            'Recordatorio: canalización pendiente',
            'Tienes pendiente la canalización de ' . $f['alumno'] . ' (' . $f['matricula'] . '), asignada '
                . sist_rec_hace($f['fecha_canalizacion']) . '. Tómala para darle seguimiento.',
            'MOD_TUTOR/canalizaciones/index.php'
        );
    }

    return $n;
}

/* ---------------------------------------------------------
   3) Avisos de profesores sin resolver -> tutor
   4) Canalizaciones psicológicas sin psicólogo -> psicólogos
   (sin motivos ni datos sensibles en el mensaje)
--------------------------------------------------------- */
function sist_rec_psico_avisos(mysqli $conn): int
{
    if (!sist_psico_listo($conn)) {
        return 0;
    }

    $dias  = (int) SIST_RECORDATORIO_CANALIZACION_DIAS;
    $filas = sist_db_filas(
        $conn,
        "SELECT c.id_psico, c.id_tutor, c.fecha_aviso, " . sist_sql_nombre('t') . " AS alumno
         FROM psico_canalizaciones c
         JOIN tutorados t ON t.id_tutorado = c.id_tutorado
         LEFT JOIN recordatorios_enviados re
                ON re.tipo = 'PSICO_AVISO' AND re.id_referencia = c.id_psico AND re.id_usuario = 0
         WHERE c.estado = 'AVISO' AND c.id_tutor IS NOT NULL
           AND " . sist_rec_toca('c.fecha_aviso', $dias) . "
         LIMIT 200"
    );

    $n = 0;
    foreach ($filas as $f) {
        $n += sist_rec_enviar(
            $conn, 'PSICO_AVISO', (int) $f['id_psico'], 0, [(int) $f['id_tutor']],
            'Recordatorio: aviso de atención psicológica sin resolver',
            'Folio ' . (int) $f['id_psico'] . '. Un profesor avisó ' . sist_rec_hace($f['fecha_aviso']) . ' sobre '
                . $f['alumno'] . '. Revisa el aviso y decide si lo canalizas.',
            'MOD_TUTOR/psicologia/index.php?id=' . (int) $f['id_psico']
        );
    }

    return $n;
}

function sist_rec_psico_sin_tomar(mysqli $conn): int
{
    if (!sist_psico_listo($conn)) {
        return 0;
    }

    $dias  = (int) SIST_RECORDATORIO_CANALIZACION_DIAS;
    $filas = sist_db_filas(
        $conn,
        "SELECT c.id_psico, c.fecha_canalizacion, t.carrera
         FROM psico_canalizaciones c
         JOIN tutorados t ON t.id_tutorado = c.id_tutorado
         LEFT JOIN recordatorios_enviados re
                ON re.tipo = 'PSICO_SIN_TOMAR' AND re.id_referencia = c.id_psico AND re.id_usuario = 0
         WHERE c.estado = 'CANALIZADA' AND c.id_psicologo IS NULL
           AND " . sist_rec_toca('c.fecha_canalizacion', $dias) . "
         LIMIT 200"
    );

    if (!$filas) {
        return 0;
    }

    $psicologos = sist_usuarios_por_rol($conn, 'PSICOLOGO');
    $n = 0;
    foreach ($filas as $f) {
        $n += sist_rec_enviar(
            $conn, 'PSICO_SIN_TOMAR', (int) $f['id_psico'], 0, $psicologos,
            'Recordatorio: canalización psicológica sin atender',
            'Folio ' . (int) $f['id_psico'] . ' (' . $f['carrera'] . '). Se canalizó '
                . sist_rec_hace($f['fecha_canalizacion']) . ' y ningún psicólogo ha tomado el caso.',
            'MOD_PSICOLOGOS/seguimiento/index.php?id=' . (int) $f['id_psico']
        );
    }

    return $n;
}

/* ---------------------------------------------------------
   5) PIT sin reportar -> cada tutor, cada 3 días
--------------------------------------------------------- */
function sist_rec_pit(mysqli $conn): int
{
    if (!sist_pit_listo($conn)) {
        return 0;
    }

    $dias   = (int) SIST_RECORDATORIO_PIT_DIAS;
    $maxVen = (int) SIST_RECORDATORIO_PIT_MAX_DIAS_VENCIDA;
    $filas  = sist_db_filas(
        $conn,
        "SELECT a.id_actividad, a.titulo, a.fecha_limite, ut.id_usuario AS id_tutor, rp.revision
         FROM pit_actividades a
         JOIN usuario_tipo ut ON ut.activo = 1
         JOIN tipos tp        ON tp.id_tipo = ut.id_tipo AND tp.nombre = 'TUTOR'
         JOIN usuarios u      ON u.id_usuario = ut.id_usuario AND u.activo = 1
         LEFT JOIN pit_reportes rp ON rp.id_actividad = a.id_actividad AND rp.id_tutor = ut.id_usuario
         LEFT JOIN recordatorios_enviados re
                ON re.tipo = 'PIT_PENDIENTE' AND re.id_referencia = a.id_actividad AND re.id_usuario = ut.id_usuario
         WHERE a.estado = 'ACTIVA'
           AND (rp.id_reporte IS NULL OR rp.revision = 'DEVUELTO')   /* sin enviar o devuelta para corregir */
           AND a.fecha_limite >= CURDATE() - INTERVAL $maxVen DAY
           AND " . sist_rec_toca('a.fecha_creacion', $dias) . "
         LIMIT 500"
    );

    $n = 0;
    foreach ($filas as $f) {
        $limite  = sist_fecha_corta($f['fecha_limite']);
        $vencida = $f['fecha_limite'] < date('Y-m-d');

        $n += sist_rec_enviar(
            $conn, 'PIT_PENDIENTE', (int) $f['id_actividad'], (int) $f['id_tutor'], [(int) $f['id_tutor']],
            'Recordatorio: actividad del PIT por reportar',
            (($f['revision'] ?? '') === 'DEVUELTO'
                ? 'Tienes por corregir la actividad devuelta "' . $f['titulo'] . '". '
                : 'Aún no reportas la actividad "' . $f['titulo'] . '". ')
                . ($vencida ? 'Su fecha límite fue el ' . $limite . '; repórtala lo antes posible.' : 'Fecha límite: ' . $limite . '.'),
            'MOD_TUTOR/pit/index.php?id=' . (int) $f['id_actividad']
        );
    }

    return $n;
}
