<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

if (!hay_usuarios()) {
    redirigir('instalar.php');
}

$volver = volver_seguro($_GET['volver'] ?? $_POST['volver'] ?? null);

if (usuario_actual()) {
    redirigir($volver);
}

$usuario = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    comprobar_csrf();

    if (post('accion') === 'enlace') {
        // Demanar l'enllaç personal per correu
        $email = post('email');
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $st = db()->prepare("SELECT * FROM usuarios WHERE email = ? COLLATE NOCASE AND activo = 1");
            $st->execute([$email]);
            foreach ($st->fetchAll() as $u) {
                enviar_enlace($u);
            }
        }
        sleep(1);
        // El mateix missatge tant si l'adreça existeix com si no
        aviso('Si aquesta adreça és d’algun sacerdot, li acabem d’enviar el seu enllaç. Mira el correu (i la carpeta de correu brossa).');
        redirigir('login.php');
    }

    $usuario = post('usuario');
    $st = db()->prepare('SELECT * FROM usuarios WHERE usuario = ? AND activo = 1');
    $st->execute([$usuario]);
    $u = $st->fetch();
    if ($u && $u['hash'] !== '' && password_verify($_POST['clave'] ?? '', $u['hash'])) {
        if (password_needs_rehash($u['hash'], PASSWORD_DEFAULT)) {
            db()->prepare('UPDATE usuarios SET hash = ? WHERE id = ?')
                ->execute([password_hash($_POST['clave'], PASSWORD_DEFAULT), $u['id']]);
        }
        iniciar_sesion((int)$u['id']);
        aviso('Hola, ' . $u['nombre'] . '.');
        redirigir($volver);
    }
    sleep(1); // frena los intentos a ciegas
    aviso('Usuari o contrasenya incorrectes.', 'error');
}

cabecera('Entrar', 'login');
?>
<section class="tarjeta estrecha">
  <h1>Entrar</h1>
  <p>Cada sacerdot entra amb el seu <strong>enllaç personal</strong>, sense contrasenya.</p>
  <p class="nota">Si no el tens o l’has perdut, posa el teu correu i te l’enviem:</p>
  <form method="post" class="form">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="enlace">
    <label>El teu correu
      <input type="email" name="email" autocomplete="email" required>
    </label>
    <button class="btn">Envia’m l’enllaç</button>
  </form>
  <p class="nota">Si el teu correu no hi és, demana l’enllaç a l’administrador.</p>
</section>

<section class="tarjeta estrecha">
  <details <?= $usuario !== '' ? 'open' : '' ?>>
    <summary>Entrar amb usuari i contrasenya (administradors)</summary>
    <form method="post" class="form">
      <?= csrf_campo() ?>
      <input type="hidden" name="volver" value="<?= e($volver) ?>">
      <label>Usuari
        <input name="usuario" value="<?= e($usuario) ?>" autocomplete="username" autocapitalize="none" required>
      </label>
      <label>Contrasenya
        <input type="password" name="clave" autocomplete="current-password" required>
      </label>
      <button class="btn">Entrar</button>
    </form>
  </details>
</section>
<?php pie();
