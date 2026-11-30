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
    $usuario = post('usuario');
    $st = db()->prepare('SELECT * FROM usuarios WHERE usuario = ? AND activo = 1');
    $st->execute([$usuario]);
    $u = $st->fetch();
    if ($u && password_verify($_POST['clave'] ?? '', $u['hash'])) {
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
  <form method="post" class="form">
    <?= csrf_campo() ?>
    <input type="hidden" name="volver" value="<?= e($volver) ?>">
    <label>Usuari
      <input name="usuario" value="<?= e($usuario) ?>" autocomplete="username" autocapitalize="none" required autofocus>
    </label>
    <label>Contrasenya
      <input type="password" name="clave" autocomplete="current-password" required>
    </label>
    <button class="btn">Entrar</button>
  </form>
  <p class="nota">No tens compte o has oblidat la contrasenya? Demana-la a l’administrador.</p>
</section>
<?php pie();
