<?php
/*
 * API de les notificacions al mòbil (la fan servir assets/avisos.js i sw.js).
 *   POST push.php?a=alta      activar aquest dispositiu      (cal sessió)
 *   POST push.php?a=baixa     desactivar aquest dispositiu   (cal sessió)
 *   POST push.php?a=prova     enviar-me una notificació de prova (cal sessió)
 *   POST push.php?a=pendents  el service worker demana què ha de mostrar
 */
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

function respon(array $d, int $codi = 200): never
{
    http_response_code($codi);
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respon(['error' => 'Mètode no permès'], 405);
}
$in = json_decode((string)file_get_contents('php://input'), true) ?: [];
$a = $_GET['a'] ?? '';
$pdo = db();

// ----- El service worker: quins avisos he de mostrar? -----
if ($a === 'pendents') {
    $endpoint = (string)($in['endpoint'] ?? '');
    $st = $pdo->prepare('SELECT * FROM push_subs WHERE endpoint = ?');
    $st->execute([$endpoint]);
    $sub = $st->fetch();
    if (!$sub) {
        respon(['avisos' => []]);
    }
    $st = $pdo->prepare("SELECT id, titulo, texto, url FROM notificaciones
                         WHERE usuario_id = ? AND id > ? AND creado >= datetime('now', '-2 days') ORDER BY id");
    $st->execute([$sub['usuario_id'], $sub['ultimo_id']]);
    $avisos = $st->fetchAll();
    if ($avisos) {
        $pdo->prepare('UPDATE push_subs SET ultimo_id = ? WHERE id = ?')->execute([end($avisos)['id'], $sub['id']]);
    }
    respon(['avisos' => array_map(fn($n) => [
        'titol' => $n['titulo'], 'text' => $n['texto'], 'url' => url_base() . '/' . ltrim($n['url'], '/'), 'tag' => 'av' . $n['id'],
    ], $avisos)]);
}

// ----- La resta: cal sessió i el codi CSRF -----
$u = usuario_actual();
if (!$u) {
    respon(['error' => 'Has d’entrar a l’aplicació.'], 401);
}
if (!is_string($in['csrf'] ?? null) || !hash_equals(csrf_token(), $in['csrf'])) {
    respon(['error' => 'La sessió ha caducat. Recarrega la pàgina.'], 400);
}

switch ($a) {
    case 'alta':
        $s = $in['sub'] ?? [];
        $endpoint = (string)($s['endpoint'] ?? '');
        if (!preg_match('#^https://[^\s]+$#', $endpoint) || strlen($endpoint) > 1000) {
            respon(['error' => 'Subscripció no vàlida.'], 400);
        }
        $ultimo = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM notificaciones WHERE usuario_id = ?');
        $ultimo->execute([$u['id']]);
        $pdo->prepare('INSERT INTO push_subs (usuario_id, endpoint, dispositivo, ultimo_id) VALUES (?, ?, ?, ?)
                       ON CONFLICT(endpoint) DO UPDATE SET usuario_id = excluded.usuario_id, dispositivo = excluded.dispositivo')
            ->execute([$u['id'], $endpoint, mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200), (int)$ultimo->fetchColumn()]);
        respon(['ok' => true]);

    case 'baixa':
        $pdo->prepare('DELETE FROM push_subs WHERE endpoint = ? AND usuario_id = ?')->execute([(string)($in['endpoint'] ?? ''), $u['id']]);
        respon(['ok' => true]);

    case 'prova':
        $n = notificar((int)$u['id'], 'Prova ✓', 'Les notificacions funcionen. Rebràs aquí l’avís el dia abans de cada missa on t’apuntis.');
        respon($n > 0 ? ['ok' => true, 'dispositius' => $n] : ['error' => 'No s’ha pogut enviar a cap dispositiu. Torna a activar els avisos.'], $n > 0 ? 200 : 500);
}
respon(['error' => 'Acció desconeguda'], 400);
