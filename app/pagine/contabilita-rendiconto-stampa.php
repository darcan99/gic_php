<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/contabilita-rendiconto-stampa.php
 *  Descrizione ..: Il Modello D da stampare o salvare in PDF (A4 verticale).
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Modello comune delle stampe.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$annoScelto = Contabilita::filtri($_GET)['anno'];
$md = Contabilita::modelloD($annoScelto);
$collegamenti = false;
Stampa::apri("Rendiconto per cassa $annoScelto", ['sotto' => ["Esercizio dal 1° gennaio al 31 dicembre $annoScelto · Modello D"],
    'torna' => 'index.php?p=contabilita-rendiconto&anno=' . $annoScelto, 'indietro' => 'Torna al rendiconto']);
require GIC_ROOT . '/app/view/modello-d.php';
echo Stampa::firme(['Il Presidente' => Stampa::inCarica('Presidente'), 'Il Tesoriere' => Stampa::inCarica('Tesoriere')]);
Stampa::chiudi();
