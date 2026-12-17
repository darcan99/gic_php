<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Rendiconto.php
 *  Descrizione ..: Il rendiconto di un anno: attività singole e uscite di
 *                  progetto insieme (la vista attivita_unificate
 *                  dell'originale), con riepilogo, conteggi per mese, tipo e
 *                  progetto, presenze, elenco, calendario, e il materiale
 *                  ancora in giro.
 *
 *                  I conteggi si fanno in PHP sulle righe dell'anno, come
 *                  nella pagina React: sono poche centinaia di righe e così
 *                  ogni grafico può ignorare il proprio filtro (per poter
 *                  scegliere un altro mese o un altro tipo) mentre
 *                  l'esportazione li applica tutti.
 *
 *                  Leggere è per ogni utente collegato.
 *  Versione .....: 0.9.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.7.0  2026-12-16  D.Candela  Prima stesura.
 *  0.9.0  2026-12-16  D.Candela  pianificate() restituisce anche l'id, per il link nel calendario.
 * ============================================================================
 */

final class Rendiconto
{
    public const MESI = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno',
                         'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
    public const ORIGINI = ['tutte' => 'Tutte', 'Attività' => 'Attività singole', 'Uscita di progetto' => 'Uscite di progetto'];

    /**
     * I filtri dall'indirizzo, ripuliti.
     *
     * @param array<string,mixed> $get
     * @return array{anno:int,origine:string,tipo:string,mesi:list<int>,progetti:list<string>}
     */
    public static function filtri(array $get): array
    {
        $anno = is_string($get['anno'] ?? null) && preg_match('/^\d{4}$/', $get['anno']) ? (int) $get['anno'] : (int) date('Y');
        $origine = is_string($get['origine'] ?? null) && isset(self::ORIGINI[$get['origine']]) ? $get['origine'] : 'tutte';
        $mesi = [];
        foreach ((array) ($get['mesi'] ?? []) as $m) {
            if (is_string($m) && ctype_digit($m) && (int) $m >= 1 && (int) $m <= 12) {
                $mesi[] = (int) $m;
            }
        }
        $progetti = array_values(array_filter((array) ($get['progetti'] ?? []), static fn($p): bool => is_string($p) && $p !== '' && strlen($p) <= 36));
        sort($mesi);
        return ['anno' => $anno, 'origine' => $origine, 'tipo' => is_string($get['tipo'] ?? null) ? $get['tipo'] : '',
                'mesi' => array_values(array_unique($mesi)), 'progetti' => array_values(array_unique($progetti))];
    }

    /** L'indirizzo con i filtri dati (per i link che cambiano un filtro). */
    public static function url(array $f, string $pagina = 'rendiconto', array $altro = []): string
    {
        $q = ['p' => $pagina, 'anno' => $f['anno']];
        if ($f['origine'] !== 'tutte') {
            $q['origine'] = $f['origine'];
        }
        if ($f['tipo'] !== '') {
            $q['tipo'] = $f['tipo'];
        }
        if ($f['mesi'] !== []) {
            $q['mesi'] = $f['mesi'];
        }
        if ($f['progetti'] !== []) {
            $q['progetti'] = $f['progetti'];
        }
        return 'index.php?' . http_build_query($q + $altro);
    }

    /** Anni con attività o uscite, più quello in corso, dal più recente. @return list<int> */
    public static function anni(): array
    {
        Permessi::esigiAccesso();
        $anni = array_map('intval', array_column(Db::righe(
            'SELECT YEAR(data_attivita) AS a FROM attivita WHERE data_attivita IS NOT NULL
             UNION SELECT YEAR(data_uscita) FROM uscite_di_progetto WHERE data_uscita IS NOT NULL'), 'a'));
        $anni[] = (int) date('Y');
        $anni = array_values(array_unique($anni));
        rsort($anni);
        return $anni;
    }

    /**
     * Attività e uscite dell'anno (attivita_unificate), dalla più vecchia,
     * con i partecipanti.
     *
     * @return list<array<string,mixed>> origine, id, data, tipo, luogo, descrizione, id_progetto, progetto, organizzatore, partecipanti (list)
     */
    public static function righe(int $anno): array
    {
        Permessi::esigiAccesso();
        $righe = Db::righe(
            "SELECT 'Attività' AS origine, a.id_attivita AS id, a.data_attivita AS data, a.tipo_attivita AS tipo, a.topos_attivita AS luogo,
                    a.descrizione_attivita AS descrizione, NULL AS id_progetto, NULL AS progetto, a.organizzatore
               FROM attivita a WHERE a.data_attivita >= ? AND a.data_attivita < ?
             UNION ALL
             SELECT 'Uscita di progetto', u.id_uscita, u.data_uscita, u.tipo_uscita, u.topos_uscita, u.descrizione_uscita,
                    u.progetto_padre, pr.descrizione_progetto, u.organizzatore
               FROM uscite_di_progetto u LEFT JOIN progetti pr ON pr.id_progetto = u.progetto_padre
              WHERE u.data_uscita >= ? AND u.data_uscita < ?
             ORDER BY data, id",
            ["$anno-01-01", ($anno + 1) . '-01-01', "$anno-01-01", ($anno + 1) . '-01-01']
        );
        // Tutti i partecipanti dell'anno in una sola query, poi assegnati alla loro riga.
        $per = [];
        foreach (Db::righe(
            "SELECT COALESCE(p.id_attivita, p.id_uscita) AS scheda, p.id_socio, COALESCE(s.label_socio, p.nome_ospite) AS nome
               FROM partecipanti p LEFT JOIN soci s ON s.id_socio = p.id_socio
               LEFT JOIN attivita a ON a.id_attivita = p.id_attivita
               LEFT JOIN uscite_di_progetto u ON u.id_uscita = p.id_uscita
              WHERE (a.data_attivita >= ? AND a.data_attivita < ?) OR (u.data_uscita >= ? AND u.data_uscita < ?)
              ORDER BY p.posizione, p.id_partecipante",
            ["$anno-01-01", ($anno + 1) . '-01-01', "$anno-01-01", ($anno + 1) . '-01-01']) as $p) {
            $per[$p['scheda']][] = ['chiave' => $p['id_socio'] !== null ? 's:' . $p['id_socio'] : 'o:' . mb_strtolower(trim((string) $p['nome'])),
                                    'nome' => (string) $p['nome'], 'socio' => $p['id_socio'] !== null];
        }
        foreach ($righe as &$r) {
            $r['partecipanti'] = $per[$r['id']] ?? [];
        }
        unset($r);
        return $righe;
    }

    /**
     * Applica i filtri, tranne quelli nominati in $salvo.
     *
     * @param list<array<string,mixed>> $righe
     * @param list<string> $salvo tra «mesi», «tipo», «progetti»
     * @return list<array<string,mixed>>
     */
    public static function filtra(array $righe, array $f, array $salvo = []): array
    {
        return array_values(array_filter($righe, static function (array $r) use ($f, $salvo): bool {
            if ($f['origine'] !== 'tutte' && $r['origine'] !== $f['origine']) {
                return false;
            }
            if (!in_array('tipo', $salvo, true) && $f['tipo'] !== '' && ($r['tipo'] ?? '—') !== $f['tipo']) {
                return false;
            }
            if (!in_array('mesi', $salvo, true) && $f['mesi'] !== [] && !in_array((int) substr((string) $r['data'], 5, 2), $f['mesi'], true)) {
                return false;
            }
            if (!in_array('progetti', $salvo, true) && $f['progetti'] !== []
                && !($r['origine'] === 'Uscita di progetto' && in_array((string) $r['id_progetto'], $f['progetti'], true))) {
                return false;
            }
            return true;
        }));
    }

    /** @return list<array{mese:string,attivita:int,uscite:int,totale:int}> dodici righe */
    public static function perMese(array $righe): array
    {
        $out = array_map(static fn(string $m): array => ['mese' => $m, 'attivita' => 0, 'uscite' => 0, 'totale' => 0], self::MESI);
        foreach ($righe as $r) {
            $m = (int) substr((string) $r['data'], 5, 2) - 1;
            if ($m < 0 || $m > 11) {
                continue;
            }
            $out[$m][$r['origine'] === 'Attività' ? 'attivita' : 'uscite']++;
            $out[$m]['totale']++;
        }
        return $out;
    }

    /** @return list<array{tipo:string,attivita:int,uscite:int,totale:int}> dal più frequente */
    public static function perTipo(array $righe): array
    {
        $m = [];
        foreach ($righe as $r) {
            $k = ($r['tipo'] ?? '') !== '' ? (string) $r['tipo'] : '—';
            $m[$k] ??= ['tipo' => $k, 'attivita' => 0, 'uscite' => 0, 'totale' => 0];
            $m[$k][$r['origine'] === 'Attività' ? 'attivita' : 'uscite']++;
            $m[$k]['totale']++;
        }
        $out = array_values($m);
        usort($out, static fn(array $a, array $b): int => $b['totale'] <=> $a['totale'] ?: strcoll($a['tipo'], $b['tipo']));
        return $out;
    }

    /** @return list<array{id:string,progetto:string,uscite:int}> */
    public static function perProgetto(array $righe): array
    {
        $m = [];
        foreach ($righe as $r) {
            if ($r['origine'] !== 'Uscita di progetto' || $r['id_progetto'] === null) {
                continue;
            }
            $k = (string) $r['id_progetto'];
            $m[$k] ??= ['id' => $k, 'progetto' => (string) ($r['progetto'] ?? 'Progetto senza titolo'), 'uscite' => 0];
            $m[$k]['uscite']++;
        }
        $out = array_values($m);
        usort($out, static fn(array $a, array $b): int => $b['uscite'] <=> $a['uscite'] ?: strcoll($a['progetto'], $b['progetto']));
        return $out;
    }

    /** @return list<array{partecipante:string,socio:bool,attivita:int,uscite:int,totale:int}> */
    public static function presenze(array $righe): array
    {
        $m = [];
        foreach ($righe as $r) {
            $viste = [];
            foreach ($r['partecipanti'] as $p) {
                if (isset($viste[$p['chiave']])) {
                    continue;
                }
                $viste[$p['chiave']] = true;
                $m[$p['chiave']] ??= ['partecipante' => $p['nome'], 'socio' => $p['socio'], 'attivita' => 0, 'uscite' => 0, 'totale' => 0];
                $m[$p['chiave']][$r['origine'] === 'Attività' ? 'attivita' : 'uscite']++;
                $m[$p['chiave']]['totale']++;
            }
        }
        $out = array_values($m);
        usort($out, static fn(array $a, array $b): int => $b['totale'] <=> $a['totale'] ?: strcoll($a['partecipante'], $b['partecipante']));
        return $out;
    }

    /** I numeri dei riquadri in alto. @return array<string,int> */
    public static function riepilogo(array $righe, array $presenze, int $anno): array
    {
        $uscite = array_filter($righe, static fn(array $r): bool => $r['origine'] === 'Uscita di progetto');
        return [
            'totale'         => count($righe),
            'attivita'       => count($righe) - count($uscite),
            'uscite'         => count($uscite),
            'progetti'       => count(array_unique(array_filter(array_column($uscite, 'id_progetto')))),
            'partecipazioni' => array_sum(array_column($presenze, 'totale')),
            'soci'           => count(array_filter($presenze, static fn(array $p): bool => $p['socio'])),
            'ospiti'         => count(array_filter($presenze, static fn(array $p): bool => !$p['socio'])),
            'soci_attivi'    => (int) Db::valore('SELECT COUNT(DISTINCT id_socio) FROM soci_periodi_attivita
                                                   WHERE anno_inizio <= ? AND (anno_fine IS NULL OR anno_fine >= ?)', [$anno, $anno]),
        ];
    }

    /**
     * Le attività pianificate e programmate dell'anno, per il calendario.
     *
     * @return list<array{id:string,data_inizio:string,data_fine:?string,titolo:string}>
     */
    public static function pianificate(int $anno): array
    {
        return array_map(static fn(array $r): array => ['id' => (string) $r['id_pianificazione'], 'data_inizio' => (string) $r['data_inizio'], 'data_fine' => $r['data_fine'],
                                                        'titolo' => (string) ($r['topos'] ?: ($r['tipo'] ?: 'senza titolo'))],
            Db::righe("SELECT id_pianificazione, data_inizio, data_fine, topos, tipo FROM pianificazione
                        WHERE stato = 'programmata' AND data_inizio >= ? AND data_inizio < ? ORDER BY data_inizio",
                ["$anno-01-01", ($anno + 1) . '-01-01']));
    }

    /**
     * Per ogni giorno dell'anno: attività, uscite e pianificate (una voce
     * pianificata su più giorni compare in ognuno, al massimo 31).
     *
     * @return array<string,array{att:list<array>,usc:list<array>,prev:list<array>}>
     */
    public static function perGiorno(array $righe, array $pianificate): array
    {
        $g = [];
        foreach ($righe as $r) {
            $k = substr((string) $r['data'], 0, 10);
            $g[$k] ??= ['att' => [], 'usc' => [], 'prev' => []];
            $g[$k][$r['origine'] === 'Attività' ? 'att' : 'usc'][] = $r;
        }
        foreach ($pianificate as $p) {
            $d = new DateTimeImmutable($p['data_inizio']);
            $fine = new DateTimeImmutable($p['data_fine'] ?? $p['data_inizio']);
            for ($n = 0; $d <= $fine && $n < 31; $d = $d->modify('+1 day'), $n++) {
                $k = $d->format('Y-m-d');
                $g[$k] ??= ['att' => [], 'usc' => [], 'prev' => []];
                $g[$k]['prev'][] = $p;
            }
        }
        return $g;
    }

    /**
     * Materiale ancora in giro oggi, per destinazione e articolo (saldo > 0),
     * con chi lo ha. Non dipende dall'anno.
     *
     * @param string $solo «tutti», «progetti» o «attivita»
     * @return list<array{tipo:string,id_dest:string,destinazione:string,codice:string,articolo:string,pezzi:int,presso:string}>
     */
    public static function materialeInGiro(string $solo = 'tutti'): array
    {
        Permessi::esigiAccesso();
        $unione = [];
        if ($solo !== 'progetti') {
            $unione[] = "SELECT 'attivita' AS tipo, t.id_attivita AS id_dest,
                                CONCAT_WS(' ', DATE_FORMAT(a.data_attivita, '%Y/%m/%d'), a.tipo_attivita, NULLIF(a.topos_attivita, '')) AS destinazione,
                                d.codice_articolo, d.numero_per_in_giro, t.id_socio
                           FROM dettaglio_trasferimento_attivita d
                           JOIN trasferimento_materiale_attivita t USING (id_trasferimento_materiale_attivita)
                           JOIN attivita a ON a.id_attivita = t.id_attivita";
        }
        if ($solo !== 'attivita') {
            $unione[] = "SELECT 'progetto', t.id_progetto,
                                CONCAT_WS(' ', DATE_FORMAT(p.data_inizio_progetto, '%Y/%m/%d'), p.tipo_progetto, NULLIF(p.topos_progetto, '')),
                                d.codice_articolo, d.numero_per_in_giro, t.id_socio
                           FROM dettaglio_trasferimento_progetti d
                           JOIN trasferimento_materiale_progetto t USING (id_trasferimento_materiale_progetto)
                           JOIN progetti p ON p.id_progetto = t.id_progetto";
        }
        $righe = Db::righe(
            'SELECT u.tipo, u.id_dest, u.destinazione, u.codice_articolo, u.id_socio, s.label_socio, SUM(u.numero_per_in_giro) AS pezzi
               FROM (' . implode(' UNION ALL ', $unione) . ') u LEFT JOIN soci s ON s.id_socio = u.id_socio
              WHERE u.codice_articolo IS NOT NULL
              GROUP BY u.tipo, u.id_dest, u.destinazione, u.codice_articolo, u.id_socio, s.label_socio');
        $etichette = array_column(Db::righe('SELECT codice_articolo, label_articolo FROM (' . Magazzino::sqlArticoli() . ') v'), 'label_articolo', 'codice_articolo');
        $voci = [];
        foreach ($righe as $r) {
            $k = $r['tipo'] . '|' . $r['id_dest'] . '|' . $r['codice_articolo'];
            $voci[$k] ??= ['tipo' => $r['tipo'], 'id_dest' => (string) $r['id_dest'], 'destinazione' => (string) $r['destinazione'],
                           'codice' => (string) $r['codice_articolo'], 'articolo' => (string) ($etichette[$r['codice_articolo']] ?? $r['codice_articolo']),
                           'pezzi' => 0, 'presso' => []];
            $voci[$k]['pezzi'] += (int) $r['pezzi'];
            if ((int) $r['pezzi'] > 0) {
                $voci[$k]['presso'][] = ($r['label_socio'] ?? '—') . ' (' . (int) $r['pezzi'] . ')';
            }
        }
        $out = [];
        foreach ($voci as $v) {
            if ($v['pezzi'] > 0) {
                $v['presso'] = implode('; ', $v['presso']) ?: '—';
                $out[] = $v;
            }
        }
        usort($out, static fn(array $a, array $b): int => strcmp($b['destinazione'], $a['destinazione']) ?: strnatcasecmp($a['articolo'], $b['articolo']));
        return $out;
    }

    /** Il filtro scritto per esteso, per la stampa. */
    public static function descriviFiltri(array $f, array $progetti): string
    {
        $nomi = array_column($progetti, 'progetto', 'id');
        return implode(' · ', array_filter([
            $f['origine'] !== 'tutte' ? 'Origine: ' . self::ORIGINI[$f['origine']] : '',
            $f['tipo'] !== '' ? 'Tipo: ' . $f['tipo'] : '',
            $f['mesi'] !== [] ? 'Mesi: ' . implode(', ', array_map(static fn(int $m): string => self::MESI[$m - 1], $f['mesi'])) : '',
            $f['progetti'] !== [] ? 'Progetto: ' . implode(', ', array_map(static fn(string $id): string => $nomi[$id] ?? $id, $f['progetti'])) : '',
        ]));
    }
}
