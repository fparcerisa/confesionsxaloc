<?php
declare(strict_types=1);

/**
 * Lector mínimo de .xlsx / .xlsm (sin librerías externas).
 * Devuelve [nombreHoja => [fila => [columna => valor]]] con filas y columnas desde 1.
 */
function leer_xlsx(string $ruta): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('El servidor no té l’extensió «zip» de PHP.');
    }
    $zip = new ZipArchive();
    if ($zip->open($ruta) !== true) {
        throw new RuntimeException('No s’ha pogut obrir el fitxer. És un Excel (.xlsx o .xlsm)?');
    }

    $compartidas = [];
    if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
        foreach (simplexml_load_string($xml)->si as $si) {
            $compartidas[] = texto_si($si);
        }
    }

    $rels = [];
    foreach (simplexml_load_string($zip->getFromName('xl/_rels/workbook.xml.rels'))->Relationship as $r) {
        $rels[(string)$r['Id']] = (string)$r['Target'];
    }

    $hojas = [];
    $wb = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
    foreach ($wb->sheets->sheet as $sh) {
        $rid = (string)$sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        $destino = $rels[$rid] ?? '';
        $destino = str_starts_with($destino, '/') ? ltrim($destino, '/') : 'xl/' . $destino;
        $xml = $zip->getFromName($destino);
        if ($xml === false || !str_contains($destino, 'worksheets/')) {
            continue;
        }
        $datos = [];
        foreach (simplexml_load_string($xml)->sheetData->row as $row) {
            foreach ($row->c as $c) {
                if (!preg_match('/^([A-Z]+)(\d+)$/', (string)$c['r'], $m)) {
                    continue;
                }
                $tipo = (string)$c['t'];
                $valor = match ($tipo) {
                    's'         => $compartidas[(int)$c->v] ?? '',
                    'inlineStr' => texto_si($c->is),
                    default     => isset($c->v) ? (string)$c->v : '',
                };
                if (trim($valor) !== '') {
                    $datos[(int)$m[2]][columna_num($m[1])] = trim($valor);
                }
            }
        }
        $hojas[(string)$sh['name']] = $datos;
    }
    $zip->close();
    return $hojas;
}

function texto_si(SimpleXMLElement $si): string
{
    if (isset($si->t)) {
        return (string)$si->t;
    }
    $t = '';
    foreach ($si->r as $r) {
        $t .= (string)$r->t;
    }
    return $t;
}

function columna_num(string $letras): int
{
    $n = 0;
    foreach (str_split($letras) as $l) {
        $n = $n * 26 + (ord($l) - 64);
    }
    return $n;
}

function normalizar(string $s): string
{
    return preg_replace('/\s+/', ' ', mb_strtoupper(trim($s)));
}

/**
 * Busca en el Excel mensual la fila de las misas de Xaloc y la leyenda de iniciales.
 * Devuelve ['anio', 'mes', 'fila', 'dias' => [dia => texto], 'leyenda' => [inicials => nom]].
 */
function interpretar_excel_celebrantes(array $hojas): array
{
    $mesesCat = ['GENER' => 1, 'FEBRER' => 2, 'MARÇ' => 3, 'ABRIL' => 4, 'MAIG' => 5, 'JUNY' => 6, 'JULIOL' => 7,
        'AGOST' => 8, 'SETEMBRE' => 9, 'OCTUBRE' => 10, 'NOVEMBRE' => 11, 'DESEMBRE' => 12,
        'ENERO' => 1, 'FEBRERO' => 2, 'MARZO' => 3, 'MAYO' => 5, 'JUNIO' => 6, 'JULIO' => 7,
        'AGOSTO' => 8, 'SEPTIEMBRE' => 9, 'NOVIEMBRE' => 11, 'DICIEMBRE' => 12];
    $etiqueta = normalizar((string)cfg('excel_fila', 'XALOC 8.15'));

    foreach ($hojas as $datos) {
        $filaMisas = null;
        $filaDias = null;
        $anio = $mes = null;
        $leyenda = [];
        foreach ($datos as $f => $cols) {
            $a = $cols[1] ?? '';
            if ($filaMisas === null && str_starts_with(normalizar($a), $etiqueta)) {
                $filaMisas = $f;
            }
            if ($mes === null && preg_match('/^\s*([A-ZÇÀ-Ü]+)\s*\(?\s*(\d{4})/u', normalizar($a), $m) && isset($mesesCat[$m[1]])) {
                $mes = $mesesCat[$m[1]];
                $anio = (int)$m[2];
                $filaDias = $f;
            }
            if (preg_match('/^([A-Za-z]{1,4})\s*[:.]\s*(\S.*)$/u', $a, $m)) {
                $leyenda[mb_strtoupper($m[1])] = trim($m[2]);
            }
        }
        if ($filaMisas === null || $filaDias === null) {
            continue;
        }
        $dias = [];
        foreach ($datos[$filaDias] as $col => $v) {
            if ($col > 1 && ctype_digit($v) && (int)$v >= 1 && (int)$v <= 31 && isset($datos[$filaMisas][$col])) {
                $dias[(int)$v] = $datos[$filaMisas][$col];
            }
        }
        return ['anio' => $anio, 'mes' => $mes, 'fila' => $datos[$filaMisas][1], 'dias' => $dias, 'leyenda' => $leyenda];
    }
    throw new RuntimeException('No he trobat la fila «' . cfg('excel_fila', 'XALOC 8.15') . '…» ni el mes (p. ex. «DESEMBRE (2026)») a l’Excel.');
}

/** "MB/JA" → "Magí Ballart / Jose Ramón Alba" (si unes inicials no surten a la llegenda, es deixen tal qual). */
function nombres_desde_iniciales(string $codigo, array $leyenda): string
{
    $partes = preg_split('/\s*[\/,+]\s*/', trim($codigo));
    return implode(' / ', array_map(fn($p) => $leyenda[mb_strtoupper($p)] ?? $p, array_filter($partes, 'strlen')));
}
