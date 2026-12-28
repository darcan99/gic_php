<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/magazzino-stampa.php
 *  Descrizione ..: «Stampa giacenza»: tutti gli articoli con la quantità in
 *                  giacenza, impaginati per A4 orizzontale.
 *
 *                  L'originale generava il PDF nel browser con jsPDF. Qui
 *                  è una pagina da stampare: il browser la salva in PDF da
 *                  sé («Stampa → Salva come PDF»), senza librerie da
 *                  installare sul server. Stesse colonne e stesso ordine.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.5.0  2026-12-16  D.Candela  Logo del gruppo nell'intestazione.
 *  0.39.0 2026-12-28  D.Candela  Modello comune delle stampe.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$articoli = Magazzino::articoli(['ordine' => 'label_articolo']);
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$pezzi = array_sum(array_column($articoli, 'giacenza'));
Stampa::apri('Giacenza del materiale', ['sotto' => ['Situazione al ' . date('d/m/Y') . ' · ' . count($articoli) . ' articoli'], 'torna' => 'index.php?p=magazzino', 'indietro' => 'Torna al magazzino']);
echo Stampa::tabella(['Codice' => 'stretta', 'Articolo' => '', 'Marca' => '', 'Modello' => '', 'In giacenza' => 'num'],
    array_map(static fn(array $a): array => [$a['codice_articolo'], $a['label_articolo'], $a['marca'], $a['modello'], (int) $a['giacenza']], $articoli),
    ['vuoto' => 'Il magazzino è vuoto.', 'totale' => ['', 'Totale pezzi', '', '', $pezzi]]);
Stampa::chiudi();
