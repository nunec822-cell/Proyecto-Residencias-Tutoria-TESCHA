# PIT, PAT y cuentas de tutor separadas

## Instalación
Aplicar una vez, en orden, `database/migraciones/006_pit_pat_cuentas_tutor.sql`, `007_recordatorios.sql` y
`008_pit_revision_periodo.sql` sobre `PIT_V4` (son seguras de repetir). Después, cerrar sesión y volver a entrar para cargar los permisos nuevos.

## Cuentas separadas (docente / tutor)
* En *Registrar usuarios* hay un tipo nuevo: **TUTOR**. Crea una cuenta propia, con su panel
  (`MOD_TUTOR/inicio.php`) y su menú (`includes_pit/sidebar_tutor.php`).
* "Tutor" ya no es función adicional del docente. Si la persona también da clases, se registra
  además como DOCENTE con otro usuario; puede usar el mismo número de empleado
  (`personal_academico.tipo_cuenta` = `GENERAL` o `TUTOR`).
* Cuentas antiguas que son docente y tutor a la vez siguen funcionando: entran al panel docente y
  tienen el enlace "Ir al panel de tutor". Para separarlas: registrar la cuenta de TUTOR, reasignarle
  En *Editar usuarios* aparece la lista de cuentas antiguas: botón **Separar en cuenta de tutor independiente**
  (`MOD_ADMIN/editar/separar_tutor.php`, lógica en `core/cuentas.php`). En una sola transacción crea la cuenta
  de tutor y le pasa tutorados, canalizaciones (Anexo 14, asesoría y psicología), actividades del PAT y reportes
  del PIT. La cuenta vieja queda como docente (y coordinador, si lo era). Las credenciales se descargan una vez.

## PIT (Programa Institucional de Tutorías)
* **Administrador** → *PIT · Seguimiento* (`MOD_ADMIN/pit/`): publica actividades con fecha límite
  (se avisa a todos los tutores por campanita y correo) y ve el **semáforo** por tutor:
  verde = reportada a tiempo · amarillo = pendiente y vence en ≤ 5 días · rojo = vencida o reportada
  tarde · gris = pendiente en plazo. Los días de alerta están en `SIST_PIT_DIAS_ALERTA` (`core/pit.php`).
* **Tutor** → *PIT · Actividades a reportar* (`MOD_TUTOR/pit/`): **Reportar** → Evidencia (obligatoria,
  PDF o imagen) + Observaciones → **Enviar**. El tutor **no** ve colores, solo pendiente / reportada.
* Las evidencias se guardan en `portal/uploads/pit/` (bloqueada para la web) y solo se abren con
  `MOD_TUTOR/pit/evidencia.php` (el tutor dueño o el administrador).

### Semestre, revisión y exportación (migración 008)
* Cada actividad tiene **semestre** (`Ene-Jun AAAA` / `Ago-Dic AAAA`). El tutor y el admin ven por defecto el
  **semestre actual** y pueden elegir otro o "Todos". El inicio del tutor muestra solo el semestre actual.
* El admin **acepta** o **devuelve** cada reporte (al devolver, el comentario es obligatorio). Una actividad
  devuelta regresa a "Por realizar" del tutor con el comentario, se le avisa y se le recuerda cada 3 días.
  Una actividad aceptada ya no se puede reemplazar.
* **Exportar a Excel** (`MOD_ADMIN/pit/exportar.php`): CSV con el seguimiento del semestre/carrera filtrados.

## Expediente del tutorado
`MOD_TUTOR/tutorado.php?id=` (se abre tocando el nombre del alumno en el inicio del tutor): datos, asesorías,
canalizaciones, reportes del Anexo 14, atención psicológica (solo estado y fechas) y entregas del PAT.
Solo lo ve el tutor asignado.

## Las actividades nunca se borran
* **PIT (admin)** y **PAT (tutor)**: el botón es **Desactivar**. Una actividad desactivada deja de verla quien la
  recibe (tutores o tutorados), pero se conservan sus archivos, reportes y evidencias. Se vuelve a **Activar**
  desde *PIT · Seguimiento → Actividades desactivadas* (admin) o desde la misma tarjeta del PAT (tutor).
  Como se puede deshacer, no pide confirmación. (En la base, el estado interno de "desactivada" es `ELIMINADA`.)

## PAT (Plan de Acción Tutorial)
Es la pantalla que antes se llamaba "Actividades" del tutor (`MOD_TUTOR/actividades/`), ahora separada
del PIT. El administrador la revisa en *Revisión del PAT*.

## Correos más rápidos
`sist_correos_procesar()` ya no hace esperar a la persona: en una petición web entrega primero la
respuesta, libera la sesión y después envía los correos usando **una sola conexión SMTP** por lote.
Si el servidor de correo no responde, deja de intentar en ese lote (los demás quedan en cola).
El botón *Procesar cola* del administrador sigue enviando en el momento (`$diferir = false`).

## Recordatorios automáticos (migración 007)
Mientras algo siga pendiente, se le vuelve a avisar (campanita + correo) a quien le toca resolverlo:

| Pendiente | A quién | Cada |
|---|---|---|
| Asesoría sin profesor/horario asignado | Jefe de carrera (o admin si no hay) | 7 días |
| Canalización (Anexo 14) sin tomar | Tutor | 7 días |
| Aviso de profesor sin resolver | Tutor | 7 días |
| Canalización psicológica sin psicólogo | Psicólogos | 7 días |
| Actividad del PIT sin reportar | Tutor | 3 días (hasta 30 días después de vencida) |

* El primer aviso cuenta como inicio: el primer recordatorio llega 7 (o 3) días después.
* Los días se cambian en `core/recordatorios.php` (`SIST_RECORDATORIO_*`).
* El portal lo revisa solo, como máximo una vez por hora, cuando alguien abre una página (después de
  mostrarla, sin hacer esperar). Los correos de recordatorio salen con la siguiente acción de
  cualquier usuario. Para que corra aunque nadie entre, programar cada hora en el Programador de tareas
  de Windows: `C:\xampp\php\php.exe C:\xampp\htdocs\sist\tareas\recordatorios.php`.

## Prueba
`docs/pruebas/pit/e2e_pit.sh`, `e2e_recordatorios.sh` y `e2e_mejoras.sh` (requieren XAMPP encendido; crea y borra sus propios usuarios de prueba).
