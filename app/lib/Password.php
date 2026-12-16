<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Password.php
 *  Descrizione ..: Regole sulle password e password temporanee.
 *  Versione .....: 0.2.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

final class Password
{
    /** Come nell'originale (CambiaPasswordModal). */
    public const MINIMO = 8;

    /**
     * bcrypt, l'algoritmo di password_hash(), ignora tutto ciò che viene dopo
     * il 72° byte: due password lunghe con lo stesso inizio sarebbero la
     * stessa password. Meglio rifiutarle che accettarle in silenzio.
     */
    public const MASSIMO_BYTE = 72;

    /**
     * Alfabeto delle password temporanee, lo stesso della funzione
     * gestione-utenze dell'originale: senza 0/O, 1/l/I, che dettate a voce o
     * copiate da un foglio si confondono.
     */
    private const ALFABETO = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** @throws RegolaEccezione */
    public static function verificaNuova(string $password, string $conferma): void
    {
        if (mb_strlen($password, 'UTF-8') < self::MINIMO) {
            throw new RegolaEccezione('La password deve essere di almeno ' . self::MINIMO . ' caratteri.');
        }
        if (strlen($password) > self::MASSIMO_BYTE) {
            throw new RegolaEccezione('La password è troppo lunga: al massimo ' . self::MASSIMO_BYTE . ' caratteri.');
        }
        if (!hash_equals($password, $conferma)) {
            throw new RegolaEccezione('Le due password non coincidono.');
        }
    }

    /** 12 caratteri, come nell'originale. */
    public static function temporanea(): string
    {
        $p = '';
        $n = strlen(self::ALFABETO);
        for ($i = 0; $i < 12; $i++) {
            $p .= self::ALFABETO[random_int(0, $n - 1)];
        }
        return $p;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }
}
