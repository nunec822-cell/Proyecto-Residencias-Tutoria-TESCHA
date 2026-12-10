#!/usr/bin/env bash
# Prueba de punta a punta de las mejoras:
#   1) separar cuenta docente+tutor   2) semestre + exportar   3) aceptar / devolver reportes
#   4) expediente del tutorado          5) sesión expirada = 403
# Requiere XAMPP encendido y las migraciones 006-008. Respalda y restaura las tablas que toca.
B=http://localhost/sist/portal
PHP=/c/xampp/php/php.exe
SQ() { /c/xampp/mysql/bin/mysql.exe -uroot --default-character-set=utf8mb4 PIT_V4 -N -e "$1"; }
D=$(mktemp -d)
FALLOS=0
ok() { if eval "$2"; then echo "  ✓ $1"; else echo "  ✗ $1"; FALLOS=$((FALLOS+1)); fi; }
tok() { grep -o 'name="csrf-token" content="[^"]*"' "$1" | head -1 | sed 's/.*content="//;s/"//'; }
login() { curl -s -c "$D/$1" -b "$D/$1" -o /dev/null -w "%{redirect_url}" --data-urlencode "usuario=$2" -d "password=Prueba2026x" $B/validar_login.php; }
get() { curl -s -b "$D/$1" -c "$D/$1" "$B/$2"; }

/c/xampp/mysql/bin/mysqldump.exe -uroot PIT_V4 notificaciones correos_pendientes recordatorios_enviados tareas_programadas pit_actividades pit_reportes > "$D/respaldo.sql"

HASH=$($PHP -r 'echo password_hash("Prueba2026x", PASSWORD_DEFAULT);')
SQ "INSERT INTO usuarios (usuario,password,activo,correo) VALUES ('ZZPRUEBA ADMIN','$HASH',1,'');
    INSERT INTO usuario_tipo (id_usuario,id_tipo) SELECT id_usuario,1 FROM usuarios WHERE usuario='ZZPRUEBA ADMIN';
    INSERT INTO usuarios (usuario,password,activo,correo) VALUES ('ZZPRUEBA COMBI','$HASH',1,'combi@ejemplo.com');
    SET @c=LAST_INSERT_ID();
    INSERT INTO usuario_tipo (id_usuario,id_tipo) VALUES (@c,5),(@c,6),(@c,4);
    INSERT INTO personal_academico (id_usuario,no_empleado,nombre,apellido_p,apellido_m,carrera) VALUES (@c,'ZZ77','ZZ','COMBI','X','Ingeniería Industrial');
    SET @pc=LAST_INSERT_ID();
    INSERT INTO usuarios (usuario,password,activo,correo) VALUES ('ZZPRUEBA ALUMNO','$HASH',1,'alumno@ejemplo.com');
    SET @a=LAST_INSERT_ID();
    INSERT INTO usuario_tipo (id_usuario,id_tipo) VALUES (@a,8);
    INSERT INTO tutorados (id_usuario,matricula,nombre,apellido_p,apellido_m,carrera,grupo,id_tutor) VALUES (@a,'ZZ0001','ZZALUMNO','PRUEBA','X','Ingeniería Industrial','ZZ1',@c);
    SET @t=LAST_INSERT_ID();
    INSERT INTO actividades_tutor (id_tutor,grupo,titulo,descripcion) VALUES (@pc,'ZZ1','ZZ PAT uno','x');
    INSERT INTO evidencias_actividades (id_actividad,id_tutorado,pdf) VALUES (LAST_INSERT_ID(),@t,'x.pdf');
    INSERT INTO canalizaciones (id_tutorado,id_tutor,id_admin,observaciones) VALUES (@t,@pc,1,'ZZ canalizacion de prueba');"
IDC=$(SQ "SELECT id_usuario FROM usuarios WHERE usuario='ZZPRUEBA COMBI'")
IDTDO=$(SQ "SELECT id_tutorado FROM tutorados WHERE matricula='ZZ0001'")
login adm "ZZPRUEBA ADMIN" >/dev/null

echo "== 1) Separar cuenta docente + tutor"
get adm MOD_ADMIN/editar/index.php > $D/ed.html
ok "aviso de cuentas antiguas con enlace" 'grep -q "separar_tutor.php?id=$IDC" $D/ed.html'
get adm "MOD_ADMIN/editar/editar_usuario.php?id=$IDC" > $D/eu.html
ok "botón en la ficha del usuario" 'grep -q "Separar en cuenta de tutor" $D/eu.html'
get adm "MOD_ADMIN/editar/separar_tutor.php?id=$IDC" > $D/sp.html
ok "muestra lo que se moverá (1 tutorado)" 'grep -q "Tutorados: <b>1</b>" $D/sp.html'
T=$(tok $D/sp.html)
curl -s -b $D/adm --data-urlencode "csrf_token=$T" -d id=$IDC --data-urlencode "usuario=ZZPRUEBA COMBI TUTOR" -d password=Prueba2026x -d confirmar=otra -d correo=t@ejemplo.com $B/MOD_ADMIN/editar/separar_tutor.php > $D/sp2.html
ok "contraseñas distintas: rechazado" 'grep -q "no coinciden" $D/sp2.html'
curl -s -b $D/adm --data-urlencode "csrf_token=$T" -d id=$IDC --data-urlencode "usuario=zzprueba combi tutor" -d password=Prueba2026x -d confirmar=Prueba2026x -d correo=t@ejemplo.com $B/MOD_ADMIN/editar/separar_tutor.php > $D/sp3.html
ok "separación correcta" 'grep -q "Cuenta separada" $D/sp3.html'
IDN=$(SQ "SELECT id_usuario FROM usuarios WHERE usuario='ZZPRUEBA COMBI TUTOR'")
ok "cuenta nueva (usuario en mayúsculas) solo TUTOR" '[ -n "$IDN" ] && [ "$(SQ "SELECT GROUP_CONCAT(t.nombre) FROM usuario_tipo ut JOIN tipos t USING(id_tipo) WHERE id_usuario=$IDN")" = "TUTOR" ]'
ok "cuenta vieja: DOCENTE y COORDINADOR, sin TUTOR" '[ "$(SQ "SELECT GROUP_CONCAT(t.nombre ORDER BY t.nombre) FROM usuario_tipo ut JOIN tipos t USING(id_tipo) WHERE id_usuario=$IDC")" = "COORDINADOR,DOCENTE" ]'
PN=$(SQ "SELECT id_personal FROM personal_academico WHERE id_usuario=$IDN")
ok "mismo no. de empleado, tipo_cuenta TUTOR" '[ "$(SQ "SELECT CONCAT(no_empleado,\"/\",tipo_cuenta) FROM personal_academico WHERE id_usuario=$IDN")" = "ZZ77/TUTOR" ]'
ok "tutorado movido" '[ "$(SQ "SELECT id_tutor FROM tutorados WHERE id_tutorado=$IDTDO")" = "$IDN" ]'
ok "canalización (Anexo 14) movida" '[ "$(SQ "SELECT id_tutor FROM canalizaciones WHERE id_tutorado=$IDTDO")" = "$PN" ]'
ok "actividad del PAT movida" '[ "$(SQ "SELECT id_tutor FROM actividades_tutor WHERE titulo=\"ZZ PAT uno\"")" = "$PN" ]'
ok "debe cambiar contraseña" '[ "$(SQ "SELECT debe_cambiar_password FROM usuarios WHERE id_usuario=$IDN")" = "1" ]'
ok "credenciales descargables" 'get adm MOD_ADMIN/registrar/descargar_credenciales.php | grep -q "ZZPRUEBA COMBI TUTOR"'
curl -s -b $D/adm --data-urlencode "csrf_token=$T" -d id=$IDC --data-urlencode "usuario=ZZOTRA" -d password=Prueba2026x -d confirmar=Prueba2026x -d correo=t@ejemplo.com $B/MOD_ADMIN/editar/separar_tutor.php > $D/sp4.html
ok "no se puede separar dos veces" 'grep -q "ya no es docente y tutor\|no hay nada que separar" $D/sp4.html && [ -z "$(SQ "SELECT id_usuario FROM usuarios WHERE usuario=\"ZZOTRA\"")" ]'
ok "ya no aparece en el aviso" '! get adm MOD_ADMIN/editar/index.php | grep -q "separar_tutor.php?id=$IDC"'
SQ "UPDATE usuarios SET debe_cambiar_password=0 WHERE id_usuario=$IDN"

echo "== 4) Expediente del tutorado"
r=$(login tut "ZZPRUEBA COMBI TUTOR"); ok "la cuenta nueva entra al panel de tutor" '[[ "$r" == *MOD_TUTOR/inicio.php* ]]'
get tut MOD_TUTOR/inicio.php > $D/ini.html
ok "inicio: nombre del alumno enlaza al expediente" 'grep -q "tutorado.php?id=$IDTDO" $D/ini.html'
get tut "MOD_TUTOR/tutorado.php?id=$IDTDO" > $D/exp.html
ok "expediente: datos del alumno" 'grep -q "ZZ0001" $D/exp.html && grep -q "ZZALUMNO" $D/exp.html'
ok "expediente: canalización" 'grep -q "ZZ canalizacion de prueba" $D/exp.html'
ok "expediente: PAT 1/1" 'grep -q "<b>1/1</b>" $D/exp.html'
ok "expediente sin errores PHP" '! grep -qi "fatal error\|warning</b>\|notice</b>" $D/exp.html'
OTRO=$(SQ "SELECT id_tutorado FROM tutorados WHERE id_tutor<>$IDN LIMIT 1")
c=$(curl -s -b $D/tut -o /dev/null -w "%{http_code}" "$B/MOD_TUTOR/tutorado.php?id=$OTRO"); ok "alumno de otro tutor: 404 ($c)" '[ "$c" = "404" ]'
login doc "ZZPRUEBA COMBI" >/dev/null
c=$(curl -s -b $D/doc -o /dev/null -w "%{http_code}" "$B/MOD_TUTOR/tutorado.php?id=$IDTDO"); ok "la cuenta docente ya no ve el expediente ($c)" '[ "$c" = "403" ] || [ "$c" = "404" ]'

echo "== 2) Semestre"
ACT=$($PHP -r 'require "C:/xampp/htdocs/sist/core/bootstrap.php"; echo sist_pit_periodo_actual();')
SIG=$($PHP -r 'require "C:/xampp/htdocs/sist/core/bootstrap.php"; $p=sist_pit_periodos_sugeridos(); echo end($p);')
LIM=$($PHP -r 'echo date("Y-m-d", strtotime("+2 days"));')
get adm MOD_ADMIN/pit/index.php > $D/ap.html; T=$(tok $D/ap.html)
ok "formulario con semestre (actual seleccionado)" 'grep -q "selected>$ACT<" $D/ap.html'
curl -s -b $D/adm -o /dev/null --data-urlencode "csrf_token=$T" -d "titulo=ZZ actual" -d descripcion=x -d fecha_limite=$LIM --data-urlencode "periodo=$ACT" $B/MOD_ADMIN/pit/acciones/guardar.php
curl -s -b $D/adm -o /dev/null --data-urlencode "csrf_token=$T" -d "titulo=ZZ siguiente" -d descripcion=x -d fecha_limite=$LIM --data-urlencode "periodo=$SIG" $B/MOD_ADMIN/pit/acciones/guardar.php
IDA=$(SQ "SELECT id_actividad FROM pit_actividades WHERE titulo='ZZ actual'")
get tut MOD_TUTOR/pit/index.php > $D/tp.html
ok "tutor: por defecto solo el semestre actual ($ACT)" 'grep -q "ZZ actual" $D/tp.html && ! grep -q "ZZ siguiente" $D/tp.html'
ok "tutor: aviso de pendientes de otro semestre" 'grep -q "de otro semestre" $D/tp.html'
ok "tutor: con 'Todos' ve las dos" 'get tut "MOD_TUTOR/pit/index.php?periodo=" | grep -q "ZZ siguiente"'
ok "inicio: solo semestre actual" 'get tut MOD_TUTOR/inicio.php | grep -q "ZZ actual" && ! get tut MOD_TUTOR/inicio.php | grep -q "ZZ siguiente"'
ok "admin: filtro por semestre" 'get adm "MOD_ADMIN/pit/index.php" | grep -q "ZZ actual" && ! get adm "MOD_ADMIN/pit/index.php" | grep -q "ZZ siguiente"'

echo "== 3) Aceptar / devolver"
$PHP -r 'file_put_contents($argv[1], "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");' "$D/evid.pdf"
T2=$(tok $D/tp.html)
curl -s -b $D/tut -o /dev/null -F "csrf_token=$T2" -F id_actividad=$IDA -F "evidencia=@$D/evid.pdf" -F "observaciones=primera" $B/MOD_TUTOR/pit/acciones/reportar.php
IDR=$(SQ "SELECT id_reporte FROM pit_reportes WHERE id_actividad=$IDA AND id_tutor=$IDN")
ok "tutor: aparece 'en revisión'" 'get tut MOD_TUTOR/pit/index.php | grep -q "Enviada · en revisión"'
get adm "MOD_ADMIN/pit/index.php?id=$IDA" > $D/ap2.html; T=$(tok $D/ap2.html)
ok "admin: botones Aceptar/Devolver" 'grep -q "value=\"DEVUELTO\"" $D/ap2.html && grep -q "por revisar" $D/ap2.html'
r=$(curl -s -b $D/adm -o /dev/null -w "%{redirect_url}" --data-urlencode "csrf_token=$T" -d id_reporte=$IDR -d decision=DEVUELTO -d comentario= $B/MOD_ADMIN/pit/acciones/revisar.php)
ok "devolver sin comentario: rechazado" '[[ "$r" == *error=* ]]'
r=$(curl -s -b $D/adm -o /dev/null -w "%{redirect_url}" --data-urlencode "csrf_token=$T" -d id_reporte=$IDR -d decision=DEVUELTO --data-urlencode "comentario=ZZ falta la lista de asistencia" -d "volver=periodo=$ACT&id=$IDA" $B/MOD_ADMIN/pit/acciones/revisar.php)
ok "devuelto ($r)" '[[ "$r" == *ok=* ]]'
get tut MOD_TUTOR/pit/index.php > $D/tp2.html
ok "tutor: vuelve a 'Por realizar' con el comentario" 'grep -q "Devuelta para corregir" $D/tp2.html && grep -q "ZZ falta la lista de asistencia" $D/tp2.html && grep -q "Corregir y reenviar" $D/tp2.html'
ok "tutor: sin semáforo" '! grep -q "pit-sem" $D/tp2.html'
ok "tutor: notificación de devuelto" '[ "$(SQ "SELECT COUNT(*) FROM notificaciones WHERE id_usuario=$IDN AND tipo=\"PIT_DEVUELTO\"")" = "1" ]'
ok "admin: semáforo 'Devuelta'" 'get adm "MOD_ADMIN/pit/index.php?id=$IDA" | grep -q "Devuelta · Vence en 2 días"'
SQ "DELETE FROM tareas_programadas"
$PHP -r 'require "C:/xampp/htdocs/sist/core/bootstrap.php"; $c=sist_conectar("pit"); $c->query("UPDATE pit_actividades SET fecha_creacion=NOW()-INTERVAL 4 DAY WHERE titulo=\"ZZ actual\""); sist_recordatorios_ejecutar($c, true);'
ok "recordatorio de la devuelta" '[ "$(SQ "SELECT COUNT(*) FROM notificaciones WHERE id_usuario=$IDN AND tipo=\"RECORDATORIO\" AND mensaje LIKE \"%devuelta%\"")" = "1" ]'
T2=$(tok $D/tp2.html)
curl -s -b $D/tut -o /dev/null -F "csrf_token=$T2" -F id_actividad=$IDA -F "evidencia=@$D/evid.pdf" -F "observaciones=corregida" $B/MOD_TUTOR/pit/acciones/reportar.php
ok "al reenviar vuelve a revisión" '[ "$(SQ "SELECT revision FROM pit_reportes WHERE id_reporte=$IDR")" = "PENDIENTE" ]'
r=$(curl -s -b $D/adm -o /dev/null -w "%{redirect_url}" --data-urlencode "csrf_token=$T" -d id_reporte=$IDR -d decision=ACEPTADO -d comentario= $B/MOD_ADMIN/pit/acciones/revisar.php)
ok "aceptado ($r)" '[[ "$r" == *ok=* ]]'
get tut MOD_TUTOR/pit/index.php > $D/tp3.html
ok "tutor: 'Aceptada' y ya sin botón de corregir" 'grep -q "Aceptada" $D/tp3.html && ! grep -q "Corregir reporte" $D/tp3.html'
r=$(curl -s -b $D/tut -o /dev/null -w "%{redirect_url}" -F "csrf_token=$T2" -F id_actividad=$IDA -F "evidencia=@$D/evid.pdf" $B/MOD_TUTOR/pit/acciones/reportar.php)
ok "aceptada: ya no se puede reemplazar" '[[ "$r" == *error=* ]]'
ok "admin: semáforo verde 'Aceptada'" 'get adm "MOD_ADMIN/pit/index.php?id=$IDA" | grep -q "pit-sem verde\">Aceptada"'

echo "== 2b) Exportar a Excel"
curl -s -b $D/adm -D $D/h.txt -o $D/x.csv "$B/MOD_ADMIN/pit/exportar.php?periodo=$(printf %s "$ACT" | sed 's/ /%20/g')"
ok "CSV descargable" 'grep -qi "content-type: text/csv" $D/h.txt && grep -qi "attachment" $D/h.txt'
ok "CSV con BOM, encabezados y el reporte aceptado" '[ "$(head -c 3 $D/x.csv | od -An -tx1 | tr -d " ")" = "efbbbf" ] && grep -q "Semestre,Actividad" $D/x.csv && grep "ZZ actual" $D/x.csv | grep -q "Aceptado"'
ok "CSV respeta el semestre" '! grep -q "ZZ siguiente" $D/x.csv'
c=$(curl -s -b $D/tut -o /dev/null -w "%{http_code}" "$B/MOD_ADMIN/pit/exportar.php"); ok "tutor no puede exportar ($c)" '[ "$c" = "403" ]'

echo "== 5) Sesión expirada"
c=$(curl -s -b $D/adm -o $D/x.html -w "%{http_code}" -d id_reporte=$IDR -d decision=ACEPTADO $B/MOD_ADMIN/pit/acciones/revisar.php)
ok "sin token: 403 con mensaje claro ($c)" '[ "$c" = "403" ] && grep -q "expiró" $D/x.html'

echo "== limpieza"
for f in $(SQ "SELECT evidencia FROM pit_reportes WHERE id_tutor=$IDN"); do rm -f "/c/xampp/htdocs/sist/portal/uploads/pit/$f"; done
/c/xampp/mysql/bin/mysql.exe -uroot PIT_V4 < "$D/respaldo.sql"
SQ "DELETE FROM evidencias_actividades WHERE id_tutorado=$IDTDO;
    DELETE FROM actividades_tutor WHERE titulo='ZZ PAT uno';
    DELETE FROM canalizaciones WHERE id_tutorado=$IDTDO;
    DELETE FROM tutorados WHERE id_tutorado=$IDTDO;
    DELETE FROM personal_academico WHERE id_usuario IN (SELECT id_usuario FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%');
    DELETE FROM usuario_tipo WHERE id_usuario IN (SELECT id_usuario FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%');
    DELETE FROM login_intentos WHERE usuario LIKE 'ZZ%';
    DELETE FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%';"
echo "restos: $(SQ "SELECT (SELECT COUNT(*) FROM usuarios WHERE usuario LIKE 'ZZ%')+(SELECT COUNT(*) FROM tutorados WHERE matricula LIKE 'ZZ%')+(SELECT COUNT(*) FROM pit_actividades WHERE titulo LIKE 'ZZ%')") · archivos: $(ls /c/xampp/htdocs/sist/portal/uploads/pit | wc -l)"
rm -rf "$D"
echo "FALLOS: $FALLOS"
