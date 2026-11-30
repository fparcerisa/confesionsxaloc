<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$u = requiere_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    comprobar_csrf();
    if (post('accion') === 'datos') {
        $nombre = post('nombre');
        if ($nombre === '') {
            aviso('El nom no pot estar buit.', 'error');
        } else {
            $pdo->prepare('UPDATE usuarios SET nombre = ?, email = ? WHERE id = ?')->execute([$nombre, post('email'), $u['id']]);
            aviso('Dades desades.');
        }
    } elseif (post('accion') === 'clave') {
        $nueva = $_POST['nueva'] ?? '';
        if (!password_verify($_POST['actual'] ?? '', $u['hash'])) {
            aviso('La contrasenya actual no és correcta.', 'error');
        } elseif (strlen($nueva) < 8) {
            aviso('La nova contrasenya ha de tenir almenys 8 caràcters.', 'error');
        } elseif ($nueva !== ($_POST['nueva2'] ?? '')) {
            aviso('Les contrasenyes noves no coincideixen.', 'error');
        } else {
            $pdo->prepare('UPDATE usuarios SET hash = ? WHERE id = ?')->execute([password_hash($nueva, PASSWORD_DEFAULT), $u['id']]);
            aviso('Contrasenya canviada.');
        }
    }
    redirigir('cuenta.php');
}

// Mis próximos turnos
$st = $pdo->prepare('SELECT e.* FROM turnos t JOIN eventos e ON e.id = t.evento_id
                     WHERE t.usuario_id = ? AND e.fecha >= ? AND e.cancelado = 0 ORDER BY e.fecha, e.hora');
$st->execute([$u['id'], date('Y-m-d')]);
$mios = $st->fetchAll();

cabecera('El meu compte', 'cuenta');
?>
<h1>El meu compte</h1>

<section class="tarjeta">
  <h2>Les meves properes confessions</h2>
  <?php if (!$mios): ?>
    <p class="nota">No estàs apuntat a cap missa. <a href="index.php?ver=pendientes">Veure les que no tenen confessor</a>.</p>
  <?php else: ?>
    <ul class="lista-simple">
      <?php foreach ($mios as $ev): ?>
        <li><strong><?= e(fecha_larga($ev['fecha'])) ?></strong> · <?= e($ev['hora']) ?> h · <?= e($ev['titulo']) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<div class="columnas">
  <section class="tarjeta">
    <h2>Les meves dades</h2>
    <form method="post" class="form">
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="datos">
      <label>Usuari <input value="<?= e($u['usuario']) ?>" disabled></label>
      <label>Nom que veuen els altres <input name="nombre" value="<?= e($u['nombre']) ?>" required></label>
      <label>Correu <input type="email" name="email" value="<?= e($u['email']) ?>"></label>
      <button class="btn">Desar</button>
    </form>
  </section>

  <section class="tarjeta">
    <h2>Canviar la contrasenya</h2>
    <form method="post" class="form">
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="clave">
      <label>Contrasenya actual <input type="password" name="actual" autocomplete="current-password" required></label>
      <label>Contrasenya nova <input type="password" name="nueva" autocomplete="new-password" minlength="8" required></label>
      <label>Repeteix la nova <input type="password" name="nueva2" autocomplete="new-password" minlength="8" required></label>
      <button class="btn">Canviar</button>
    </form>
  </section>
</div>
<?php pie();
