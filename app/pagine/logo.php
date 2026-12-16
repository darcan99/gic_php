<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/logo.php
 *  Descrizione ..: Serve il logo caricato dal gruppo (?tipo=schermo|stampa).
 *                  Risponde anche senza accesso, perché il logo si vede
 *                  nella pagina di login; senza logo caricato rimanda a
 *                  quello predefinito.
 *
 *                  Il parametro v (la versione) serve solo a cambiare
 *                  l'indirizzo quando il logo cambia: così si può tenere in
 *                  cache a lungo.
 *  Versione .....: 0.5.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.5.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$tipo = ($_GET['tipo'] ?? '') === 'stampa' ? 'stampa' : 'schermo';
$file = Configurazione::fileLogo($tipo);
if ($file === null) {
    header('Location: ' . Configurazione::LOGO_PREDEFINITO);
    return;
}
header('Content-Type: image/png');
header('Content-Length: ' . filesize($file));
header('Cache-Control: public, max-age=31536000, immutable');
readfile($file);
