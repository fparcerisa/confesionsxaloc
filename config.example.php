<?php
/*
 * Configuració de l’aplicació de confessions del Col·legi Xaloc.
 *
 * Copia aquest fitxer com a "config.php" i canvia el que calgui.
 * (Si no existeix config.php, l’aplicació fa servir aquest fitxer tal com és.)
 */

return [
    // Nom que surt a dalt de la pàgina
    'nombre' => 'Confessions · Col·legi Xaloc',

    // Lloc (surt sota el títol)
    'lugar' => 'Capella del Col·legi Xaloc',

    'zona_horaria' => 'Europe/Madrid',

    // Hora de la missa que es posa per defecte a cada diumenge i festa.
    // Després es pot canviar missa a missa des d’Administració.
    'hora_misa' => '12:30',

    // Quants mesos endavant es creen automàticament les misses
    'meses_a_generar' => 6,

    // Màxim de sacerdots per missa (0 = sense límit)
    'max_por_misa' => 0,

    // Es pot veure la llista de properes misses sense entrar amb usuari?
    'ver_sin_login' => true,

    // Fitxer de la base de dades (es crea sol). La carpeta ha de tenir permís d’escriptura.
    'db' => __DIR__ . '/data/confesiones.sqlite',

    /*
     * Festes de precepte amb data fixa (mes-dia => nom).
     * A Espanya l’Ascensió i el Corpus se celebren en diumenge, així que ja
     * surten com a diumenges. Reviseu aquesta llista amb el calendari de
     * l’Arquebisbat de Barcelona i afegiu-hi o traieu-ne el que calgui.
     */
    'fiestas_fijas' => [
        '01-01' => 'Santa Maria, Mare de Déu',
        '01-06' => 'Epifania del Senyor',
        '08-15' => 'Assumpció de la Mare de Déu',
        '11-01' => 'Tots Sants',
        '12-08' => 'Immaculada Concepció',
        '12-25' => 'Nadal del Senyor',
        // '03-19' => 'Sant Josep',
        // '07-25' => 'Sant Jaume Apòstol',
    ],

    /*
     * Festes que depenen de la Pasqua, per si alguna cau entre setmana
     * (dies després del Diumenge de Pasqua => nom). Exemple:
     *   39 => 'Ascensió del Senyor (dijous)',
     */
    'fiestas_moviles' => [
    ],

    /*
     * Misses especials que es repeteixen cada any el mateix dia i a una altra
     * hora (mes-dia => [títol, hora]). S’afegeixen a la missa normal d’aquell
     * dia, si n’hi ha.
     */
    'misas_especiales' => [
        '12-24' => ['Missa del Gall (Nit de Nadal)', '18:30'],
    ],
];
