<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/associazione-stampa.php
 *  Descrizione ..: Dati associativi da stampare: ente, organi, affiliazioni, quote.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.39.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$anno = (int) date('Y');
$d = Associazione::dati();
Stampa::apri('Dati dell\'associazione', ['torna' => 'index.php?p=associazione', 'indietro' => 'Torna ai dati associativi']);
echo Stampa::campi(['Denominazione' => Stampa::ente()['denominazione'], 'Codice fiscale' => $d['codice_fiscale'], 'Partita IVA' => $d['partita_iva'], 'Sede' => $d['sede'], 'Iscrizione al RUNTS' => $d['iscrizione_runts'],
    'Costituita il' => $d['data_costituzione'] !== null ? Viste::data($d['data_costituzione']) : '', 'Email' => $d['email'], 'PEC' => $d['pec'], 'Telefono' => $d['telefono'], 'Sito' => $d['sito'],
    'IBAN' => trim(chunk_split((string) $d['iban'], 4, ' '))], 'dati');
$organi = [];
foreach (Organi::inCarica() as $nome => $cariche) {
    foreach ($cariche as $c) {
        $organi[] = [$nome, $c['ruolo'], $c['nome_socio']];
    }
}
if ($organi !== []) {
    echo '<h2>Organi sociali in carica</h2>', Stampa::tabella(['Organo' => '', 'Carica' => '', 'Nome' => ''], $organi);
}
$affiliazioni = Associazione::affiliazioni($anno);
if ($affiliazioni !== []) {
    echo '<h2>Affiliazioni</h2>', Stampa::tabella(['Ente' => '', 'Stato' => '', 'Numero' => '', 'Costo annuale (€)' => 'num'], array_map(static fn(array $a): array => [$a['sigla'] . ' — ' . $a['nome'],
        Associazione::STATI[$a['stato']] . ($a['dal_anno'] !== null ? ' dal ' . (int) $a['dal_anno'] : ''), $a['codice'], $a['costo'] !== null ? Contabilita::euro($a['costo']) : ''], $affiliazioni));
}
echo '<h2>Categorie di socio e quote annuali</h2>', Stampa::tabella(['Categoria' => '', 'Quota (€)' => 'num'], array_map(static fn(array $t): array => [$t['nome'],
    $t['quota'] === null ? 'da stabilire' : ((float) $t['quota'] === 0.0 ? 'non dovuta' : Contabilita::euro($t['quota']))], Associazione::tipologie()));
Stampa::chiudi();
