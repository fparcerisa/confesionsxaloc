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

    // Adreça pública de l’aplicació (surt als correus). Exemple: 'https://confessions.xaloc.org'
    'url_app' => '',

    /*
     * Correus de recordatori (el dia abans de cada missa a qui hi està apuntat).
     *   metode: 'mail' fa servir la funció mail() del servidor (funciona a la majoria d’allotjaments);
     *           'smtp' envia a través d’un compte de correu (Gmail, Office 365, el del domini…);
     *           'cap' desactiva els correus.
     * Per a Gmail cal una «contrasenya d’aplicació»: smtp.gmail.com, port 587, seguretat 'tls'.
     */
    'correu' => [
        'metode'           => 'mail',
        'remitent'         => 'no-reply@exemple.org',
        'nom_remitent'     => 'Confessions Xaloc',
        'smtp_host'        => '',
        'smtp_port'        => 587,
        'smtp_seguretat'   => 'tls',   // 'tls' (port 587), 'ssl' (port 465) o 'cap'
        'smtp_usuari'      => '',
        'smtp_contrasenya' => '',
    ],

    // Clau per poder llançar els recordatoris des d’una adreça web
    // (recordatoris.php?clau=...), per als servidors sense cron. Buida = desactivat.
    'clau_cron' => '',

    // Excel mensual de celebrants: text amb què comença la fila de les misses del col·legi
    'excel_fila' => 'XALOC 8.15',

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
