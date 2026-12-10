<?php
require_once __DIR__ . '/../../core/bootstrap.php';
/*=========================================================
    SIDEBAR TUTOR
    Panel propio de la cuenta de tutor (separada de la cuenta docente).
    Reutiliza los estilos y el script del sidebar docente.
=========================================================*/

$pagina_actual = $_SERVER['PHP_SELF'];

$base_url = PORTAL_URL;

if (session_status() === PHP_SESSION_NONE) {
    sist_iniciar_sesion();
}

/* Cuentas antiguas que todavía son docente y tutor a la vez */
$es_docente_tambien = tiene_rol('DOCENTE');

/** Clase "activo" si la página actual está dentro de $carpeta */
$__tutor_activo = function (string $carpeta) use ($pagina_actual): string {
    return strpos($pagina_actual, $carpeta) !== false ? 'activo' : '';
};
?>
<?php include __DIR__ . '/csrf.php'; /* token CSRF para formularios y AJAX */ ?>

<header class="topbar-docente">

    <div class="topbar-left">

        <button id="btnSidebarDocente" class="btn-menu" type="button" aria-label="Abrir menú">
            <i class="fas fa-bars"></i>
        </button>

        <div class="topbar-logo">
            <i class="fas fa-user-check"></i>
            <div>
                <h2>PIT V4.0</h2>
                <span>Panel Tutor</span>
            </div>
        </div>

    </div>

    <div class="topbar-right">

        <?php include __DIR__ . '/campana.php'; ?>

        <div class="usuario-info">
            <i class="fas fa-user-circle"></i>
            <span><?= e($_SESSION['usuario'] ?? 'Tutor') ?></span>
        </div>

        <a class="btn-salir" href="<?= e($base_url) ?>/cerrar_sesion.php">
            <i class="fas fa-right-from-bracket"></i>
            Cerrar sesión
        </a>

    </div>

</header>

<div id="sidebarOverlayDocente" class="sidebar-overlay"></div>

<aside id="sidebarDocente" class="sidebar-docente">

    <div class="sidebar-header">
        <div class="sidebar-avatar">
            <i class="fas fa-user-check"></i>
        </div>
        <div>
            <h3>Tutor</h3>
            <span>Panel Principal</span>
        </div>
    </div>

    <nav class="sidebar-menu">
        <ul>

            <li>
                <a href="<?= e($base_url) ?>/MOD_TUTOR/inicio.php"
                   class="<?= basename($pagina_actual) === 'inicio.php' && $__tutor_activo('/MOD_TUTOR/') ? 'activo' : '' ?>">
                    <i class="fas fa-house"></i>
                    <span>Inicio</span>
                </a>
            </li>

            <li class="titulo-menu">
                <span><i class="fas fa-list-check"></i> PIT Y PAT</span>
            </li>

            <?php if (tiene_permiso('pit.reportar')): ?>
            <li>
                <a href="<?= e($base_url) ?>/MOD_TUTOR/pit/index.php" class="<?= $__tutor_activo('/MOD_TUTOR/pit/') ?>">
                    <i class="fas fa-flag-checkered"></i>
                    <span>PIT · Actividades a reportar</span>
                </a>
            </li>
            <?php endif; ?>

            <li>
                <a href="<?= e($base_url) ?>/MOD_TUTOR/actividades/index.php" class="<?= $__tutor_activo('/MOD_TUTOR/actividades/') ?>">
                    <i class="fas fa-calendar-check"></i>
                    <span>PAT · Plan de Acción Tutorial</span>
                </a>
            </li>

            <li>
                <a href="<?= e($base_url) ?>/MOD_TUTOR/evidencias/index.php" class="<?= $__tutor_activo('/MOD_TUTOR/evidencias/') ?>">
                    <i class="fas fa-folder-open"></i>
                    <span>Evidencias del PAT</span>
                </a>
            </li>

            <li class="titulo-menu">
                <span><i class="fas fa-handshake"></i> CANALIZACIONES</span>
            </li>

            <?php if (tiene_permiso('asesorias.canalizar')): ?>
            <li>
                <a href="<?= e($base_url) ?>/MOD_TUTOR/asesorias/index.php" class="<?= $__tutor_activo('/MOD_TUTOR/asesorias/') ?>">
                    <i class="fas fa-book-open-reader"></i>
                    <span>Canalizar a asesoría</span>
                </a>
            </li>
            <?php endif; ?>

            <?php if (tiene_permiso('psicologia.canalizar')): ?>
            <li>
                <a href="<?= e($base_url) ?>/MOD_TUTOR/psicologia/index.php" class="<?= $__tutor_activo('/MOD_TUTOR/psicologia/') ?>">
                    <i class="fas fa-brain"></i>
                    <span>Canalizar a psicología</span>
                </a>
            </li>
            <?php endif; ?>

            <li>
                <a href="<?= e($base_url) ?>/MOD_TUTOR/canalizaciones/index.php" class="<?= $__tutor_activo('/MOD_TUTOR/canalizaciones/') ?>">
                    <i class="fas fa-handshake"></i>
                    <span>Canalizaciones</span>
                </a>
            </li>

            <li>
                <a href="<?= e($base_url) ?>/MOD_TUTOR/historial_canalizaciones/index.php" class="<?= $__tutor_activo('/MOD_TUTOR/historial_canalizaciones/') ?>">
                    <i class="fas fa-clock-rotate-left"></i>
                    <span>Historial Canalizaciones</span>
                </a>
            </li>

            <?php if ($es_docente_tambien): ?>
            <li class="titulo-menu">
                <span><i class="fas fa-chalkboard-teacher"></i> OTRO PANEL</span>
            </li>
            <li>
                <a href="<?= e($base_url) ?>/MOD_DOCENTE/iniciodocente.php">
                    <i class="fas fa-arrow-right-arrow-left"></i>
                    <span>Ir al panel docente</span>
                </a>
            </li>
            <?php endif; ?>

        </ul>
    </nav>

    <div class="sidebar-footer">
        <i class="fas fa-circle-check"></i>
        <div>
            <strong>Sistema PIT</strong>
            <small>Versión 4.0</small>
        </div>
    </div>

</aside>

<link rel="stylesheet" href="<?= e($base_url) ?>/includes_pit/sidebar_docente.css">
<script src="<?= e($base_url) ?>/includes_pit/sidebar_docente.js"></script>
