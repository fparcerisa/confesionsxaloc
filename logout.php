<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    comprobar_csrf();
    olvidar_acceso();
    $_SESSION = [];
    session_regenerate_id(true);
    session_destroy();
}
redirigir('index.php');
