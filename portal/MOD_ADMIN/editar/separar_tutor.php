<?php
/*=========================================================
    ADMINISTRADOR · SEPARAR CUENTA DOCENTE + TUTOR
    GET  ?id=  muestra qué se va a mover y pide los datos de la cuenta de tutor.
    POST       hace la separación (core/cuentas.php) en una sola transacción.
=========================================================*/

require_once __DIR__ . '/../../../core/bootstrap.php';
require_once __DIR__ . '/../../sesion.php';
requerir_permiso('usuarios.gestionar');
include __DIR__ . '/../../base_pit/conect_pit.php';
require_once __DIR__ . '/../../includes_pit/asesorias_vista.php';

$idUsuario = (int) ($_REQUEST['id'] ?? 0);
$error     = '';
$hecho     = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    sist_requerir_csrf();

    if (($_POST['password'] ?? '') !== ($_POST['confirmar'] ?? '')) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        $r = sist_separar_cuenta_tutor(
            $conn,
            $idUsuario,
            (string) ($_POST['usuario'] ?? ''),
            (string) ($_POST['password'] ?? ''),
            (string) ($_POST['correo'] ?? '')
        );

        if ($r['ok']) {
            sist_correos_procesar($conn);

            $nombre = sist_nombre_personal($conn, (int) $r['id_nuevo']);
            /* Credenciales para descargarlas una sola vez (igual que en Registrar usuarios) */
            $_SESSION['credenciales_pendientes'][] = [
                (int) $r['id_nuevo'], date('Y-m-d H:i:s'), $r['usuario'], $nombre,
                (string) $_POST['password'], 'TUTOR', 'TUTOR', 'ACTIVO',
            ];
            $hecho = $r;
        } else {
            $error = $r['error'];
        }
    }
}

$c = $hecho ? null : sist_cuenta_combinada($conn, $idUsuario);
$resumen = $c ? sist_cuenta_tutor_resumen($conn, $idUsuario, (int) $c['id_personal']) : [];

as_cabecera('Separar cuenta de tutor');
include __DIR__ . '/../../includes_pit/sidebar_admin.php';
?>
<div class="as-contenedor">
    <h1>Separar cuenta de tutor</h1>
    <p class="as-sub">
        Las cuentas antiguas tenían docente y tutor juntos. Aquí se crea la cuenta de tutor independiente y se le
        pasan sus tutorados, canalizaciones, PAT y PIT. La cuenta actual se queda solo como docente.
    </p>

    <?php if ($error): ?><div class="as-msg error">✗ <?= e($error) ?></div><?php endif; ?>

    <?php if ($hecho): ?>
        <div class="as-msg ok">✓ Cuenta separada. El tutor ahora entra con el usuario <b><?= e($hecho['usuario']) ?></b>
            (deberá cambiar la contraseña la primera vez).</div>
        <div class="as-card">
            <h2>Se movió a la cuenta de tutor</h2>
            <ul>
                <?php foreach ($hecho['movidos'] as $k => $n): ?>
                    <li><?= e($k) ?>: <b><?= (int) $n ?></b></li>
                <?php endforeach; ?>
            </ul>
            <p>
                <a class="as-btn" href="../registrar/descargar_credenciales.php"><i class="fa-solid fa-download"></i> Descargar credenciales</a>
                <a class="as-btn sec" href="index.php">Volver a Editar usuarios</a>
            </p>
        </div>

    <?php elseif (!$c): ?>
        <div class="as-card"><div class="as-vacio">Esta cuenta no es docente y tutor a la vez; no hay nada que separar.
            <br><br><a class="as-btn sec" href="index.php">Volver</a></div></div>

    <?php else: ?>
        <div class="as-card">
            <h2><?= e(trim($c['nombre'] . ' ' . $c['apellido_p'] . ' ' . $c['apellido_m'])) ?></h2>
            <div class="as-datos">
                <div><b>Usuario actual (queda como docente):</b> <?= e($c['usuario']) ?></div>
                <div><b>No. empleado:</b> <?= e($c['no_empleado']) ?></div>
                <div><b>Carrera:</b> <?= e($c['carrera']) ?></div>
            </div>
            <h3 style="margin:16px 0 6px;font-size:16px">Esto pasará a la cuenta de tutor</h3>
            <ul>
                <?php foreach ($resumen as $k => $n): ?>
                    <li><?= e($k) ?>: <b><?= (int) $n ?></b></li>
                <?php endforeach; ?>
            </ul>
            <div class="as-aviso-conf">Se quedan en la cuenta docente: sus grupos y materias, el Anexo 14, las asesorías que imparte,
                sus avisos a psicología y sus notificaciones. Si es coordinador, lo sigue siendo en la cuenta docente.</div>
        </div>

        <div class="as-card">
            <h2>Datos de la nueva cuenta de tutor</h2>
            <form class="as-form dos" method="POST" autocomplete="off"
                  onsubmit="return confirm('¿Separar la cuenta? Los tutorados y canalizaciones pasarán a la cuenta nueva.');">
                <?= sist_csrf_campo() ?>
                <input type="hidden" name="id" value="<?= $idUsuario ?>">
                <div class="as-ancho">
                    <label for="usuario">Usuario de la cuenta de tutor * (MAYÚSCULAS, sin acentos)</label>
                    <input type="text" id="usuario" name="usuario" maxlength="100" required
                           value="<?= e($_POST['usuario'] ?? ($c['usuario'] . ' TUTOR')) ?>">
                </div>
                <div>
                    <label for="password">Contraseña inicial *</label>
                    <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
                </div>
                <div>
                    <label for="confirmar">Confirmar contraseña *</label>
                    <input type="password" id="confirmar" name="confirmar" required minlength="8" autocomplete="new-password">
                </div>
                <div class="as-ancho">
                    <label for="correo">Correo de avisos *</label>
                    <input type="email" id="correo" name="correo" maxlength="150" required value="<?= e($_POST['correo'] ?? ($c['correo'] ?? '')) ?>">
                </div>
                <div class="as-ancho">
                    <button type="submit" class="as-btn"><i class="fa-solid fa-people-arrows"></i> Separar cuenta</button>
                    <a class="as-btn sec" href="editar_usuario.php?id=<?= $idUsuario ?>">Cancelar</a>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>
<?php as_pie(); ?>
