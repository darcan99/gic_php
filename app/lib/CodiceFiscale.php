<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/CodiceFiscale.php
 *  Descrizione ..: Controllo del codice fiscale delle persone fisiche
 *                  (DM 23/12/1976): formato, carattere di controllo,
 *                  omocodia, e confronto con cognome, nome, data di nascita
 *                  e sesso. Il comune di nascita (codice catastale) non si
 *                  controlla: servirebbe la tabella dei comuni.
 *  Versione .....: 0.15.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.15.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */

final class CodiceFiscale
{
    private const FORMATO = '/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/';
    private const MESI = 'ABCDEHLMPRST';
    /** Omocodia: le cifre sostituite da lettere. */
    private const OMOCODIA = ['L' => '0', 'M' => '1', 'N' => '2', 'P' => '3', 'Q' => '4', 'R' => '5', 'S' => '6', 'T' => '7', 'U' => '8', 'V' => '9'];
    private const DISPARI = [
        '0' => 1, '1' => 0, '2' => 5, '3' => 7, '4' => 9, '5' => 13, '6' => 15, '7' => 17, '8' => 19, '9' => 21,
        'A' => 1, 'B' => 0, 'C' => 5, 'D' => 7, 'E' => 9, 'F' => 13, 'G' => 15, 'H' => 17, 'I' => 19, 'J' => 21,
        'K' => 2, 'L' => 4, 'M' => 18, 'N' => 20, 'O' => 11, 'P' => 3, 'Q' => 6, 'R' => 8, 'S' => 12, 'T' => 14,
        'U' => 16, 'V' => 10, 'W' => 22, 'X' => 25, 'Y' => 24, 'Z' => 23,
    ];

    public static function normalizza(string $cf): string
    {
        return strtoupper(preg_replace('/\s+/', '', $cf));
    }

    /** Il carattere di controllo dei primi 15. */
    public static function controllo(string $primi15): string
    {
        $somma = 0;
        for ($i = 0; $i < 15; $i++) {
            $c = $primi15[$i];
            // Le posizioni dispari (1, 3, … contando da 1) sono gli indici pari.
            $somma += $i % 2 === 0 ? self::DISPARI[$c] : (ctype_digit($c) ? (int) $c : ord($c) - 65);
        }
        return chr(65 + $somma % 26);
    }

    /** @throws RegolaEccezione se formato o carattere di controllo non tornano */
    public static function valida(string $cf): void
    {
        if (!preg_match(self::FORMATO, $cf)) {
            throw new RegolaEccezione('Il codice fiscale non ha il formato giusto (16 caratteri: 6 lettere, 2 cifre, una lettera, 2 cifre, una lettera, 3 cifre, una lettera).');
        }
        if (self::controllo(substr($cf, 0, 15)) !== $cf[15]) {
            throw new RegolaEccezione('Il codice fiscale ha un errore di battitura: l\'ultimo carattere (di controllo) non torna.');
        }
    }

    /** Codice provvisorio di 11 cifre (come una partita IVA): vale la cifra di controllo. */
    public static function provvisorioValido(string $cf): bool
    {
        if (!preg_match('/^[0-9]{11}$/', $cf)) {
            return false;
        }
        $somma = 0;
        for ($i = 0; $i < 10; $i++) {
            $d = (int) $cf[$i];
            $somma += $i % 2 === 0 ? $d : ($d * 2 > 9 ? $d * 2 - 9 : $d * 2);
        }
        return (10 - $somma % 10) % 10 === (int) $cf[10];
    }

    /**
     * Data di nascita e sesso scritti nel codice (già valido). Il secolo si
     * sceglie perché l'età non superi i cent'anni.
     *
     * @return array{data:string,sesso:string}
     */
    public static function decodifica(string $cf): array
    {
        $cifre = static fn(string $s): string => strtr($s, self::OMOCODIA);
        $aa = (int) $cifre(substr($cf, 6, 2));
        $mese = strpos(self::MESI, $cf[8]) + 1;
        $giorno = (int) $cifre(substr($cf, 9, 2));
        $sesso = $giorno > 40 ? 'F' : 'M';
        $giorno -= $giorno > 40 ? 40 : 0;
        $anno = 2000 + $aa <= (int) date('Y') ? 2000 + $aa : 1900 + $aa;
        return ['data' => sprintf('%04d-%02d-%02d', $anno, $mese, $giorno), 'sesso' => $sesso];
    }

    /**
     * Cosa non torna fra il codice (già valido) e i dati della persona.
     *
     * @return list<string> vuota se tutto torna
     */
    public static function incongruenze(string $cf, ?string $cognome, ?string $nome, ?string $data, ?string $sesso): array
    {
        $d = self::decodifica($cf);
        $esito = [];
        if ($cognome !== null && $cognome !== '' && self::parte($cognome, false) !== substr($cf, 0, 3)) {
            $esito[] = 'cognome (atteso ' . self::parte($cognome, false) . ', nel codice ' . substr($cf, 0, 3) . ')';
        }
        if ($nome !== null && $nome !== '' && self::parte($nome, true) !== substr($cf, 3, 3)) {
            $esito[] = 'nome (atteso ' . self::parte($nome, true) . ', nel codice ' . substr($cf, 3, 3) . ')';
        }
        if ($data !== null && $data !== '' && substr($data, 2) !== substr($d['data'], 2)) {
            $esito[] = 'data di nascita (nel codice ' . Viste::data($d['data']) . ')';
        }
        if ($sesso !== null && $sesso !== '' && $sesso !== $d['sesso']) {
            $esito[] = 'sesso (nel codice ' . $d['sesso'] . ')';
        }
        return $esito;
    }

    /** Le tre lettere di cognome o nome. */
    public static function parte(string $s, bool $nome): string
    {
        $s = strtr(mb_strtoupper($s, 'UTF-8'), ['À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ä' => 'A', 'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Ö' => 'O', 'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'Ç' => 'C', 'Ñ' => 'N', 'Š' => 'S', 'Ž' => 'Z']);
        $s = preg_replace('/[^A-Z]/', '', $s);
        $consonanti = preg_replace('/[AEIOU]/', '', $s);
        $vocali = preg_replace('/[^AEIOU]/', '', $s);
        if ($nome && strlen($consonanti) >= 4) {
            return $consonanti[0] . $consonanti[2] . $consonanti[3];
        }
        return substr($consonanti . $vocali . 'XXX', 0, 3);
    }
}
