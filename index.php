<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

if (!hay_usuarios()) {
    redirigir('instalar.php');
}

$u = usuario_actual();
if (!$u && !cfg('ver_sin_login', true)) {
    requiere_login();
}

generar_eventos();
$pdo = db();
$hoy = date('Y-m-d');
$max = (int)cfg('max_por_misa', 0);

$filtro = $_GET['ver'] ?? 'todas';
if (!in_array($filtro, ['todas', 'pendientes', 'mias'], true) || ($filtro === 'mias' && !$u)) {
    $filtro = 'todas';
}
$semanas = max(4, min(104, (int)($_GET['semanas'] ?? 12)));
$volver = 'index.php?' . http_build_query(['ver' => $filtro, 'semanas' => $semanas]);

// ---------- Apuntarse / borrarse ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    comprobar_csrf();
    $u = requiere_login();
    $id = (int)post('evento');
    $st = $pdo->prepare('SELECT * FROM eventos WHERE id = ? AND cancelado = 0 AND fecha >= ?');
    $st->execute([$id, $hoy]);
    $ev = $st->fetch();
    if (!$ev) {
        aviso('Aquesta missa ja no està disponible.', 'error');
    } elseif (post('accion') === 'apuntar') {
        $n = $pdo->prepare('SELECT COUNT(*) FROM turnos WHERE evento_id = ?');
        $n->execute([$id]);
        if ($max > 0 && (int)$n->fetchColumn() >= $max) {
            aviso('Aquesta missa ja està coberta.', 'error');
        } else {
            $pdo->prepare('INSERT OR IGNORE INTO turnos (evento_id, usuario_id) VALUES (?, ?)')->execute([$id, $u['id']]);
            aviso('Apuntat: ' . fecha_larga($ev['fecha']) . ', ' . $ev['hora'] . '.');
        }
    } elseif (post('accion') === 'borrar') {
        $pdo->prepare('DELETE FROM turnos WHERE evento_id = ? AND usuario_id = ?')->execute([$id, $u['id']]);
        aviso('T’has tret de la missa del ' . mb_strtolower(fecha_larga($ev['fecha'])) . '.');
    }
    redirigir(volver_seguro(post('volver'), $volver) . '#ev' . $id);
}

// ---------- Datos ----------
$hasta = (new DateTimeImmutable('today'))->modify("+$semanas weeks")->format('Y-m-d');
$st = $pdo->prepare('SELECT * FROM eventos WHERE cancelado = 0 AND fecha BETWEEN ? AND ? ORDER BY fecha, hora');
$st->execute([$hoy, $hasta]);
$eventos = $st->fetchAll();

$turnos = [];
if ($eventos) {
    $ids = implode(',', array_map(fn($e) => (int)$e['id'], $eventos));
    foreach ($pdo->query("SELECT t.evento_id, u.id, u.nombre FROM turnos t JOIN usuarios u ON u.id = t.usuario_id WHERE t.evento_id IN ($ids) ORDER BY t.creado") as $r) {
        $turnos[$r['evento_id']][] = $r;
    }
}

$sinConfesor = 0;
$mios = 0;
foreach ($eventos as $ev) {
    $lista = $turnos[$ev['id']] ?? [];
    if (!$lista) {
        $sinConfesor++;
    }
    if ($u && in_array($u['id'], array_column($lista, 'id'))) {
        $mios++;
    }
}

$visibles = array_values(array_filter($eventos, function ($ev) use ($filtro, $turnos, $u) {
    $lista = $turnos[$ev['id']] ?? [];
    return match ($filtro) {
        'pendientes' => !$lista,
        'mias'       => in_array($u['id'], array_column($lista, 'id')),
        default      => true,
    };
}));

cabecera('Properes misses', 'inicio');
?>
<?php if ($u): ?>
<section class="tarjeta caixa-avisos" data-avisos="banner" hidden></section>
<?php endif; ?>

<section class="resumen">
  <h1>Properes misses</h1>
  <p class="sub">
    <span class="desc">Diumenges i festes de precepte de les properes <?= $semanas ?> setmanes.</span>
    <?php if ($sinConfesor): ?>
      <strong class="falta-txt"><?= $sinConfesor ?> <?= $sinConfesor === 1 ? 'missa' : 'misses' ?> sense confessor.</strong>
    <?php else: ?>
      <strong class="ok-txt">Totes cobertes.</strong>
    <?php endif; ?>
  </p>
  <?php if (!$u): ?>
    <p class="sub"><a href="login.php">Entra amb el teu usuari</a> per apuntar-t’hi.</p>
  <?php endif; ?>
</section>

<nav class="filtros">
  <?php
  $ops = ['todas' => 'Totes', 'pendientes' => "Sense confessor ($sinConfesor)"];
  if ($u) {
      $ops['mias'] = "Les meves ($mios)";
  }
  foreach ($ops as $k => $txt): ?>
    <a class="chip <?= $filtro === $k ? 'chip-on' : '' ?>" href="?<?= e(http_build_query(['ver' => $k, 'semanas' => $semanas])) ?>"><?= e($txt) ?></a>
  <?php endforeach; ?>
</nav>

<?php if (!$visibles): ?>
  <p class="vacio">
    <?= $filtro === 'pendientes' ? 'No hi ha cap missa sense confessor en aquest període. 🙏' : ($filtro === 'mias' ? 'No estàs apuntat a cap missa en aquest període.' : 'No hi ha misses en aquest període.') ?>
  </p>
<?php endif; ?>

<?php
$mesActual = '';
foreach ($visibles as $i => $ev):
    $lista = $turnos[$ev['id']] ?? [];
    $voy = $u && in_array($u['id'], array_column($lista, 'id'));
    $lleno = $max > 0 && count($lista) >= $max;
    $d = new DateTimeImmutable($ev['fecha']);
    $mes = mes_anio($ev['fecha']);
    if ($mes !== $mesActual):
        $mesActual = $mes; ?>
      <h2 class="mes"><?= e($mes) ?></h2>
    <?php endif; ?>

  <article id="ev<?= (int)$ev['id'] ?>" class="evento <?= $lista ? 'cubierto' : 'falta' ?> <?= $voy ? 'mio' : '' ?> <?= $i === 0 && $filtro === 'todas' ? 'proximo' : '' ?>">
    <div class="dia">
      <span class="dia-sem"><?= e(DIAS_CORTOS[(int)$d->format('w')]) ?></span>
      <span class="dia-num"><?= $d->format('j') ?></span>
      <span class="dia-mes"><?= e(MESES_CORTOS[(int)$d->format('n')]) ?></span>
    </div>
    <div class="info">
      <div class="titulo">
        <?= e($ev['titulo']) ?> <span class="hora">· <?= e($ev['hora']) ?><span class="h"> h</span></span>
        <?php if ($ev['tipo'] === 'fiesta'): ?><span class="etq etq-fiesta">Precepte</span><?php endif; ?>
        <?php if ($ev['tipo'] === 'extra' || $ev['tipo'] === 'especial'): ?><span class="etq">Especial</span><?php endif; ?>
      </div>
      <?php
        $linea2 = [];
        if ($ev['celebrante'] !== '') {
            $linea2[] = '<span class="celebrante">Celebra ' . e($ev['celebrante']) . '</span>';
        }
        $linea2[] = '<span class="cuando">' . e(cuando($ev['fecha'])) . '</span>';
        if ($ev['nota'] !== '') {
            $linea2[] = '<span class="nota-ev">' . e($ev['nota']) . '</span>';
        }
      ?>
      <div class="meta"><?= implode('<span class="sep"> · </span>', $linea2) ?></div>
      <div class="quien">
        <?php if ($lista): ?>
          <?php foreach ($lista as $t): ?>
            <span class="persona <?= $u && $t['id'] == $u['id'] ? 'persona-yo' : '' ?>"><?= e($t['nombre']) ?></span>
          <?php endforeach; ?>
        <?php else: ?>
          <span class="sin">Falta confessor</span>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($u): ?>
      <form method="post" class="accion">
        <?= csrf_campo() ?>
        <input type="hidden" name="evento" value="<?= (int)$ev['id'] ?>">
        <input type="hidden" name="volver" value="<?= e($volver) ?>">
        <?php if ($voy): ?>
          <button name="accion" value="borrar" class="btn btn-sec">No hi vaig</button>
        <?php elseif (!$lleno): ?>
          <button name="accion" value="apuntar" class="btn">Hi vaig</button>
        <?php endif; ?>
      </form>
    <?php endif; ?>
  </article>
<?php endforeach; ?>

<?php if ($semanas < 104): ?>
  <p class="mas"><a class="btn btn-sec" href="?<?= e(http_build_query(['ver' => $filtro, 'semanas' => $semanas + 12])) ?>">Veure més setmanes</a></p>
<?php endif; ?>

<?php pie();
