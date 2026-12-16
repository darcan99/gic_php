<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/backup-scarica.php
 *  Descrizione ..: Scarica una copia di sicurezza come file JSON. Solo admin
 *                  (policy 47): la copia contiene i dati di tutti i soci.
 *  Versione .....: 0.5.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.5.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$copia = Backup::file((int) ($_GET['id'] ?? 0));
if ($copia === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Copia non trovata.';
    return;
}
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $copia['nome'] . '"');
header('Cache-Control: no-store');
echo $copia['json'];
