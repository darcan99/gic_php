<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/progetti-csv.php
 *  Descrizione ..: Esporta i progetti filtrati (?p=progetti-csv&…) oppure,
 *                  con ?uscite=ID, le uscite di un progetto. Colonne come
 *                  nell'originale.
 *  Versione .....: 0.6.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$uscite = is_string($_GET['uscite'] ?? null) ? $_GET['uscite'] : '';
if ($uscite !== '') {
    $righe = [];
    foreach (Progetti::uscite($uscite) as $u) {
        $righe[] = [Csv::data($u['data_uscita']), $u['tipo_uscita'], $u['topos_uscita'], $u['descrizione_uscita'], $u['label_socio'],
                    $u['organizzatore'], $u['partecipanti'], $u['note'], $u['link_allegati']];
    }
    Csv::invia('uscite', ['Data', 'Tipo', 'Luogo', 'Descrizione', 'Compilatore', 'Organizzatore', 'Partecipanti', 'Note', 'Link ad allegati'], $righe);
    return;
}

$filtri = [];
foreach (['testo', 'anno', 'tipo', 'stato'] as $k) {
    $filtri[$k] = is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
}
if (!isset(Progetti::STATI[$filtri['stato']])) {
    $filtri['stato'] = 'aperti';
}
$righe = [];
foreach (Progetti::elenco($filtri) as $r) {
    $righe[] = [$r['label_progetto'], $r['descrizione_progetto'], $r['label_socio'], $r['organizzatore'], $r['partecipanti'],
                Csv::data($r['data_inizio_progetto']), Csv::data($r['data_fine_progetto']), $r['chiuso'] ? 'Sì' : 'No'];
}
Csv::invia('progetti', ['Progetto', 'Titolo', 'Compilatore', 'Referente', 'Partecipanti', 'Inizio', 'Fine', 'Chiuso'], $righe);
