<?php
/*
 * Entrada amb l'enllaç personal: entrar.php?t=XXXX
 * Inicia la sessió i deixa una galeta perquè aquest dispositiu
 * hi torni a entrar sol durant un any (o fins que es generi un enllaç nou).
 */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

header('Referrer-Policy: no-referrer');
$u = usuario_por_token((string)($_GET['t'] ?? ''));

if (!$u) {
    sleep(1); // frena els intents a cegues
    olvidar_acceso();
    aviso('Aquest enllaç ja no és vàlid. Demana’n un de nou (a sota pots rebre’l per correu).', 'error');
    redirigir('login.php');
}

iniciar_sesion((int)$u['id']);
recordar_acceso($u['token']);
aviso('Hola, ' . $u['nombre'] . '. Des d’ara aquest dispositiu entrarà sol.');
redirigir('index.php');
