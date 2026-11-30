<?php
/*
 * Envia els recordatoris del dia abans.
 *
 * Amb cron (recomanat), un cop al dia, per exemple a les 10:00:
 *     0 10 * * *  php /ruta/a/confesionsxaloc/recordatoris.php
 *
 * Sense cron: posa una clau a config.php ('clau_cron') i fes que un servei
 * extern (p. ex. cron-job.org) visiti cada dia:
 *     https://la-teva-web/recordatoris.php?clau=LA_CLAU
 *
 * Es pot executar tantes vegades com es vulgui: cada avís s’envia una sola vegada.
 */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    $clave = (string)cfg('clau_cron', '');
    if ($clave === '' || !hash_equals($clave, (string)($_GET['clau'] ?? ''))) {
        http_response_code(403);
        exit('No autoritzat.');
    }
    header('Content-Type: text/plain; charset=UTF-8');
}

generar_eventos();
foreach (enviar_recordatorios() as $linea) {
    echo date('Y-m-d H:i'), '  ', $linea, "\n";
}
