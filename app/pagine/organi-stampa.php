<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/organi-stampa.php
 *  Descrizione ..: Organi sociali da stampare: chi è in carica, o lo storico.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.39.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

if (($_GET['cosa'] ?? '') === 'storico') {
    $organo = max(0, (int) ($_GET['organo'] ?? 0));
    $nome = $organo > 0 ? (Organi::organo($organo)['nome'] ?? '') : '';
    Stampa::apri('Storico delle cariche sociali', ['sotto' => [$nome], 'torna' => 'index.php?p=organi' . ($organo > 0 ? '&organo=' . $organo : ''), 'indietro' => 'Torna agli organi']);
    echo Stampa::tabella(['Organo' => '', 'Carica' => '', 'Nome' => '', 'Dal' => 'stretta', 'Al' => 'stretta', 'Note' => ''], array_map(static fn(array $c): array => [
        $c['organo'], $c['ruolo'], $c['nome_socio'], Viste::data($c['dal']), $c['al'] !== null ? Viste::data($c['al']) : 'in carica', $c['note']], Organi::storico($organo)),
        ['gic' => 'storico', 'vuoto' => 'Nessuna carica registrata.']);
    Stampa::chiudi();
    return;
}
$inCarica = Organi::inCarica();
Stampa::apri('Organi sociali in carica', ['sotto' => ['Composizione al ' . date('d/m/Y')], 'torna' => 'index.php?p=organi', 'indietro' => 'Torna agli organi']);
if ($inCarica === []) {
    echo '<p class="vuoto">Nessuna carica registrata.</p>';
}
foreach ($inCarica as $nome => $cariche) {
    echo '<section class="unito" data-gic="organo"><h2>' . Viste::esc($nome) . '</h2>', Stampa::tabella(['Carica' => 'meta', 'Nome' => '', 'In carica dal' => 'stretta', 'Fino al' => 'stretta'],
        array_map(static fn(array $c): array => [$c['ruolo'], $c['nome_socio'], Viste::data($c['dal']), $c['al'] !== null ? Viste::data($c['al']) : '—'], $cariche)), '</section>';
}
echo Stampa::firme(['Il Presidente' => Stampa::inCarica('Presidente')], true);
Stampa::chiudi();
