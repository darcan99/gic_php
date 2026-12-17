<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/drive-ritorno.php
 *  Descrizione ..: Completa il collegamento a Google Drive (R-DRV-2): il
 *                  codice di Google diventa il permesso permanente, si
 *                  creano le cartelle e si accoda l'archivio. Solo admin.
 *  Versione .....: 0.21.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.21.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$g = static fn(string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
try {
    if ($g('error') !== '') {
        unset($_SESSION['gic_drive_stato']);
        throw new RegolaEccezione($g('error') === 'access_denied' ? 'Su Google non è stato concesso l\'accesso: Drive non è collegato.' : 'Google ha risposto con un errore: ' . $g('error') . '.');
    }
    if ($g('code') === '') {
        throw new RegolaEccezione('Manca il codice di Google: riprova da Configurazione.');
    }
    $email = Drive::completaCollegamento($g('code'), $g('state'));
    Auth::messaggio('successo', "Drive collegato all'account $email: l'archivio si sta copiando.");
} catch (RegolaEccezione $ex) {
    Auth::messaggio('errore', $ex->getMessage());
}
header('Location: index.php?p=configurazione#drive');
exit;
