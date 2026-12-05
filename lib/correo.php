<?php
declare(strict_types=1);

/**
 * Envía un correo de texto. Devuelve '' si ha ido bien o el mensaje de error.
 */
function enviar_correo(string $para, string $asunto, string $texto): string
{
    $c = cfg('correu', []) + ['metode' => 'mail', 'remitent' => '', 'nom_remitent' => 'Confessions'];
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
        return "Adreça no vàlida: $para";
    }
    if ($c['metode'] === 'cap') {
        return 'Els correus estan desactivats a la configuració.';
    }
    if (!filter_var($c['remitent'], FILTER_VALIDATE_EMAIL)) {
        return 'Falta el remitent a la configuració (correu → remitent).';
    }

    $asuntoCod = mb_encode_mimeheader($asunto, 'UTF-8', 'B', "\r\n");
    $de = mb_encode_mimeheader($c['nom_remitent'], 'UTF-8', 'B', "\r\n") . ' <' . $c['remitent'] . '>';
    $cuerpo = chunk_split(base64_encode(str_replace(["\r\n", "\n"], ["\n", "\r\n"], $texto)));
    $cabeceras = [
        'From' => $de,
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => 'base64',
    ];

    if ($c['metode'] === 'smtp') {
        try {
            smtp_enviar($c, $para, $asuntoCod, $cabeceras, $cuerpo);
            return '';
        } catch (Throwable $ex) {
            return 'SMTP: ' . $ex->getMessage();
        }
    }

    $ok = @mail($para, $asuntoCod, $cuerpo, $cabeceras, '-f' . $c['remitent']);
    return $ok ? '' : 'La funció mail() del servidor ha fallat.';
}

/** Cliente SMTP mínimo (STARTTLS / SSL / sin cifrar, AUTH LOGIN). */
function smtp_enviar(array $c, string $para, string $asunto, array $cabeceras, string $cuerpo): void
{
    $seg = $c['smtp_seguretat'] ?? 'tls';
    $host = $c['smtp_host'] ?? '';
    if ($host === '') {
        throw new RuntimeException('falta smtp_host a la configuració');
    }
    $port = (int)($c['smtp_port'] ?? 587);
    $errno = 0;
    $errstr = '';
    $s = @stream_socket_client(($seg === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$port", $errno, $errstr, 15);
    if (!$s) {
        throw new RuntimeException("no es pot connectar a $host:$port ($errstr)");
    }
    stream_set_timeout($s, 20);

    $leer = function () use ($s): string {
        $resp = '';
        while (($linea = fgets($s, 1024)) !== false) {
            $resp .= $linea;
            if (strlen($linea) < 4 || $linea[3] === ' ') {
                break;
            }
        }
        return $resp;
    };
    $orden = function (?string $cmd, int $espera) use ($s, $leer): string {
        if ($cmd !== null) {
            fwrite($s, $cmd . "\r\n");
        }
        $r = $leer();
        if ((int)substr($r, 0, 3) !== $espera) {
            throw new RuntimeException(trim($r) ?: 'el servidor no respon');
        }
        return $r;
    };

    $yo = gethostname() ?: 'localhost';
    $orden(null, 220);
    $orden("EHLO $yo", 250);
    if ($seg === 'tls') {
        $orden('STARTTLS', 220);
        if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new RuntimeException('no s’ha pogut activar TLS');
        }
        $orden("EHLO $yo", 250);
    }
    if (($c['smtp_usuari'] ?? '') !== '') {
        $orden('AUTH LOGIN', 334);
        $orden(base64_encode($c['smtp_usuari']), 334);
        $orden(base64_encode($c['smtp_contrasenya'] ?? ''), 235);
    }
    $orden('MAIL FROM:<' . $c['remitent'] . '>', 250);
    $orden("RCPT TO:<$para>", 250);
    $orden('DATA', 354);

    $msg = 'Date: ' . date('r') . "\r\n"
        . "To: <$para>\r\n"
        . "Subject: $asunto\r\n"
        . 'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . (explode('@', $c['remitent'])[1] ?? 'localhost') . ">\r\n";
    foreach ($cabeceras as $k => $v) {
        $msg .= "$k: $v\r\n";
    }
    $msg .= "\r\n" . $cuerpo;
    $msg = preg_replace('/^\./m', '..', $msg); // dot-stuffing
    fwrite($s, $msg . "\r\n.\r\n");
    $orden(null, 250);
    fwrite($s, "QUIT\r\n");
    fclose($s);
}

/**
 * Envía el recordatorio a cada sacerdote apuntado a una misa de mañana
 * (una sola vez por misa y persona). Devuelve líneas de registro.
 */
function enviar_recordatorios(): array
{
    $pdo = db();
    $manana = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
    $st = $pdo->prepare("
        SELECT e.id AS evento_id, e.fecha, e.hora, e.titulo, e.celebrante, e.nota, u.id AS usuario_id, u.nombre, u.email, u.token
        FROM turnos t
        JOIN eventos e  ON e.id = t.evento_id
        JOIN usuarios u ON u.id = t.usuario_id
        WHERE e.fecha = ? AND e.cancelado = 0 AND u.activo = 1 AND u.avisos = 1
          AND (u.email <> '' OR EXISTS (SELECT 1 FROM push_subs ps WHERE ps.usuario_id = u.id))
          AND NOT EXISTS (SELECT 1 FROM avisos_enviados a WHERE a.evento_id = e.id AND a.usuario_id = u.id)
        ORDER BY e.hora");
    $st->execute([$manana]);
    $pendientes = $st->fetchAll();

    $registro = [];
    if (!$pendientes) {
        $registro[] = "Cap recordatori pendent per a demà ($manana).";
    }
    $otros = $pdo->prepare('SELECT u.nombre FROM turnos t JOIN usuarios u ON u.id = t.usuario_id WHERE t.evento_id = ? AND u.id <> ? ORDER BY t.creado');
    $marcar = $pdo->prepare('INSERT OR IGNORE INTO avisos_enviados (evento_id, usuario_id) VALUES (?, ?)');

    foreach ($pendientes as $p) {
        $otros->execute([$p['evento_id'], $p['usuario_id']]);
        $companeros = $otros->fetchAll(PDO::FETCH_COLUMN);
        // 1r: notificació al mòbil. Només si no té cap dispositiu activat, per correu.
        $titulo = 'Demà confesses · ' . $p['hora'] . ' h';
        $texto = $p['titulo'] . ($p['celebrante'] !== '' ? ' · celebra ' . $p['celebrante'] : '')
               . ($companeros ? '. També hi ' . (count($companeros) === 1 ? 'va' : 'van') . ': ' . implode(', ', $companeros) : '')
               . '. Si no hi pots anar, entra i treu-te’n.';
        if (tiene_notificaciones((int)$p['usuario_id'])) {
            $n = notificar((int)$p['usuario_id'], $titulo, $texto, 'index.php?ver=mias');
            if ($n > 0) {
                $marcar->execute([$p['evento_id'], $p['usuario_id']]);
                $registro[] = "Notificació a {$p['nombre']} ($n dispositius): {$p['fecha']} {$p['hora']}";
                continue;
            }
            $registro[] = "No s’ha pogut notificar {$p['nombre']}; es prova per correu.";
        }
        if ($p['email'] === '') {
            $registro[] = "ERROR: {$p['nombre']} no té ni notificacions ni correu.";
            continue;
        }
        $error = enviar_correo($p['email'], 'Recordatori: demà confesses a la missa de les ' . $p['hora'] . ' h', texto_recordatorio($p, $companeros));
        if ($error === '') {
            $marcar->execute([$p['evento_id'], $p['usuario_id']]);
            $registro[] = "Correu a {$p['nombre']} <{$p['email']}>: {$p['fecha']} {$p['hora']}";
        } else {
            $registro[] = "ERROR amb {$p['nombre']} <{$p['email']}>: $error";
        }
    }
    $pdo->prepare("INSERT OR REPLACE INTO meta (clave, valor) VALUES ('recordatorios', ?)")
        ->execute([date('Y-m-d H:i') . ' · ' . count($pendientes) . ' pendents']);
    return $registro;
}

function texto_recordatorio(array $p, array $companeros): string
{
    $t = "Hola, {$p['nombre']}:\n\n"
       . "Et recordem que demà estàs apuntat per confessar a la missa:\n\n"
       . '    ' . fecha_larga($p['fecha']) . ' · ' . $p['hora'] . " h\n"
       . '    ' . $p['titulo'] . ($p['celebrante'] !== '' ? ' · celebra ' . $p['celebrante'] : '') . "\n";
    if (cfg('lugar')) {
        $t .= '    ' . cfg('lugar') . "\n";
    }
    if ($p['nota'] !== '') {
        $t .= '    ' . $p['nota'] . "\n";
    }
    if ($companeros) {
        $t .= "\nTambé hi " . (count($companeros) === 1 ? 'va' : 'van') . ': ' . implode(', ', $companeros) . ".\n";
    }
    $t .= "\nSi finalment no hi pots anar, entra a l’aplicació i treu-te’n perquè algú altre ho pugui cobrir";
    $t .= ":\n" . enlace_acceso($p) . "\n";
    $t .= "\nGràcies!\n\n— " . cfg('nombre', 'Confessions') . "\n"
       . "(Pots deixar de rebre aquests avisos a «El meu compte».)\n";
    return $t;
}

/** Envía al sacerdote su enlace personal de acceso. Devuelve '' si ha ido bien. */
function enviar_enlace(array $u): string
{
    $t = "Hola, {$u['nombre']}:\n\n"
       . "Aquest és el teu enllaç personal per entrar a l’aplicació de confessions:\n\n"
       . enlace_acceso($u) . "\n\n"
       . "Obre’l des del mòbil o l’ordinador: hi entraràs sense contrasenya i, des d’aleshores,\n"
       . "aquell dispositiu hi tornarà a entrar sol.\n"
       . "Consell: al mòbil, un cop dins, afegeix la pàgina a la pantalla d’inici.\n\n"
       . "No el reenviïs: qui el tingui pot entrar al teu nom.\n\n"
       . '— ' . cfg('nombre', 'Confessions') . "\n";
    return enviar_correo($u['email'], 'El teu enllaç per entrar · ' . cfg('nombre', 'Confessions'), $t);
}
