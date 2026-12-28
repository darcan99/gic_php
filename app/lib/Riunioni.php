<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Riunioni.php
 *  Descrizione ..: Assemblee dei soci e riunioni degli organi: convocazione
 *                  con l'ordine del giorno, presenze e deleghe con il numero
 *                  legale, verbale per punto, delibere, chiusura con la
 *                  numerazione del libro dei verbali. Modulo nuovo.
 *
 *                  Regole:
 *                    R-RIU-1  convocazione: data, ora e luogo, almeno un
 *                             punto all'ordine del giorno; la seconda
 *                             convocazione viene dopo la prima;
 *                    R-RIU-2  presenze: un delegato deve essere presente; un
 *                             socio porta al più le deleghe stabilite in
 *                             Configurazione; negli organi niente deleghe;
 *                    R-RIU-3  i voti di una delibera non superano i votanti
 *                             (presenti più deleghe);
 *                    R-RIU-4  si chiude il verbale di una riunione già
 *                             iniziata, con presidente, segretario, verbale
 *                             di ogni punto e numero legale raggiunto nella
 *                             convocazione in cui si è tenuta;
 *                    R-RIU-5  alla chiusura verbale e delibere prendono il
 *                             numero successivo del libro per l'anno, senza
 *                             buchi e nell'ordine delle date; si riapre solo
 *                             l'ultimo verbale del libro, e chiuso non si
 *                             modifica né si elimina;
 *                    R-RIU-6  i soci leggono convocazioni e verbali chiusi;
 *                             le bozze e le modifiche sono degli admin;
 *                    R-RIU-7  la convocazione per email parte per le
 *                             riunioni convocate, agli aventi diritto con
 *                             l'indirizzo; di norma solo a chi non l'ha
 *                             ancora ricevuta.
 *  Versione .....: 0.38.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.13.0 2026-12-17  D.Candela  Prima stesura.
 *  0.14.0 2026-12-17  D.Candela  Invio della convocazione per email ai soci con l'indirizzo (R-RIU-7).
 *  0.19.0 2026-12-17  D.Candela  Una riunione con documenti in archivio non si elimina (R-ARCH-6).
 *  0.28.0 2026-12-23  D.Candela  Diritto di voto: conta l'anno della quota, e vota anche chi non deve versarla.
 *  0.38.0 2026-12-28  D.Candela  Un promemoria non vale come convocazione ricevuta.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

final class Riunioni
{
    public const STATI = ['convocata' => 'Convocata', 'svolta' => 'Svolta', 'annullata' => 'Annullata'];

    /** «Assemblea ordinaria», «Riunione del Consiglio direttivo»… */
    public static function titolo(array $r): string
    {
        if ($r['tipo'] === 'assemblea') {
            return 'Assemblea ' . ($r['straordinaria'] ? 'straordinaria' : 'ordinaria') . ' dei soci';
        }
        return 'Riunione: ' . ($r['nome_organo'] ?? 'organo');
    }

    public static function nomeLibro(string $libro): string
    {
        if ($libro === 'A') {
            return 'Assemblee dei soci';
        }
        return (string) (Db::valore('SELECT nome FROM organi WHERE id_organo = ?', [(int) substr($libro, 1)]) ?? 'Organo');
    }

    // ------------------------------------------------------------- lettura

    private static function sqlRiunioni(): string
    {
        return 'SELECT r.*, o.nome AS nome_organo, (SELECT COUNT(*) FROM delibere d WHERE d.id_riunione = r.id_riunione) AS n_delibere
                  FROM riunioni r LEFT JOIN organi o ON o.id_organo = r.id_organo';
    }

    /** @return array{anno:int,libro:string,stato:string} */
    public static function filtri(array $get): array
    {
        $anno = (int) ($get['anno'] ?? 0);
        $libro = (string) ($get['libro'] ?? '');
        $stato = (string) ($get['stato'] ?? '');
        return ['anno' => $anno >= 1900 && $anno <= 2999 ? $anno : 0, 'libro' => preg_match('/^(A|O\d{1,9})$/', $libro) ? $libro : '',
                'stato' => isset(self::STATI[$stato]) ? $stato : ''];
    }

    /** @return list<array<string,mixed>> */
    public static function elenco(array $f): array
    {
        $dove = ['1 = 1'];
        $par = [];
        if ($f['anno'] > 0) {
            $dove[] = 'YEAR(r.prima_convocazione) = ?';
            $par[] = $f['anno'];
        }
        if ($f['libro'] !== '') {
            $dove[] = 'r.libro = ?';
            $par[] = $f['libro'];
        }
        if ($f['stato'] !== '') {
            $dove[] = 'r.stato = ?';
            $par[] = $f['stato'];
        }
        return Db::righe(self::sqlRiunioni() . ' WHERE ' . implode(' AND ', $dove) . ' ORDER BY r.prima_convocazione DESC', $par);
    }

    /** Le prossime convocate, per la pagina iniziale e la testa dell'elenco. @return list<array<string,mixed>> */
    public static function prossime(): array
    {
        return Db::righe(self::sqlRiunioni() . " WHERE r.stato = 'convocata' AND COALESCE(r.seconda_convocazione, r.prima_convocazione) >= ? ORDER BY r.prima_convocazione",
            [date('Y-m-d 00:00:00')]);
    }

    /** @return list<int> */
    public static function anni(): array
    {
        return array_map('intval', array_column(Db::righe('SELECT DISTINCT YEAR(prima_convocazione) AS a FROM riunioni ORDER BY a DESC'), 'a'));
    }

    /** @return array<string,mixed>|null con punti (e delibere), presenze */
    public static function scheda(string $id): ?array
    {
        $r = Db::riga(self::sqlRiunioni() . ' WHERE r.id_riunione = ?', [$id]);
        if ($r === null) {
            return null;
        }
        $r['punti'] = Db::righe('SELECT * FROM riunioni_punti WHERE id_riunione = ? ORDER BY posizione', [$id]);
        $delibere = Db::righe('SELECT * FROM delibere WHERE id_riunione = ? ORDER BY posizione', [$id]);
        foreach ($r['punti'] as &$p) {
            $p['delibere'] = array_values(array_filter($delibere, static fn(array $d): bool => $d['id_punto'] === $p['id_punto']));
        }
        unset($p);
        $r['presenze'] = Db::righe('SELECT p.*, d.label_socio AS nome_delegato FROM presenze p LEFT JOIN soci d ON d.id_socio = p.id_delegato
                                     WHERE p.id_riunione = ? ORDER BY p.modo DESC, p.nome_socio', [$id]);
        $r['chiusa'] = $r['verbale_chiuso_il'] !== null;
        return $r;
    }

    /** Le delibere, per il registro. @return list<array<string,mixed>> */
    public static function delibere(array $f): array
    {
        $dove = ['d.numero IS NOT NULL'];
        $par = [];
        if ($f['anno'] > 0) {
            $dove[] = 'd.anno = ?';
            $par[] = $f['anno'];
        }
        if ($f['libro'] !== '') {
            $dove[] = 'd.libro = ?';
            $par[] = $f['libro'];
        }
        return Db::righe('SELECT d.*, p.titolo AS punto, r.prima_convocazione, r.tipo, r.straordinaria, r.id_organo, o.nome AS nome_organo, r.numero AS numero_verbale
                            FROM delibere d JOIN riunioni_punti p ON p.id_punto = d.id_punto JOIN riunioni r ON r.id_riunione = d.id_riunione
                            LEFT JOIN organi o ON o.id_organo = r.id_organo
                           WHERE ' . implode(' AND ', $dove) . ' ORDER BY d.anno DESC, d.libro, d.numero DESC', $par);
    }

    // ----------------------------------------------------- numero legale

    /** La regola del numero legale per la convocazione. */
    public static function regola(array $r, string $convocazione, ?array $imp = null): string
    {
        $imp ??= Organi::impostazioni();
        if ($r['tipo'] === 'organo') {
            return $imp['quorum_organi'];
        }
        return $imp['quorum_' . ($r['straordinaria'] ? 'straordinaria' : 'ordinaria') . '_' . ($convocazione === 'seconda' ? 'seconda' : 'prima')];
    }

    /**
     * Chi ha diritto di voto alla data della riunione: i soci attivi (con la
     * quota dell'anno, se la Configurazione lo chiede) per un'assemblea, i
     * componenti in carica per un organo.
     *
     * @return list<array{id_socio:int,nome:string}>
     */
    public static function aventiDiritto(array $r, ?array $imp = null): array
    {
        $data = substr((string) $r['prima_convocazione'], 0, 10);
        if ($r['tipo'] === 'organo') {
            return Organi::componenti((int) $r['id_organo'], $data);
        }
        $imp ??= Organi::impostazioni();
        $quota = $imp['voto_solo_quota']
            ? " AND (EXISTS (SELECT 1 FROM ricevute q WHERE q.id_socio = s.id_socio AND q.annullata = 0 AND q.anno_quota = " . (int) substr($data, 0, 4) . ')
                    OR EXISTS (SELECT 1 FROM tipologie_socio t WHERE t.id_tipologia = s.id_tipologia AND t.quota = 0))'
            : '';
        return Db::righe("SELECT s.id_socio, s.label_socio AS nome FROM soci s WHERE s.attivo = 1$quota ORDER BY s.label_socio");
    }

    /**
     * Il conto del numero legale nella convocazione indicata.
     *
     * @return array{aventi:int,presenti:int,deleghe:int,votanti:int,regola:string,servono:int,raggiunto:bool}
     */
    public static function quorum(array $r, string $convocazione): array
    {
        $aventi = $r['aventi_diritto'] !== null ? (int) $r['aventi_diritto'] : count(self::aventiDiritto($r));
        $presenti = count(array_filter($r['presenze'], static fn(array $p): bool => $p['modo'] === 'presente'));
        $deleghe = count($r['presenze']) - $presenti;
        $regola = self::regola($r, $convocazione);
        $servono = Organi::servono($regola, $aventi);
        return ['aventi' => $aventi, 'presenti' => $presenti, 'deleghe' => $deleghe, 'votanti' => $presenti + $deleghe,
                'regola' => $regola, 'servono' => $servono, 'raggiunto' => $aventi > 0 && $presenti + $deleghe >= $servono];
    }

    // ---------------------------------------------------------- scrittura

    /** @throws RegolaEccezione se non si può più modificare */
    private static function aperta(string $id): array
    {
        $r = Db::riga(self::sqlRiunioni() . ' WHERE r.id_riunione = ?', [$id]) ?? throw new RegolaEccezione('Riunione non trovata.');
        if ($r['verbale_chiuso_il'] !== null) {
            throw new RegolaEccezione('Il verbale è chiuso: la riunione non si modifica. Se serve, riaprilo.');
        }
        if ($r['stato'] === 'annullata') {
            throw new RegolaEccezione('La riunione è annullata.');
        }
        return $r;
    }

    /**
     * Convocazione nuova o corretta. «punti»: un punto dell'ordine del giorno
     * per riga; un punto che resta con lo stesso titolo tiene verbale e
     * delibere.
     *
     * @throws RegolaEccezione
     */
    public static function salva(?string $id, array $d): string
    {
        Permessi::esigiAdmin();
        if ($id !== null) {
            self::aperta($id);
        }
        $chi = (string) ($d['chi'] ?? '');
        if ($chi === 'assemblea') {
            $organo = null;
            $straordinaria = empty($d['straordinaria']) ? 0 : 1;
            $libro = 'A';
        } elseif (preg_match('/^O(\d+)$/', $chi, $m) && Db::valore('SELECT 1 FROM organi WHERE id_organo = ? AND attivo = 1', [(int) $m[1]])) {
            $organo = (int) $m[1];
            $straordinaria = 0;
            $libro = 'O' . $organo;
        } else {
            throw new RegolaEccezione('Scegli se è un\'assemblea dei soci o la riunione di un organo.');
        }
        $prima = self::dataOra($d['prima_data'] ?? '', $d['prima_ora'] ?? '', 'prima convocazione', true);
        $seconda = self::dataOra($d['seconda_data'] ?? '', $d['seconda_ora'] ?? '', 'seconda convocazione', false);
        if ($seconda !== null && $seconda <= $prima) {
            throw new RegolaEccezione('La seconda convocazione viene dopo la prima.');
        }
        $luogo = Campi::testo($d['luogo'] ?? '', 255, 'Luogo') ?? throw new RegolaEccezione('Indica il luogo (o «in videoconferenza»).');
        $collegamento = Campi::testo($d['collegamento'] ?? '', 500, 'Collegamento');
        $note = Campi::testo($d['note_convocazione'] ?? '', 5000, 'Note');
        $punti = array_values(array_filter(array_map(static fn(string $t): string => trim(preg_replace('/^\s*\d+[.)]\s*/', '', $t)),
            preg_split('/\R/', is_string($d['punti'] ?? null) ? $d['punti'] : '')), static fn(string $t): bool => $t !== ''));
        if ($punti === []) {
            throw new RegolaEccezione('Scrivi l\'ordine del giorno: un punto per riga.');
        }
        foreach ($punti as $t) {
            if (mb_strlen($t) > 255) {
                throw new RegolaEccezione('Ogni punto dell\'ordine del giorno sta in 255 caratteri.');
            }
        }
        return (string) Db::transazione(static function () use ($id, $chi, $organo, $straordinaria, $libro, $prima, $seconda, $luogo, $collegamento, $note, $punti): string {
            if ($id === null) {
                $id = Testo::uuid();
                Db::esegui('INSERT INTO riunioni (id_riunione, tipo, straordinaria, id_organo, libro, prima_convocazione, seconda_convocazione, luogo, collegamento, note_convocazione, creata_il, modificata_il)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
                    [$id, $organo === null ? 'assemblea' : 'organo', $straordinaria, $organo, $libro, $prima, $seconda, $luogo, $collegamento, $note]);
            } else {
                Db::esegui('UPDATE riunioni SET tipo = ?, straordinaria = ?, id_organo = ?, libro = ?, prima_convocazione = ?, seconda_convocazione = ?, luogo = ?,
                                   collegamento = ?, note_convocazione = ?, modificata_il = UTC_TIMESTAMP() WHERE id_riunione = ?',
                    [$organo === null ? 'assemblea' : 'organo', $straordinaria, $organo, $libro, $prima, $seconda, $luogo, $collegamento, $note, $id]);
                Db::esegui('UPDATE delibere SET libro = ? WHERE id_riunione = ?', [$libro, $id]);
            }
            // I punti: chi tiene il titolo tiene verbale e delibere.
            $esistenti = Db::righe('SELECT id_punto, titolo FROM riunioni_punti WHERE id_riunione = ? ORDER BY posizione', [$id]);
            Db::esegui('UPDATE riunioni_punti SET posizione = posizione + 1000 WHERE id_riunione = ?', [$id]);
            $tenuti = [];
            foreach ($punti as $i => $titolo) {
                $trovato = null;
                foreach ($esistenti as $k => $e) {
                    if ($e['titolo'] === $titolo) {
                        $trovato = $e['id_punto'];
                        unset($esistenti[$k]);
                        break;
                    }
                }
                if ($trovato !== null) {
                    Db::esegui('UPDATE riunioni_punti SET posizione = ? WHERE id_punto = ?', [$i + 1, $trovato]);
                } else {
                    $trovato = Testo::uuid();
                    Db::esegui('INSERT INTO riunioni_punti (id_punto, id_riunione, posizione, titolo) VALUES (?, ?, ?, ?)', [$trovato, $id, $i + 1, $titolo]);
                }
                $tenuti[] = $trovato;
            }
            foreach ($esistenti as $e) {
                Db::esegui('DELETE FROM riunioni_punti WHERE id_punto = ?', [$e['id_punto']]);
            }
            return $id;
        });
    }

    private static function dataOra(mixed $data, mixed $ora, string $cosa, bool $obbligatoria): ?string
    {
        $data = trim(is_string($data) ? $data : '');
        $ora = trim(is_string($ora) ? $ora : '');
        if ($data === '' && $ora === '' && !$obbligatoria) {
            return null;
        }
        $d = Campi::data($data, "La data della $cosa non è valida.");
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $ora)) {
            throw new RegolaEccezione("Indica l'ora della $cosa.");
        }
        return "$d $ora:00";
    }

    public static function annulla(string $id): void
    {
        Permessi::esigiAdmin();
        self::aperta($id);
        Db::esegui("UPDATE riunioni SET stato = 'annullata', modificata_il = UTC_TIMESTAMP() WHERE id_riunione = ?", [$id]);
    }

    public static function ripristina(string $id): void
    {
        Permessi::esigiAdmin();
        Db::esegui("UPDATE riunioni SET stato = 'convocata', modificata_il = UTC_TIMESTAMP() WHERE id_riunione = ? AND stato = 'annullata'", [$id]);
    }

    public static function elimina(string $id): void
    {
        Permessi::esigiAdmin();
        $r = Db::riga('SELECT verbale_chiuso_il FROM riunioni WHERE id_riunione = ?', [$id]) ?? throw new RegolaEccezione('Riunione non trovata.');
        if ($r['verbale_chiuso_il'] !== null) {
            throw new RegolaEccezione('Il verbale è chiuso e numerato: la riunione non si elimina.');
        }
        Archivio::bloccaSeCollegati('riunione', $id, 'La riunione');
        Db::esegui('DELETE FROM riunioni WHERE id_riunione = ?', [$id]);
    }

    /**
     * R-RIU-2. $modi[id_socio] = assente|presente|delega; $delegati[id_socio] = chi porta la delega.
     *
     * @throws RegolaEccezione
     */
    public static function salvaPresenze(string $id, array $modi, array $delegati): void
    {
        Permessi::esigiAdmin();
        $r = self::aperta($id);
        $imp = Organi::impostazioni();
        $aventi = array_column(self::aventiDiritto($r, $imp), 'nome', 'id_socio');
        $presenti = [];
        $deleghe = [];
        foreach ($modi as $socio => $modo) {
            $socio = (int) $socio;
            if (!isset($aventi[$socio]) || !in_array($modo, ['presente', 'delega'], true)) {
                continue;
            }
            if ($modo === 'presente') {
                $presenti[$socio] = true;
            } else {
                $deleghe[$socio] = (int) ($delegati[$socio] ?? 0);
            }
        }
        if ($deleghe !== [] && $r['tipo'] === 'organo') {
            throw new RegolaEccezione('Nelle riunioni degli organi non si vota per delega.');
        }
        $conta = [];
        foreach ($deleghe as $socio => $a) {
            if (!isset($presenti[$a])) {
                throw new RegolaEccezione("La delega di {$aventi[$socio]} va a un socio presente.");
            }
            $conta[$a] = ($conta[$a] ?? 0) + 1;
            if ($conta[$a] > (int) $imp['deleghe_massime']) {
                throw new RegolaEccezione("{$aventi[$a]} porta più di {$imp['deleghe_massime']} deleghe, il massimo stabilito.");
            }
        }
        Db::transazione(static function () use ($id, $presenti, $deleghe, $aventi): void {
            Db::esegui('DELETE FROM presenze WHERE id_riunione = ?', [$id]);
            foreach (array_keys($presenti) as $s) {
                Db::esegui("INSERT INTO presenze (id_presenza, id_riunione, id_socio, nome_socio, modo) VALUES (?, ?, ?, ?, 'presente')", [Testo::uuid(), $id, $s, $aventi[$s]]);
            }
            foreach ($deleghe as $s => $a) {
                Db::esegui("INSERT INTO presenze (id_presenza, id_riunione, id_socio, nome_socio, modo, id_delegato) VALUES (?, ?, ?, ?, 'delega', ?)", [Testo::uuid(), $id, $s, $aventi[$s], $a]);
            }
            Db::esegui('UPDATE riunioni SET modificata_il = UTC_TIMESTAMP() WHERE id_riunione = ?', [$id]);
        });
    }

    /**
     * Il verbale in bozza: dati della seduta, testo per punto, delibere.
     * $d['delibere'][id_punto][i] = testo|favorevoli|contrari|astenuti|esito
     *
     * @throws RegolaEccezione
     */
    public static function salvaVerbale(string $id, array $d): void
    {
        Permessi::esigiAdmin();
        $r = self::aperta($id);
        $tenuta = (string) ($d['tenuta_in'] ?? '');
        if ($tenuta !== '' && !in_array($tenuta, ['prima', 'seconda'], true)) {
            $tenuta = '';
        }
        if ($tenuta === 'seconda' && $r['seconda_convocazione'] === null) {
            throw new RegolaEccezione('La riunione non ha una seconda convocazione.');
        }
        $ora = static function (mixed $v, string $cosa): ?string {
            $v = trim(is_string($v) ? $v : '');
            if ($v === '') {
                return null;
            }
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) {
                throw new RegolaEccezione("L'ora di $cosa non è valida.");
            }
            return "$v:00";
        };
        $inizio = $ora($d['ora_inizio'] ?? '', 'inizio');
        $fine = $ora($d['ora_fine'] ?? '', 'fine');
        $presenze = Db::righe('SELECT modo FROM presenze WHERE id_riunione = ?', [$id]);
        $votanti = count($presenze);
        $punti = array_column(Db::righe('SELECT id_punto, titolo FROM riunioni_punti WHERE id_riunione = ? ORDER BY posizione', [$id]), 'titolo', 'id_punto');
        $testi = is_array($d['verbale'] ?? null) ? $d['verbale'] : [];
        $delibere = [];
        foreach ((is_array($d['delibere'] ?? null) ? $d['delibere'] : []) as $punto => $righe) {
            if (!isset($punti[$punto]) || !is_array($righe)) {
                continue;
            }
            $n = 0;
            foreach ($righe as $x) {
                if (!is_array($x) || !empty($x['togli'])) {
                    continue;
                }
                $testo = Campi::testo($x['testo'] ?? '', 5000, 'Delibera');
                if ($testo === null) {
                    continue;
                }
                $voti = [];
                foreach (['favorevoli', 'contrari', 'astenuti'] as $k) {
                    $v = trim(is_string($x[$k] ?? null) ? $x[$k] : '');
                    if ($v !== '' && !ctype_digit($v)) {
                        throw new RegolaEccezione("Delibera sul punto «{$punti[$punto]}»: i voti sono numeri interi.");
                    }
                    $voti[$k] = $v === '' ? null : (int) $v;
                }
                if ($votanti > 0 && array_sum($voti) > $votanti) {
                    throw new RegolaEccezione("Delibera sul punto «{$punti[$punto]}»: " . array_sum($voti) . " voti, ma i votanti sono $votanti.");
                }
                $esito = (string) ($x['esito'] ?? '');
                if (!in_array($esito, ['approvata', 'respinta'], true)) {
                    throw new RegolaEccezione("Delibera sul punto «{$punti[$punto]}»: indica se è approvata o respinta.");
                }
                $delibere[] = [$punto, ++$n, $testo, $voti, $esito];
            }
        }
        Db::transazione(static function () use ($id, $r, $tenuta, $inizio, $fine, $d, $punti, $testi, $delibere): void {
            Db::esegui('UPDATE riunioni SET tenuta_in = ?, ora_inizio = ?, ora_fine = ?, presidente = ?, segretario = ?, modificata_il = UTC_TIMESTAMP() WHERE id_riunione = ?',
                [$tenuta ?: null, $inizio, $fine, Campi::testo($d['presidente'] ?? '', 204, 'Presidente'), Campi::testo($d['segretario'] ?? '', 204, 'Segretario'), $id]);
            foreach (array_keys($punti) as $p) {
                if (array_key_exists($p, $testi)) {
                    Db::esegui('UPDATE riunioni_punti SET verbale = ? WHERE id_punto = ?', [Campi::testo($testi[$p], 65000, 'Verbale'), $p]);
                }
            }
            Db::esegui('DELETE FROM delibere WHERE id_riunione = ?', [$id]);
            foreach ($delibere as [$punto, $pos, $testo, $voti, $esito]) {
                Db::esegui('INSERT INTO delibere (id_delibera, id_riunione, id_punto, posizione, libro, testo, favorevoli, contrari, astenuti, esito) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [Testo::uuid(), $id, $punto, $pos, $r['libro'], $testo, $voti['favorevoli'], $voti['contrari'], $voti['astenuti'], $esito]);
            }
        });
    }

    /**
     * R-RIU-4 e R-RIU-5.
     *
     * @throws RegolaEccezione
     */
    public static function chiudi(string $id): void
    {
        Permessi::esigiAdmin();
        Db::transazione(static function () use ($id): void {
            $base = self::aperta($id);
            $r = self::scheda($id);
            $data = (string) $r['prima_convocazione'];
            if ($data > date('Y-m-d H:i:s')) {
                throw new RegolaEccezione('La riunione non è ancora cominciata.');
            }
            $mancano = [];
            if ($r['tenuta_in'] === null) {
                $mancano[] = 'in quale convocazione si è tenuta';
            }
            if ($r['presidente'] === null || $r['segretario'] === null) {
                $mancano[] = 'presidente e segretario';
            }
            foreach ($r['punti'] as $p) {
                if (trim((string) $p['verbale']) === '') {
                    $mancano[] = 'il verbale del punto «' . $p['titolo'] . '»';
                }
            }
            if ($mancano !== []) {
                throw new RegolaEccezione('Per chiudere il verbale manca: ' . implode('; ', $mancano) . '.');
            }
            $aventi = count(self::aventiDiritto($r));
            $r['aventi_diritto'] = $aventi;
            $q = self::quorum($r, $r['tenuta_in']);
            if (!$q['raggiunto']) {
                throw new RegolaEccezione("Numero legale non raggiunto: votanti {$q['votanti']} su $aventi aventi diritto, ne servono {$q['servono']} ("
                    . Organi::QUORUM[$q['regola']] . ').');
            }
            $anno = (int) substr($data, 0, 4);
            // Il libro si blocca per anno: due chiusure insieme non prendono lo stesso numero.
            Db::righe('SELECT id_riunione FROM riunioni WHERE libro = ? AND anno = ? FOR UPDATE', [$base['libro'], $anno]);
            $ultima = Db::riga('SELECT numero, prima_convocazione FROM riunioni WHERE libro = ? AND anno = ? AND numero IS NOT NULL ORDER BY numero DESC LIMIT 1', [$base['libro'], $anno]);
            if ($ultima !== null && $ultima['prima_convocazione'] > $data) {
                throw new RegolaEccezione("Il verbale n. {$ultima['numero']}/$anno è di una riunione successiva: i verbali si chiudono nell'ordine delle date.");
            }
            $numero = (int) ($ultima['numero'] ?? 0) + 1;
            $delibera = (int) Db::valore('SELECT COALESCE(MAX(numero), 0) FROM delibere WHERE libro = ? AND anno = ?', [$base['libro'], $anno]);
            foreach ($r['punti'] as $p) {
                foreach ($p['delibere'] as $x) {
                    Db::esegui('UPDATE delibere SET anno = ?, numero = ? WHERE id_delibera = ?', [$anno, ++$delibera, $x['id_delibera']]);
                }
            }
            Db::esegui("UPDATE riunioni SET stato = 'svolta', anno = ?, numero = ?, aventi_diritto = ?, verbale_chiuso_il = UTC_TIMESTAMP(), modificata_il = UTC_TIMESTAMP() WHERE id_riunione = ?",
                [$anno, $numero, $aventi, $id]);
        });
    }

    /** R-RIU-5: si riapre solo l'ultimo verbale del libro nell'anno. */
    public static function riapri(string $id): void
    {
        Permessi::esigiAdmin();
        Db::transazione(static function () use ($id): void {
            $r = Db::riga('SELECT * FROM riunioni WHERE id_riunione = ? FOR UPDATE', [$id]) ?? throw new RegolaEccezione('Riunione non trovata.');
            if ($r['verbale_chiuso_il'] === null) {
                throw new RegolaEccezione('Il verbale non è chiuso.');
            }
            if (Db::valore('SELECT 1 FROM riunioni WHERE libro = ? AND anno = ? AND numero > ?', [$r['libro'], $r['anno'], $r['numero']])) {
                throw new RegolaEccezione("Dopo il verbale n. {$r['numero']}/{$r['anno']} ne sono stati chiusi altri: si riapre solo l'ultimo, per non lasciare buchi nella numerazione.");
            }
            Db::esegui('UPDATE delibere SET anno = NULL, numero = NULL WHERE id_riunione = ?', [$id]);
            Db::esegui("UPDATE riunioni SET stato = 'convocata', anno = NULL, numero = NULL, aventi_diritto = NULL, verbale_chiuso_il = NULL, modificata_il = UTC_TIMESTAMP() WHERE id_riunione = ?", [$id]);
        });
    }

    // --------------------------------------------------- convocazione email

    /** «martedì 16/01/2027 alle ore 20:00» */
    public static function quando(string $dt): string
    {
        $giorni = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'];
        return $giorni[(int) date('w', strtotime($dt))] . ' ' . Viste::data(substr($dt, 0, 10)) . ' alle ore ' . substr($dt, 11, 5);
    }

    /**
     * Gli aventi diritto con il loro indirizzo (vuoto se non c'è) e se hanno
     * già ricevuto la convocazione.
     *
     * @return list<array{id_socio:int,nome:string,email:string,ricevuta:bool}>
     */
    public static function destinatari(array $r): array
    {
        $aventi = self::aventiDiritto($r);
        if ($aventi === []) {
            return [];
        }
        $id = array_map(static fn(array $a): int => (int) $a['id_socio'], $aventi);
        $segnaposti = implode(',', array_fill(0, count($id), '?'));
        $email = array_column(Db::righe("SELECT id_socio, email FROM soci_riservati WHERE id_socio IN ($segnaposti)", $id), 'email', 'id_socio');
        $ricevute = array_flip(array_map('intval', array_column(Db::righe("SELECT DISTINCT id_socio FROM email_invii WHERE id_riunione = ? AND tipo = 'convocazione' AND esito = 'inviata' AND id_socio IS NOT NULL", [$r['id_riunione']]), 'id_socio')));
        return array_map(static fn(array $a): array => ['id_socio' => (int) $a['id_socio'], 'nome' => $a['nome'],
            'email' => trim((string) ($email[$a['id_socio']] ?? '')), 'ricevuta' => isset($ricevute[(int) $a['id_socio']])], $aventi);
    }

    public static function oggettoConvocazione(array $r): string
    {
        return 'Convocazione: ' . ($r['tipo'] === 'assemblea' ? mb_strtolower(self::titolo($r), 'UTF-8') : 'riunione del ' . $r['nome_organo'])
            . ' del ' . Viste::data(substr($r['prima_convocazione'], 0, 10));
    }

    /** Il testo dell'avviso, come la stampa. */
    public static function testoConvocazione(array $r, string $nome): string
    {
        $imp = Posta::impostazioni();
        $ente = (string) (Ricevute::impostazioni()['denominazione'] ?: (Configurazione::gruppo()['nome_gruppo'] ?? ''));
        $chi = $r['tipo'] === 'assemblea' ? "l'" . mb_strtolower(self::titolo($r), 'UTF-8') . ($ente !== '' ? " di $ente" : '') : 'la riunione del ' . $r['nome_organo'];
        $t = "Gentile $nome,\n\nè convocata $chi\nin prima convocazione " . self::quando($r['prima_convocazione']);
        if ($r['seconda_convocazione']) {
            $t .= "\ne, occorrendo, in seconda convocazione " . self::quando($r['seconda_convocazione']);
        }
        $t .= ",\npresso " . $r['luogo'] . ".\n";
        if ($r['collegamento']) {
            $t .= 'Partecipazione anche a distanza: ' . $r['collegamento'] . "\n";
        }
        $t .= "\nOrdine del giorno:\n";
        foreach ($r['punti'] as $i => $p) {
            $t .= ($i + 1) . '. ' . $p['titolo'] . "\n";
        }
        if ($r['note_convocazione']) {
            $t .= "\n" . $r['note_convocazione'] . "\n";
        }
        if ($r['tipo'] === 'assemblea') {
            $d = (int) Organi::impostazioni()['deleghe_massime'];
            if ($d > 0) {
                $t .= "\nChi non può intervenire può farsi rappresentare da un altro socio con delega scritta; ogni socio può portare al più $d deleghe.\n";
            }
        }
        if (!empty($imp['indirizzo_app'])) {
            $t .= "\nDettagli e avviso da stampare (con il modulo di delega):\n" . $imp['indirizzo_app'] . '/index.php?p=riunione&id=' . rawurlencode($r['id_riunione']) . "\n";
        }
        return $t . "\nCordiali saluti,\n" . ($imp['mittente_nome'] ?: ($ente !== '' ? $ente : 'la segreteria')) . "\n";
    }

    /**
     * R-RIU-7.
     *
     * @return array{inviate:int,errori:list<string>,senza:list<string>}
     * @throws RegolaEccezione
     */
    public static function inviaConvocazione(string $id, bool $soloNuovi): array
    {
        Permessi::esigiAdmin();
        self::aperta($id);
        $r = self::scheda($id);
        $messaggi = [];
        $senza = [];
        foreach (self::destinatari($r) as $d) {
            if ($d['email'] === '' || !Posta::indirizzoValido($d['email'])) {
                $senza[] = $d['nome'];
            } elseif (!$soloNuovi || !$d['ricevuta']) {
                $messaggi[] = ['a' => $d['email'], 'nome' => $d['nome'], 'id_socio' => $d['id_socio'],
                               'oggetto' => self::oggettoConvocazione($r), 'testo' => self::testoConvocazione($r, $d['nome'])];
            }
        }
        if ($messaggi === []) {
            throw new RegolaEccezione($senza === [] || count($senza) < count(self::destinatari($r))
                ? 'Non c\'è nessuno a cui inviarla: l\'hanno già ricevuta tutti quelli con l\'indirizzo.'
                : 'Nessuno degli aventi diritto ha un indirizzo email nella scheda.');
        }
        return Posta::invia($messaggi, ['tipo' => 'convocazione', 'id_riunione' => $id]) + ['senza' => $senza];
    }
}
