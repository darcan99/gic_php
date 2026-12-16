<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/esci.php
 *  Descrizione ..: Uscita. Solo con POST e gettone: un'uscita via GET si
 *                  potrebbe provocare da un'immagine su un altro sito.
 *  Versione .....: 0.2.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Il gettone l'ha già verificato index.php.
    Auth::logout();
    Auth::messaggio('info', 'Sei uscito.');
}
header('Location: index.php?p=login');
exit;
