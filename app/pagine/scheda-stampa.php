<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/scheda-stampa.php
 *  Descrizione ..: Relazione di un'attività, un'uscita o un progetto, da stampare.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.39.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$tipo = in_array($_GET['cosa'] ?? '', ['uscita', 'progetto'], true) ? $_GET['cosa'] : 'attivita';
$v = ['attivita' => [Attivita::class, 'scheda'], 'uscita' => [Progetti::class, 'uscita'], 'progetto' => [Progetti::class, 'scheda']][$tipo]($id);
if ($v === null) {
    http_response_code(404);
    echo 'Scheda non trovata.';
    return;
}
$partecipanti = static function (string $tipo, string $id): string {
    return implode('; ', array_map(static fn(array $p): string => $p['nome'] . ($p['ospite'] ? ' (ospite)' : ''), Partecipanti::leggi($tipo, $id)));
};
$materiale = static function (string $tipo, string $id): string {
    $righe = Movimentazione::riepilogo($tipo, $id);
    return $righe === [] ? '' : '<h2>Materiale</h2>' . Stampa::tabella(['Articolo' => '', 'Consegnati' => 'num', 'Riconsegnati' => 'num', 'Ancora fuori' => 'num'],
        array_map(static fn(array $m): array => [$m['label_articolo'] ?: $m['codice_articolo'], (int) $m['consegnati'], (int) $m['riconsegnati'], (int) $m['in_giro']], $righe));
};
if ($tipo === 'progetto') {
    Stampa::apri('Progetto', ['sotto' => [$v['descrizione_progetto'], $v['chiuso'] ? 'chiuso' : 'aperto'], 'torna' => 'index.php?p=progetto&id=' . rawurlencode($id), 'indietro' => 'Torna al progetto']);
    echo Stampa::campi(['Tipo' => $v['tipo_progetto'], 'Luogo' => $v['topos_progetto'], 'Inizio' => Csv::data($v['data_inizio_progetto']), 'Fine' => Csv::data($v['data_fine_progetto']), 'Referente' => $v['organizzatore'],
        'Partecipanti' => $partecipanti('progetto', $id), 'Note' => $v['note'], 'Compilato da' => $v['label_socio']], 'scheda');
    // In una relazione si legge dall'inizio alla fine.
    $uscite = array_reverse(Progetti::uscite($id));
    echo '<h2>Uscite (' . count($uscite) . ')</h2>', Stampa::tabella(['Data' => 'stretta', 'Tipo e luogo' => '', 'Descrizione' => 'meta', 'Partecipanti' => ''], array_map(static fn(array $u): array => [
        Csv::data($u['data_uscita']), implode("\n", array_filter([$u['tipo_uscita'], $u['topos_uscita']])), $u['descrizione_uscita'], $u['partecipanti']], $uscite), ['gic' => 'uscite', 'vuoto' => 'Nessuna uscita registrata.']);
    echo $materiale('progetto', $id);
} else {
    $padre = $tipo === 'uscita' ? Progetti::scheda((string) $v['progetto_padre']) : null;
    Stampa::apri($tipo === 'uscita' ? 'Relazione dell\'uscita' : 'Relazione dell\'attività', ['sotto' => [implode(' · ', array_filter([$v["topos_$tipo"] ?: $v["tipo_$tipo"], Csv::data($v["data_$tipo"])])),
        $padre !== null ? 'Progetto: ' . $padre['descrizione_progetto'] : ''], 'torna' => ($tipo === 'uscita' ? 'index.php?p=uscita&id=' : 'index.php?p=attivita-scheda&id=') . rawurlencode($id), 'indietro' => 'Torna alla scheda']);
    echo Stampa::campi(['Tipo' => $v["tipo_$tipo"], 'Data' => Csv::data($v["data_$tipo"]), 'Luogo' => $v["topos_$tipo"], 'Organizzatore' => $v['organizzatore'], 'Partecipanti' => $partecipanti($tipo, $id),
        'Descrizione' => $v["descrizione_$tipo"], 'Note' => $v['note'], 'Allegati' => $v['link_allegati'], 'Compilata da' => $v['label_socio']], 'scheda');
    echo $tipo === 'attivita' ? $materiale('attivita', $id) : '';
}
Stampa::chiudi();
