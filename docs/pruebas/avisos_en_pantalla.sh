#!/usr/bin/env bash
# Crea un admin y un psicólogo de prueba, inicia sesión y corre la prueba en Chrome (avisos_en_pantalla.mjs).
# Requiere XAMPP encendido, Node 22+ y Google Chrome. Borra sus usuarios al terminar.
B=http://localhost/sist/portal
SQ() { /c/xampp/mysql/bin/mysql.exe -uroot --default-character-set=utf8mb4 PIT_V4 -N -e "$1"; }
D=$(mktemp -d)
HASH=$(/c/xampp/php/php.exe -r 'echo password_hash("Prueba2026x", PASSWORD_DEFAULT);')
SQ "INSERT INTO usuarios (usuario,password,activo,correo) VALUES ('ZZPRUEBA ADMIN','$HASH',1,'');
    INSERT INTO usuario_tipo (id_usuario,id_tipo) SELECT id_usuario,1 FROM usuarios WHERE usuario='ZZPRUEBA ADMIN';
    INSERT INTO usuarios (usuario,password,activo,correo) VALUES ('ZZPRUEBA PSICO','$HASH',1,'');
    SET @u=LAST_INSERT_ID(); INSERT INTO usuario_tipo (id_usuario,id_tipo) VALUES (@u,7);
    INSERT INTO administradores_psicologos (id_usuario,no_empleado,nombre,apellido_p,apellido_m,correo_institucional) VALUES (@u,'ZZ999','ZZ','PRUEBA','PSICO','zz.psico@ejemplo.com');
    INSERT INTO usuarios (usuario,password,activo,correo) VALUES ('ZZPRUEBA TUTOR','$HASH',1,'');
    SET @t=LAST_INSERT_ID(); INSERT INTO usuario_tipo (id_usuario,id_tipo) VALUES (@t,6);
    INSERT INTO personal_academico (id_usuario,no_empleado,nombre,apellido_p,apellido_m,carrera,tipo_cuenta) VALUES (@t,'ZZ5','ZZ','TUTOR','X','Ingeniería Industrial','TUTOR');
    INSERT INTO usuarios (usuario,password,activo,correo) VALUES ('ZZPRUEBA ALUMNO','$HASH',1,'');
    SET @a=LAST_INSERT_ID(); INSERT INTO usuario_tipo (id_usuario,id_tipo) VALUES (@a,8);
    INSERT INTO tutorados (id_usuario,matricula,nombre,apellido_p,apellido_m,carrera,grupo,id_tutor) VALUES (@a,'ZZ0001','ZZ','A','X','Ingeniería Industrial','ZZ1',@t);
    INSERT INTO actividades_tutor (id_tutor,grupo,titulo,descripcion) SELECT id_personal,'ZZ1','ZZ actividad alumno','Instrucciones de prueba' FROM personal_academico WHERE no_empleado='ZZ5';
    UPDATE usuarios SET debe_cambiar_password=0 WHERE usuario LIKE 'ZZPRUEBA%';"
sesion() { curl -s -c "$D/$1" -o /dev/null --data-urlencode "usuario=$2" -d password=Prueba2026x $B/validar_login.php; grep PHPSESSID "$D/$1" | awk '{print $7}'; }
CA=$(sesion a "ZZPRUEBA ADMIN"); CP=$(sesion p "ZZPRUEBA PSICO"); CT=$(sesion t "ZZPRUEBA TUTOR"); CL0=$(sesion l0 "ZZPRUEBA ALUMNO")
node "$(dirname "$0")/avisos_en_pantalla.mjs" "$CA" "$CP" "$CT" "$CL0"; R=$?

F=0
ok() { if eval "$2"; then echo "  ✓ $1"; else echo "  ✗ $1"; F=$((F+1)); fi; }
echo "== El alumno recibe aviso cuando el tutor publica en el PAT"
IDAL=$(SQ "SELECT id_usuario FROM usuarios WHERE usuario='ZZPRUEBA ALUMNO'")
ok "notificación al tutorado" '[ "$(SQ "SELECT COUNT(*) FROM notificaciones WHERE id_usuario=$IDAL AND tipo=\"PAT_ACTIVIDAD\" AND mensaje LIKE \"%ZZ actividad PAT%\"")" = "1" ]'
echo "== Desactivar no borra nada y el alumno deja de verla"
ok "la actividad sigue guardada (desactivada)" '[ "$(SQ "SELECT estado FROM actividades_tutor WHERE titulo=\"ZZ actividad PAT\"")" = "ELIMINADA" ]'
CL1=$(sesion l1 "ZZPRUEBA ALUMNO")
curl -s -b "$D/l1" $B/MOD_TUTORADO/actividades/obtener_actividades.php > "$D/al.html"
ok "el alumno ya no la ve" '! grep -qi "ZZ actividad PAT" "$D/al.html"'
ok "el alumno sí ve las activas" 'grep -qi "ZZ actividad alumno" "$D/al.html"'
echo "== Campanita: al abrir las notificaciones quedan leídas"
CL=$(sesion l "ZZPRUEBA ALUMNO")
ok "antes de abrir: 1 sin leer" '[ "$(SQ "SELECT COUNT(*) FROM notificaciones WHERE id_usuario=$IDAL AND leida=0")" = "1" ]'
curl -s -b "$D/l" $B/notificaciones/index.php > "$D/n.html"
ok "la bandeja la muestra resaltada como Nueva" 'grep -q ">Nueva<" "$D/n.html"'
ok "sin botones de marcar como leída" '! grep -q "Marcar" "$D/n.html"'
ok "quedó marcada como leída" '[ "$(SQ "SELECT COUNT(*) FROM notificaciones WHERE id_usuario=$IDAL AND leida=0")" = "0" ]'
ok "la campanita ya no muestra número" '! grep -q "class=\"campana-pit__n\"" "$D/n.html"'
curl -s -b "$D/l" $B/notificaciones/index.php > "$D/n2.html"
ok "al volver a abrir ya no sale como Nueva" '! grep -q ">Nueva<" "$D/n2.html"'
[ $F -gt 0 ] && R=1
echo "FALLOS (bash): $F"
for f in $(SQ "SELECT e.pdf FROM evidencias_actividades e JOIN tutorados t USING(id_tutorado) WHERE t.matricula='ZZ0001'"); do rm -f "$(dirname "$0")/../../portal/MOD_TUTORADO/actividades/uploads/evidencias/$f"; done
SQ "DELETE FROM evidencias_actividades WHERE id_tutorado IN (SELECT id_tutorado FROM tutorados WHERE matricula='ZZ0001');
    DELETE FROM correos_pendientes WHERE id_notificacion IN (SELECT id_notificacion FROM notificaciones WHERE id_usuario IN (SELECT id_usuario FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%'));
    DELETE FROM notificaciones WHERE id_usuario IN (SELECT id_usuario FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%');
    DELETE FROM actividades_tutor WHERE titulo LIKE 'ZZ%';
    DELETE FROM tutorados WHERE matricula='ZZ0001';
    DELETE FROM personal_academico WHERE id_usuario IN (SELECT id_usuario FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%');
    DELETE FROM administradores_psicologos WHERE id_usuario IN (SELECT id_usuario FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%');
    DELETE FROM usuario_tipo WHERE id_usuario IN (SELECT id_usuario FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%');
    DELETE FROM login_intentos WHERE usuario LIKE 'ZZ%'; DELETE FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%';"
rm -rf "$D"
exit $R
