<?php
declare(strict_types=1);

function cabecera(string $titulo = '', string $activa = ''): void
{
    $u = usuario_actual();
    $nombre = cfg('nombre', 'Confessions');
    ?>
<!DOCTYPE html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo ? "$titulo · $nombre" : $nombre) ?></title>
<link rel="stylesheet" href="assets/style.css?v=15">
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#1f3a5f">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Confessions">
<link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='7' fill='%231f3a5f'/><path d='M14 6h4v6h6v4h-6v10h-4V16H8v-4h6z' fill='%23f3e6c4'/></svg>">
</head>
<body<?php if ($u): ?> data-csrf="<?= e(csrf_token()) ?>" data-vapid="<?= e(vapid_claves()['publica']) ?>"<?php endif; ?>>
<header class="barra">
  <div class="contenedor barra-in">
    <a class="marca" href="index.php">
      <span class="cruz" aria-hidden="true">✝</span>
      <span><?= e($nombre) ?><small><?= e(cfg('lugar', '')) ?></small></span>
    </a>
    <nav class="menu">
      <a href="index.php" class="<?= $activa === 'inicio' ? 'activa' : '' ?>">Properes misses</a>
      <?php if ($u): ?>
        <?php if ($u['es_admin']): ?>
          <a href="admin.php" class="<?= $activa === 'admin' ? 'activa' : '' ?>">Administració</a>
        <?php endif; ?>
        <a href="cuenta.php" class="<?= $activa === 'cuenta' ? 'activa' : '' ?>"><?= e($u['nombre']) ?></a>
        <form method="post" action="logout.php" class="en-linea">
          <?= csrf_campo() ?>
          <button class="enlace">Sortir</button>
        </form>
      <?php else: ?>
        <a href="login.php" class="<?= $activa === 'login' ? 'activa' : '' ?>">Entrar</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main class="contenedor">
<?php foreach (sacar_avisos() as $a): ?>
  <div class="aviso aviso-<?= e($a['tipo']) ?>"><?= e($a['texto']) ?></div>
<?php endforeach;
}

function pie(): void
{
    ?>
</main>
<footer class="contenedor pie">Col·legi Xaloc · Torns de confessió</footer>
<script src="assets/avisos.js?v=1" defer></script>
</body>
</html>
<?php
}
