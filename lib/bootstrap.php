<?php
declare(strict_types=1);

define('APP_DIR', dirname(__DIR__));

$__cfgFile = file_exists(APP_DIR . '/config.php') ? APP_DIR . '/config.php' : APP_DIR . '/config.example.php';
$GLOBALS['CFG'] = require $__cfgFile;

date_default_timezone_set(cfg('zona_horaria', 'Europe/Madrid'));

require_once __DIR__ . '/calendario.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/correo.php';
require_once __DIR__ . '/excel.php';
require_once __DIR__ . '/push.php';

// ---------- Sesión ----------
$__https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
ini_set('session.gc_maxlifetime', (string)(60 * 60 * 24 * 30));
session_name('confxaloc');
session_set_cookie_params([
    'lifetime' => 60 * 60 * 24 * 30,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => $__https,
]);
session_start();

// ---------- Utilidades ----------
function cfg(string $clave, $defecto = null)
{
    return $GLOBALS['CFG'][$clave] ?? $defecto;
}

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function redirigir(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Solo permite volver a páginas propias (evita redirecciones a otras webs). */
function volver_seguro(?string $v, string $defecto = 'index.php'): string
{
    if ($v !== null && preg_match('#^[a-z_]+\.php(\?[A-Za-z0-9_=&%\-\.]*)?$#', $v)) {
        return $v;
    }
    return $defecto;
}

function aviso(string $texto, string $tipo = 'ok'): void
{
    $_SESSION['avisos'][] = ['texto' => $texto, 'tipo' => $tipo];
}

function sacar_avisos(): array
{
    $a = $_SESSION['avisos'] ?? [];
    unset($_SESSION['avisos']);
    return $a;
}

function post(string $k, string $defecto = ''): string
{
    $v = $_POST[$k] ?? $defecto;
    return is_string($v) ? trim($v) : $defecto;
}

// ---------- CSRF ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function comprobar_csrf(): void
{
    $t = $_POST['csrf'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(400);
        exit('La sessió ha caducat. Torna enrere i recarrega la pàgina.');
    }
}

// ---------- Base de datos ----------
function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $ruta = cfg('db', APP_DIR . '/data/confesiones.sqlite');
    $dir = dirname($ruta);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    if (!is_writable($dir)) {
        http_response_code(500);
        exit('No es pot escriure a la carpeta de dades (' . e($dir) . '). Dona-li permís d’escriptura.');
    }
    $pdo = new PDO('sqlite:' . $ruta, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    migrar($pdo);
    return $pdo;
}

function migrar(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS usuarios (
            id       INTEGER PRIMARY KEY,
            nombre   TEXT NOT NULL,
            usuario  TEXT NOT NULL UNIQUE COLLATE NOCASE,
            email    TEXT NOT NULL DEFAULT '',
            hash     TEXT NOT NULL,
            es_admin INTEGER NOT NULL DEFAULT 0,
            activo   INTEGER NOT NULL DEFAULT 1,
            creado   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS eventos (
            id         INTEGER PRIMARY KEY,
            fecha      TEXT NOT NULL,
            hora       TEXT NOT NULL,
            titulo     TEXT NOT NULL,
            tipo       TEXT NOT NULL,           -- domingo | fiesta | extra
            auto_fecha TEXT UNIQUE,             -- fecha si se creó automáticamente
            cancelado  INTEGER NOT NULL DEFAULT 0,
            nota       TEXT NOT NULL DEFAULT ''
        );
        CREATE INDEX IF NOT EXISTS idx_eventos_fecha ON eventos(fecha);
        CREATE TABLE IF NOT EXISTS turnos (
            evento_id  INTEGER NOT NULL REFERENCES eventos(id) ON DELETE CASCADE,
            usuario_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
            creado     TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (evento_id, usuario_id)
        );
        CREATE TABLE IF NOT EXISTS meta (
            clave TEXT PRIMARY KEY,
            valor TEXT
        );
        CREATE TABLE IF NOT EXISTS avisos_enviados (
            evento_id  INTEGER NOT NULL REFERENCES eventos(id) ON DELETE CASCADE,
            usuario_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
            enviado    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (evento_id, usuario_id)
        );
    ");
    // Columnas añadidas en versiones posteriores
    $cols = array_column($pdo->query('PRAGMA table_info(usuarios)')->fetchAll(), 'name');
    if (!in_array('avisos', $cols, true)) {
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN avisos INTEGER NOT NULL DEFAULT 1');
    }
    $cols = array_column($pdo->query('PRAGMA table_info(eventos)')->fetchAll(), 'name');
    if (!in_array('celebrante', $cols, true)) {
        $pdo->exec("ALTER TABLE eventos ADD COLUMN celebrante TEXT NOT NULL DEFAULT ''");
    }
    // Notificaciones al móvil
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS push_subs (
            id          INTEGER PRIMARY KEY,
            usuario_id  INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
            endpoint    TEXT NOT NULL UNIQUE,
            dispositivo TEXT NOT NULL DEFAULT '',
            ultimo_id   INTEGER NOT NULL DEFAULT 0,
            creado      TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS notificaciones (
            id         INTEGER PRIMARY KEY,
            usuario_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
            titulo     TEXT NOT NULL,
            texto      TEXT NOT NULL,
            url        TEXT NOT NULL DEFAULT 'index.php',
            creado     TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
    ");
    // Enlace personal de acceso (sin contraseña)
    $cols = array_column($pdo->query('PRAGMA table_info(usuarios)')->fetchAll(), 'name');
    if (!in_array('token', $cols, true)) {
        $pdo->exec("ALTER TABLE usuarios ADD COLUMN token TEXT NOT NULL DEFAULT ''");
    }
    $sinToken = $pdo->query("SELECT id FROM usuarios WHERE token = ''")->fetchAll(PDO::FETCH_COLUMN);
    $upd = $pdo->prepare('UPDATE usuarios SET token = ? WHERE id = ?');
    foreach ($sinToken as $id) {
        $upd->execute([nuevo_token(), $id]);
    }
}

// ---------- Enlace personal de acceso ----------
const COOKIE_ACCESO = 'confxaloc_acces';

function nuevo_token(): string
{
    return bin2hex(random_bytes(16));
}

function url_base(): string
{
    $u = rtrim((string)cfg('url_app', ''), '/');
    if ($u !== '') {
        return $u;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if (PHP_SAPI === 'cli') {
        return 'http://localhost'; // posa 'url_app' a config.php perquè els correus portin l'adreça bona
    }
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}

function enlace_acceso(array $u): string
{
    return url_base() . '/entrar.php?t=' . $u['token'];
}

function usuario_por_token(string $t): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $t)) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM usuarios WHERE token = ? AND activo = 1');
    $st->execute([$t]);
    return $st->fetch() ?: null;
}

function recordar_acceso(string $token): void
{
    setcookie(COOKIE_ACCESO, $token, [
        'expires'  => time() + 60 * 60 * 24 * 365,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $GLOBALS['__https'] ?? false,
    ]);
}

function olvidar_acceso(): void
{
    setcookie(COOKIE_ACCESO, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => $GLOBALS['__https'] ?? false]);
}

function hay_usuarios(): bool
{
    return (int)db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0;
}

// ---------- Sesión de usuario ----------
function usuario_actual(): ?array
{
    static $u = false;
    if ($u !== false) {
        return $u;
    }
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $st = db()->prepare('SELECT * FROM usuarios WHERE id = ? AND activo = 1');
        $st->execute([$_SESSION['uid']]);
        $u = $st->fetch() ?: null;
        if (!$u) {
            unset($_SESSION['uid']);
        }
    }
    // Sin sesión, pero con la cookie del enlace personal: se entra solo
    if (!$u && !empty($_COOKIE[COOKIE_ACCESO])) {
        $u = usuario_por_token((string)$_COOKIE[COOKIE_ACCESO]);
        if ($u) {
            iniciar_sesion((int)$u['id']);
        } else {
            olvidar_acceso();
        }
    }
    return $u;
}

function iniciar_sesion(int $id): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
}

function requiere_login(): array
{
    $u = usuario_actual();
    if (!$u) {
        $aqui = basename($_SERVER['SCRIPT_NAME']) . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING']);
        redirigir('login.php?volver=' . urlencode($aqui));
    }
    return $u;
}

function requiere_admin(): array
{
    $u = requiere_login();
    if (!$u['es_admin']) {
        http_response_code(403);
        exit('Només per a administradors.');
    }
    return $u;
}

function fecha_valida(string $f): bool
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $f, $m)) {
        return false;
    }
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

function hora_valida(string $h): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $h);
}
