// Prueba en Chrome real (sin ventana): los mensajes salen DENTRO de la página, nunca en ventanas flotantes.
// Uso:  node docs/pruebas/avisos_en_pantalla.mjs <cookie_admin> <cookie_psicologo>
// (las cookies PHPSESSID las crea docs/pruebas/avisos_en_pantalla.sh)
import { spawn } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const BASE = 'http://localhost/sist/portal';
const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const [cookieAdmin, cookiePsico, cookieTutor, cookieAlumno] = process.argv.slice(2);
const espera = (ms) => new Promise((r) => setTimeout(r, ms));
let fallos = 0;
const ok = (n, c, x = '') => { console.log((c ? '  ✓ ' : '  ✗ ') + n + (c ? '' : ' ' + x)); if (!c) fallos++; };

const perfil = mkdtempSync(join(tmpdir(), 'sist-chrome-'));
const chrome = spawn(CHROME, ['--headless=new', '--remote-debugging-port=9333', '--no-first-run', '--disable-gpu', `--user-data-dir=${perfil}`, 'about:blank']);

let ws, id = 0;
const pend = new Map();
const dialogos = [];
const cargas = [];
function cdp(method, params = {}, sessionId) {
  return new Promise((res, rej) => {
    const i = ++id;
    pend.set(i, { res, rej });
    ws.send(JSON.stringify({ id: i, method, params, sessionId }));
  });
}

try {
  let info;
  for (let i = 0; i < 50 && !info; i++) {
    try { info = await (await fetch('http://127.0.0.1:9333/json/version')).json(); } catch { await espera(200); }
  }
  ws = new WebSocket(info.webSocketDebuggerUrl);
  await new Promise((r) => ws.addEventListener('open', r));
  ws.addEventListener('message', (e) => {
    const m = JSON.parse(e.data);
    if (m.id && pend.has(m.id)) { const p = pend.get(m.id); pend.delete(m.id); m.error ? p.rej(new Error(m.error.message)) : p.res(m.result); }
    if (m.method === 'Page.javascriptDialogOpening') {
      dialogos.push(m.params.message);
      cdp('Page.handleJavaScriptDialog', { accept: true }, m.sessionId);
    }
    if (m.method === 'Page.loadEventFired') cargas.push(Date.now());
  });

  const { targetId } = await cdp('Target.createTarget', { url: 'about:blank' });
  const { sessionId: s } = await cdp('Target.attachToTarget', { targetId, flatten: true });
  await cdp('Page.enable', {}, s);
  await cdp('Runtime.enable', {}, s);

  const ir = async (url) => { const n = cargas.length; await cdp('Page.navigate', { url }, s); for (let i = 0; i < 100 && cargas.length === n; i++) await espera(100); await espera(300); };
  const js = async (expr) => (await cdp('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true }, s)).result.value;
  const cookie = (v) => cdp('Network.setCookie', { name: 'PHPSESSID', value: v, domain: 'localhost', path: '/' }, s);
  const aviso = () => js(`(() => { const a = document.querySelector('.sist-aviso'); if (!a) return null;
      const r = a.getBoundingClientRect(); return { texto: a.textContent, tipo: a.className, visible: r.height > 0,
      enMenu: !!a.closest('header, aside, nav, [class*=sidebar], [class*=topbar]'), pos: getComputedStyle(a).position }; })()`);

  await cdp('Network.enable', {}, s);

  console.log('== Admin · Buscar usuarios sin escribir nada');
  await cookie(cookieAdmin);
  await ir(BASE + '/MOD_ADMIN/buscar/index.php');
  await js(`document.getElementById('btnBuscar').focus(); document.getElementById('btnBuscar').click()`);
  await espera(300);
  let a = await aviso();
  ok('aparece el aviso en la página', a && a.texto.includes('Ingrese un dato para buscar'), JSON.stringify(a));
  ok('es de error (rojo) y no está flotando', a && a.tipo.includes('--error') && a.pos === 'static' && !a.enMenu, JSON.stringify(a));
  ok('NO se abrió ventana flotante', dialogos.length === 0, dialogos.join(' | '));

  console.log('== Admin · Registrar con contraseñas distintas (validación del formulario)');
  await ir(BASE + '/MOD_ADMIN/registrar/index.php');
  await js(`(() => { const t = document.getElementById('tipo_usuario'); t.value = 'TUTOR'; t.dispatchEvent(new Event('change'));
     document.querySelector('[name=usuario]').value = 'X'; document.getElementById('password').value = 'Abcdefg1';
     document.getElementById('confirmar_password').value = 'Otra1234';
     const b = document.getElementById('btnConfirmar'); b.focus();
     document.getElementById('formRegistro').dispatchEvent(new Event('submit', { cancelable: true })); })()`);
  await espera(400);
  a = await aviso();
  ok('el error sale junto al formulario', a && /coinciden|contraseña/i.test(a.texto) && a.visible, JSON.stringify(a));
  ok('NO se abrió ventana flotante', dialogos.length === 0, dialogos.join(' | '));

  console.log('== Aviso que se muestra justo antes de recargar la página');
  await js(`alert('Aviso actualizado correctamente'); location.reload()`);
  for (let i = 0; i < 50; i++) { await espera(100); }
  a = await aviso();
  ok('después de recargar el aviso sigue en la página', a && a.texto.includes('Aviso actualizado correctamente') && a.tipo.includes('--ok'), JSON.stringify(a));
  await ir(BASE + '/MOD_ADMIN/inicioadmin.php');
  ok('no se repite al abrir otra pantalla después', (await aviso()) === null);

  console.log('== Tutor · PAT (pantalla de actividades)');
  await cookie(cookieTutor);
  await ir(BASE + '/MOD_TUTOR/actividades/index.php');
  for (let i = 0; i < 30 && !(await js(`[...document.querySelectorAll('#grupo option')].some(o => o.value === 'ZZ1')`)); i++) await espera(100);
  const pat = (id) => js(`(() => { const a = document.querySelector('#${id} .sist-aviso'); return a ? { texto: a.textContent, tipo: a.className } : null; })()`);
  ok('"Actividades publicadas" tiene su selector de grupo', await js(`!!document.getElementById('grupoLista')`));
  ok('con un solo grupo se elige solo (en los dos selectores)', await js(`document.getElementById('grupoLista').value === 'ZZ1' && document.getElementById('grupo').value === 'ZZ1'`));
  for (let i = 0; i < 30 && (await js(`document.getElementById('contenedor-actividades').textContent.includes('Seleccione un grupo')`)); i++) await espera(100);
  ok('la lista se muestra sin tener que elegir nada', await js(`!document.getElementById('contenedor-actividades').textContent.includes('Seleccione un grupo')`));
  await js(`(() => { const s = document.getElementById('grupoLista'); s.value = ''; s.dispatchEvent(new Event('change', { bubbles: true })); })()`);
  ok('cambiar el de la lista cambia también el del formulario', await js(`document.getElementById('grupo').value === ''`));
  await js(`document.querySelector('#formActividad [type=submit]').click()`);
  await espera(300);
  let p = await pat('mensajePat');
  ok('formulario vacío: errores arriba del formulario', p && p.texto.includes('Selecciona el grupo') && p.texto.includes('Escribe el título'), JSON.stringify(p));
  ok('campos con error marcados en rojo', (await js(`document.querySelectorAll('#formActividad .campo-error').length`)) === 3);
  ok('sin burbujas del navegador (formulario novalidate)', await js(`document.getElementById('formActividad').noValidate`));
  await js(`(() => { const g = document.getElementById('grupo'); g.value = 'ZZ1'; g.dispatchEvent(new Event('change', { bubbles: true }));
     document.querySelector('[name=titulo]').value = 'ZZ actividad PAT'; document.querySelector('[name=descripcion]').value = 'Prueba';
     document.querySelector('[name=link]').value = 'no-es-enlace'; document.querySelector('#formActividad [type=submit]').click(); })()`);
  await espera(300);
  p = await pat('mensajePat');
  ok('enlace inválido: error en la página', p && p.texto.includes('http'), JSON.stringify(p));
  await js(`document.querySelector('[name=link]').value = ''; document.querySelector('#formActividad [type=submit]').click()`);
  for (let i = 0; i < 40 && !((await pat('mensajePat')) || {}).texto?.includes('publicada'); i++) await espera(100);
  p = await pat('mensajePat');
  ok('publicada: mensaje de éxito en la página', p && p.texto.includes('Actividad publicada correctamente') && p.tipo.includes('--ok'), JSON.stringify(p));
  for (let i = 0; i < 50 && !(await js(`!![...document.querySelectorAll('.card-actividad')].find(c => c.textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT'))`)); i++) await espera(100);
  ok('aparece en la lista', await js(`document.getElementById('contenedor-actividades').textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT')`));
  await js(`[...document.querySelectorAll('.card-actividad')].find(c => c.textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT')).querySelector('.btn-desactivar i').click()`);
  for (let i = 0; i < 40 && !((await pat('mensajeLista')) || {}).texto?.includes('desactivada'); i++) await espera(100);
  p = await pat('mensajeLista');
  ok('clic en el ícono Desactivar: sin preguntar y con mensaje en la página', p && p.texto.includes('Actividad desactivada') && p.texto.includes('No se borró nada'), JSON.stringify(p));
  for (let i = 0; i < 30 && !(await js(`!![...document.querySelectorAll('.card-actividad')].find(c => c.textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT'))?.classList.contains('card-desactivada')`)); i++) await espera(100);
  ok('sigue en la lista, atenuada y con botón Activar', await js(`[...document.querySelectorAll('.card-actividad')].find(c => c.textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT')).classList.contains('card-desactivada') && !![...document.querySelectorAll('.card-actividad')].find(c => c.textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT')).querySelector('.btn-activar')`));
  ok('la tarjeta explica que los tutorados no la ven', await js(`[...document.querySelectorAll('.card-actividad')].find(c => c.textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT')).textContent.includes('no la ven')`));
  await js(`[...document.querySelectorAll('.card-actividad')].find(c => c.textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT')).querySelector('.btn-activar').click()`);
  for (let i = 0; i < 40 && !((await pat('mensajeLista')) || {}).texto?.includes('Actividad activada'); i++) await espera(100);
  p = await pat('mensajeLista');
  ok('Activar: vuelve a estar activa', p && p.texto.includes('Actividad activada'), JSON.stringify(p));
  for (let i = 0; i < 30 && (await js(`!![...document.querySelectorAll('.card-actividad')].find(c => c.textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT'))?.classList.contains('card-desactivada')`)); i++) await espera(100);
  ok('la tarjeta vuelve a la normalidad con botón Desactivar', await js(`![...document.querySelectorAll('.card-actividad')].find(c => c.textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT')).classList.contains('card-desactivada') && !![...document.querySelectorAll('.card-actividad')].find(c => c.textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT')).querySelector('.btn-desactivar')`));
  await js(`[...document.querySelectorAll('.card-actividad')].find(c => c.textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT')).querySelector('.btn-desactivar').click()`);
  for (let i = 0; i < 30 && !(await js(`!![...document.querySelectorAll('.card-actividad')].find(c => c.textContent.toUpperCase().includes('ZZ ACTIVIDAD PAT'))?.classList.contains('card-desactivada')`)); i++) await espera(100);
  ok('NO se abrió ninguna ventana flotante en el PAT', dialogos.length === 0, dialogos.join(' | '));

  console.log('== Alumno · PAT (subir evidencia)');
  await cookie(cookieAlumno);
  await ir(BASE + '/MOD_TUTORADO/actividades/index.php');
  for (let i = 0; i < 40 && !(await js(`!!document.querySelector('.form-evidencia')`)); i++) await espera(100);
  ok('menú y título dicen "PAT · Mis actividades"', await js(`document.body.textContent.includes('PAT · Mis actividades') && document.querySelector('h1').textContent.includes('PAT')`));
  const ev = () => js(`(() => { const a = document.querySelector('.form-evidencia .evidencia-mensaje .sist-aviso'); return a ? { texto: a.textContent, tipo: a.className } : null; })()`);
  await js(`document.querySelector('.form-evidencia .btn-subir').click()`);
  await espera(300);
  let m = await ev();
  ok('sin archivo: error dentro de la tarjeta', m && m.texto.includes('Selecciona el archivo PDF'), JSON.stringify(m));
  ok('campo marcado en rojo', await js(`document.querySelector('.form-evidencia input[name=pdf]').classList.contains('campo-error')`));
  const carpeta = mkdtempSync(join(tmpdir(), 'sist-archivos-'));
  const txt = join(carpeta, 'tarea.txt');
  const pdf = join(carpeta, 'evidencia.pdf');
  writeFileSync(txt, 'no soy pdf');
  writeFileSync(pdf, '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n');
  const subir = async (ruta) => {
    const { root } = await cdp('DOM.getDocument', {}, s);
    const { nodeId } = await cdp('DOM.querySelector', { nodeId: root.nodeId, selector: '.form-evidencia input[name=pdf]' }, s);
    await cdp('DOM.setFileInputFiles', { nodeId, files: [ruta] }, s);
    await js(`document.querySelector('.form-evidencia input[name=pdf]').dispatchEvent(new Event('change', { bubbles: true }))`);
  };
  await subir(txt);
  ok('al elegir otro archivo se quita el error', (await ev()) === null);
  await js(`document.querySelector('.form-evidencia .btn-subir').click()`);
  await espera(300);
  m = await ev();
  ok('archivo .txt: error en la tarjeta', m && m.texto.includes('Solo se permiten archivos PDF'), JSON.stringify(m));
  await subir(pdf);
  await js(`document.querySelector('.form-evidencia .btn-subir').click()`);
  for (let i = 0; i < 50 && !((await ev()) || {}).texto?.includes('enviada'); i++) await espera(100);
  m = await ev();
  ok('PDF válido: "enviada correctamente" en su tarjeta', m && m.texto.includes('Tu evidencia fue enviada correctamente') && m.tipo.includes('--ok'), JSON.stringify(m));
  ok('la tarjeta ya dice "Ya enviaste una evidencia"', await js(`document.getElementById('contenedor-actividades').textContent.includes('Ya enviaste una evidencia')`));
  ok('NO se abrió ninguna ventana flotante del alumno', dialogos.length === 0, dialogos.join(' | '));
  try { rmSync(carpeta, { recursive: true, force: true }); } catch {}

  console.log('== Psicólogo · Agenda y Citas con error');
  await cookie(cookiePsico);
  await ir(BASE + '/MOD_PSICOLOGOS/agenda/index.php?error=no_psicologo');
  a = await aviso();
  ok('agenda: error en la página', a && a.texto.includes('No se encontró el perfil del psicólogo') && a.visible, JSON.stringify(a));
  ok('agenda: sin ventana modal', await js(`!document.querySelector('.modal-mensaje-overlay')`));
  ok('agenda: limpia ?error de la dirección', await js(`!location.search.includes('error')`));
  await ir(BASE + '/MOD_PSICOLOGOS/citas/index.php?error=sesion');
  a = await aviso();
  ok('citas: error en la página', a && a.texto.includes('Sesión no válida') && a.visible, JSON.stringify(a));
  ok('citas: la ventana de error no se abre', await js(`!document.querySelector('#modalErrorCita.mostrar')`));
  ok('NO se abrió ninguna ventana flotante en toda la prueba', dialogos.length === 0, dialogos.join(' | '));

  const errores = await js(`window.__errs || []`);
  ok('sin errores de JavaScript', !errores.length, errores);
} catch (e) {
  console.log('  ✗ la prueba no pudo ejecutarse: ' + e.message);
  fallos++;
} finally {
  try { ws && ws.close(); } catch {}
  chrome.kill();
  await espera(500);
  try { rmSync(perfil, { recursive: true, force: true }); } catch {}
  console.log('FALLOS: ' + fallos);
  process.exit(fallos ? 1 : 0);
}
