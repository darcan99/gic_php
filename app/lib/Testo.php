<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Testo.php
 *  Descrizione ..: Piccole funzioni sul testo usate dalle viste.
 *  Versione .....: 0.2.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

final class Testo
{
    /** Testo sicuro dentro HTML, attributi compresi. */
    public static function esc(?string $testo): string
    {
        return htmlspecialchars((string) $testo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Data e ora UTC del database, mostrata nel fuso dell'applicativo. */
    public static function dataOra(?string $utc): string
    {
        if ($utc === null || $utc === '') {
            return '';
        }
        $d = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        return $d->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('d/m/Y H:i');
    }

    /** UUID versione 4: gli id delle schede li genera il PHP (vedi ANALISI §2). */
    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
