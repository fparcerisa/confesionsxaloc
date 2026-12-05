<?php
declare(strict_types=1);

/*
 * Notificacions al mòbil (Web Push), sense llibreries externes.
 *
 * S'envien "pushes" buits (sense contingut xifrat): el service worker (sw.js),
 * en rebre'l, demana al servidor (push.php?a=pendents) quins avisos té i els mostra.
 * Així només cal signar la capçalera VAPID (ES256) amb l'extensió openssl de PHP.
 */

function b64url(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

/** Claus VAPID del servidor (es creen soles la primera vegada i es desen a la BD). */
function vapid_claves(): array
{
    $pdo = db();
    $priv = $pdo->query("SELECT valor FROM meta WHERE clave = 'vapid_privada'")->fetchColumn();
    $pub = $pdo->query("SELECT valor FROM meta WHERE clave = 'vapid_publica'")->fetchColumn();
    if (!$priv || !$pub) {
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if (!$k) {
            throw new RuntimeException('No s’han pogut crear les claus de notificació (openssl).');
        }
        openssl_pkey_export($k, $priv);
        $d = openssl_pkey_get_details($k)['ec'];
        $pub = b64url("\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT));
        $ins = $pdo->prepare('INSERT OR REPLACE INTO meta (clave, valor) VALUES (?, ?)');
        $ins->execute(['vapid_privada', $priv]);
        $ins->execute(['vapid_publica', $pub]);
    }
    return ['privada' => $priv, 'publica' => $pub];
}

/** Converteix una signatura ECDSA en DER al format r||s (64 bytes) que demana JWT. */
function der_a_raw(string $der): string
{
    $pos = 2;
    if ((ord($der[1]) & 0x80) !== 0) {
        $pos += ord($der[1]) & 0x7f;
    }
    $parts = [];
    for ($i = 0; $i < 2; $i++) {
        $len = ord($der[$pos + 1]);
        $v = substr($der, $pos + 2, $len);
        $pos += 2 + $len;
        $parts[] = str_pad(ltrim($v, "\0"), 32, "\0", STR_PAD_LEFT);
    }
    return $parts[0] . $parts[1];
}

function vapid_jwt(string $endpoint, array $claves): string
{
    $p = parse_url($endpoint);
    $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $remitent = cfg('correu', [])['remitent'] ?? '';
    $sub = filter_var($remitent, FILTER_VALIDATE_EMAIL) ? "mailto:$remitent" : url_base();
    $datos = b64url(json_encode(['typ' => 'JWT', 'alg' => 'ES256']))
        . '.' . b64url(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sub], JSON_UNESCAPED_SLASHES));
    if (!openssl_sign($datos, $der, $claves['privada'], OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('No s’ha pogut signar la notificació.');
    }
    return $datos . '.' . b64url(der_a_raw($der));
}

/**
 * Envia un push buit a una subscripció. Retorna el codi HTTP (201 = bé).
 * 404/410 vol dir que la subscripció ja no existeix.
 */
function push_enviar(string $endpoint): int
{
    $claves = vapid_claves();
    $ctx = stream_context_create(['http' => [
        'method'        => 'POST',
        'header'        => implode("\r\n", [
            'TTL: 86400',
            'Urgency: high',
            'Content-Length: 0',
            'Authorization: vapid t=' . vapid_jwt($endpoint, $claves) . ', k=' . $claves['publica'],
        ]),
        'content'       => '',
        'ignore_errors' => true,
        'timeout'       => 15,
    ]]);
    $http_response_header = [];
    @file_get_contents($endpoint, false, $ctx);
    $estado = $http_response_header[0] ?? '';
    return preg_match('#^HTTP/\S+\s+(\d{3})#', $estado, $m) ? (int)$m[1] : 0;
}

/**
 * Desa un avís per a un sacerdot i avisa tots els seus dispositius.
 * Retorna quants dispositius l'han rebut (0 = cap: no té notificacions activades).
 */
function notificar(int $usuarioId, string $titulo, string $texto, string $url = 'index.php'): int
{
    $pdo = db();
    $subs = $pdo->prepare('SELECT id, endpoint FROM push_subs WHERE usuario_id = ?');
    $subs->execute([$usuarioId]);
    $subs = $subs->fetchAll();
    if (!$subs) {
        return 0;
    }
    $pdo->prepare('INSERT INTO notificaciones (usuario_id, titulo, texto, url) VALUES (?, ?, ?, ?)')
        ->execute([$usuarioId, $titulo, $texto, $url]);
    $ok = 0;
    foreach ($subs as $s) {
        $codigo = push_enviar($s['endpoint']);
        if ($codigo >= 200 && $codigo < 300) {
            $ok++;
        } elseif ($codigo === 404 || $codigo === 410) {
            $pdo->prepare('DELETE FROM push_subs WHERE id = ?')->execute([$s['id']]);
        }
    }
    return $ok;
}

function tiene_notificaciones(int $usuarioId): bool
{
    $st = db()->prepare('SELECT 1 FROM push_subs WHERE usuario_id = ? LIMIT 1');
    $st->execute([$usuarioId]);
    return (bool)$st->fetchColumn();
}
