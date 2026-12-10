#!/usr/bin/env bash
# Prueba de recordatorios. Respalda y restaura las tablas que toca.
S="$(mktemp -d)"   # carpeta temporal para el respaldo
B=http://localhost/sist/portal
PHP=/c/xampp/php/php.exe
SQ() { /c/xampp/mysql/bin/mysql.exe -uroot --default-character-set=utf8mb4 PIT_V4 -N -e "$1"; }
FALLOS=0
ok() { if eval "$2"; then echo "  ✓ $1"; else echo "  ✗ $1"; FALLOS=$((FALLOS+1)); fi; }
D=$(mktemp -d)

/c/xampp/mysql/bin/mysqldump.exe -uroot PIT_V4 notificaciones correos_pendientes recordatorios_enviados tareas_programadas pit_actividades pit_reportes > "$S/respaldo_rec.sql"

# La prueba parte de cero (al final se restauran los recordatorios reales)
ANTES=$(SQ "SELECT (SELECT COUNT(*) FROM recordatorios_enviados) + (SELECT COUNT(*) FROM notificaciones WHERE tipo='RECORDATORIO')")
SQ "DELETE FROM recordatorios_enviados; DELETE FROM notificaciones WHERE tipo='RECORDATORIO'; DELETE FROM tareas_programadas;"

HASH=$($PHP -r 'echo password_hash("Prueba2026x", PASSWORD_DEFAULT);')
SQ "INSERT INTO usuarios (usuario,password,activo,correo) VALUES ('ZZPRUEBA TUTOR','$HASH',1,'');
    SET @u=LAST_INSERT_ID(); INSERT INTO usuario_tipo (id_usuario,id_tipo) VALUES (@u,6);
    INSERT INTO personal_academico (id_usuario,no_empleado,nombre,apellido_p,apellido_m,carrera,tipo_cuenta) VALUES (@u,'ZZ1','ZZ','TUTOR','X','Ingeniería Industrial','TUTOR');"
IDT=$(SQ "SELECT id_usuario FROM usuarios WHERE usuario='ZZPRUEBA TUTOR'")
SQ "UPDATE usuarios SET debe_cambiar_password=0 WHERE id_usuario=$IDT"
# Actividad creada hace 4 días (toca recordar) y otra creada hoy (no toca)
SQ "INSERT INTO pit_actividades (titulo,descripcion,fecha_limite,creado_por,fecha_creacion) VALUES
    ('ZZ vieja','x',CURDATE()+INTERVAL 5 DAY,1,NOW()-INTERVAL 4 DAY),
    ('ZZ nueva','x',CURDATE()+INTERVAL 5 DAY,1,NOW());
    DELETE FROM tareas_programadas;"
AV=$(SQ "SELECT id_actividad FROM pit_actividades WHERE titulo='ZZ vieja'")

echo "== una página dispara la revisión (después de responder)"
t=$(curl -s -c $D/t -b $D/t -o /dev/null -w "%{time_total}" --data-urlencode "usuario=ZZPRUEBA TUTOR" -d password=Prueba2026x $B/validar_login.php)
t=$(curl -s -b $D/t -o $D/i.html -w "%{time_total}" $B/MOD_TUTOR/inicio.php)
ok "inicio responde rápido (${t}s)" '[ "$($PHP -r "echo $t < 1 ? 1 : 0;")" = 1 ]'
timeout 2 cat /dev/zero >/dev/null 2>&1
N=$(SQ "SELECT COUNT(*) FROM notificaciones WHERE id_usuario=$IDT AND tipo='RECORDATORIO'")
ok "tutor recibe 1 recordatorio del PIT (solo la actividad vieja) [$N]" '[ "$N" = "1" ]'
ok "texto con fecha límite" '[ "$(SQ "SELECT COUNT(*) FROM notificaciones WHERE id_usuario=$IDT AND tipo='"'RECORDATORIO'"' AND mensaje LIKE '"'%ZZ vieja%Fecha l_mite: __/__/____%'"'")" = "1" ]'
ok "pendientes reales de canalización recordados" '[ "$(SQ "SELECT COUNT(*) FROM recordatorios_enviados WHERE tipo IN ('"'CANALIZACION_PENDIENTE','PSICO_SIN_TOMAR'"')")" = "3" ]'

echo "== no se repite antes de tiempo"
SQ "DELETE FROM tareas_programadas"
curl -s -b $D/t -o /dev/null $B/MOD_TUTOR/inicio.php; timeout 2 cat /dev/zero >/dev/null 2>&1
ok "sin duplicados" '[ "$(SQ "SELECT COUNT(*) FROM notificaciones WHERE id_usuario=$IDT AND tipo='"'RECORDATORIO'"'")" = "1" ]'

echo "== a los 3 días vuelve a recordar; al reportar deja de recordar"
SQ "UPDATE recordatorios_enviados SET ultimo_envio=NOW()-INTERVAL 3 DAY WHERE tipo='PIT_PENDIENTE'; DELETE FROM tareas_programadas"
curl -s -b $D/t -o /dev/null $B/MOD_TUTOR/inicio.php; timeout 2 cat /dev/zero >/dev/null 2>&1
ok "segundo recordatorio" '[ "$(SQ "SELECT veces FROM recordatorios_enviados WHERE tipo='"'PIT_PENDIENTE'"' AND id_usuario=$IDT")" = "2" ]'
SQ "INSERT INTO pit_reportes (id_actividad,id_tutor,evidencia) VALUES ($AV,$IDT,'x.pdf');
    UPDATE recordatorios_enviados SET ultimo_envio=NOW()-INTERVAL 3 DAY WHERE tipo='PIT_PENDIENTE'; DELETE FROM tareas_programadas"
curl -s -b $D/t -o /dev/null $B/MOD_TUTOR/inicio.php; timeout 2 cat /dev/zero >/dev/null 2>&1
ok "ya reportada: no recuerda" '[ "$(SQ "SELECT veces FROM recordatorios_enviados WHERE tipo='"'PIT_PENDIENTE'"' AND id_usuario=$IDT")" = "2" ]'

echo "== canalizaciones: cada 7 días"
SQ "UPDATE recordatorios_enviados SET ultimo_envio=NOW()-INTERVAL 6 DAY WHERE tipo<>'PIT_PENDIENTE'; DELETE FROM tareas_programadas"
"$PHP" /c/xampp/htdocs/sist/tareas/recordatorios.php > $D/cli.txt
ok "a los 6 días no ($(cat $D/cli.txt | head -c 40))" '[ "$(SQ "SELECT MAX(veces) FROM recordatorios_enviados WHERE tipo<>'"'PIT_PENDIENTE'"'")" = "1" ]'
SQ "UPDATE recordatorios_enviados SET ultimo_envio=NOW()-INTERVAL 7 DAY WHERE tipo<>'PIT_PENDIENTE'"
"$PHP" /c/xampp/htdocs/sist/tareas/recordatorios.php > $D/cli.txt
ok "a los 7 días sí (tarea programada: $(cat $D/cli.txt))" '[ "$(SQ "SELECT MIN(veces) FROM recordatorios_enviados WHERE tipo<>'"'PIT_PENDIENTE'"'")" = "2" ]'
c=$(curl -s -o /dev/null -w "%{http_code}" http://localhost/sist/tareas/recordatorios.php); ok "tarea no accesible por web ($c)" '[ "$c" = "403" ]'

echo "== restaurar"
/c/xampp/mysql/bin/mysql.exe -uroot PIT_V4 < "$S/respaldo_rec.sql"
SQ "DELETE FROM personal_academico WHERE id_usuario=$IDT; DELETE FROM usuario_tipo WHERE id_usuario=$IDT; DELETE FROM login_intentos WHERE usuario LIKE 'ZZ%'; DELETE FROM usuarios WHERE id_usuario=$IDT;"
DESPUES=$(SQ "SELECT (SELECT COUNT(*) FROM recordatorios_enviados) + (SELECT COUNT(*) FROM notificaciones WHERE tipo='RECORDATORIO')")
ok "datos reales restaurados ($ANTES = $DESPUES)" '[ "$ANTES" = "$DESPUES" ]'
echo "usuarios de prueba restantes: $(SQ "SELECT COUNT(*) FROM usuarios WHERE usuario LIKE 'ZZ%'")"
rm -rf $D
echo "FALLOS: $FALLOS"
