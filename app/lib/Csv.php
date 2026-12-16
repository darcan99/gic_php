<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Csv.php
 *  Descrizione ..: Esportazione CSV con le stesse scelte dell'originale
 *                  (src/lib/csv.ts): punto e virgola, a capo CRLF, BOM
 *                  UTF-8 in testa. Sono le scelte che fanno aprire il file
 *                  bene a Excel in italiano, con gli accenti giusti.
 *  Versione .....: 0.3.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.3.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

final class Csv
{
    /**
     * @param array<int,string> $intestazioni
     * @param iterable<array<int,mixed>> $righe una riga = valori nell'ordine delle intestazioni
     */
    public static function testo(array $intestazioni, iterable $righe): string
    {
        $linee = [implode(';', array_map([self::class, 'cella'], $intestazioni))];
        foreach ($righe as $r) {
            $linee[] = implode(';', array_map([self::class, 'cella'], $r));
        }
        return "\u{FEFF}" . implode("\r\n", $linee);
    }

    /**
     * Manda il file al browser. Il nome porta la data come nell'originale:
     * gic_<pagina>_AAAAMMGG.csv.
     *
     * @param array<int,string> $intestazioni
     * @param iterable<array<int,mixed>> $righe
     */
    public static function invia(string $pagina, array $intestazioni, iterable $righe): void
    {
        $nome = 'gic_' . preg_replace('/[^a-z0-9_-]/i', '', $pagina) . '_' . date('Ymd') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nome . '"');
        header('Cache-Control: no-store');
        echo self::testo($intestazioni, $righe);
    }

    /** Data del database (AAAA-MM-GG) nel formato italiano, vuota se manca. */
    public static function data(?string $data): string
    {
        return $data !== null && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $data, $m) ? "$m[3]/$m[2]/$m[1]" : '';
    }

    private static function cella(mixed $v): string
    {
        $s = $v === null ? '' : (is_bool($v) ? ($v ? 'Sì' : 'No') : (string) $v);
        return strpbrk($s, ";\"\r\n'") !== false ? '"' . str_replace('"', '""', $s) . '"' : $s;
    }
}
