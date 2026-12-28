<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/bootstrap.php
 *  Descrizione ..: Avvio comune a index.php e installa.php: costanti,
 *                  caricamento delle classi, errori, configurazione, fuso
 *                  orario, intestazioni di sicurezza e sessione.
 *  Versione .....: 0.40.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 *  0.6.0  2026-12-16  D.Candela  Versione 0.6.0.
 *  0.7.0  2026-12-16  D.Candela  Versione 0.7.0.
 *  0.8.0  2026-12-16  D.Candela  Versione 0.8.0.
 *  0.9.0  2026-12-16  D.Candela  Versione 0.9.0.
 *  0.10.0 2026-12-17  D.Candela  Versione 0.10.0.
 *  0.11.0 2026-12-17  D.Candela  Versione 0.11.0.
 *  0.12.0 2026-12-17  D.Candela  Versione 0.12.0.
 *  0.12.1 2026-12-17  D.Candela  Versione 0.12.1.
 *  0.12.2 2026-12-17  D.Candela  Versione 0.12.2.
 *  0.13.0 2026-12-17  D.Candela  Versione 0.13.0.
 *  0.14.0 2026-12-17  D.Candela  Versione 0.14.0.
 *  0.15.0 2026-12-17  D.Candela  Versione 0.15.0.
 *  0.16.0 2026-12-17  D.Candela  Versione 0.16.0.
 *  0.17.0 2026-12-17  D.Candela  Versione 0.17.0.
 *  0.18.0 2026-12-17  D.Candela  Versione 0.18.0.
 *  0.19.0 2026-12-17  D.Candela  Versione 0.19.0.
 *  0.20.0 2026-12-17  D.Candela  Versione 0.20.0.
 *  0.21.0 2026-12-17  D.Candela  Versione 0.21.0.
 *  0.22.0 2026-12-17  D.Candela  Versione 0.22.0.
 *  0.22.1 2026-12-17  D.Candela  Versione 0.22.1.
 *  0.23.0 2026-12-23  D.Candela  Versione 0.23.0.
 *  0.24.0 2026-12-23  D.Candela  Versione 0.24.0.
 *  0.25.0 2026-12-23  D.Candela  Versione 0.25.0.
 *  0.25.1 2026-12-23  D.Candela  Versione 0.25.1.
 *  0.26.0 2026-12-23  D.Candela  Versione 0.26.0.
 *  0.27.0 2026-12-23  D.Candela  Versione 0.27.0.
 *  0.28.0 2026-12-23  D.Candela  Versione 0.28.0.
 *  0.29.0 2026-12-23  D.Candela  Versione 0.29.0.
 *  0.30.0 2026-12-23  D.Candela  Versione 0.30.0.
 *  0.31.0 2026-12-23  D.Candela  Versione 0.31.0.
 *  0.32.0 2026-12-23  D.Candela  Versione 0.32.0.
 *  0.33.0 2026-12-23  D.Candela  Versione 0.33.0.
 *  0.34.0 2026-12-23  D.Candela  Versione 0.34.0.
 *  0.35.0 2026-12-23  D.Candela  Versione 0.35.0; hosting con set_time_limit, ini_set o mail disattivate.
 *  0.35.1 2026-12-23  D.Candela  Versione 0.35.1.
 *  0.36.0 2026-12-28  D.Candela  Versione 0.36.0.
 *  0.37.0 2026-12-28  D.Candela  Versione 0.37.0.
 *  0.38.0 2026-12-28  D.Candela  Versione 0.38.0.
 *  0.39.0 2026-12-28  D.Candela  Versione 0.39.0.
 *  0.40.0 2026-12-28  D.Candela  Versione 0.40.0.
 * ============================================================================
 */

/** Cartella che contiene index.php. */
define('GIC_ROOT', str_replace('\\', '/', dirname(__DIR__)));

/** Versione dell'applicativo: unica fonte per l'interfaccia. */
define('GIC_VERSIONE', '0.40.0');

/** Indirizzo del codice sorgente: la AGPL chiede di offrirlo a chi usa il sito. */
define('GIC_SORGENTE', 'https://github.com/darcan99/gic_php');

/*
 * Percorso della configurazione. La variabile d'ambiente serve solo alle
 * prove, che installano un'istanza usa e getta senza toccare config.php: su
 * un hosting la può impostare solo chi amministra il server.
 */
define('GIC_CONFIG', (string) (getenv('GIC_CONFIG') ?: GIC_ROOT . '/config.php'));

// ------------------------------------------------------------------- classi

/** Una classe per file in app/lib, senza namespace e senza Composer. */
spl_autoload_register(static function (string $classe): void {
    // Un nome inatteso non diventa mai un percorso.
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $classe)) {
        return;
    }
    $file = GIC_ROOT . '/app/lib/' . $classe . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

// -------------------------------------------------------------------- errori

/*
 * Alcuni hosting disattivano queste funzioni. In PHP 8 chiamarne una
 * disattivata ferma la pagina, e la @ non basta: qui diventano un «no».
 */
if (!function_exists('set_time_limit')) {
    function set_time_limit(int $seconds): bool
    {
        return false;
    }
}
if (!function_exists('ini_set')) {
    function ini_set(string $option, $value): string|false
    {
        return false;
    }
}
if (!function_exists('mail')) {
    function mail(string $to, string $subject, string $message, $additional_headers = [], string $additional_params = ''): bool
    {
        return false;
    }
}

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

/** Ogni avviso PHP diventa un'eccezione: un solo punto in cui gestirli. */
set_error_handler(static function (int $severita, string $messaggio, string $file = '', int $riga = 0): bool {
    if (!(error_reporting() & $severita)) {
        return false;
    }
    throw new ErrorException($messaggio, 0, $severita, $file, $riga);
});

// ------------------------------------------------------------ configurazione

Config::carica(GIC_CONFIG);

if (Config::booleano('sistema.debug')) {
    ini_set('display_errors', '1');
}

// Il fuso di php.ini sugli hosting condivisi è spesso di un altro paese.
$gicFuso = Config::testo('sistema.fusoOrario', 'Europe/Rome');
date_default_timezone_set(in_array($gicFuso, timezone_identifiers_list(), true) ? $gicFuso : 'Europe/Rome');

// --------------------------------------------------------------- intestazioni

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow');
    /*
     * Nessuno script inline e nessuna origine esterna: tutto quello che la
     * pagina carica lo serve il sito stesso. style-src ammette gli stili
     * inline perché i colori del gruppo arrivano dal database.
     */
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; "
         . "style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
         . "frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
}

Auth::avviaSessione();
