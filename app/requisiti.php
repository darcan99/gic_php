<?php
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/requisiti.php
 *  Descrizione ..: Che cosa serve a GIC-PHP sul server, e se c'è. Scritto con
 *                  la sintassi di PHP 5.4: deve poter dire «PHP è troppo
 *                  vecchio» proprio dove il resto non si apre.
 *  Versione .....: 0.35.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.35.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */

/**
 * Ogni voce: nome, ok, indispensabile, nota (che cosa fare, o a che serve).
 * Le note sono testo semplice: chi le mostra le protegge.
 */
function gicRequisiti($radice)
{
    $voci = array(
        array('nome' => 'PHP 8.1 o più recente', 'ok' => PHP_VERSION_ID >= 80100, 'indispensabile' => true,
              'nota' => 'Qui c\'è PHP ' . PHP_VERSION . '. La versione si sceglie di solito dal pannello dell\'hosting.'),
        array('nome' => 'Cartella del sito scrivibile', 'ok' => is_writable($radice), 'indispensabile' => true,
              'nota' => 'Ci vanno config.php e la cartella dati/ con i documenti.'),
    );
    if (is_dir($radice . '/dati')) {
        $voci[] = array('nome' => 'Cartella dati/ scrivibile', 'ok' => is_writable($radice . '/dati'), 'indispensabile' => true,
                        'nota' => 'Documenti, foto e loghi.');
    }
    $estensioni = array(
        'pdo_mysql' => array(true, 'Per parlare con il database.'),
        'mbstring'  => array(true, 'Per i testi con gli accenti.'),
        'fileinfo'  => array(true, 'Per controllare i file caricati.'),
        'openssl'   => array(false, 'Per la posta cifrata e la cifratura dei backup.'),
        'zip'       => array(false, 'Per il backup completo e per scaricare l\'archivio in zip.'),
        'gd'        => array(false, 'Per le foto dei soci.'),
        'curl'      => array(false, 'Per lo specchio su Google Drive.'),
    );
    foreach ($estensioni as $nome => $e) {
        $voci[] = array('nome' => 'Estensione ' . $nome, 'ok' => extension_loaded($nome), 'indispensabile' => $e[0], 'nota' => $e[1]);
    }
    return $voci;
}

/** Solo le voci che impediscono l'installazione. */
function gicRequisitiMancanti($voci)
{
    $mancanti = array();
    foreach ($voci as $v) {
        if (!$v['ok'] && $v['indispensabile']) {
            $mancanti[] = $v;
        }
    }
    return $mancanti;
}
