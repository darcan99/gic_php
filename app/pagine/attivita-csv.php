<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/attivita-csv.php
 *  Descrizione ..: Esporta le attività filtrate, con le colonne dell'originale.
 *  Versione .....: 0.6.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$filtri = [];
foreach (['testo', 'anno', 'tipo'] as $k) {
    $filtri[$k] = is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
}
$righe = [];
foreach (Attivita::elenco($filtri) as $r) {
    $righe[] = [$r['label_attivita'], Csv::data($r['data_attivita']), $r['tipo_attivita'], $r['topos_attivita'], $r['descrizione_attivita'],
                $r['label_socio'], $r['organizzatore'], $r['partecipanti'], $r['note'], $r['link_allegati']];
}
Csv::invia('attivita', ['Attività', 'Data', 'Tipo', 'Luogo', 'Descrizione', 'Compilatore', 'Organizzatore', 'Partecipanti', 'Note', 'Link ad allegati'], $righe);
