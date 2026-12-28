<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/soci-libro.php
 *  Descrizione ..: Libro degli associati, da stampare e firmare (solo admin).
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.39.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$stato = isset(Soci::STATI[$_GET['stato'] ?? '']) ? $_GET['stato'] : 'tutti';
$soci = Soci::libro($stato);
$attivi = count(array_filter($soci, static fn(array $s): bool => (bool) $s['attivo']));
Stampa::apri('Libro degli associati', ['largo' => true, 'sotto' => ['Situazione al ' . date('d/m/Y') . ' · ' . $attivi . ' soci attivi' . (count($soci) > $attivi ? ' e ' . (count($soci) - $attivi) . (count($soci) - $attivi === 1 ? ' cessato' : ' cessati') : '')],
    'torna' => 'index.php?p=soci', 'indietro' => 'Torna ai soci',
    'avvisi' => '<p>Mostra: ' . implode(' · ', array_map(static fn(string $k, string $t): string => $k === $stato ? "<b>$t</b>" : '<a href="index.php?p=soci-libro&amp;stato=' . $k . "\">$t</a>", array_keys(Soci::STATI), Soci::STATI)) . '</p>']);
echo Stampa::tabella(['N.' => 'stretta', 'Cognome e nome' => '', 'Nascita' => '', 'Codice fiscale' => 'cf', 'Residenza' => '', 'Categoria' => '', 'Ammesso' => 'centro', 'Cessato' => 'centro'],
    array_map(static fn(array $s): array => [$s['codice_socio'], $s['cognome'] . ' ' . $s['nome'], Soci::nascita($s), $s['codice_fiscale'], Soci::residenza($s), $s['tipologia'],
        // Chi è uscito e rientrato: si vedono tutti i periodi.
        (int) $s['n_periodi'] > 1 ? ['html' => Viste::esc($s['ammesso']) . '<div class="piccolo">' . Viste::esc($s['periodi']) . '</div>'] : $s['ammesso'], $s['cessato'] ?? ($s['attivo'] ? '' : 'sì')], $soci),
    ['gic' => 'libro-soci', 'vuoto' => 'Nessun socio.']);
echo Stampa::firme(['Il Segretario' => Stampa::inCarica('Segretario'), 'Il Presidente' => Stampa::inCarica('Presidente')], true);
Stampa::chiudi();
