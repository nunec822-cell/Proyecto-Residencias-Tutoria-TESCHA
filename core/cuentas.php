<?php
/*=========================================================
    SIST - SEPARAR CUENTAS ANTIGUAS (docente + tutor)

    Antes un docente podía tener además el rol TUTOR en la misma
    cuenta. Ahora el tutor tiene cuenta propia. Esta función hace
    la separación en UNA transacción (si algo falla no cambia nada):

      1. Crea la cuenta nueva (rol TUTOR) con su personal_academico
         (tipo_cuenta = 'TUTOR', mismo número de empleado).
      2. Pasa a la cuenta nueva todo lo que es "de tutor":
           tutorados.id_tutor, asesorias_canalizaciones.id_tutor,
           psico_canalizaciones.id_tutor, pit_reportes.id_tutor,
           recordatorios del PIT                   (por id_usuario)
           canalizaciones.id_tutor, actividades_tutor.id_tutor (PAT)
                                                   (por id_personal)
      3. Quita el rol TUTOR de la cuenta docente.

    Lo que es "de docente" se queda en la cuenta docente: grupos,
    Anexo 14, asesorías que imparte, avisos a psicología y sus
    notificaciones.
=========================================================*/

/** Datos de una cuenta que todavía es docente + tutor (o null si no lo es) */
function sist_cuenta_combinada(mysqli $conn, int $idUsuario): ?array
{
    $f = sist_db_filas(
        $conn,
        "SELECT u.id_usuario, u.usuario, u.correo, u.activo,
                pa.id_personal, pa.no_empleado, pa.nombre, pa.apellido_p, pa.apellido_m, pa.carrera,
                SUM(t.nombre = 'DOCENTE') AS es_docente, SUM(t.nombre = 'TUTOR') AS es_tutor
         FROM usuarios u
         JOIN personal_academico pa ON pa.id_usuario = u.id_usuario
         JOIN usuario_tipo ut       ON ut.id_usuario = u.id_usuario
         JOIN tipos t               ON t.id_tipo = ut.id_tipo
         WHERE u.id_usuario = ?
         GROUP BY u.id_usuario",
        'i',
        [$idUsuario]
    )[0] ?? null;

    if (!$f || (int) $f['es_docente'] === 0 || (int) $f['es_tutor'] === 0) {
        return null;
    }

    return $f;
}

/** Cuántos registros pasarían a la cuenta de tutor (para mostrarlo antes de confirmar) */
function sist_cuenta_tutor_resumen(mysqli $conn, int $idUsuario, int $idPersonal): array
{
    $contar = function (string $sql, int $id) use ($conn): int {
        try {
            return (int) sist_db_valor($conn, $sql, 'i', [$id]);
        } catch (Throwable $e) {
            return 0;   /* tabla de un módulo que no está instalado */
        }
    };

    return [
        'Tutorados'                     => $contar("SELECT COUNT(*) FROM tutorados WHERE id_tutor = ?", $idUsuario),
        'Canalizaciones (Anexo 14)'     => $contar("SELECT COUNT(*) FROM canalizaciones WHERE id_tutor = ?", $idPersonal),
        'Canalizaciones a asesoría'     => $contar("SELECT COUNT(*) FROM asesorias_canalizaciones WHERE id_tutor = ?", $idUsuario),
        'Canalizaciones a psicología'   => $contar("SELECT COUNT(*) FROM psico_canalizaciones WHERE id_tutor = ?", $idUsuario),
        'Actividades del PAT'           => $contar("SELECT COUNT(*) FROM actividades_tutor WHERE id_tutor = ?", $idPersonal),
        'Reportes del PIT'              => $contar("SELECT COUNT(*) FROM pit_reportes WHERE id_tutor = ?", $idUsuario),
    ];
}

/**
 * Separa la cuenta. $usuarioNuevo en MAYÚSCULAS (igual que el registro).
 * @return array ['ok' => bool, 'error' => string, 'id_nuevo' => int, 'movidos' => [...]]
 */
function sist_separar_cuenta_tutor(mysqli $conn, int $idDocente, string $usuarioNuevo, string $password, string $correo): array
{
    $usuarioNuevo = mb_strtoupper(trim($usuarioNuevo), 'UTF-8');
    $correo       = trim($correo);

    if (!sist_cuentas_tutor_listas($conn)) {
        return ['ok' => false, 'error' => 'Falta aplicar la migración 006 (cuentas de tutor).'];
    }
    if ($usuarioNuevo === '' || mb_strlen($usuarioNuevo) > 100) {
        return ['ok' => false, 'error' => 'Escribe el usuario de la cuenta de tutor (máximo 100 caracteres).'];
    }
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return ['ok' => false, 'error' => 'La contraseña debe tener al menos 8 caracteres, letras y números.'];
    }
    if (!sist_correo_valido($correo)) {
        return ['ok' => false, 'error' => 'Escribe un correo válido para la cuenta de tutor.'];
    }

    $conn->begin_transaction();

    try {
        /* Bloquea la cuenta para que dos administradores no la separen a la vez */
        sist_db_filas($conn, "SELECT id_usuario FROM usuarios WHERE id_usuario = ? FOR UPDATE", 'i', [$idDocente]);

        $c = sist_cuenta_combinada($conn, $idDocente);
        if (!$c) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Esta cuenta ya no es docente y tutor a la vez.'];
        }

        if ((int) sist_db_valor($conn, "SELECT COUNT(*) FROM usuarios WHERE usuario = ?", 's', [$usuarioNuevo]) > 0) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Ese usuario ya existe. Elige otro.'];
        }

        $idPersonalViejo = (int) $c['id_personal'];
        $activo          = (int) $c['activo'];
        $hash            = password_hash($password, PASSWORD_DEFAULT);

        /* 1) Cuenta nueva */
        $st = sist_db_preparar($conn, "INSERT INTO usuarios (usuario, password, activo, correo) VALUES (?, ?, ?, ?)");
        $st->bind_param('ssis', $usuarioNuevo, $hash, $activo, $correo);
        sist_db_ejecutar($st, 'crear usuario tutor');
        $idNuevo = (int) $conn->insert_id;
        $st->close();

        sist_pw_obligar($conn, $idNuevo, true);   /* la cambiará al entrar */

        $idTipoTutor = (int) sist_db_valor($conn, "SELECT id_tipo FROM tipos WHERE nombre = 'TUTOR'");
        $st = sist_db_preparar($conn, "INSERT INTO usuario_tipo (id_usuario, id_tipo) VALUES (?, ?)");
        $st->bind_param('ii', $idNuevo, $idTipoTutor);
        sist_db_ejecutar($st, 'rol tutor');
        $st->close();

        $st = sist_db_preparar(
            $conn,
            "INSERT INTO personal_academico (id_usuario, no_empleado, nombre, apellido_p, apellido_m, carrera, tipo_cuenta, activo)
             VALUES (?, ?, ?, ?, ?, ?, 'TUTOR', ?)"
        );
        $st->bind_param('isssssi', $idNuevo, $c['no_empleado'], $c['nombre'], $c['apellido_p'], $c['apellido_m'], $c['carrera'], $activo);
        sist_db_ejecutar($st, 'personal tutor');
        $idPersonalNuevo = (int) $conn->insert_id;
        $st->close();

        /* 2) Mover lo que es de tutor */
        $movidos = [];
        $mover = function (string $etiqueta, string $sql, int $nuevo, int $viejo) use ($conn, &$movidos): void {
            try {
                $st = sist_db_preparar($conn, $sql);
            } catch (Throwable $e) {
                return;   /* tabla de un módulo que no está instalado */
            }
            $st->bind_param('ii', $nuevo, $viejo);
            sist_db_ejecutar($st, 'mover ' . $etiqueta);
            $movidos[$etiqueta] = $st->affected_rows;
            $st->close();
        };

        $mover('Tutorados', "UPDATE tutorados SET id_tutor = ? WHERE id_tutor = ?", $idNuevo, $idDocente);
        $mover('Canalizaciones a asesoría', "UPDATE asesorias_canalizaciones SET id_tutor = ? WHERE id_tutor = ?", $idNuevo, $idDocente);
        $mover('Canalizaciones a psicología', "UPDATE psico_canalizaciones SET id_tutor = ? WHERE id_tutor = ?", $idNuevo, $idDocente);
        $mover('Reportes del PIT', "UPDATE pit_reportes SET id_tutor = ? WHERE id_tutor = ?", $idNuevo, $idDocente);
        $mover('Recordatorios del PIT', "UPDATE recordatorios_enviados SET id_usuario = ? WHERE id_usuario = ? AND tipo = 'PIT_PENDIENTE'", $idNuevo, $idDocente);
        $mover('Canalizaciones (Anexo 14)', "UPDATE canalizaciones SET id_tutor = ? WHERE id_tutor = ?", $idPersonalNuevo, $idPersonalViejo);
        $mover('Actividades del PAT', "UPDATE actividades_tutor SET id_tutor = ? WHERE id_tutor = ?", $idPersonalNuevo, $idPersonalViejo);
        unset($movidos['Recordatorios del PIT']);

        /* 3) La cuenta docente deja de ser tutor */
        $st = sist_db_preparar($conn, "DELETE FROM usuario_tipo WHERE id_usuario = ? AND id_tipo = ?");
        $st->bind_param('ii', $idDocente, $idTipoTutor);
        sist_db_ejecutar($st, 'quitar rol tutor');
        $st->close();

        if (sist_asesorias_listo($conn)) {
            sist_notificar(
                $conn,
                [$idDocente],
                'CUENTA_TUTOR',
                'Tu cuenta de tutor ahora es independiente',
                'El administrador separó tu cuenta: para las funciones de tutor (tutorados, canalizaciones, PIT y PAT) '
                    . 'entra con el usuario ' . $usuarioNuevo . '. Esta cuenta queda solo como docente.',
                'MOD_DOCENTE/iniciodocente.php'
            );
        }

        $conn->commit();

        return ['ok' => true, 'error' => '', 'id_nuevo' => $idNuevo, 'movidos' => $movidos, 'usuario' => $usuarioNuevo];
    } catch (Throwable $e) {
        $conn->rollback();
        sist_log('separar cuenta tutor ' . $idDocente . ': ' . $e->getMessage());

        return ['ok' => false, 'error' => 'No se pudo separar la cuenta. No se cambió nada.'];
    }
}
