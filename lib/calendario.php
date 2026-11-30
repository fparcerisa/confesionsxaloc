<?php
declare(strict_types=1);

/** Domingo de Pascua (calendario gregoriano, algoritmo de Meeus/Butcher). */
function pascua(int $y): DateTimeImmutable
{
    $a = $y % 19;
    $b = intdiv($y, 100);
    $c = $y % 100;
    $d = intdiv($b, 4);
    $e = $b % 4;
    $f = intdiv($b + 8, 25);
    $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4);
    $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $mes = intdiv($h + $l - 7 * $m + 114, 31);
    $dia = (($h + $l - 7 * $m + 114) % 31) + 1;
    return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $mes, $dia));
}

/** Nombre litúrgico de algunos domingos señalados (o null si es un domingo "normal"). */
function nombre_domingo(DateTimeImmutable $d): ?string
{
    $y = (int)$d->format('Y');
    $p = pascua($y);
    $dias = (int)$p->diff($d)->format('%r%a');
    $moviles = [
        -7 => 'Diumenge de Rams',
        0  => 'Diumenge de Pasqua de Resurrecció',
        7  => 'Diumenge de la Divina Misericòrdia',
        42 => 'Ascensió del Senyor',
        49 => 'Pentecosta',
        56 => 'Santíssima Trinitat',
        63 => 'Corpus Christi',
    ];
    if (isset($moviles[$dias])) {
        return $moviles[$dias];
    }

    // Adviento: el IV domingo es el último domingo antes de Navidad
    $navidad = new DateTimeImmutable("$y-12-25");
    $adv4 = $navidad->modify('-1 day');
    while ($adv4->format('w') !== '0') {
        $adv4 = $adv4->modify('-1 day');
    }
    $semanas = intdiv((int)$d->diff($adv4)->format('%r%a'), 7);
    $resto = ((int)$d->diff($adv4)->format('%r%a')) % 7;
    if ($resto === 0 && $semanas >= 0 && $semanas <= 3) {
        return ['IV', 'III', 'II', 'I'][$semanas] . ' Diumenge d’Advent';
    }
    if ($resto === 0 && $semanas === 4) {
        return 'Jesucrist, Rei de l’Univers';
    }
    return null;
}

/** Fiestas de precepto de un año: ['Y-m-d' => nombre]. */
function fiestas_del_anio(int $y): array
{
    $r = [];
    foreach (cfg('fiestas_fijas', []) as $md => $nombre) {
        $f = "$y-$md";
        if (fecha_valida($f)) {
            $r[$f] = $nombre;
        }
    }
    $p = pascua($y);
    foreach (cfg('fiestas_moviles', []) as $dias => $nombre) {
        $r[$p->modify(($dias >= 0 ? '+' : '') . (int)$dias . ' days')->format('Y-m-d')] = $nombre;
    }
    return $r;
}

/**
 * Crea (si faltan) las misas de los domingos y fiestas de los próximos meses.
 * Nunca duplica ni resucita misas canceladas: cada fecha automática se crea una sola vez.
 */
function generar_eventos(bool $forzar = false, ?string $hastaFecha = null): int
{
    $pdo = db();
    $hoy = new DateTimeImmutable('today');
    if (!$forzar) {
        $st = $pdo->query("SELECT valor FROM meta WHERE clave = 'generado'");
        if ($st->fetchColumn() === $hoy->format('Y-m-d')) {
            return 0;
        }
    }

    $hasta = $hoy->modify('+' . max(1, (int)cfg('meses_a_generar', 6)) . ' months');
    if ($hastaFecha !== null && $hastaFecha > $hasta->format('Y-m-d')) {
        $hasta = new DateTimeImmutable($hastaFecha); // p. ej. para cancelar un periodo lejano
    }
    $hora = cfg('hora_misa', '12:30');
    $fiestas = [];
    for ($y = (int)$hoy->format('Y'); $y <= (int)$hasta->format('Y'); $y++) {
        $fiestas += fiestas_del_anio($y);
    }

    $ins = $pdo->prepare('INSERT OR IGNORE INTO eventos (fecha, hora, titulo, tipo, auto_fecha) VALUES (?, ?, ?, ?, ?)');
    $creados = 0;
    $pdo->beginTransaction();
    for ($d = $hoy; $d <= $hasta; $d = $d->modify('+1 day')) {
        $f = $d->format('Y-m-d');
        $esDomingo = $d->format('w') === '0';
        if (isset($fiestas[$f])) {
            $ins->execute([$f, $hora, $fiestas[$f], 'fiesta', $f]);
        } elseif ($esDomingo) {
            $ins->execute([$f, $hora, nombre_domingo($d) ?? 'Diumenge', 'domingo', $f]);
        } else {
            continue;
        }
        $creados += $ins->rowCount();
    }
    // Misas especiales (p. ej. Misa del Gallo): clave propia para no chocar con la del día
    foreach (cfg('misas_especiales', []) as $md => [$titulo, $horaEsp]) {
        for ($y = (int)$hoy->format('Y'); $y <= (int)$hasta->format('Y'); $y++) {
            $f = "$y-$md";
            if (fecha_valida($f) && $f >= $hoy->format('Y-m-d') && $f <= $hasta->format('Y-m-d')) {
                $ins->execute([$f, $horaEsp, $titulo, 'especial', "$f|especial"]);
                $creados += $ins->rowCount();
            }
        }
    }
    $pdo->prepare("INSERT OR REPLACE INTO meta (clave, valor) VALUES ('generado', ?)")->execute([$hoy->format('Y-m-d')]);
    $pdo->commit();
    return $creados;
}

// ---------- Fechas en castellano ----------
const DIAS_SEMANA = ['diumenge', 'dilluns', 'dimarts', 'dimecres', 'dijous', 'divendres', 'dissabte'];
const DIAS_CORTOS = ['dg', 'dl', 'dt', 'dc', 'dj', 'dv', 'ds'];
const MESES = ['', 'gener', 'febrer', 'març', 'abril', 'maig', 'juny', 'juliol', 'agost', 'setembre', 'octubre', 'novembre', 'desembre'];
const MESES_CORTOS = ['', 'gen', 'febr', 'març', 'abr', 'maig', 'juny', 'jul', 'ag', 'set', 'oct', 'nov', 'des'];

/** "de gener", "d’abril", "d’agost", "d’octubre" */
function de_mes(int $n): string
{
    $m = MESES[$n];
    return (in_array($m[0], ['a', 'o'], true) ? 'd’' : 'de ') . $m;
}

function fecha_larga(string $ymd): string
{
    $d = new DateTimeImmutable($ymd);
    return ucfirst(DIAS_SEMANA[(int)$d->format('w')]) . ', ' . (int)$d->format('j') . ' ' . de_mes((int)$d->format('n'));
}

function mes_anio(string $ymd): string
{
    $d = new DateTimeImmutable($ymd);
    return ucfirst(MESES[(int)$d->format('n')]) . ' ' . $d->format('Y');
}

function dias_hasta(string $ymd): int
{
    return (int)(new DateTimeImmutable('today'))->diff(new DateTimeImmutable($ymd))->format('%r%a');
}

function cuando(string $ymd): string
{
    $n = dias_hasta($ymd);
    return match (true) {
        $n === 0 => 'Avui',
        $n === 1 => 'Demà',
        $n < 7   => "D’aquí a $n dies",
        default  => 'D’aquí a ' . intdiv($n, 7) . ($n < 14 ? ' setmana' : ' setmanes'),
    };
}
