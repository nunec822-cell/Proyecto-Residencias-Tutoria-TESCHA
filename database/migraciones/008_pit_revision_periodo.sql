-- =====================================================================
--  MIGRACIÓN 008 · PIT: SEMESTRE Y REVISIÓN DE REPORTES
--  Base de datos: PIT_V4   (requiere la 006)
--
--  1) pit_actividades.periodo: semestre de la actividad (ej. "Ago-Dic 2026"),
--     para filtrar y exportar el seguimiento por semestre.
--  2) pit_reportes.revision: el administrador acepta o devuelve cada reporte.
--     PENDIENTE = enviado, falta revisarlo · ACEPTADO · DEVUELTO = el tutor
--     debe corregirlo (comentario_revision explica qué falta).
--
--  Ejecutar UNA vez (phpMyAdmin > pit_v4 > SQL). Es segura de repetir (MariaDB).
-- =====================================================================

ALTER TABLE pit_actividades
    ADD COLUMN IF NOT EXISTS periodo VARCHAR(30) NOT NULL DEFAULT '' AFTER fecha_limite;

ALTER TABLE pit_actividades
    ADD INDEX IF NOT EXISTS idx_pit_act_periodo (periodo);

ALTER TABLE pit_reportes
    ADD COLUMN IF NOT EXISTS revision ENUM('PENDIENTE','ACEPTADO','DEVUELTO') NOT NULL DEFAULT 'PENDIENTE' AFTER fecha_reporte,
    ADD COLUMN IF NOT EXISTS comentario_revision VARCHAR(1000) NULL AFTER revision,
    ADD COLUMN IF NOT EXISTS fecha_revision DATETIME NULL AFTER comentario_revision,
    ADD COLUMN IF NOT EXISTS id_revisor INT NULL AFTER fecha_revision;

-- Actividades ya publicadas sin semestre: se les asigna según su fecha límite
UPDATE pit_actividades
SET periodo = CONCAT(IF(MONTH(fecha_limite) <= 7, 'Ene-Jun ', 'Ago-Dic '), YEAR(fecha_limite))
WHERE periodo = '';
