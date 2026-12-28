<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Quote.php
 *  Descrizione ..: Quote associative dell'anno: chi ha pagato e chi no, e
 *                  l'incasso di più quote in una volta, ognuna con la sua
 *                  ricevuta (R-QUO-2…4). Pagata = c'è una ricevuta valida di
 *                  tipo «quota» per quell'anno: non si tiene un secondo registro.
 *  Versione .....: 0.38.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.28.0 2026-12-23  D.Candela  Prima stesura.
 *  0.38.0 2026-12-28  D.Candela  daSollecitare(), per i promemoria.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

final class Quote
{
    public const STATI = [
        'da_pagare'      => 'Da pagare',
        'pagata'         => 'Pagata',
        'senza_ricevuta' => 'Entrata senza ricevuta',
        'non_dovuta'     => 'Non dovuta',
    ];

    /** @throws RegolaEccezione */
    public static function anno(mixed $valore, ?int $seVuoto = null): int
    {
        $v = trim((string) $valore);
        if ($v === '' && $seVuoto !== null) {
            return $seVuoto;
        }
        if (!ctype_digit($v) || (int) $v < 1950 || (int) $v > (int) date('Y') + 1) {
            throw new RegolaEccezione('L\'anno della quota non è valido.');
        }
        return (int) $v;
    }

    /**
     * I soci con la situazione della quota. Per quest'anno e il prossimo:
     * gli attivi; per gli anni passati: chi era attivo allora. In ogni caso
     * anche chi ha pagato.
     *
     * @return list<array<string,mixed>>
     */
    public static function elenco(int $anno): array
    {
        Permessi::esigiContabile();
        return self::situazioni($anno);
    }

    /** La quota di chi è collegato, per la sua pagina iniziale. @return array<string,mixed>|null */
    public static function mia(int $anno): ?array
    {
        $io = Auth::utente()['id_socio'] ?? null;
        return $io === null ? null : (self::situazioni($anno, (int) $io)[0] ?? null);
    }

    /**
     * Chi non è in regola, per i promemoria automatici. Senza controllo dei
     * permessi, perché partono da soli: non va mai mostrato in una pagina
     * che non sia riservata.
     *
     * @return list<array<string,mixed>>
     */
    public static function daSollecitare(int $anno): array
    {
        return array_values(array_filter(self::situazioni($anno), static fn(array $s): bool => $s['stato'] === 'da_pagare'));
    }

    /** @return list<array<string,mixed>> */
    private static function situazioni(int $anno, ?int $solo = null): array
    {
        $attivo = $anno >= (int) date('Y') ? 's.attivo = 1'
            : 'EXISTS (SELECT 1 FROM soci_periodi_attivita p WHERE p.id_socio = s.id_socio AND p.anno_inizio <= ' . $anno . ' AND (p.anno_fine IS NULL OR p.anno_fine >= ' . $anno . '))';
        $soci = Db::righe("SELECT s.id_socio, s.codice_socio, s.label_socio, s.attivo, t.nome AS tipologia, t.quota
                             FROM soci s LEFT JOIN tipologie_socio t ON t.id_tipologia = s.id_tipologia
                            WHERE ($attivo OR EXISTS (SELECT 1 FROM ricevute r WHERE r.id_socio = s.id_socio AND r.anno_quota = ? AND r.annullata = 0))"
            . ($solo !== null ? ' AND s.id_socio = ' . $solo : '') . ' ORDER BY s.label_socio', [$anno]);
        $ricevute = [];
        foreach (Db::righe('SELECT id_socio, id_ricevuta, numero, anno, data, importo FROM ricevute
                             WHERE anno_quota = ? AND annullata = 0 AND id_socio IS NOT NULL ORDER BY anno, numero', [$anno]) as $r) {
            $ricevute[(int) $r['id_socio']][] = $r;
        }
        // Denaro già entrato ma senza ricevuta valida (annullata, o entrata scritta a mano):
        // incassare di nuovo lo conterebbe due volte.
        $entrate = array_column(Db::righe(
            "SELECT m.id_socio, m.id_movimento FROM contabilita_movimenti m
              WHERE m.tipo = 'entrata' AND m.voce = 'E-A1' AND m.id_socio IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM ricevute v WHERE v.id_movimento = m.id_movimento AND v.annullata = 0)
                AND COALESCE((SELECT MAX(a.anno_quota) FROM ricevute a WHERE a.id_movimento = m.id_movimento), YEAR(m.data)) = ?", [$anno]), 'id_movimento', 'id_socio');
        foreach ($soci as &$s) {
            $id = (int) $s['id_socio'];
            $s['ricevute'] = $ricevute[$id] ?? [];
            $s['id_movimento'] = $entrate[$id] ?? null;
            $s['stato'] = match (true) {
                $s['ricevute'] !== [] => 'pagata',
                $s['id_movimento'] !== null => 'senza_ricevuta',
                $s['quota'] !== null && (float) $s['quota'] === 0.0 => 'non_dovuta',
                default => 'da_pagare',
            };
        }
        return $soci;
    }

    /**
     * R-QUO-3: incassa le quote dei soci scelti, tutte o nessuna. Ogni socio
     * ha la sua entrata e la sua ricevuta.
     *
     * @param array<int|string,mixed> $scelti id dei soci
     * @param array<int|string,mixed> $importi id socio => importo
     * @param array<string,mixed> $d data, id_conto, metodo
     * @return list<string> gli id delle ricevute, in ordine di numero
     * @throws RegolaEccezione
     */
    public static function incassa(int $anno, array $scelti, array $importi, array $d): array
    {
        Permessi::esigiContabile();
        $ids = array_values(array_unique(array_filter(array_map(static fn($x): int => is_scalar($x) ? (int) $x : 0, $scelti))));
        if ($ids === []) {
            throw new RegolaEccezione('Spunta almeno un socio.');
        }
        if (!isset(Contabilita::METODI[(string) ($d['metodo'] ?? '')])) {
            throw new RegolaEccezione('Indica come sono state pagate le quote.');
        }
        return Db::transazione(static function () use ($anno, $ids, $importi, $d): array {
            // Il blocco sui soci fa aspettare un secondo invio dello stesso modulo, che poi li trova pagati.
            sort($ids);
            Db::righe('SELECT id_socio FROM soci WHERE id_socio IN (' . implode(', ', array_fill(0, count($ids), '?')) . ') ORDER BY id_socio FOR UPDATE', $ids);
            $soci = array_column(self::situazioni($anno), null, 'id_socio');
            if (array_diff($ids, array_keys($soci)) !== []) {
                throw new RegolaEccezione('Uno dei soci scelti non è fra quelli dell\'anno: ricarica la pagina.');
            }
            $fatte = [];
            foreach ($soci as $id => $s) {
                if (!in_array((int) $id, $ids, true)) {
                    continue;
                }
                if (in_array($s['stato'], ['pagata', 'senza_ricevuta'], true)) {
                    throw new RegolaEccezione("{$s['label_socio']}: la quota $anno risulta già incassata.");
                }
                try {
                    $fatte[] = Ricevute::emetti([
                        'tipo' => 'quota', 'id_socio' => $id, 'anno_quota' => $anno, 'causale' => "Quota associativa $anno",
                        'importo' => is_scalar($importi[$id] ?? null) ? (string) $importi[$id] : '',
                        'data' => $d['data'] ?? '', 'id_conto' => $d['id_conto'] ?? 0, 'metodo' => $d['metodo'],
                    ]);
                } catch (RegolaEccezione $ex) {
                    throw new RegolaEccezione("{$s['label_socio']}: " . $ex->getMessage());
                }
            }
            return $fatte;
        });
    }
}
