<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/socio-csv.php
 *  Descrizione ..: CSV di attività e uscite di progetto di un socio, con
 *                  gli stessi filtri (anno, voce) della sua scheda. Lo apre
 *                  chi può aprire la scheda.
 *  Versione .....: 0.25.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.25.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;
$socio = Soci::scheda($id);
if ($socio === null) {
    throw new AuthEccezione('Socio non trovato.');
}
$anno = is_string($_GET['anno'] ?? null) && preg_match('/^\d{4}$/', $_GET['anno']) ? $_GET['anno'] : '';
$origine = is_string($_GET['origine'] ?? null) && in_array($_GET['origine'], ['Attività', 'Uscita di progetto'], true) ? $_GET['origine'] : '';
$righe = [];
foreach (Soci::storico(Soci::partecipazioni($id), $anno, $origine) as $p) {
    $righe[] = [$socio['label_socio'], Csv::data($p['data']), $p['origine'], $p['tipo'], $p['luogo'], $p['progetto'], $p['ruolo']];
}
Csv::invia('socio-attivita', ['Socio', 'Data', 'Voce', 'Tipo', 'Luogo', 'Progetto', 'Ruolo'], $righe);
