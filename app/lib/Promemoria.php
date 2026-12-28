<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Promemoria.php
 *  Descrizione ..: Promemoria automatici via email. Regole R-PRO-1…6.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.38.0 2026-12-28  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Il certificato dei soci si legge anche dalla scheda.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

/*
 * R-PRO-1  partono una volta al giorno, tra le 8 e le 20, dopo la prima
 *          pagina aperta da chiunque, anche quella di accesso. Non serve
 *          programmare niente sul server.
 * R-PRO-2  quota dell'anno non pagata: dal giorno scelto, al più ogni 30
 *          giorni e tre volte. Tessera dell'anno scorso non rinnovata: una
 *          volta per ente, dallo stesso giorno.
 * R-PRO-3  certificato medico: una volta, nei 30 giorni prima della
 *          scadenza; qualifica di istruttore: una volta, nei 90 giorni prima.
 * R-PRO-4  riunione: una volta, nei due giorni prima, a chi ha diritto di
 *          partecipare; non a chi ha appena ricevuto la convocazione.
 * R-PRO-5  al massimo 40 email al giorno: le altre il giorno dopo. Un
 *          indirizzo che rifiuta si riprova tre volte.
 * R-PRO-6  accesi o cambiati oggi, partono da domani: c'è il tempo di
 *          guardare l'elenco. Una copia ripristinata in un'altra cartella
 *          non manda niente finché non si riaccendono.
 */
final class Promemoria
{
    public const TIPI = [
        'pro_quota'    => ['Quota non pagata', 'Dal giorno scelto qui sotto, a chi non risulta in regola. Al massimo tre volte l\'anno, a 30 giorni l\'una dall\'altra.'],
        'pro_tessera'  => ['Tessera da rinnovare', 'Dallo stesso giorno, a chi l\'anno scorso era iscritto a SSI, CAI o altri enti e quest\'anno no. Una volta.'],
        'pro_scadenze' => ['Certificato medico e qualifiche in scadenza', 'Il certificato 30 giorni prima, la qualifica di istruttore 90 giorni prima. Una volta.'],
        'pro_riunioni' => ['Riunione vicina', 'Due giorni prima, a chi ha diritto di partecipare. Una volta.'],
    ];
    public const AL_GIORNO = 40;
    private const TENTATIVI = 3;

    // ------------------------------------------------------- impostazioni

    public static function accesi(array $imp): bool
    {
        foreach (array_keys(self::TIPI) as $k) {
            if ((int) ($imp[$k] ?? 0) === 1) {
                return true;
            }
        }
        return false;
    }

    /** Accesi, ma da un'altra cartella: è una copia ripristinata (R-PRO-6). */
    public static function fermi(array $imp): bool
    {
        return self::accesi($imp) && $imp['pro_cartella'] !== self::qui();
    }

    private static function qui(): string
    {
        return mb_substr(str_replace('\\', '/', GIC_ROOT), 0, 500);
    }

    /** @throws RegolaEccezione */
    public static function salva(array $d): void
    {
        Permessi::esigiAdmin();
        $n = static fn(string $k): int => is_string($d[$k] ?? null) && ctype_digit(trim($d[$k])) ? (int) trim($d[$k]) : 0;
        // Il 2001 non è bisestile: il 29 febbraio non c'è tutti gli anni.
        if (!checkdate($n('pro_mese'), $n('pro_giorno'), 2001)) {
            throw new RegolaEccezione('Il giorno da cui partono i solleciti non è valido.');
        }
        $valori = array_map(static fn(string $k): int => empty($d[$k]) ? 0 : 1, array_combine(array_keys(self::TIPI), array_keys(self::TIPI)));
        if (array_sum($valori) > 0 && !Posta::attiva()) {
            throw new RegolaEccezione('Prima accendi l\'invio delle email, qui sopra.');
        }
        Db::esegui('UPDATE email_impostazioni SET pro_quota = ?, pro_tessera = ?, pro_scadenze = ?, pro_riunioni = ?, pro_giorno = ?, pro_mese = ?,
                           pro_cartella = ?, pro_esito = NULL, pro_ultimo = ? WHERE id = 1',
            [...array_values($valori), $n('pro_giorno'), $n('pro_mese'), self::qui(), date('Y-m-d')]);
    }

    // ------------------------------------------------------------ invio

    /** Da index.php: se oggi non sono ancora partiti, partono dopo questa pagina. */
    public static function programma(): void
    {
        $ora = (int) date('G');
        if ($_SERVER['REQUEST_METHOD'] !== 'GET' || (($ora < 8 || $ora >= 20) && !Config::booleano('promemoria.sempre'))) {
            return;
        }
        try {
            $imp = Db::riga('SELECT * FROM email_impostazioni WHERE id = 1');
            if ($imp === null || $imp['modo'] === 'spento' || !self::accesi($imp) || self::fermi($imp) || ($imp['pro_ultimo'] !== null && $imp['pro_ultimo'] >= date('Y-m-d'))) {
                return;
            }
        } catch (Throwable) {
            return;
        }
        register_shutdown_function(static function (): void {
            // La sessione si libera subito: chi ha aperto la pagina non deve aspettare le email per il clic dopo.
            session_write_close();
            if (!Config::booleano('promemoria.sempre')) {
                Drive::chiudiRisposta();
            }
            ignore_user_abort(true);
            try {
                self::lavora();
            } catch (Throwable $ex) {
                error_log('GIC-PHP: promemoria: ' . $ex->getMessage());
            }
        });
    }

    private static function lavora(): void
    {
        $oggi = date('Y-m-d');
        // Chi scrive la data per primo manda le email; gli altri trovano già fatto.
        if (Db::esegui('UPDATE email_impostazioni SET pro_ultimo = ? WHERE id = 1 AND (pro_ultimo IS NULL OR pro_ultimo < ?)', [$oggi, $oggi])->rowCount() === 0) {
            return;
        }
        $esito = null;
        try {
            $messaggi = array_slice(self::daMandare($oggi)['messaggi'], 0, self::AL_GIORNO);
            if ($messaggi !== []) {
                $r = Posta::invia($messaggi, ['tipo' => 'promemoria']);
                $esito = $r['errori'] === [] ? null : 'Non partiti: ' . implode('; ', $r['errori']);
            }
        } catch (RegolaEccezione $ex) {
            $esito = $ex->getMessage();
        } catch (Throwable $ex) {
            error_log('GIC-PHP: promemoria: ' . $ex->getMessage());
            $esito = 'Errore del programma: il dettaglio è nel log del server.';
        }
        Db::esegui('UPDATE email_impostazioni SET pro_esito = ? WHERE id = 1', [$esito === null ? null : mb_substr($esito, 0, 500)]);
    }

    /**
     * Che cosa partirebbe nel giorno indicato, con le impostazioni di adesso.
     *
     * @return array{messaggi:list<array<string,mixed>>,senza:list<string>} «senza»: chi non ha un indirizzo valido
     */
    public static function daMandare(string $giorno): array
    {
        $imp = Posta::impostazioni();
        $voci = [];
        // Le riunioni per prime: se si arriva al limite del giorno, il resto può aspettare.
        if ((int) $imp['pro_riunioni'] === 1) {
            $voci = [...$voci, ...self::riunioni($giorno)];
        }
        if ((int) $imp['pro_scadenze'] === 1) {
            $voci = [...$voci, ...self::scadenze($giorno)];
        }
        $anno = (int) substr($giorno, 0, 4);
        if ($giorno >= sprintf('%04d-%02d-%02d', $anno, $imp['pro_mese'], $imp['pro_giorno'])) {
            if ((int) $imp['pro_quota'] === 1) {
                $voci = [...$voci, ...self::quote($anno)];
            }
            if ((int) $imp['pro_tessera'] === 1) {
                $voci = [...$voci, ...self::tessere($anno)];
            }
        }
        $gia = array_column(Db::righe("SELECT chiave, SUM(esito = 'inviata') AS inviate, SUM(esito = 'errore') AS errori, MAX(CASE WHEN esito = 'inviata' THEN inviata_il END) AS ultima
                                         FROM email_invii WHERE chiave IS NOT NULL GROUP BY chiave"), null, 'chiave');
        $gruppo = (string) (Configurazione::gruppo()['nome_gruppo'] ?? 'GIC-PHP');
        $messaggi = $senza = [];
        foreach ($voci as $v) {
            $g = $gia[$v['chiave']] ?? null;
            if ($g !== null && ((int) $g['errori'] >= self::TENTATIVI || (int) $g['inviate'] >= $v['volte']
                || ($g['ultima'] !== null && $g['ultima'] > date('Y-m-d H:i:s', strtotime("$giorno 23:59:59 -30 days"))))) {
                continue;
            }
            $email = trim((string) $v['email']);
            if (!Posta::indirizzoValido($email)) {
                $senza[] = $v['nome'];
                continue;
            }
            $messaggi[] = ['a' => $email, 'nome' => $v['nome'], 'id_socio' => $v['id_socio'], 'id_riunione' => $v['id_riunione'] ?? null, 'chiave' => $v['chiave'],
                           'oggetto' => $v['oggetto'], 'testo' => "Ciao {$v['chi']},\n\n{$v['testo']}\n\n$gruppo\n\n-- \nPromemoria automatico."];
        }
        return ['messaggi' => $messaggi, 'senza' => array_values(array_unique($senza))];
    }

    // ------------------------------------------------------ i quattro tipi

    /** @return list<array<string,mixed>> */
    private static function quote(int $anno): array
    {
        $contatti = self::contatti();
        $iban = trim((string) (Ricevute::impostazioni()['iban'] ?? ''));
        $voci = [];
        foreach (Quote::daSollecitare($anno) as $s) {
            $c = $contatti[(int) $s['id_socio']] ?? null;
            if ($c === null) {
                continue;
            }
            $quanto = $s['quota'] !== null ? ' di ' . Contabilita::euro($s['quota']) . ' euro' : '';
            $voci[] = $c + ['chiave' => "quota:$anno:{$s['id_socio']}", 'volte' => 3, 'oggetto' => "Quota associativa $anno",
                'testo' => "la tua quota associativa $anno$quanto non risulta ancora pagata." . ($iban !== '' ? "\nPuoi versarla con un bonifico all'IBAN $iban,\nscrivendo nella causale «Quota $anno {$c['nome']}»." : '')
                    . "\n\nSe l'hai già pagata, avvisaci: forse manca solo la registrazione."];
        }
        return $voci;
    }

    /** @return list<array<string,mixed>> */
    private static function tessere(int $anno): array
    {
        $contatti = self::contatti();
        $voci = [];
        foreach (Db::righe('SELECT i.id_socio, i.id_ente, e.sigla FROM iscrizioni_enti i JOIN enti e ON e.id_ente = i.id_ente AND e.attivo = 1
                             WHERE i.anno = ? AND NOT EXISTS (SELECT 1 FROM iscrizioni_enti n WHERE n.id_socio = i.id_socio AND n.id_ente = i.id_ente AND n.anno >= ?)
                             ORDER BY e.posizione, i.id_socio', [$anno - 1, $anno]) as $t) {
            if (isset($contatti[(int) $t['id_socio']])) {
                $voci[] = $contatti[(int) $t['id_socio']] + ['chiave' => "tessera:$anno:{$t['id_ente']}:{$t['id_socio']}", 'volte' => 1, 'oggetto' => "Tessera {$t['sigla']} $anno da rinnovare",
                    'testo' => "l'anno scorso eri iscritto/a: {$t['sigla']}. Per il $anno il rinnovo non risulta.\n\nSe vuoi rinnovare, o se l'hai già fatto per conto tuo, faccelo sapere."];
            }
        }
        return $voci;
    }

    /** @return list<array<string,mixed>> */
    private static function scadenze(string $giorno): array
    {
        $contatti = self::contatti();
        $voci = [];
        $testo = static fn(string $data): string => "il tuo certificato medico scade il " . Viste::data($data) . ".\n\nQuando l'hai rinnovato, portacelo o mandacelo.";
        foreach (Db::righe('SELECT id_socio, scade FROM ' . Soci::sqlCertificati() . ' ce WHERE scade BETWEEN ? AND ? + INTERVAL 30 DAY', [$giorno, $giorno]) as $c) {
            if (isset($contatti[(int) $c['id_socio']])) {
                $voci[] = $contatti[(int) $c['id_socio']] + ['chiave' => "certificato:{$c['scade']}:{$c['id_socio']}", 'volte' => 1, 'oggetto' => 'Certificato medico in scadenza', 'testo' => $testo($c['scade'])];
            }
        }
        // Gli allievi esterni solo finché il corso è in piedi.
        foreach (Db::righe("SELECT a.id_allievo, a.nome, a.cognome, a.email, MAX(i.certificato_scadenza) AS scade FROM corsi_iscritti i JOIN allievi a ON a.id_allievo = i.id_allievo
                              JOIN corsi c ON c.id_corso = i.id_corso WHERE a.id_socio IS NULL AND i.ritirato_il IS NULL AND c.stato NOT IN ('concluso', 'annullato')
                             GROUP BY a.id_allievo, a.nome, a.cognome, a.email HAVING scade BETWEEN ? AND ? + INTERVAL 30 DAY", [$giorno, $giorno]) as $a) {
            $voci[] = ['id_socio' => null, 'nome' => "{$a['cognome']}, {$a['nome']}", 'chi' => $a['nome'], 'email' => $a['email'], 'chiave' => "certificato:{$a['scade']}:{$a['id_allievo']}",
                       'volte' => 1, 'oggetto' => 'Certificato medico in scadenza', 'testo' => $testo($a['scade'])];
        }
        foreach (Db::righe('SELECT id_qualifica, id_socio, titolo, scadenza FROM scuola_qualifiche WHERE scadenza BETWEEN ? AND ? + INTERVAL ' . Scuola::GIORNI_AVVISO_QUALIFICA . ' DAY',
            [$giorno, $giorno]) as $q) {
            if (isset($contatti[(int) $q['id_socio']])) {
                $voci[] = $contatti[(int) $q['id_socio']] + ['chiave' => "qualifica:{$q['scadenza']}:{$q['id_qualifica']}", 'volte' => 1, 'oggetto' => 'Qualifica in scadenza',
                    'testo' => "la tua qualifica «{$q['titolo']}» scade il " . Viste::data($q['scadenza']) . ".\n\nQuando l'hai rinnovata, facci avere la data nuova."];
            }
        }
        return $voci;
    }

    /** @return list<array<string,mixed>> */
    private static function riunioni(string $giorno): array
    {
        $contatti = self::contatti();
        $app = (string) (Posta::impostazioni()['indirizzo_app'] ?? '');
        $voci = [];
        foreach (Riunioni::prossime() as $r) {
            $quando = substr($r['prima_convocazione'], 0, 10);
            if ($quando < $giorno || $quando > date('Y-m-d', strtotime("$giorno +2 days")) || ($quando === date('Y-m-d') && $r['prima_convocazione'] < date('Y-m-d H:i:s'))) {
                continue;
            }
            $fresche = array_map('intval', array_column(Db::righe("SELECT DISTINCT id_socio FROM email_invii WHERE id_riunione = ? AND tipo = 'convocazione' AND esito = 'inviata'
                AND id_socio IS NOT NULL AND inviata_il > UTC_TIMESTAMP() - INTERVAL 2 DAY", [$r['id_riunione']]), 'id_socio'));
            $testo = 'ti ricordiamo: ' . Riunioni::titolo($r) . ",\n" . Riunioni::quando($r['prima_convocazione'])
                . ($r['seconda_convocazione'] ? ",\nin seconda convocazione " . Riunioni::quando($r['seconda_convocazione']) : '') . ".\nLuogo: {$r['luogo']}"
                . ($r['collegamento'] ? "\nCollegamento: {$r['collegamento']}" : '')
                . ($app !== '' ? "\n\nOrdine del giorno: $app/index.php?p=riunione&id=" . rawurlencode($r['id_riunione']) : '');
            foreach (Riunioni::aventiDiritto($r) as $a) {
                $id = (int) $a['id_socio'];
                if (isset($contatti[$id]) && !in_array($id, $fresche, true)) {
                    // Con la data nella chiave, una riunione spostata si ricorda di nuovo.
                    $voci[] = $contatti[$id] + ['chiave' => "riunione:{$r['id_riunione']}:$quando:$id", 'id_riunione' => $r['id_riunione'], 'volte' => 1,
                        'oggetto' => 'Promemoria: ' . Riunioni::titolo($r) . ' del ' . Viste::data($quando), 'testo' => $testo];
                }
            }
        }
        return $voci;
    }

    /** I soci attivi con il loro indirizzo. @return array<int,array{id_socio:int,nome:string,chi:string,email:?string}> */
    private static function contatti(): array
    {
        static $soci = null;
        if ($soci === null) {
            $soci = [];
            foreach (Db::righe('SELECT s.id_socio, s.label_socio, s.nome, r.email FROM soci s LEFT JOIN soci_riservati r ON r.id_socio = s.id_socio WHERE s.attivo = 1') as $s) {
                $soci[(int) $s['id_socio']] = ['id_socio' => (int) $s['id_socio'], 'nome' => (string) $s['label_socio'], 'chi' => (string) $s['nome'], 'email' => $s['email']];
            }
        }
        return $soci;
    }
}
