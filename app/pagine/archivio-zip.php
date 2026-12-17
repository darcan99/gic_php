<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/archivio-zip.php
 *  Descrizione ..: Tutto l'archivio in un file ZIP (solo admin): le stesse
 *                  cartelle che ci sono sul server più indice.csv. È la
 *                  copia di sicurezza dei file, che il JSON non contiene.
 *  Versione .....: 0.19.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.19.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

@set_time_limit(300);
$zip = Archivio::zip();
header('Content-Type: application/zip');
header('Content-Length: ' . filesize($zip));
header('Content-Disposition: attachment; filename="archivio-' . date('Y-m-d') . '.zip"');
header('X-Content-Type-Options: nosniff');
readfile($zip);
@unlink($zip);
