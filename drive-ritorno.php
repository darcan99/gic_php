<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: drive-ritorno.php
 *  Descrizione ..: L'indirizzo di ritorno da Google dopo «Collega Drive».
 *                  Google vuole un indirizzo fisso, senza parametri: questo
 *                  file passa codice, stato ed errore alla pagina vera
 *                  (index.php?p=drive-ritorno), che controlla accesso e
 *                  permessi come tutte le altre.
 *  Versione .....: 0.21.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.21.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */

$passa = [];
foreach (['code', 'state', 'error'] as $k) {
    if (isset($_GET[$k]) && is_string($_GET[$k]) && strlen($_GET[$k]) <= 2048) {
        $passa[$k] = $_GET[$k];
    }
}
header('Cache-Control: no-store');
header('Location: index.php?' . http_build_query(['p' => 'drive-ritorno'] + $passa));
