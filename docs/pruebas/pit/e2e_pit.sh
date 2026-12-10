#!/usr/bin/env bash
# Prueba de punta a punta: cuentas de tutor separadas + PIT
B=http://localhost/sist/portal
PHP=/c/xampp/php/php.exe
SQ() { /c/xampp/mysql/bin/mysql.exe -uroot --default-character-set=utf8mb4 PIT_V4 -N -e "$1"; }
D=$(mktemp -d)
FALLOS=0
ok() { if eval "$2"; then echo "  ✓ $1"; else echo "  ✗ $1"; FALLOS=$((FALLOS+1)); fi; }
tok() { grep -o 'name="csrf-token" content="[^"]*"' "$1" | head -1 | sed 's/.*content="//;s/"//'; }
login() { curl -s -c "$D/$1" -b "$D/$1" -o /dev/null -w "%{redirect_url}" --data-urlencode "usuario=$2" -d "password=Prueba2026x" $B/validar_login.php; }

/c/xampp/mysql/bin/mysqldump.exe -uroot PIT_V4 notificaciones correos_pendientes recordatorios_enviados tareas_programadas pit_actividades pit_reportes > "$D/respaldo.sql"

HASH=$($PHP -r 'echo password_hash("Prueba2026x", PASSWORD_DEFAULT);')
SQ "INSERT INTO usuarios (usuario,password,activo,correo) VALUES ('ZZPRUEBA DOCENTE','$HASH',1,'');
    SET @d=LAST_INSERT_ID(); INSERT INTO usuario_tipo (id_usuario,id_tipo) VALUES (@d,5);
    INSERT INTO personal_academico (id_usuario,no_empleado,nombre,apellido_p,apellido_m,carrera) VALUES (@d,'ZZ263','ZZ','DOCENTE','X','Ingeniería Industrial');
    INSERT INTO usuarios (usuario,password,activo,correo) VALUES ('ZZPRUEBA ADMIN','$HASH',1,'');
    INSERT INTO usuario_tipo (id_usuario,id_tipo) SELECT id_usuario,1 FROM usuarios WHERE usuario='ZZPRUEBA ADMIN';"

echo "== admin registra cuenta de TUTOR (mismo no. de empleado que un docente de prueba)"
r=$(login adm "ZZPRUEBA ADMIN"); ok "login admin" '[[ "$r" == *MOD_ADMIN* ]]'
curl -s -b "$D/adm" -c "$D/adm" $B/MOD_ADMIN/registrar/index.php > "$D/reg.html"
ok "opción TUTOR en registro" 'grep -q "value=\"TUTOR\"" "$D/reg.html" && grep -q "form_tutor" "$D/reg.html"'
ok "docente ya no tiene casilla Tutor" '[ "$(grep -c "value=\"TUTOR\"" "$D/reg.html")" = "1" ]'
T=$(tok "$D/reg.html")
r=$(curl -s -b "$D/adm" -o /dev/null -w "%{redirect_url}" --data-urlencode "csrf_token=$T" -d tipo_usuario=TUTOR \
  --data-urlencode "usuario=ZZPRUEBA TUTOR" -d password=Prueba2026x -d activo=1 -d tut_no_empleado=ZZ263 \
  -d tut_nombre=ZZPRUEBA -d tut_apellido_p=TUTOR -d tut_apellido_m=X -d correo_tutor=zz@ejemplo.com \
  --data-urlencode "tut_carrera=Ingeniería Industrial" $B/MOD_ADMIN/registrar/guardar_usuario.php)
ok "registro OK ($r)" '[[ "$r" == *ok=1* ]]'
IDT=$(SQ "SELECT id_usuario FROM usuarios WHERE usuario='ZZPRUEBA TUTOR'")
ok "rol solo TUTOR" '[ "$(SQ "SELECT GROUP_CONCAT(t.nombre) FROM usuario_tipo ut JOIN tipos t USING(id_tipo) WHERE id_usuario=$IDT")" = "TUTOR" ]'
ok "personal_academico tipo_cuenta=TUTOR" '[ "$(SQ "SELECT tipo_cuenta FROM personal_academico WHERE id_usuario=$IDT")" = "TUTOR" ]'
SQ "UPDATE usuarios SET debe_cambiar_password=0 WHERE id_usuario=$IDT"

echo "== admin publica actividad del PIT"
curl -s -b "$D/adm" $B/MOD_ADMIN/pit/index.php > "$D/apit.html"
ok "pantalla admin PIT carga" 'grep -q "Nueva actividad del PIT" "$D/apit.html"'
ok "menú admin tiene PIT" 'grep -q "MOD_ADMIN/pit/index.php" "$D/apit.html"'
T=$(tok "$D/apit.html"); LIM=$($PHP -r 'echo date("Y-m-d", strtotime("+2 days"));')
r=$(curl -s -b "$D/adm" -o /dev/null -w "%{redirect_url}" --data-urlencode "csrf_token=$T" --data-urlencode "titulo=ZZ Act prueba <b>x</b>" \
   -d "descripcion=Entrevista inicial" -d fecha_limite=$LIM $B/MOD_ADMIN/pit/acciones/guardar.php)
ok "actividad publicada ($r)" '[[ "$r" == *ok=* ]]'
r=$(curl -s -b "$D/adm" -o /dev/null -w "%{redirect_url}" --data-urlencode "csrf_token=$T" -d "titulo=Vieja" -d "descripcion=x" -d fecha_limite=2020-01-01 $B/MOD_ADMIN/pit/acciones/guardar.php)
ok "fecha pasada rechazada" '[[ "$r" == *error=* ]]'
c=$(curl -s -b "$D/adm" -o /dev/null -w "%{http_code}" -d "titulo=x" -d "descripcion=x" -d fecha_limite=$LIM $B/MOD_ADMIN/pit/acciones/guardar.php); ok "sin CSRF rechazado ($c)" '[ "$c" = "403" ]'
IDA=$(SQ "SELECT id_actividad FROM pit_actividades WHERE titulo LIKE 'ZZ Act%'")
NN=$(SQ "SELECT COUNT(*) FROM notificaciones WHERE id_usuario=$IDT AND tipo='PIT_ACTIVIDAD'")
ok "tutor recibió notificación ($NN)" '[ "$NN" = "1" ]'

echo "== tutor entra a su panel propio"
r=$(login tut "ZZPRUEBA TUTOR"); ok "login tutor va a MOD_TUTOR/inicio.php ($r)" '[[ "$r" == *MOD_TUTOR/inicio.php* ]]'
curl -s -b "$D/tut" $B/MOD_TUTOR/inicio.php > "$D/ini.html"
ok "inicio tutor: Panel Tutor" 'grep -q "Panel Tutor" "$D/ini.html"'
ok "inicio tutor: actividad pendiente con Reportar" 'grep -q "ZZ Act prueba" "$D/ini.html" && grep -q "Reportar" "$D/ini.html"'
ok "título escapado" '! grep -q "<b>x</b>" "$D/ini.html"'
ok "inicio sin enlaces al panel docente" '! grep -q "MOD_DOCENTE/" "$D/ini.html"'
ok "sin errores PHP en inicio" '! grep -qi "warning\|fatal\|notice" "$D/ini.html"'
curl -s -b "$D/tut" $B/MOD_TUTOR/pit/index.php > "$D/tpit.html"
ok "tutor NO ve semáforo" '! grep -q "pit-sem" "$D/tpit.html"'
ok "formulario con Evidencia*, Observaciones, Enviar" 'grep -q "Evidencia \*" "$D/tpit.html" && grep -q "Observaciones" "$D/tpit.html" && grep -q "Enviar" "$D/tpit.html"'
for p in actividades canalizaciones evidencias historial_canalizaciones psicologia asesorias; do
  c=$(curl -s -b "$D/tut" -o "$D/p.html" -w "%{http_code}" $B/MOD_TUTOR/$p/index.php)
  ok "MOD_TUTOR/$p carga con menú de tutor ($c)" '[ "$c" = "200" ] && grep -q "Panel Tutor" "$D/p.html" && ! grep -qi "fatal error" "$D/p.html"'
done
ok "PAT renombrado" 'curl -s -b "$D/tut" $B/MOD_TUTOR/actividades/index.php | grep -q "PAT · Plan de Acción Tutorial"'
c=$(curl -s -b "$D/tut" -o /dev/null -w "%{http_code}" $B/MOD_ADMIN/pit/index.php); ok "tutor no entra al PIT del admin ($c)" '[ "$c" = "403" ]'
c=$(curl -s -b "$D/tut" -o "$D/n.html" -w "%{http_code}" $B/notificaciones/index.php); ok "bandeja con menú de tutor ($c)" 'grep -q "Panel Tutor" "$D/n.html" && grep -q "Nueva actividad del PIT" "$D/n.html"'

echo "== tutor reporta"
T=$(tok "$D/tpit.html")
printf 'hola' > "$D/falso.pdf"
r=$(curl -s -b "$D/tut" -o /dev/null -w "%{redirect_url}" -F "csrf_token=$T" -F id_actividad=$IDA -F "observaciones=x" $B/MOD_TUTOR/pit/acciones/reportar.php)
ok "sin evidencia: rechazado" '[[ "$r" == *error=* ]]'
r=$(curl -s -b "$D/tut" -o /dev/null -w "%{redirect_url}" -F "csrf_token=$T" -F id_actividad=$IDA -F "evidencia=@$D/falso.pdf" $B/MOD_TUTOR/pit/acciones/reportar.php)
ok "PDF falso: rechazado" '[[ "$r" == *error=* ]]'
$PHP -r 'file_put_contents($argv[1], "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");' "$D/evid.pdf"
r=$(curl -s -b "$D/tut" -o /dev/null -w "%{redirect_url}" -F "csrf_token=$T" -F id_actividad=$IDA -F "evidencia=@$D/evid.pdf" -F "observaciones=Se realizó con 20 alumnos" $B/MOD_TUTOR/pit/acciones/reportar.php)
ok "reporte con PDF válido ($r)" '[[ "$r" == *ok=* ]]'
IDR=$(SQ "SELECT id_reporte FROM pit_reportes WHERE id_actividad=$IDA AND id_tutor=$IDT")
ARCH=$(SQ "SELECT evidencia FROM pit_reportes WHERE id_reporte=$IDR")
ok "archivo en uploads/pit" '[ -f "/c/xampp/htdocs/sist/portal/uploads/pit/$ARCH" ]'
c=$(curl -s -o /dev/null -w "%{http_code}" "http://localhost/sist/portal/uploads/pit/$ARCH"); ok "acceso directo bloqueado ($c)" '[ "$c" = "403" ]'
c=$(curl -s -b "$D/tut" -o /dev/null -w "%{http_code} %{content_type}" "$B/MOD_TUTOR/pit/evidencia.php?id=$IDR"); ok "tutor descarga su evidencia ($c)" '[[ "$c" == "200 application/pdf" ]]'
curl -s -b "$D/tut" $B/MOD_TUTOR/pit/index.php > "$D/tpit2.html"
ok "aparece en Reportadas, sin semáforo" 'grep -q "Reportada el" "$D/tpit2.html" && ! grep -q "pit-sem" "$D/tpit2.html"'
r=$(curl -s -b "$D/tut" -o /dev/null -w "%{redirect_url}" -F "csrf_token=$T" -F id_actividad=$IDA -F "evidencia=@$D/evid.pdf" -F "observaciones=Corregido" $B/MOD_TUTOR/pit/acciones/reportar.php)
ARCH2=$(SQ "SELECT evidencia FROM pit_reportes WHERE id_reporte=$IDR")
ok "corregir reemplaza archivo anterior" '[[ "$r" == *actualizado* ]] && [ ! -f "/c/xampp/htdocs/sist/portal/uploads/pit/$ARCH" ] && [ -f "/c/xampp/htdocs/sist/portal/uploads/pit/$ARCH2" ]'

echo "== un tutorado no puede ver la evidencia"
IDAL=$(SQ "SELECT id_usuario FROM usuarios WHERE id_usuario=5")
SQ "UPDATE usuarios SET password='$HASH' WHERE usuario='ZZPRUEBA ADMIN'"
SQ "INSERT INTO usuarios (usuario,password,activo,correo) VALUES ('ZZPRUEBA ALUMNO','$HASH',1,''); INSERT INTO usuario_tipo (id_usuario,id_tipo) SELECT id_usuario,8 FROM usuarios WHERE usuario='ZZPRUEBA ALUMNO';"
login alu "ZZPRUEBA ALUMNO" >/dev/null
c=$(curl -s -b "$D/alu" -o /dev/null -w "%{http_code}" "$B/MOD_TUTOR/pit/evidencia.php?id=$IDR"); ok "otro usuario: 404 ($c)" '[ "$c" = "404" ]'

echo "== admin ve semáforo"
curl -s -b "$D/adm" "$B/MOD_ADMIN/pit/index.php?id=$IDA" > "$D/apit2.html"
ok "admin ve verde para el tutor de prueba" 'grep -q "pit-sem verde\">Reportada a tiempo" "$D/apit2.html"'
ok "admin ve amarillo para tutores sin reportar (vence en 2 días)" 'grep -q "pit-sem amarillo\">Vence en 2 días" "$D/apit2.html"'
c=$(curl -s -b "$D/adm" -o /dev/null -w "%{http_code}" "$B/MOD_TUTOR/pit/evidencia.php?id=$IDR"); ok "admin abre evidencia ($c)" '[ "$c" = "200" ]'
T=$(tok "$D/apit2.html")
r=$(curl -s -b "$D/adm" -o /dev/null -w "%{redirect_url}" --data-urlencode "csrf_token=$T" -d id_actividad=$IDA -d accion=desactivar $B/MOD_ADMIN/pit/acciones/estado.php)
ok "admin desactiva: el tutor ya no la ve" '[[ "$r" == *ok=* ]] && ! curl -s -b "$D/tut" $B/MOD_TUTOR/pit/index.php | grep -q "ZZ Act prueba"'
ok "no se borró: sigue en la base con su reporte" '[ "$(SQ "SELECT COUNT(*) FROM pit_actividades a JOIN pit_reportes r USING(id_actividad) WHERE a.id_actividad=$IDA")" = "1" ]'
ok "aparece en Actividades desactivadas con botón Activar" 'curl -s -b "$D/adm" $B/MOD_ADMIN/pit/index.php | grep -q "Actividades desactivadas"'
ok "ya no hay botón de borrar" '! curl -s -b "$D/adm" $B/MOD_ADMIN/pit/index.php | grep -qi "Retirar\|eliminar.php"'
r=$(curl -s -b "$D/adm" -o /dev/null -w "%{redirect_url}" --data-urlencode "csrf_token=$T" -d id_actividad=$IDA -d accion=activar $B/MOD_ADMIN/pit/acciones/estado.php)
ok "admin activa de nuevo: el tutor la vuelve a ver" '[[ "$r" == *ok=* ]] && curl -s -b "$D/tut" "$B/MOD_TUTOR/pit/index.php?periodo=" | grep -q "ZZ Act prueba"'

echo "== limpieza"
for f in $(SQ "SELECT evidencia FROM pit_reportes WHERE id_tutor IN (SELECT id_usuario FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%')"); do rm -f "/c/xampp/htdocs/sist/portal/uploads/pit/$f"; done
/c/xampp/mysql/bin/mysql.exe -uroot PIT_V4 < "$D/respaldo.sql"
SQ "DELETE FROM personal_academico WHERE id_usuario IN (SELECT id_usuario FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%');
    DELETE FROM usuario_tipo WHERE id_usuario IN (SELECT id_usuario FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%');
    DELETE FROM login_intentos WHERE usuario LIKE 'ZZ%';
    DELETE FROM usuarios WHERE usuario LIKE 'ZZPRUEBA%';"
echo "restos: $(SQ "SELECT COUNT(*) FROM usuarios WHERE usuario LIKE 'ZZ%'")"
rm -rf "$D"
echo "FALLOS: $FALLOS"
