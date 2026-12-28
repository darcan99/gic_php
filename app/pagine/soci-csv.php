<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/soci-csv.php
 *  Descrizione ..: L'elenco dei soci in CSV, con gli stessi filtri della
 *                  pagina e le stesse colonne dell'originale. I dati
 *                  riservati entrano solo se scarica un amministratore:
 *                  li decide Soci::elenco(), non questa pagina.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.3.0  2026-12-16  D.Candela  Prima stesura.
 *  0.15.0 2026-12-17  D.Candela  Codice socio; per gli admin anche nascita, codice fiscale e residenza.
 *  0.39.0 2026-12-28  D.Candela  Scadenza del certificato medico, per gli admin.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$filtri = [
    'testo' => is_string($_GET['testo'] ?? null) ? $_GET['testo'] : '',
    'stato' => is_string($_GET['stato'] ?? null) && isset(Soci::STATI[$_GET['stato']]) ? $_GET['stato'] : 'attivi',
    'anno'  => is_string($_GET['anno'] ?? null) ? $_GET['anno'] : '',
    'certificato' => is_string($_GET['certificato'] ?? null) && isset(Soci::CERTIFICATO[$_GET['certificato']]) ? $_GET['certificato'] : '',
];
$soci = Soci::elenco($filtri);
$admin = Permessi::isAdmin();

$intestazioni = ['Codice socio', 'Cognome', 'Nome', 'Anno di associazione', 'Attivo'];
if ($admin) {
    array_push($intestazioni, 'Email', 'Telefono', 'Data di nascita', 'Codice fiscale', 'Comune', 'Provincia', 'Certificato medico fino al');
}
$righe = [];
foreach ($soci as $s) {
    $r = [$s['codice_socio'], $s['cognome'], $s['nome'], $s['anno_di_associazione'], (bool) $s['attivo']];
    if ($admin) {
        array_push($r, $s['email'], $s['numero_telefono'], Csv::data($s['data_di_nascita']), $s['codice_fiscale'], $s['comune'], $s['provincia'], Csv::data($s['certificato']));
    }
    $righe[] = $r;
}
Csv::invia('soci', $intestazioni, $righe);
