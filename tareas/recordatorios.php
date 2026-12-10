<?php
/*=========================================================
    TAREA PROGRAMADA (opcional) · recordatorios automáticos

    El portal ya revisa los recordatorios solo, cuando alguien entra.
    Si quieres que corran aunque nadie entre, prográmalo cada hora:

    Windows (Programador de tareas):
        Programa:   C:\xampp\php\php.exe
        Argumentos: C:\xampp\htdocs\sist\tareas\recordatorios.php
    Linux (cron):
        0 * * * *  php /ruta/a/sist/tareas/recordatorios.php
=========================================================*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../core/bootstrap.php';

$conn = sist_conectar('pit');

if (!sist_recordatorios_listo($conn)) {
    fwrite(STDERR, "Falta aplicar database/migraciones/007_recordatorios.sql\n");
    exit(1);
}

$r = sist_recordatorios_ejecutar($conn, true);
$c = sist_correos_procesar($conn, 50, false);

echo date('Y-m-d H:i') . " · recordatorios: {$r['enviados']}"
   . ($r['omitido'] ? ' (otro proceso los estaba revisando)' : '')
   . " · correos enviados: {$c['enviados']}, con error: {$c['fallidos']}, en cola: {$c['pendientes']}\n";
