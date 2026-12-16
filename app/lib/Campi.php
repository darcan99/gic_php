<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Campi.php
 *  Descrizione ..: Controlli comuni ai campi delle schede (attività, uscite,
 *                  progetti): date, testi con lunghezza massima, link ad
 *                  allegati. Restituiscono il valore da salvare o lanciano
 *                  RegolaEccezione con un messaggio da mostrare.
 *  Versione .....: 0.6.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

final class Campi
{
    /** Una data AAAA-MM-GG esistente, o null se vuota e facoltativa. */
    public static function data(mixed $valore, string $messaggio, bool $obbligatoria = true): ?string
    {
        $v = trim((string) $valore);
        if ($v === '' && !$obbligatoria) {
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v || (int) $d->format('Y') < 1900) {
            throw new RegolaEccezione($messaggio);
        }
        return $v;
    }

    /** Testo ripulito ai bordi; null se vuoto. */
    public static function testo(mixed $valore, int $massimo, string $etichetta): ?string
    {
        $v = trim((string) $valore);
        if ($v === '') {
            return null;
        }
        if (mb_strlen($v) > $massimo) {
            throw new RegolaEccezione("Il campo «{$etichetta}» è troppo lungo: al massimo $massimo caratteri.");
        }
        return $v;
    }

    /**
     * Come normalizzaLink dell'originale: vuoto → null, senza http(s)://
     * si aggiunge https://. Così un «javascript:» scritto nel campo diventa
     * un indirizzo innocuo invece di un link eseguibile.
     */
    public static function link(mixed $valore): ?string
    {
        $v = trim((string) $valore);
        if ($v === '') {
            return null;
        }
        if (mb_strlen($v) > 2000) {
            throw new RegolaEccezione('Il link ad allegati è troppo lungo.');
        }
        return preg_match('#^https?://#i', $v) ? $v : 'https://' . $v;
    }

    /** Il socio dell'utente collegato: diventa il compilatore (R-COMP-1). */
    public static function compilatore(): ?int
    {
        return Auth::utente()['id_socio'] ?? null;
    }
}
