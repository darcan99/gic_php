<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/foto-socio.php
 *  Descrizione ..: La foto del socio, solo per l'admin e il socio stesso
 *                  (R-SOCI-8). Il file sta in dati/foto, che il server
 *                  non serve direttamente.
 *  Versione .....: 0.15.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.15.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
$file = Soci::puoVedereFoto($id) ? Soci::fileFoto($id) : null;
if ($file === null) {
    http_response_code(404);
    return;
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($file);
