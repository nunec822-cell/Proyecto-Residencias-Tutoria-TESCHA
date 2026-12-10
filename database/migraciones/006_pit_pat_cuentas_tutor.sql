-- =====================================================================
--  MIGRACIÓN 006 · PIT, PAT Y CUENTAS DE TUTOR SEPARADAS
--  Base de datos: PIT_V4   (requiere haber aplicado la 001 y la 002)
--
--  1) Cuentas separadas: un docente que también es tutor tiene DOS usuarios
--     (uno DOCENTE y otro TUTOR). Cada cuenta tiene su fila en
--     personal_academico, así que el número de empleado puede repetirse
--     una vez por tipo de cuenta (tipo_cuenta = 'GENERAL' o 'TUTOR').
--
--  2) PIT (Programa Institucional de Tutorías): el administrador publica
--     actividades con fecha límite y cada tutor las reporta con evidencia
--     y observaciones. Solo el administrador ve el semáforo
--     (verde / amarillo / rojo) del cumplimiento.
--
--  3) PAT (Plan de Acción Tutorial): son las actividades propias del tutor
--     para sus grupos (tabla actividades_tutor, ya existente). No cambia.
--
--  Ejecutar UNA vez (phpMyAdmin > pit_v4 > SQL). Es segura de repetir (MariaDB).
-- =====================================================================

-- ---------------------------------------------------------------------
--  1) Cuentas de tutor separadas
-- ---------------------------------------------------------------------
ALTER TABLE personal_academico
    ADD COLUMN IF NOT EXISTS tipo_cuenta VARCHAR(20) NOT NULL DEFAULT 'GENERAL' AFTER carrera;

ALTER TABLE personal_academico DROP INDEX IF EXISTS no_empleado;

ALTER TABLE personal_academico
    ADD UNIQUE KEY IF NOT EXISTS uq_pa_empleado_cuenta (no_empleado, tipo_cuenta);

-- Las cuentas que hoy SOLO son tutor quedan marcadas como cuenta de tutor
UPDATE personal_academico pa
SET pa.tipo_cuenta = 'TUTOR'
WHERE pa.tipo_cuenta = 'GENERAL'
  AND EXISTS (SELECT 1 FROM usuario_tipo ut JOIN tipos t ON t.id_tipo = ut.id_tipo
              WHERE ut.id_usuario = pa.id_usuario AND t.nombre = 'TUTOR')
  AND NOT EXISTS (SELECT 1 FROM usuario_tipo ut JOIN tipos t ON t.id_tipo = ut.id_tipo
                  WHERE ut.id_usuario = pa.id_usuario AND t.nombre IN ('DOCENTE', 'COORDINADOR', 'JEFE_CARRERA'));

-- ---------------------------------------------------------------------
--  2) PIT: actividades del administrador y reportes de los tutores
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pit_actividades (
    id_actividad    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    titulo          VARCHAR(200) NOT NULL,
    descripcion     TEXT         NOT NULL,
    fecha_limite    DATE         NOT NULL,
    estado          ENUM('ACTIVA','ELIMINADA') NOT NULL DEFAULT 'ACTIVA',
    creado_por      INT          NOT NULL,
    fecha_creacion  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_actividad),
    KEY idx_pit_act_estado (estado, fecha_limite)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pit_reportes (
    id_reporte       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_actividad     INT UNSIGNED NOT NULL,
    id_tutor         INT          NOT NULL,          -- usuarios.id_usuario de la cuenta de tutor
    evidencia        VARCHAR(255) NOT NULL,          -- nombre del archivo en portal/uploads/pit/
    evidencia_nombre VARCHAR(150) NOT NULL DEFAULT '',-- nombre original (para descargar)
    observaciones    TEXT         NULL,
    fecha_reporte    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_reporte),
    UNIQUE KEY uq_pit_rep (id_actividad, id_tutor),
    KEY idx_pit_rep_tutor (id_tutor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
--  Permisos (mantener igual que config/permisos.php)
--  ADMIN no necesita filas: tiene todos los permisos siempre.
-- ---------------------------------------------------------------------
INSERT IGNORE INTO permisos (clave, descripcion, modulo) VALUES
 ('pit.gestionar', 'Publicar actividades del PIT y ver el semáforo de cumplimiento', 'PIT / PAT'),
 ('pit.reportar',  'Reportar las actividades del PIT con evidencia',               'PIT / PAT');

INSERT IGNORE INTO rol_permiso (id_tipo, id_permiso)
SELECT t.id_tipo, p.id_permiso
FROM tipos t
JOIN permisos p ON (t.nombre = 'TUTOR' AND p.clave = 'pit.reportar');
