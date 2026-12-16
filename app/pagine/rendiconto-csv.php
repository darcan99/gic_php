<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/rendiconto-csv.php
 *  Descrizione ..: I CSV del rendiconto (?sezione=mese|tipo|progetto|
 *                  presenze|elenco|giro), con le colonne e i nomi di file
 *                  dell'originale. Ogni CSV esporta quello che la sua tabella
 *                  mostra a schermo, quindi i conteggi per mese ignorano il
 *                  filtro dei mesi, come nell'originale.
 *  Versione .....: 0.7.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.7.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$f = Rendiconto::filtri($_GET);
$sezione = is_string($_GET['sezione'] ?? null) ? $_GET['sezione'] : '';
$anno = $f['anno'];

switch ($sezione) {
    case 'giro':
        $solo = in_array($_GET['giro'] ?? '', ['progetti', 'attivita'], true) ? $_GET['giro'] : 'tutti';
        $righe = array_map(static fn(array $m): array => [$m['tipo'] === 'attivita' ? 'Attività' : 'Progetto', $m['destinazione'], $m['articolo'],
                                                          $m['codice'], $m['pezzi'], $m['presso']], Rendiconto::materialeInGiro($solo));
        Csv::invia('materiale_in_giro', ['Tipo', 'Destinazione', 'Articolo', 'Codice', 'Pezzi in giro', 'In carico a'], $righe);
        return;
    case 'mese':
        $righe = array_map(static fn(array $m): array => [$m['mese'], $m['attivita'], $m['uscite'], $m['totale']],
            Rendiconto::perMese(Rendiconto::filtra(Rendiconto::righe($anno), $f, ['mesi'])));
        Csv::invia("rendiconto_mese_$anno", ['Mese', 'Attività singole', 'Uscite di progetto', 'Totale'], $righe);
        return;
    case 'tipo':
        $righe = array_map(static fn(array $t): array => [$t['tipo'], $t['attivita'], $t['uscite'], $t['totale']],
            Rendiconto::perTipo(Rendiconto::filtra(Rendiconto::righe($anno), $f, ['tipo'])));
        Csv::invia("rendiconto_tipo_$anno", ['Tipo', 'Attività singole', 'Uscite di progetto', 'Totale'], $righe);
        return;
    case 'progetto':
        $righe = array_map(static fn(array $p): array => [$p['progetto'], $p['uscite']],
            Rendiconto::perProgetto(Rendiconto::filtra(Rendiconto::righe($anno), $f, ['progetti'])));
        Csv::invia("rendiconto_progetto_$anno", ['Progetto', 'Uscite nel periodo'], $righe);
        return;
    case 'presenze':
        $righe = array_map(static fn(array $p): array => [$p['partecipante'], $p['socio'] ? 'Socio' : 'Ospite', $p['totale'], $p['attivita'], $p['uscite']],
            Rendiconto::presenze(Rendiconto::filtra(Rendiconto::righe($anno), $f)));
        Csv::invia("rendiconto_presenze_$anno", ['Partecipante', 'Socio / ospite', 'Partecipazioni totali', 'In attività singole', 'In uscite di progetto'], $righe);
        return;
    case 'elenco':
        $righe = [];
        foreach (Rendiconto::filtra(Rendiconto::righe($anno), $f) as $r) {
            $nomi = array_column($r['partecipanti'], 'nome');
            $righe[] = [Csv::data($r['data']), $r['origine'], $r['tipo'], $r['luogo'], $r['progetto'], $r['descrizione'], $r['organizzatore'],
                        count($nomi), implode('; ', $nomi)];
        }
        Csv::invia("rendiconto_elenco_$anno", ['Data', 'Origine', 'Tipo', 'Luogo', 'Progetto', 'Descrizione', 'Organizzatore', 'N. partecipanti', 'Partecipanti'], $righe);
        return;
}
http_response_code(404);
echo 'Sezione del rendiconto sconosciuta.';
