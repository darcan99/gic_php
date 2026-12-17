<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/documento-file.php
 *  Descrizione ..: Il file di un documento dell'archivio, solo a chi può
 *                  vederlo (R-ARCH-2). PDF e immagini si aprono nel
 *                  browser, il resto si scarica; «scarica=1» scarica sempre.
 *  Versione .....: 0.19.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.19.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$d = is_string($_GET['id'] ?? null) ? Archivio::documento($_GET['id']) : null;
if ($d === null || Archivio::file($d) === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Documento non trovato.';
    return;
}
Archivio::invia($d, ($_GET['scarica'] ?? '') === '1');
