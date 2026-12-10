-- =====================================================================
--  MIGRACIÓN 007 · RECORDATORIOS AUTOMÁTICOS
--  Base de datos: PIT_V4   (requiere la 002 y la 006)
--
--  Mientras algo siga pendiente, el sistema lo vuelve a recordar
--  (campanita + correo) a quien le toca resolverlo:
--    - canalizaciones / asignaciones pendientes: cada 7 días
--    - actividades del PIT sin reportar:         cada 3 días
--  (los días se cambian en core/recordatorios.php)
--
--  Ejecutar UNA vez (phpMyAdmin > pit_v4 > SQL). Es segura de repetir.
-- =====================================================================

-- Último recordatorio enviado por cada pendiente.
-- id_usuario = 0 cuando el recordatorio va a un grupo (jefes, psicólogos).
CREATE TABLE IF NOT EXISTS recordatorios_enviados (
    tipo           VARCHAR(30)  NOT NULL,
    id_referencia  INT          NOT NULL,
    id_usuario     INT          NOT NULL DEFAULT 0,
    ultimo_envio   DATETIME     NOT NULL,
    veces          INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (tipo, id_referencia, id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Control de tareas automáticas (cuándo se revisaron por última vez)
CREATE TABLE IF NOT EXISTS tareas_programadas (
    nombre            VARCHAR(50) NOT NULL,
    ultima_ejecucion  DATETIME    NOT NULL,
    PRIMARY KEY (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
