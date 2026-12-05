<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

$yo = requiere_admin();
$pdo = db();
generar_eventos();
$hoy = date('Y-m-d');
$seccion = ($_GET['s'] ?? 'misas') === 'sacerdotes' ? 'sacerdotes' : 'misas';

// ================== Acciones ==================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    comprobar_csrf();
    $accion = post('accion');
    $id = (int)post('id');
    $volver = volver_seguro(post('volver'), "admin.php?s=$seccion");

    switch ($accion) {
        // ----- Sacerdotes -----
        case 'crear_usuario':
            $nombre = post('nombre');
            $usuario = post('usuario');
            $email = post('email');
            $esAdmin = post('es_admin') ? 1 : 0;
            $clave = $_POST['clave'] ?? '';
            if ($nombre === '' || !preg_match('/^[A-Za-z0-9._-]{3,40}$/', $usuario)) {
                aviso('Posa un nom i un usuari vàlid (3–40 lletres, números, punt o guionet, sense espais).', 'error');
            } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                aviso('L’adreça de correu no és vàlida.', 'error');
            } elseif ($clave !== '' && strlen($clave) < 8) {
                aviso('La contrasenya ha de tenir almenys 8 caràcters (o deixa-la buida).', 'error');
            } else {
                try {
                    $pdo->prepare('INSERT INTO usuarios (nombre, usuario, email, hash, es_admin, token) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$nombre, $usuario, $email, $clave === '' ? '' : password_hash($clave, PASSWORD_DEFAULT), $esAdmin, nuevo_token()]);
                    $nuevo = $pdo->query('SELECT * FROM usuarios WHERE id = ' . (int)$pdo->lastInsertId())->fetch();
                    if ($email !== '' && post('enviar')) {
                        $err = enviar_enlace($nuevo);
                        aviso($err === '' ? "Compte creat. Hem enviat l’enllaç d’accés a $email." : "Compte creat, però no s’ha pogut enviar el correu: $err", $err === '' ? 'ok' : 'error');
                    } else {
                        aviso("Compte creat per a $nombre. Copia-li el seu enllaç d’accés (a la llista de sota).");
                    }
                } catch (PDOException $ex) {
                    aviso("Ja existeix l’usuari «{$usuario}».", 'error');
                }
            }
            break;

        case 'enviar_enlace':
            $st = $pdo->prepare('SELECT * FROM usuarios WHERE id = ?');
            $st->execute([$id]);
            $x = $st->fetch();
            if (!$x || $x['email'] === '') {
                aviso('Aquest sacerdot no té correu. Copia l’enllaç i passa-l’hi per WhatsApp o com vulguis.', 'error');
            } else {
                $err = enviar_enlace($x);
                aviso($err === '' ? "Enllaç enviat a {$x['email']}." : "No s’ha pogut enviar: $err", $err === '' ? 'ok' : 'error');
            }
            break;

        case 'nuevo_enlace':
            $pdo->prepare('UPDATE usuarios SET token = ? WHERE id = ?')->execute([nuevo_token(), $id]);
            if ($id === (int)$yo['id']) {
                recordar_acceso($pdo->query('SELECT token FROM usuarios WHERE id = ' . $id)->fetchColumn());
            }
            aviso('Enllaç nou creat. L’antic ja no funciona: passa-li el nou.');
            break;

        case 'editar_usuario':
            $nombre = post('nombre');
            $admin = post('es_admin') ? 1 : 0;
            $activo = post('activo') ? 1 : 0;
            if ($id === (int)$yo['id']) {
                $admin = 1;
                $activo = 1; // no te puedes quitar a ti mismo
            }
            if ($nombre === '') {
                aviso('El nom no pot estar buit.', 'error');
            } else {
                $pdo->prepare('UPDATE usuarios SET nombre = ?, email = ?, es_admin = ?, activo = ? WHERE id = ?')
                    ->execute([$nombre, post('email'), $admin, $activo, $id]);
                if (!$activo) {
                    // Al desactivar, se le quita de las misas futuras
                    $pdo->prepare('DELETE FROM turnos WHERE usuario_id = ? AND evento_id IN (SELECT id FROM eventos WHERE fecha >= ?)')
                        ->execute([$id, $hoy]);
                }
                aviso('Canvis desats.');
            }
            break;

        case 'clave_usuario':
            $clave = $_POST['clave'] ?? '';
            if (strlen($clave) < 8) {
                aviso('La contrasenya ha de tenir almenys 8 caràcters.', 'error');
            } else {
                $pdo->prepare('UPDATE usuarios SET hash = ? WHERE id = ?')->execute([password_hash($clave, PASSWORD_DEFAULT), $id]);
                aviso('Contrasenya canviada.');
            }
            break;

        // ----- Misas -----
        case 'crear_evento':
            $fecha = post('fecha');
            $hora = post('hora');
            $titulo = post('titulo') ?: 'Missa';
            if (!fecha_valida($fecha) || !hora_valida($hora)) {
                aviso('La data o l’hora no són vàlides.', 'error');
            } else {
                $pdo->prepare("INSERT INTO eventos (fecha, hora, titulo, tipo, nota) VALUES (?, ?, ?, 'extra', ?)")
                    ->execute([$fecha, $hora, $titulo, post('nota')]);
                aviso('Missa afegida: ' . fecha_larga($fecha) . ", $hora.");
            }
            break;

        case 'editar_evento':
            $hora = post('hora');
            if (!hora_valida($hora) || post('titulo') === '') {
                aviso('Revisa l’hora i el títol.', 'error');
            } else {
                $pdo->prepare('UPDATE eventos SET hora = ?, titulo = ?, celebrante = ?, nota = ? WHERE id = ?')
                    ->execute([$hora, post('titulo'), post('celebrante'), post('nota'), $id]);
                aviso('Missa actualitzada.');
            }
            break;

        case 'cancelar_evento':
        case 'restaurar_evento':
            $pdo->prepare('UPDATE eventos SET cancelado = ? WHERE id = ?')->execute([$accion === 'cancelar_evento' ? 1 : 0, $id]);
            aviso($accion === 'cancelar_evento' ? 'Missa cancel·lada (ja no surt a la llista).' : 'Missa recuperada.');
            break;

        case 'borrar_evento':
            $pdo->prepare("DELETE FROM eventos WHERE id = ? AND tipo = 'extra'")->execute([$id]);
            aviso('Missa esborrada.');
            break;

        case 'cancelar_rango':
        case 'restaurar_rango':
            $desde = post('desde');
            $hasta = post('hasta');
            if (!fecha_valida($desde) || !fecha_valida($hasta) || $desde > $hasta) {
                aviso('Revisa les dates del període.', 'error');
            } else {
                generar_eventos(true, $hasta); // que existan las misas de ese periodo antes de cancelarlas
                $st = $pdo->prepare('UPDATE eventos SET cancelado = ? WHERE fecha BETWEEN ? AND ?');
                $st->execute([$accion === 'cancelar_rango' ? 1 : 0, $desde, $hasta]);
                aviso($st->rowCount() . ($accion === 'cancelar_rango' ? ' misses cancel·lades.' : ' misses recuperades.'));
            }
            break;

        case 'asignar':
            $uid = (int)post('usuario_id');
            if ($uid) {
                $pdo->prepare('INSERT OR IGNORE INTO turnos (evento_id, usuario_id) VALUES (?, ?)')->execute([$id, $uid]);
                aviso('Sacerdot apuntat.');
            }
            break;

        case 'quitar':
            $pdo->prepare('DELETE FROM turnos WHERE evento_id = ? AND usuario_id = ?')->execute([$id, (int)post('usuario_id')]);
            aviso('Sacerdot tret de la missa.');
            break;

        case 'correo_prueba':
            if ($yo['email'] === '') {
                aviso('Posa primer el teu correu a «El meu compte».', 'error');
                break;
            }
            $err = enviar_correo($yo['email'], 'Prova de correu · ' . cfg('nombre', 'Confessions'),
                "Hola, {$yo['nombre']}:\n\nSi llegeixes això, els correus de l’aplicació funcionen.\n");
            aviso($err === '' ? "Correu de prova enviat a {$yo['email']}. Mira la safata (i el correu brossa)." : "No s’ha pogut enviar: $err", $err === '' ? 'ok' : 'error');
            break;

        case 'recordatorios':
            $log = enviar_recordatorios();
            aviso(implode(' · ', $log), str_contains(implode(' ', $log), 'ERROR') ? 'error' : 'ok');
            break;

        case 'importar_excel':
            $f = $_FILES['excel'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 10 * 1024 * 1024) {
                aviso('No s’ha rebut cap fitxer (o és massa gran).', 'error');
                break;
            }
            try {
                $r = interpretar_excel_celebrantes(leer_xlsx($f['tmp_name']));
            } catch (Throwable $ex) {
                aviso($ex->getMessage(), 'error');
                break;
            }
            $buscar = $pdo->prepare("SELECT * FROM eventos WHERE fecha = ? AND cancelado = 0 AND tipo IN ('domingo', 'fiesta', 'extra') ORDER BY hora");
            // Vigília: misa especial del vespre anterior (p. ex. Missa del Gall el 24 per a la casella del 25)
            $vigilia = $pdo->prepare("SELECT * FROM eventos WHERE fecha = ? AND cancelado = 0 AND tipo = 'especial' AND hora >= '16:00' ORDER BY hora LIMIT 1");
            $items = [];
            foreach ($r['dias'] as $dia => $codigo) {
                $fecha = sprintf('%04d-%02d-%02d', $r['anio'], $r['mes'], $dia);
                // «MB/JA»: si el dia abans hi ha una missa de vigília, el primer nom és per a aquesta
                $partes = preg_split('/\s*\/\s*/', trim($codigo));
                if (count($partes) > 1) {
                    $vigilia->execute([(new DateTimeImmutable($fecha))->modify('-1 day')->format('Y-m-d')]);
                    if ($ev = $vigilia->fetch()) {
                        $codVig = array_shift($partes);
                        $items[] = ['id' => (int)$ev['id'], 'fecha' => $ev['fecha'], 'hora' => $ev['hora'], 'titulo' => $ev['titulo'],
                            'antes' => $ev['celebrante'], 'codigo' => $codVig, 'nombre' => nombres_desde_iniciales($codVig, $r['leyenda'])];
                        $codigo = implode('/', $partes);
                    }
                }
                $buscar->execute([$fecha]);
                foreach ($buscar->fetchAll() as $ev) {
                    $items[] = ['id' => (int)$ev['id'], 'fecha' => $fecha, 'hora' => $ev['hora'], 'titulo' => $ev['titulo'],
                        'antes' => $ev['celebrante'], 'codigo' => $codigo, 'nombre' => nombres_desde_iniciales($codigo, $r['leyenda'])];
                }
            }
            $_SESSION['import'] = ['mes' => ucfirst(MESES[$r['mes']]) . ' ' . $r['anio'], 'fila' => $r['fila'],
                'dias' => count($r['dias']), 'items' => $items];
            if (!$items) {
                aviso('He llegit l’Excel, però cap dia coincideix amb les misses de l’aplicació.', 'error');
            }
            $volver = 'admin.php?s=misas#importar';
            break;

        case 'aplicar_import':
            $upd = $pdo->prepare('UPDATE eventos SET celebrante = ? WHERE id = ?');
            foreach ($_SESSION['import']['items'] ?? [] as $it) {
                $upd->execute([$it['nombre'], $it['id']]);
            }
            aviso(count($_SESSION['import']['items'] ?? []) . ' celebrants desats.');
            unset($_SESSION['import']);
            break;

        case 'descartar_import':
            unset($_SESSION['import']);
            break;

        case 'regenerar':
            $n = generar_eventos(true);
            aviso($n ? "$n misses noves creades." : 'El calendari ja era complet.');
            break;
    }
    redirigir($volver);
}

// ================== Datos ==================
$usuarios = $pdo->prepare('SELECT u.*, (SELECT COUNT(*) FROM turnos t JOIN eventos e ON e.id = t.evento_id WHERE t.usuario_id = u.id AND e.fecha >= ? AND e.cancelado = 0) AS proximas,
                                (SELECT COUNT(*) FROM push_subs ps WHERE ps.usuario_id = u.id) AS moviles
                         FROM usuarios u ORDER BY u.activo DESC, u.nombre');
$usuarios->execute([$hoy]);
$usuarios = $usuarios->fetchAll();
$activos = array_values(array_filter($usuarios, fn($x) => $x['activo']));

if ($seccion === 'misas') {
    $semanas = max(4, min(104, (int)($_GET['semanas'] ?? 26)));
    $hasta = (new DateTimeImmutable('today'))->modify("+$semanas weeks")->format('Y-m-d');
    $st = $pdo->prepare('SELECT * FROM eventos WHERE fecha BETWEEN ? AND ? ORDER BY fecha, hora');
    $st->execute([$hoy, $hasta]);
    $eventos = $st->fetchAll();
    $turnos = [];
    if ($eventos) {
        $ids = implode(',', array_map(fn($e) => (int)$e['id'], $eventos));
        foreach ($pdo->query("SELECT t.evento_id, u.id, u.nombre FROM turnos t JOIN usuarios u ON u.id = t.usuario_id WHERE t.evento_id IN ($ids) ORDER BY t.creado") as $r) {
            $turnos[$r['evento_id']][] = $r;
        }
    }
    $volverMisas = 'admin.php?' . http_build_query(['s' => 'misas', 'semanas' => $semanas]);
}

cabecera('Administració', 'admin');
?>
<h1>Administració</h1>
<nav class="filtros">
  <a class="chip <?= $seccion === 'misas' ? 'chip-on' : '' ?>" href="admin.php?s=misas">Misses</a>
  <a class="chip <?= $seccion === 'sacerdotes' ? 'chip-on' : '' ?>" href="admin.php?s=sacerdotes">Sacerdots (<?= count($activos) ?>)</a>
</nav>

<?php if ($seccion === 'sacerdotes'): ?>

<section class="tarjeta">
  <h2>Donar d’alta un sacerdot</h2>
  <form method="post" class="form form-rejilla">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="crear_usuario">
    <input type="hidden" name="volver" value="admin.php?s=sacerdotes">
    <label>Nom que veuran els altres <input name="nombre" placeholder="Mn. Joan" required></label>
    <label>Usuari per entrar <input name="usuario" placeholder="joan" autocapitalize="none" required></label>
    <label>Correu <input type="email" name="email"></label>
    <label class="check"><input type="checkbox" name="enviar" value="1" checked> Enviar-li ara l’enllaç d’accés per correu</label>
    <label class="check"><input type="checkbox" name="es_admin" value="1"> També administrador</label>
    <label>Contrasenya (només per a administradors; opcional) <input name="clave" minlength="8" autocomplete="new-password"></label>
    <button class="btn">Crear el compte</button>
  </form>
  <p class="nota">Cada sacerdot entra amb el seu <strong>enllaç personal</strong>, sense contrasenya. El trobaràs a la llista de sota per copiar-lo o enviar-lo.</p>
</section>

<section class="tarjeta">
  <h2>Recordatoris</h2>
  <p class="nota">
    El dia abans de cada missa, cada sacerdot apuntat rep una <strong>notificació al mòbil</strong>
    (l’activa ell mateix a «El meu compte»). Qui no l’hagi activada rep el recordatori per correu, si en té.
    Darrera execució: <strong><?= e(db()->query("SELECT valor FROM meta WHERE clave = 'recordatorios'")->fetchColumn() ?: 'mai') ?></strong>.
  </p>
  <form method="post" class="botones">
    <?= csrf_campo() ?>
    <input type="hidden" name="volver" value="admin.php?s=sacerdotes">
    <button class="btn btn-sec btn-peq" name="accion" value="correo_prueba">Enviar-me un correu de prova</button>
    <button class="btn btn-sec btn-peq" name="accion" value="recordatorios" title="Envia ara els avisos de les misses de demà que encara no s’hagin enviat">Enviar ara els avisos de demà</button>
  </form>
</section>

<section class="tarjeta">
  <h2>Sacerdots</h2>
  <div class="tabla">
    <?php foreach ($usuarios as $x): ?>
      <div class="fila <?= $x['activo'] ? '' : 'inactivo' ?>">
        <div class="fila-principal">
          <strong><?= e($x['nombre']) ?></strong>
          <span class="meta">@<?= e($x['usuario']) ?><?= $x['email'] ? ' · ' . e($x['email']) : '' ?></span>
          <?php if ($x['es_admin']): ?><span class="etq">Admin</span><?php endif; ?>
          <?php if (!$x['activo']): ?><span class="etq etq-gris">Desactivat</span><?php endif; ?>
          <span class="meta"><?= (int)$x['proximas'] ?> properes</span>
          <?php if ($x['activo'] && !$x['avisos']): ?><span class="etq etq-gris">Sense avisos</span><?php elseif ($x['activo'] && $x['moviles'] > 0): ?><span class="etq">📱 Avisos al mòbil</span><?php elseif ($x['activo'] && $x['email'] !== ''): ?><span class="etq etq-gris">Avisos per correu</span><?php elseif ($x['activo']): ?><span class="etq etq-avis">Sense avisos (ni mòbil ni correu)</span><?php endif; ?>
        </div>
        <?php if ($x['activo']): ?>
        <div class="enlace-acceso">
          <input readonly value="<?= e(enlace_acceso($x)) ?>" onclick="this.select()" aria-label="Enllaç d’accés de <?= e($x['nombre']) ?>">
          <button type="button" class="btn btn-sec btn-peq" onclick="copiarEnlace(this)">Copiar l’enllaç</button>
          <form method="post" class="en-linea">
            <?= csrf_campo() ?>
            <input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
            <input type="hidden" name="volver" value="admin.php?s=sacerdotes">
            <?php if ($x['email'] !== ''): ?>
              <button class="btn btn-sec btn-peq" name="accion" value="enviar_enlace">Enviar per correu</button>
            <?php endif; ?>
            <button class="btn btn-sec btn-peq" name="accion" value="nuevo_enlace" onclick="return confirm('L’enllaç actual deixarà de funcionar (també als dispositius on ja ha entrat). Continuar?')">Enllaç nou</button>
          </form>
        </div>
        <?php endif; ?>
        <details>
          <summary>Editar</summary>
          <form method="post" class="form form-rejilla">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="editar_usuario">
            <input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
            <input type="hidden" name="volver" value="admin.php?s=sacerdotes">
            <label>Nom <input name="nombre" value="<?= e($x['nombre']) ?>" required></label>
            <label>Correu <input type="email" name="email" value="<?= e($x['email']) ?>"></label>
            <?php if ((int)$x['id'] !== (int)$yo['id']): ?>
              <label class="check"><input type="checkbox" name="es_admin" value="1" <?= $x['es_admin'] ? 'checked' : '' ?>> Administrador</label>
              <label class="check"><input type="checkbox" name="activo" value="1" <?= $x['activo'] ? 'checked' : '' ?>> Actiu (si el desactives, se’l treu de les misses futures)</label>
            <?php endif; ?>
            <button class="btn">Desar</button>
          </form>
          <form method="post" class="form form-rejilla">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="clave_usuario">
            <input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
            <input type="hidden" name="volver" value="admin.php?s=sacerdotes">
            <label>Contrasenya (només cal per als administradors) <input name="clave" minlength="8" required autocomplete="new-password"></label>
            <button class="btn btn-sec">Posar aquesta contrasenya</button>
          </form>
        </details>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<script>
function copiarEnlace(b) {
  var i = b.parentNode.querySelector('input');
  i.select();
  (navigator.clipboard ? navigator.clipboard.writeText(i.value) : Promise.reject()).catch(function () { document.execCommand('copy'); });
  b.textContent = 'Copiat ✓';
  setTimeout(function () { b.textContent = 'Copiar l’enllaç'; }, 2000);
}
</script>

<?php else: ?>

<div class="columnas">
  <section class="tarjeta">
    <h2>Afegir una missa</h2>
    <form method="post" class="form">
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="crear_evento">
      <input type="hidden" name="volver" value="<?= e($volverMisas) ?>">
      <div class="dos">
        <label>Data <input type="date" name="fecha" min="<?= $hoy ?>" required></label>
        <label>Hora <input type="time" name="hora" value="<?= e(cfg('hora_misa', '12:30')) ?>" required></label>
      </div>
      <label>Títol <input name="titulo" placeholder="Missa de final de curs"></label>
      <label>Nota (opcional) <input name="nota" placeholder="Al pati"></label>
      <button class="btn">Afegir</button>
    </form>
  </section>

  <section class="tarjeta">
    <h2>Cancel·lar un període</h2>
    <p class="nota">Per exemple, les vacances d’estiu. Les misses cancel·lades deixen de sortir a la llista.</p>
    <form method="post" class="form">
      <?= csrf_campo() ?>
      <input type="hidden" name="volver" value="<?= e($volverMisas) ?>">
      <div class="dos">
        <label>Des de <input type="date" name="desde" required></label>
        <label>Fins a <input type="date" name="hasta" required></label>
      </div>
      <div class="botones">
        <button class="btn btn-peligro" name="accion" value="cancelar_rango">Cancel·lar les misses</button>
        <button class="btn btn-sec" name="accion" value="restaurar_rango">Recuperar-les</button>
      </div>
    </form>
  </section>
</div>

<section class="tarjeta" id="importar">
  <h2>Celebrants del mes (Excel)</h2>
  <?php $imp = $_SESSION['import'] ?? null; if ($imp && $imp['items']): ?>
    <p class="nota">
      <strong><?= e($imp['mes']) ?></strong> · fila «<?= e($imp['fila']) ?>».
      L’Excel té <?= (int)$imp['dias'] ?> dies amb celebrant; aquests coincideixen amb misses de l’aplicació
      (la resta són misses entre setmana, que aquí no surten):
    </p>
    <ul class="lista-simple vista-previa">
      <?php foreach ($imp['items'] as $it): ?>
        <li>
          <strong><?= e(fecha_larga($it['fecha'])) ?></strong> · <?= e($it['hora']) ?> h · <?= e($it['titulo']) ?>
          → <span class="celebrante"><?= e($it['nombre']) ?></span> <span class="meta">(<?= e($it['codigo']) ?>)</span>
          <?php if ($it['antes'] !== '' && $it['antes'] !== $it['nombre']): ?><span class="meta">· abans: <?= e($it['antes']) ?></span><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
    <form method="post" class="botones">
      <?= csrf_campo() ?>
      <input type="hidden" name="volver" value="<?= e($volverMisas) ?>">
      <button class="btn" name="accion" value="aplicar_import">Desar aquests celebrants</button>
      <button class="btn btn-sec" name="accion" value="descartar_import">Descartar</button>
    </form>
  <?php else: ?>
    <p class="nota">Puja l’Excel mensual de misses. Es llegeix la fila «<?= e(cfg('excel_fila', 'XALOC 8.15')) ?>…» i la llegenda d’inicials, i abans de desar-ho veuràs com queda.</p>
    <form method="post" enctype="multipart/form-data" class="botones">
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="importar_excel">
      <input type="file" name="excel" accept=".xlsx,.xlsm" required>
      <button class="btn">Llegir l’Excel</button>
    </form>
  <?php endif; ?>
</section>

<section class="tarjeta">
  <div class="cab-tarjeta">
    <h2>Misses de les properes <?= $semanas ?> setmanes</h2>
    <form method="post">
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="regenerar">
      <input type="hidden" name="volver" value="<?= e($volverMisas) ?>">
      <button class="btn btn-sec btn-peq" title="Crea les misses de diumenges i festes que faltin">Completar el calendari</button>
    </form>
  </div>
  <div class="tabla">
    <?php foreach ($eventos as $ev):
        $lista = $turnos[$ev['id']] ?? [];
        $asignados = array_column($lista, 'id');
        $libres = array_filter($activos, fn($x) => !in_array($x['id'], $asignados)); ?>
      <div class="fila <?= $ev['cancelado'] ? 'inactivo' : '' ?> <?= !$lista && !$ev['cancelado'] ? 'fila-falta' : '' ?>" id="ev<?= (int)$ev['id'] ?>">
        <div class="fila-principal">
          <strong><?= e(fecha_larga($ev['fecha'])) ?></strong>
          <span><?= e($ev['hora']) ?> h · <?= e($ev['titulo']) ?><?= $ev['celebrante'] !== '' ? ' · <em>celebra ' . e($ev['celebrante']) . '</em>' : '' ?></span>
          <?php if ($ev['tipo'] === 'fiesta'): ?><span class="etq etq-fiesta">Precepte</span><?php endif; ?>
          <?php if ($ev['tipo'] === 'extra' || $ev['tipo'] === 'especial'): ?><span class="etq">Especial</span><?php endif; ?>
          <?php if ($ev['cancelado']): ?><span class="etq etq-gris">Cancel·lada</span><?php endif; ?>
        </div>
        <div class="quien">
          <?php foreach ($lista as $t): ?>
            <form method="post" class="en-linea">
              <?= csrf_campo() ?>
              <input type="hidden" name="accion" value="quitar">
              <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
              <input type="hidden" name="usuario_id" value="<?= (int)$t['id'] ?>">
              <input type="hidden" name="volver" value="<?= e($volverMisas) ?>">
              <span class="persona"><?= e($t['nombre']) ?> <button class="x" title="Treure">×</button></span>
            </form>
          <?php endforeach; ?>
          <?php if (!$lista && !$ev['cancelado']): ?><span class="sin">Falta confessor</span><?php endif; ?>
          <?php if ($libres && !$ev['cancelado']): ?>
            <form method="post" class="en-linea asignar">
              <?= csrf_campo() ?>
              <input type="hidden" name="accion" value="asignar">
              <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
              <input type="hidden" name="volver" value="<?= e($volverMisas) ?>">
              <select name="usuario_id" aria-label="Apuntar-hi">
                <option value="">Apuntar-hi…</option>
                <?php foreach ($libres as $x): ?>
                  <option value="<?= (int)$x['id'] ?>"><?= e($x['nombre']) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn btn-peq">Apuntar</button>
            </form>
          <?php endif; ?>
        </div>
        <details>
          <summary>Editar</summary>
          <form method="post" class="form form-rejilla">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="editar_evento">
            <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
            <input type="hidden" name="volver" value="<?= e($volverMisas) ?>">
            <label>Hora <input type="time" name="hora" value="<?= e($ev['hora']) ?>" required></label>
            <label>Títol <input name="titulo" value="<?= e($ev['titulo']) ?>" required></label>
            <label>Celebrant <input name="celebrante" value="<?= e($ev['celebrante']) ?>" placeholder="Mn. Pere"></label>
            <label>Nota <input name="nota" value="<?= e($ev['nota']) ?>"></label>
            <button class="btn">Desar</button>
          </form>
          <form method="post" class="en-linea">
            <?= csrf_campo() ?>
            <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
            <input type="hidden" name="volver" value="<?= e($volverMisas) ?>">
            <?php if ($ev['cancelado']): ?>
              <button class="btn btn-sec btn-peq" name="accion" value="restaurar_evento">Recuperar la missa</button>
            <?php else: ?>
              <button class="btn btn-peligro btn-peq" name="accion" value="cancelar_evento">Cancel·lar aquesta missa</button>
            <?php endif; ?>
            <?php if ($ev['tipo'] === 'extra'): ?>
              <button class="btn btn-peligro btn-peq" name="accion" value="borrar_evento">Esborrar</button>
            <?php endif; ?>
          </form>
        </details>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if ($semanas < 104): ?>
    <p class="mas"><a class="btn btn-sec" href="?<?= e(http_build_query(['s' => 'misas', 'semanas' => $semanas + 26])) ?>">Veure més setmanes</a></p>
  <?php endif; ?>
</section>

<?php endif; ?>
<?php pie();
