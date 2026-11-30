<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

// Solo funciona mientras no exista ningún usuario: crea el primer administrador.
if (hay_usuarios()) {
    redirigir('index.php');
}

$v = ['nombre' => '', 'usuario' => '', 'email' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    comprobar_csrf();
    $v = ['nombre' => post('nombre'), 'usuario' => post('usuario'), 'email' => post('email')];
    $clave = $_POST['clave'] ?? '';
    if ($v['nombre'] === '' || !preg_match('/^[A-Za-z0-9._-]{3,40}$/', $v['usuario'])) {
        aviso('Posa un nom i un usuari (3–40 lletres, números, punt o guionet, sense espais).', 'error');
    } elseif (strlen($clave) < 8) {
        aviso('La contrasenya ha de tenir almenys 8 caràcters.', 'error');
    } elseif ($clave !== ($_POST['clave2'] ?? '')) {
        aviso('Les contrasenyes no coincideixen.', 'error');
    } else {
        db()->prepare('INSERT INTO usuarios (nombre, usuario, email, hash, es_admin) VALUES (?, ?, ?, ?, 1)')
            ->execute([$v['nombre'], $v['usuario'], $v['email'], password_hash($clave, PASSWORD_DEFAULT)]);
        iniciar_sesion((int)db()->lastInsertId());
        generar_eventos(true);
        aviso('Fet. Ja ets administrador. Ara dona d’alta els altres sacerdots.');
        redirigir('admin.php?s=sacerdotes');
    }
}

cabecera('Instal·lació');
?>
<section class="tarjeta estrecha">
  <h1>Primera posada en marxa</h1>
  <p class="nota">Crea el compte de l’administrador. Aquesta pàgina només funciona una vegada.</p>
  <form method="post" class="form">
    <?= csrf_campo() ?>
    <label>Nom que veuran els altres
      <input name="nombre" value="<?= e($v['nombre']) ?>" placeholder="Mn. Francesc" required>
    </label>
    <label>Usuari per entrar
      <input name="usuario" value="<?= e($v['usuario']) ?>" autocapitalize="none" required>
    </label>
    <label>Correu (opcional)
      <input type="email" name="email" value="<?= e($v['email']) ?>">
    </label>
    <label>Contrasenya
      <input type="password" name="clave" autocomplete="new-password" required minlength="8">
    </label>
    <label>Repeteix la contrasenya
      <input type="password" name="clave2" autocomplete="new-password" required minlength="8">
    </label>
    <button class="btn">Crear administrador</button>
  </form>
</section>
<?php pie();
