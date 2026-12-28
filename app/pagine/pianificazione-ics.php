<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/pianificazione-ics.php
 *  Descrizione ..: L'uscita pianificata come file per il calendario (.ics).
 *  Versione .....: 0.36.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.36.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$v = Pianificazione::scheda(is_string($_GET['id'] ?? null) ? $_GET['id'] : '');
if ($v === null || $v['data_inizio'] === null) {
    http_response_code(404);
    echo 'Uscita non trovata, o ancora senza data.';
    return;
}
header('Content-Type: text/calendar; charset=UTF-8; method=PUBLISH');
header('Content-Disposition: attachment; filename="uscita-' . $v['data_inizio'] . '.ics"');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
echo Calendario::ics($v);
