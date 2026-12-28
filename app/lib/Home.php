<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Home.php
 *  Descrizione ..: Quello che si vede nella pagina iniziale: cose da fare,
 *                  prossimi appuntamenti, situazione in breve, situazione e
 *                  materiale di chi è collegato, ultime attività (R-HOME-1…3).
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.29.0 2026-12-23  D.Candela  Prima stesura.
 *  0.32.0 2026-12-23  D.Candela  Tra le cose da fare, gli esiti dei corsi finiti.
 *  0.36.0 2026-12-28  D.Candela  Ora del ritrovo e «partecipi» tra gli appuntamenti.
 *  0.38.0 2026-12-28  D.Candela  Promemoria non partiti tra le cose da fare.
 *  0.39.0 2026-12-28  D.Candela  Certificato medico dalla scheda del socio; avviso se è richiesto.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

final class Home
{
    private const GIORNI_BACKUP = 30;

    /**
     * R-HOME-1: solo cose che chi guarda può davvero fare, ognuna con il
     * collegamento alla pagina dove si fa. Quelle a zero non compaiono.
     *
     * @return list<array{chiave:string,testo:string,url:string,icona:string}>
     */
    public static function daFare(): array
    {
        Permessi::esigiAccesso();
        $admin = Permessi::isAdmin();
        $anno = (int) date('Y');
        $cose = [];
        $metti = static function (string $chiave, int $n, string $uno, string $molti, string $url, string $icona) use (&$cose): void {
            if ($n > 0) {
                $cose[] = ['chiave' => $chiave, 'testo' => $n === 1 ? "1 $uno" : "$n $molti", 'url' => $url, 'icona' => $icona];
            }
        };
        if (Permessi::isContabile()) {
            $note = Db::riga("SELECT COALESCE(SUM(stato = 'presentata'), 0) AS presentate, COALESCE(SUM(stato = 'approvata'), 0) AS approvate FROM note_spese");
            $metti('rimborsi-approvare', (int) $note['presentate'], 'rimborso da approvare', 'rimborsi da approvare', 'index.php?p=rimborsi&stato=presentata', 'bi-receipt-cutoff');
            $metti('rimborsi-pagare', (int) $note['approvate'], 'rimborso da pagare', 'rimborsi da pagare', 'index.php?p=rimborsi&stato=approvata', 'bi-cash-coin');
            $quote = array_count_values(array_column(Quote::elenco($anno), 'stato'));
            $metti('quote', $quote['da_pagare'] ?? 0, "quota $anno da incassare", "quote $anno da incassare", 'index.php?p=quote', 'bi-people');
            foreach (Associazione::affiliazioni($anno) as $a) {
                if ($a['situazione'] === 'da_pagare') {
                    $cose[] = ['chiave' => 'affiliazione', 'testo' => "Affiliazione {$a['sigla']} $anno da pagare", 'url' => 'index.php?p=affiliazione&id=' . (int) $a['id_affiliazione'] . '#paga', 'icona' => 'bi-building'];
                }
            }
        }
        // Le uscite passate le registra chiunque: agli admin tutte, agli altri quelle che hanno inserito loro.
        $io = self::io();
        $passate = Db::righe("SELECT id_pianificazione, topos, descrizione FROM pianificazione
                               WHERE stato = 'programmata' AND COALESCE(data_fine, data_inizio) < CURDATE()" . ($admin ? '' : ' AND id_socio = ' . ($io ?? 0)) . ' ORDER BY data_inizio');
        if (count($passate) === 1) {
            $cose[] = ['chiave' => 'da-registrare', 'testo' => 'Registrare l\'uscita passata «' . self::breve($passate[0]['topos'] ?: $passate[0]['descrizione']) . '»',
                       'url' => 'index.php?p=pianificazione-registra&id=' . rawurlencode($passate[0]['id_pianificazione']), 'icona' => 'bi-clipboard-check'];
        } else {
            $metti('da-registrare', count($passate), '', 'uscite passate da registrare', 'index.php?p=pianificazione&stato=da_registrare', 'bi-clipboard-check');
        }
        if (Permessi::ha('movimentazione')) {
            foreach (Db::righe("SELECT m.id_attivita, m.id_progetto, SUM(m.quantita) AS pezzi, MAX(COALESCE(NULLIF(a.topos_attivita, ''), a.tipo_attivita, p.descrizione_progetto)) AS nome
                                  FROM materiale_previsto m LEFT JOIN attivita a ON a.id_attivita = m.id_attivita LEFT JOIN progetti p ON p.id_progetto = m.id_progetto
                                 GROUP BY m.id_attivita, m.id_progetto ORDER BY nome") as $m) {
                $tipo = $m['id_attivita'] !== null ? 'attivita' : 'progetto';
                $cose[] = ['chiave' => 'consegna', 'testo' => 'Materiale da consegnare per «' . self::breve($m['nome']) . '»',
                           'url' => "index.php?p=trasferimento&tipo=$tipo&dest=" . rawurlencode((string) ($m['id_attivita'] ?? $m['id_progetto'])), 'icona' => 'bi-box-arrow-right'];
            }
        }
        foreach (Scuola::esitiDaSegnare() as $c) {
            $cose[] = ['chiave' => 'esiti', 'testo' => 'Esiti da segnare per «' . self::breve($c['titolo']) . '»', 'url' => 'index.php?p=corso-esiti&id=' . rawurlencode($c['id_corso']), 'icona' => 'bi-mortarboard'];
        }
        if ($admin) {
            $metti('verbali', (int) Db::valore("SELECT COUNT(*) FROM riunioni WHERE stato <> 'annullata' AND verbale_chiuso_il IS NULL AND COALESCE(seconda_convocazione, prima_convocazione) < CURDATE()"),
                'verbale da completare', 'verbali da completare', 'index.php?p=riunioni', 'bi-calendar-event');
            $metti('avviso-qualifiche', Scuola::qualificheDaRinnovare(), 'qualifica di istruttore scaduta o in scadenza', 'qualifiche di istruttori scadute o in scadenza', 'index.php?p=istruttori', 'bi-person-check');
            if (!empty(Configurazione::gruppo()['certificato_richiesto'])) {
                $metti('certificati', Soci::senzaCertificato(), 'socio senza certificato medico valido', 'soci senza certificato medico valido', 'index.php?p=soci&certificato=manca', 'bi-heart-pulse');
            }
            $posta = Posta::impostazioni();
            if (Promemoria::fermi($posta) || (Promemoria::accesi($posta) && $posta['pro_esito'] !== null)) {
                $cose[] = ['chiave' => 'promemoria', 'testo' => 'Promemoria via email da controllare', 'url' => 'index.php?p=configurazione#promemoria', 'icona' => 'bi-envelope-exclamation'];
            }
            $giorni = Backup::giorniDallUltima();
            if ($giorni === null || $giorni > self::GIORNI_BACKUP) {
                $cose[] = ['chiave' => 'backup', 'testo' => $giorni === null ? 'Fare la prima copia di sicurezza' : "Copia di sicurezza: l'ultima è di $giorni giorni fa", 'url' => 'index.php?p=configurazione#backup', 'icona' => 'bi-shield-check'];
            }
        }
        return $cose;
    }

    /**
     * R-HOME-2: uscite programmate, riunioni e lezioni che riguardano chi
     * guarda, dalla più vicina. Agli admin anche le riunioni di tutti gli
     * organi e le lezioni di tutti i corsi.
     *
     * @return list<array{data:string,ora:string,testo:string,dettaglio:string,url:string,icona:string}>
     */
    public static function appuntamenti(int $quanti = 6): array
    {
        Permessi::esigiAccesso();
        $admin = Permessi::isAdmin();
        $io = self::io();
        $tutti = [];
        foreach (Db::righe("SELECT id_pianificazione, data_inizio, data_fine, ora_inizio, tipo, topos, descrizione,
                                    EXISTS (SELECT 1 FROM partecipanti x WHERE x.id_pianificazione = pianificazione.id_pianificazione AND x.id_socio = ?) AS ci_sono
                              FROM pianificazione WHERE stato = 'programmata' AND COALESCE(data_fine, data_inizio) >= CURDATE() ORDER BY data_inizio LIMIT " . $quanti, [$io ?? 0]) as $p) {
            $tutti[] = ['data' => $p['data_inizio'], 'ora' => substr((string) $p['ora_inizio'], 0, 5), 'testo' => (string) ($p['topos'] ?: ($p['descrizione'] ?: 'Uscita')),
                        'dettaglio' => trim(($p['tipo'] ?? 'Uscita') . ($p['data_fine'] !== null && $p['data_fine'] !== $p['data_inizio'] ? ' · fino al ' . Viste::data($p['data_fine']) : '') . ($p['ci_sono'] ? ' · partecipi' : '')),
                        'url' => 'index.php?p=pianificazione-scheda&id=' . rawurlencode($p['id_pianificazione']), 'icona' => 'bi-signpost-2'];
        }
        foreach (Riunioni::prossime() as $r) {
            $giorno = substr($r['prima_convocazione'], 0, 10);
            if ($r['tipo'] === 'organo' && !$admin && !in_array($io, array_map('intval', array_column(Organi::componenti((int) $r['id_organo'], $giorno), 'id_socio')), true)) {
                continue;
            }
            $tutti[] = ['data' => $giorno, 'ora' => substr($r['prima_convocazione'], 11, 5), 'testo' => Riunioni::titolo($r), 'dettaglio' => (string) $r['luogo'],
                        'url' => 'index.php?p=riunione&id=' . rawurlencode($r['id_riunione']), 'icona' => 'bi-calendar-event'];
        }
        $miei = $admin ? '' : ' AND (c.id_direttore = ? OR EXISTS (SELECT 1 FROM corsi_istruttori ci WHERE ci.id_corso = c.id_corso AND ci.id_socio = ?)
                                     OR EXISTS (SELECT 1 FROM corsi_iscritti i WHERE i.id_corso = c.id_corso AND i.id_socio = ? AND i.ritirato_il IS NULL))';
        foreach (Db::righe("SELECT l.data, l.ora, l.titolo, l.tipo, c.id_corso, c.titolo AS corso FROM corsi_lezioni l JOIN corsi c ON c.id_corso = l.id_corso
                             WHERE l.data >= CURDATE() AND c.stato NOT IN ('concluso', 'annullato')$miei ORDER BY l.data, l.ora LIMIT " . $quanti, $admin ? [] : [$io ?? 0, $io ?? 0, $io ?? 0]) as $l) {
            $tutti[] = ['data' => $l['data'], 'ora' => substr((string) $l['ora'], 0, 5), 'testo' => $l['titolo'], 'dettaglio' => Scuola::TIPI_LEZIONE[$l['tipo']] . ' · ' . $l['corso'],
                        'url' => 'index.php?p=corso&id=' . rawurlencode($l['id_corso']), 'icona' => 'bi-mortarboard'];
        }
        usort($tutti, static fn(array $a, array $b): int => [$a['data'], $a['ora']] <=> [$b['data'], $b['ora']]);
        return array_slice($tutti, 0, $quanti);
    }

    /** I numeri del gruppo, per admin e tesoriere. @return array<string,mixed> */
    public static function inBreve(): array
    {
        Permessi::esigiContabile();
        $anno = (int) date('Y');
        $quote = array_count_values(array_column(Quote::elenco($anno), 'stato'));
        $articoli = Db::riga("SELECT COALESCE(SUM(in_giro), 0) AS in_giro, COALESCE(SUM(stato_scadenza = 'scaduto' AND giacenza > 0), 0) AS scaduti FROM (" . Magazzino::sqlArticoli() . ') x');
        return [
            'conti'        => Contabilita::conti(true),
            'soci'         => (int) Db::valore('SELECT COUNT(*) FROM soci WHERE attivo = 1'),
            'quote_pagate' => $quote['pagata'] ?? 0,
            'quote_dovute' => array_sum($quote) - ($quote['non_dovuta'] ?? 0),
            'in_giro'      => (int) $articoli['in_giro'],
            'scaduti'      => (int) $articoli['scaduti'],
        ];
    }

    /**
     * Quota, tessere, certificato medico e rimborsi di chi è collegato.
     *
     * @return array{quota:?array<string,mixed>,tessere:list<array<string,mixed>>,certificato:?string,rimborsi:list<array<string,mixed>>}|null
     */
    public static function mia(): ?array
    {
        $io = self::io();
        if ($io === null) {
            return null;
        }
        $anno = (int) date('Y');
        // Per ogni ente l'iscrizione più recente: si vede anche quella dell'anno scorso, da rinnovare.
        $tessere = [];
        foreach (Tesseramenti::diSocio($io) as $t) {
            if ((int) $t['anno'] <= $anno + 1) {
                $tessere[$t['sigla']] ??= $t;
            }
        }
        return [
            'quota'       => Quote::mia($anno),
            'tessere'     => array_values($tessere),
            'certificato' => Soci::certificato($io),
            'rimborsi'    => Db::righe("SELECT n.id_nota, n.data, n.stato, (SELECT SUM(r.importo) FROM note_spese_righe r WHERE r.id_nota = n.id_nota) AS totale
                                          FROM note_spese n WHERE n.id_socio = ? AND n.stato IN ('presentata', 'approvata') ORDER BY n.data", [$io]),
        ];
    }

    /** R-HOME-3: il materiale del gruppo ancora in mano a chi guarda. @return list<array<string,mixed>> */
    public static function mioMateriale(): array
    {
        $io = self::io();
        if ($io === null) {
            return [];
        }
        return Db::righe("SELECT u.tipo, u.id_dest, MAX(u.destinazione) AS destinazione, u.codice_articolo, MAX(m.label_articolo) AS label_articolo, SUM(u.n) AS pezzi FROM (
                SELECT 'attivita' AS tipo, a.id_attivita AS id_dest, CONCAT_WS(' ', a.tipo_attivita, NULLIF(a.topos_attivita, '')) AS destinazione, d.codice_articolo, d.numero_per_in_giro AS n
                  FROM dettaglio_trasferimento_attivita d JOIN trasferimento_materiale_attivita t USING (id_trasferimento_materiale_attivita)
                  JOIN attivita a ON a.id_attivita = t.id_attivita WHERE t.id_socio = ?
                UNION ALL
                SELECT 'progetto', p.id_progetto, p.descrizione_progetto, d.codice_articolo, d.numero_per_in_giro
                  FROM dettaglio_trasferimento_progetti d JOIN trasferimento_materiale_progetto t USING (id_trasferimento_materiale_progetto)
                  JOIN progetti p ON p.id_progetto = t.id_progetto WHERE t.id_socio = ?) u
              LEFT JOIN (" . Magazzino::sqlArticoli() . ') m ON m.codice_articolo = u.codice_articolo
             GROUP BY u.tipo, u.id_dest, u.codice_articolo HAVING pezzi > 0 ORDER BY destinazione, label_articolo', [$io, $io]);
    }

    /** Le ultime attività e uscite di progetto del gruppo. @return list<array<string,mixed>> */
    public static function ultime(int $quante = 5): array
    {
        Permessi::esigiAccesso();
        return Db::righe("SELECT * FROM (
                SELECT 'attivita-scheda' AS pagina, id_attivita AS id, data_attivita AS data, tipo_attivita AS tipo, topos_attivita AS luogo FROM attivita
                UNION ALL
                SELECT 'uscita', u.id_uscita, u.data_uscita, u.tipo_uscita, COALESCE(NULLIF(u.topos_uscita, ''), p.descrizione_progetto)
                  FROM uscite_di_progetto u JOIN progetti p ON p.id_progetto = u.progetto_padre) x
             ORDER BY data DESC, id LIMIT " . $quante);
    }

    private static function breve(mixed $s): string
    {
        return mb_strimwidth((string) $s, 0, 50, "…");
    }

    private static function io(): ?int
    {
        $s = Auth::utente()['id_socio'] ?? null;
        return $s === null ? null : (int) $s;
    }
}
