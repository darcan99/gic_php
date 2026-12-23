<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Magazzino.php
 *  Descrizione ..: Articoli del magazzino e loro carichi e scarichi.
 *                  Policy 6–13, regola R-MAG-2, vista materiale_v.
 *
 *                  Giacenza = carichi − scarichi; in giro = consegnato meno
 *                  riconsegnato su attività e progetti; disponibilità =
 *                  giacenza − in giro. Nell'originale le calcolava una
 *                  vista; qui una query, sempre la stessa (SQL_ARTICOLI),
 *                  così elenco, scheda e stampa non possono divergere.
 *
 *                  Uno scarico più grande della giacenza si registra lo
 *                  stesso, con un avviso, come nell'originale: chi rottama
 *                  il materiale lo sta guardando, il conteggio può essere
 *                  quello sbagliato.
 *  Versione .....: 0.31.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.6.0  2026-12-16  D.Candela  sqlArticoli() per la movimentazione.
 *  0.11.0 2026-12-17  D.Candela  Carichi dei rimborsi protetti; un articolo in una nota spese non si elimina. Anno di acquisto e spesa d'acquisto dell'articolo.
 *  0.17.0 2026-12-17  D.Candela  Motivo degli scarichi (R-MAG-4) e scadenza degli articoli dalla vita della tipologia (R-MAG-5).
 *  0.19.0 2026-12-17  D.Candela  Un articolo con documenti in archivio non si elimina (R-ARCH-6).
 *  0.23.0 2026-12-23  D.Candela  rottama() e rimettiInUso(): «rottamato» si imposta dalla scheda dell'articolo (R-MAG-6).
 *  0.24.0 2026-12-23  D.Candela  La spesa d'acquisto anche al tesoriere, con collegaSpesa() (R-TES-4).
 *  0.26.0 2026-12-23  D.Candela  avvisaSeScaduto(): lo stesso avviso per tutte le consegne.
 *  0.31.0 2026-12-23  D.Candela  creaConPezzi(): articolo e primo carico insieme (R-MAG-7).
 * ============================================================================
 */

final class Magazzino
{
    public const ANCORAGGI = ['vrillee', 'coudee', 'anello'];
    public const FORME = ['asimmetrico (D)', 'falsamaglia', 'simmetrico (ovale)', 'HMS (Pera)'];
    public const ROTTAMATI = ['tutti' => 'Tutti (rottamati incl.)', 'non-rottamati' => 'Solo non rottamati', 'rottamati' => 'Solo rottamati'];
    /** R-MAG-4: perché si scaricano dei pezzi. */
    public const MOTIVI = ['rotto' => 'Rotto', 'perso' => 'Perso', 'scaduto' => 'Scaduto', 'controllo' => 'Ritirato per controllo', 'altro' => 'Altro'];
    /** R-MAG-5: filtro sulla scadenza. */
    public const SCADENZE = ['' => 'Tutti', 'scaduti' => 'Scaduti', 'in-scadenza' => 'In scadenza', 'da-controllare' => 'Scaduti o in scadenza'];
    public const COLONNE = [
        'codice_articolo' => 'Codice', 'label_articolo' => 'Etichetta', 'marca' => 'Marca', 'modello' => 'Modello',
        'giacenza' => 'Giacenza', 'in_giro' => 'In giro', 'disponibilita' => 'Disponibilità',
    ];

    /**
     * materiale_v. L'etichetta aggiunge al nome della tipologia un dettaglio
     * che dipende dalle prime 3 lettere del codice: lunghezza per corde,
     * cordini e fettucce (senza zeri decimali inutili), tipo per gli
     * ancoraggi, forma e ghiera per i moschettoni. COALESCE ovunque perché
     * CONCAT di MySQL, a differenza di quello di PostgreSQL, dà NULL se una
     * parte è NULL.
     */
    private const SQL_ARTICOLI = "
        SELECT m.*,
               CONCAT(COALESCE(t.tipologia, ''), ' ',
                      CASE
                        WHEN LEFT(m.codice_tipologia, 3) IN ('CRD', 'CDN', 'FTT')
                          THEN COALESCE(TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM m.lunghezza_corda)), '')
                        WHEN LEFT(m.codice_tipologia, 3) = 'NCR' THEN COALESCE(m.tipo_ancoraggio, '')
                        WHEN LEFT(m.codice_tipologia, 3) = 'MSC'
                          THEN CONCAT(COALESCE(m.forma_moschettone, ''), ' ',
                                      IF(m.sicura_moschettone = 1, 'con ghiera', 'senza ghiera'))
                        ELSE ''
                      END, ' ', COALESCE(m.anno_fabbricazione, '')) AS label_articolo,
               t.tipologia, t.vita_anni,
               COALESCE(m.anno_fabbricazione, m.anno_acquisto) + t.vita_anni AS anno_scadenza,
               CASE WHEN t.vita_anni IS NULL OR COALESCE(m.anno_fabbricazione, m.anno_acquisto) IS NULL OR m.rottamato = 1 THEN NULL
                    WHEN YEAR(CURDATE()) > COALESCE(m.anno_fabbricazione, m.anno_acquisto) + t.vita_anni THEN 'scaduto'
                    WHEN YEAR(CURDATE()) >= COALESCE(m.anno_fabbricazione, m.anno_acquisto) + t.vita_anni - 1 THEN 'in-scadenza'
                    ELSE NULL END AS stato_scadenza,
               COALESCE(g.giacenza, 0) AS giacenza,
               COALESCE(ig.in_giro, 0) AS in_giro,
               COALESCE(g.giacenza, 0) - COALESCE(ig.in_giro, 0) AS disponibilita
          FROM materiale m
          LEFT JOIN tipologia_materiale t ON t.codice_tipologia = m.codice_tipologia
          LEFT JOIN (SELECT codice_articolo, SUM(numero_per_giacenza) AS giacenza
                       FROM carico_scarico_magazzino GROUP BY codice_articolo) g
                 ON g.codice_articolo = m.codice_articolo
          LEFT JOIN (SELECT codice_articolo, SUM(numero_per_in_giro) AS in_giro FROM (
                       SELECT codice_articolo, numero_per_in_giro FROM dettaglio_trasferimento_progetti
                       UNION ALL
                       SELECT codice_articolo, numero_per_in_giro FROM dettaglio_trasferimento_attivita) x
                      GROUP BY codice_articolo) ig
                 ON ig.codice_articolo = m.codice_articolo";

    /** Il segno «scaduto» o «in scadenza» di un articolo (riga di articoli()), o ''. */
    public static function segnoScadenza(array $a): string
    {
        return match ($a['stato_scadenza'] ?? null) {
            'scaduto' => ' <span class="badge text-bg-danger" data-gic="scaduto" title="Vita di ' . (int) $a['vita_anni'] . ' anni finita nel ' . (int) $a['anno_scadenza'] . '">Scaduto</span>',
            'in-scadenza' => ' <span class="badge text-bg-warning" data-gic="in-scadenza" title="Vita di ' . (int) $a['vita_anni'] . ' anni">Scade nel ' . (int) $a['anno_scadenza'] . '</span>',
            default => '',
        };
    }

    /** Dopo una consegna da attività o progetto: un avviso, nella sezione Materiale, se l'articolo è scaduto. */
    public static function avvisaSeScaduto(string $codice): void
    {
        $a = self::articolo($codice);
        if (($a['stato_scadenza'] ?? null) === 'scaduto') {
            Auth::messaggio('avviso', "Attenzione: «{$a['label_articolo']}» è scaduto (fine {$a['anno_scadenza']}). Va usato solo dove non serve alla sicurezza delle persone.", 'materiale');
        }
    }

    /** materiale_v come sottoquery, per chi deve unire le etichette (movimentazione). */
    public static function sqlArticoli(): string
    {
        return self::SQL_ARTICOLI;
    }

    // ------------------------------------------------------------ articoli

    /**
     * @param array<string,mixed> $filtri testo, tipologia, marca, rottamato,
     *        in_giro (bool), disponibili (bool), ordine (chiave di COLONNE), verso (asc|desc)
     * @return array<int,array<string,mixed>>
     */
    public static function articoli(array $filtri = []): array
    {
        Permessi::esigiAccesso();
        $dove = [];
        $par = [];
        $testo = trim((string) ($filtri['testo'] ?? ''));
        if ($testo !== '') {
            $like = '%' . addcslashes($testo, '%_\\') . '%';
            $dove[] = '(codice_articolo LIKE ? OR label_articolo LIKE ? OR marca LIKE ? OR modello LIKE ?)';
            array_push($par, $like, $like, $like, $like);
        }
        if (($filtri['tipologia'] ?? '') !== '') {
            $dove[] = 'codice_tipologia = ?';
            $par[] = (string) $filtri['tipologia'];
        }
        if (($filtri['marca'] ?? '') !== '') {
            $dove[] = 'marca = ?';
            $par[] = (string) $filtri['marca'];
        }
        $rott = $filtri['rottamato'] ?? 'tutti';
        if ($rott === 'rottamati') {
            $dove[] = 'rottamato = 1';
        } elseif ($rott === 'non-rottamati') {
            $dove[] = 'rottamato = 0';
        }
        if (!empty($filtri['in_giro'])) {
            $dove[] = 'in_giro > 0';
        }
        if (!empty($filtri['disponibili'])) {
            $dove[] = 'disponibilita > 0';
        }
        $scad = $filtri['scadenza'] ?? '';
        if ($scad === 'scaduti') {
            $dove[] = "stato_scadenza = 'scaduto'";
        } elseif ($scad === 'in-scadenza') {
            $dove[] = "stato_scadenza = 'in-scadenza'";
        } elseif ($scad === 'da-controllare') {
            $dove[] = 'stato_scadenza IS NOT NULL';
        }
        $ordine = isset(self::COLONNE[$filtri['ordine'] ?? '']) ? $filtri['ordine'] : 'label_articolo';
        $verso = ($filtri['verso'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
        return Db::righe(
            'SELECT * FROM (' . self::SQL_ARTICOLI . ') v'
            . ($dove !== [] ? ' WHERE ' . implode(' AND ', $dove) : '')
            . " ORDER BY $ordine $verso, codice_articolo",
            $par
        );
    }

    /**
     * I filtri dell'inventario letti dall'indirizzo, ripuliti. Li usano la
     * pagina e il CSV, che così esporta esattamente quello che si vede.
     *
     * @param array<string,mixed> $get
     * @return array<string,mixed>
     */
    public static function filtriDa(array $get): array
    {
        $s = static fn(string $k): string => is_string($get[$k] ?? null) ? trim($get[$k]) : '';
        return [
            'testo'       => $s('testo'),
            'tipologia'   => $s('tipologia'),
            'marca'       => $s('marca'),
            'rottamato'   => isset(self::ROTTAMATI[$s('rottamato')]) ? $s('rottamato') : 'tutti',
            'in_giro'     => $s('in_giro') === '1',
            'disponibili' => $s('disponibili') === '1',
            'scadenza'    => isset(self::SCADENZE[$s('scadenza')]) ? $s('scadenza') : '',
            'ordine'      => isset(self::COLONNE[$s('ordine')]) ? $s('ordine') : 'label_articolo',
            'verso'       => $s('verso') === 'desc' ? 'desc' : 'asc',
        ];
    }

    /** @return array<string,mixed>|null */
    public static function articolo(string $codice): ?array
    {
        Permessi::esigiAccesso();
        return Db::riga('SELECT * FROM (' . self::SQL_ARTICOLI . ') v WHERE codice_articolo = ?', [$codice]);
    }

    public static function contaArticoli(): int
    {
        Permessi::esigiAccesso();
        return (int) Db::valore('SELECT COUNT(*) FROM materiale');
    }

    /** @return array<int,string> */
    public static function marche(): array
    {
        Permessi::esigiAccesso();
        return array_column(Db::righe("SELECT DISTINCT marca FROM materiale WHERE marca IS NOT NULL AND marca <> '' ORDER BY marca"), 'marca');
    }

    /**
     * Il codice proposto per un nuovo articolo, come computeAutoCode
     * dell'originale: codice tipologia + dettaglio + anno di fabbricazione.
     * Dettaglio: lunghezza su 3 cifre (corde, cordini, fettucce), NLL/CDE/VRL
     * (ancoraggi), lettera della forma + SG/NG (moschettoni), DPI altrimenti.
     *
     * @param array<string,mixed> $d
     */
    public static function codiceAutomatico(array $d): string
    {
        $tip = strtoupper(trim((string) ($d['codice_tipologia'] ?? '')));
        $anno = trim((string) ($d['anno_fabbricazione'] ?? ''));
        if ($tip === '' || $anno === '') {
            return '';
        }
        $prefisso = substr($tip, 0, 3);
        if (in_array($prefisso, ['CRD', 'CDN', 'FTT'], true)) {
            $suffisso = str_pad((string) max(0, (int) ($d['lunghezza_corda'] ?? 0)), 3, '0', STR_PAD_LEFT);
        } elseif ($prefisso === 'NCR') {
            $suffisso = ['anello' => 'NLL', 'coudee' => 'CDE', 'vrillee' => 'VRL'][$d['tipo_ancoraggio'] ?? ''] ?? '';
        } elseif ($prefisso === 'MSC') {
            $lettera = ['asimmetrico (D)' => 'D', 'falsamaglia' => 'F', 'HMS (Pera)' => 'P', 'simmetrico (ovale)' => 'O'][$d['forma_moschettone'] ?? ''] ?? '';
            $sicura = (string) ($d['sicura_moschettone'] ?? '');
            $suffisso = $lettera . ($sicura === '1' ? 'SG' : ($sicura === '0' ? 'NG' : ''));
        } else {
            $suffisso = 'DPI';
        }
        return $tip . $suffisso . $anno;
    }

    /**
     * @param array<string,mixed> $d dal modulo; codice_articolo vuoto = automatico
     * @return string il codice dell'articolo creato
     * @throws RegolaEccezione
     */
    public static function creaArticolo(array $d): string
    {
        Permessi::esigi('articoli');
        $v = self::validaArticolo($d);
        $codice = trim((string) ($d['codice_articolo'] ?? ''));
        if ($codice === '') {
            $codice = self::codiceAutomatico($d);
        }
        if ($codice === '') {
            throw new RegolaEccezione('Il codice articolo è obbligatorio.');
        }
        if (mb_strlen($codice) > 50) {
            throw new RegolaEccezione('Il codice articolo non può superare i 50 caratteri.');
        }
        try {
            Db::esegui(
                'INSERT INTO materiale (codice_articolo, codice_tipologia, marca, modello, anno_fabbricazione,
                                        lunghezza_corda, tipo_ancoraggio, forma_moschettone, sicura_moschettone, note, anno_acquisto, id_movimento_acquisto)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$codice, ...$v, self::spesaAcquisto($d, null)]
            );
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new RegolaEccezione('Esiste già un articolo con questo codice. Se sono altri pezzi dello stesso articolo, registra un carico dalla sua scheda; altrimenti scrivi un codice diverso.');
            }
            throw $e;
        }
        return $codice;
    }

    /**
     * R-MAG-7: l'articolo nuovo con il suo primo carico, tutto o niente.
     * Senza pezzi (vuoto o zero) si crea solo l'articolo.
     *
     * @param array<string,mixed> $d dal modulo, con «pezzi» e «data_carico»
     * @return array{codice:string,pezzi:int}
     * @throws RegolaEccezione
     */
    public static function creaConPezzi(array $d): array
    {
        $pezzi = trim((string) ($d['pezzi'] ?? ''));
        return Db::transazione(static function () use ($d, $pezzi): array {
            $codice = self::creaArticolo($d);
            if ($pezzi === '' || $pezzi === '0') {
                return ['codice' => $codice, 'pezzi' => 0];
            }
            self::registraMovimento(null, 'Carico', $codice, $pezzi, (string) ($d['data_carico'] ?? ''));
            return ['codice' => $codice, 'pezzi' => (int) $pezzi];
        });
    }

    /**
     * Il codice non si modifica: è il riferimento di tutti i movimenti.
     *
     * @param array<string,mixed> $d
     * @throws RegolaEccezione
     */
    public static function modificaArticolo(string $codice, array $d): void
    {
        Permessi::esigi('articoli');
        $v = self::validaArticolo($d);
        $n = Db::esegui(
            'UPDATE materiale SET codice_tipologia = ?, marca = ?, modello = ?, anno_fabbricazione = ?, lunghezza_corda = ?,
                    tipo_ancoraggio = ?, forma_moschettone = ?, sicura_moschettone = ?, note = ?, anno_acquisto = ?, id_movimento_acquisto = ?
              WHERE codice_articolo = ?',
            [...$v, self::spesaAcquisto($d, $codice), $codice]
        )->rowCount();
        if ($n === 0 && Db::valore('SELECT 1 FROM materiale WHERE codice_articolo = ?', [$codice]) === null) {
            throw new RegolaEccezione('Articolo non trovato.');
        }
    }

    /**
     * L'uscita della prima nota che ha pagato l'articolo. È di chi gestisce
     * la contabilità: gli altri non la vedono e non la cambiano (resta quella).
     *
     * @throws RegolaEccezione
     */
    private static function spesaAcquisto(array $d, ?string $codice): ?string
    {
        if (!Permessi::isContabile()) {
            return $codice === null ? null : Db::valore('SELECT id_movimento_acquisto FROM materiale WHERE codice_articolo = ?', [$codice]);
        }
        $id = trim((string) ($d['id_movimento_acquisto'] ?? ''));
        if ($id === '') {
            return null;
        }
        if (!Db::valore("SELECT 1 FROM contabilita_movimenti WHERE id_movimento = ? AND tipo = 'uscita'", [$id])) {
            throw new RegolaEccezione('La spesa scelta non è un\'uscita della prima nota.');
        }
        return $id;
    }

    /** R-TES-4: collega la sola spesa d'acquisto, senza il permesso sugli articoli. @throws RegolaEccezione */
    public static function collegaSpesa(string $codice, string $idMovimento): void
    {
        Permessi::esigiContabile();
        if (Db::valore('SELECT 1 FROM materiale WHERE codice_articolo = ?', [$codice]) === null) {
            throw new RegolaEccezione('Articolo non trovato.');
        }
        Db::esegui('UPDATE materiale SET id_movimento_acquisto = ? WHERE codice_articolo = ?',
            [self::spesaAcquisto(['id_movimento_acquisto' => $idMovimento], $codice), $codice]);
    }

    /** Uscite proponibili come spesa d'acquisto: le più recenti, più quella già scelta. @return list<array<string,mixed>> */
    public static function speseSceglibili(?string $attuale): array
    {
        Permessi::esigiContabile();
        return Db::righe("SELECT id_movimento, data, importo, descrizione, controparte FROM contabilita_movimenti
                           WHERE tipo = 'uscita' AND (data >= DATE_SUB(CURDATE(), INTERVAL 3 YEAR) OR id_movimento = ?)
                           ORDER BY data DESC, creato_il DESC LIMIT 500", [$attuale ?? '']);
    }

    /**
     * R-MAG-6: l'articolo va fuori uso. Non dev'esserci niente in giro; i
     * pezzi rimasti in giacenza si scaricano nella stessa operazione, con il
     * motivo, così l'inventario non li conta più.
     *
     * @return int i pezzi scaricati
     * @throws RegolaEccezione|AuthEccezione
     */
    public static function rottama(string $codice, string $data, string $motivo, string $nota): int
    {
        Permessi::esigi('articoli');
        return Db::transazione(static function () use ($codice, $data, $motivo, $nota): int {
            if (Db::valore('SELECT 1 FROM materiale WHERE codice_articolo = ? FOR UPDATE', [$codice]) === null) {
                throw new RegolaEccezione('Articolo non trovato.');
            }
            $a = self::articolo($codice);
            if ($a['rottamato']) {
                throw new RegolaEccezione('L\'articolo è già rottamato.');
            }
            if ((int) $a['in_giro'] > 0) {
                throw new RegolaEccezione('Ci sono ' . (int) $a['in_giro'] . ' pezzi in giro per attività o progetti: registra prima la riconsegna.');
            }
            $pezzi = max(0, (int) $a['giacenza']);
            if ($pezzi > 0) {
                self::registraMovimento(null, 'Scarico', $codice, (string) $pezzi, $data, $motivo, $nota);
            }
            Db::esegui('UPDATE materiale SET rottamato = 1 WHERE codice_articolo = ?', [$codice]);
            return $pezzi;
        });
    }

    /** Toglie il segno «rottamato». Gli scarichi fatti restano: i pezzi si ricaricano a parte. */
    public static function rimettiInUso(string $codice): void
    {
        Permessi::esigi('articoli');
        if (Db::esegui('UPDATE materiale SET rottamato = 0 WHERE codice_articolo = ? AND rottamato = 1', [$codice])->rowCount() === 0) {
            throw new RegolaEccezione('L\'articolo non c\'è o non è rottamato.');
        }
    }

    /** @throws RegolaEccezione R-MAG-2 */
    public static function eliminaArticolo(string $codice): void
    {
        Permessi::esigi('articoli');
        if (Db::valore('SELECT 1 FROM materiale WHERE codice_articolo = ?', [$codice]) === null) {
            throw new RegolaEccezione('Articolo non trovato.');
        }
        Archivio::bloccaSeCollegati('articolo', $codice, "L'articolo $codice");
        $n = (int) Db::valore(
            'SELECT (SELECT COUNT(*) FROM carico_scarico_magazzino WHERE codice_articolo = :a)
                  + (SELECT COUNT(*) FROM dettaglio_trasferimento_attivita WHERE codice_articolo = :b)
                  + (SELECT COUNT(*) FROM dettaglio_trasferimento_progetti WHERE codice_articolo = :c)
                  + (SELECT COUNT(*) FROM note_spese_righe WHERE codice_articolo = :d)',
            ['a' => $codice, 'b' => $codice, 'c' => $codice, 'd' => $codice]
        );
        if ($n > 0) {
            throw new RegolaEccezione("Impossibile eliminare l'articolo $codice: ha $n movimenti registrati (carico/scarico, attività, progetti o note spese).");
        }
        Db::esegui('DELETE FROM materiale WHERE codice_articolo = ?', [$codice]);
    }

    // ------------------------------------------------------ carico/scarico

    /**
     * @param array{testo?:string,tipo?:string,codice?:string,motivo?:string,anno?:string} $filtri
     * @return array<int,array<string,mixed>> dal più recente
     */
    public static function movimenti(array $filtri = []): array
    {
        Permessi::esigiAccesso();
        $dove = [];
        $par = [];
        if (in_array($filtri['tipo'] ?? '', ['Carico', 'Scarico'], true)) {
            $dove[] = 'c.carico_scarico = ?';
            $par[] = $filtri['tipo'];
        }
        if (($filtri['codice'] ?? '') !== '') {
            $dove[] = 'c.codice_articolo = ?';
            $par[] = $filtri['codice'];
        }
        $motivo = (string) ($filtri['motivo'] ?? '');
        if (isset(self::MOTIVI[$motivo])) {
            $dove[] = 'c.motivo_scarico = ?';
            $par[] = $motivo;
        } elseif ($motivo === 'non-indicato') {
            $dove[] = "c.carico_scarico = 'Scarico' AND c.motivo_scarico IS NULL";
        }
        if (ctype_digit((string) ($filtri['anno'] ?? ''))) {
            $dove[] = 'YEAR(COALESCE(c.data_carico, c.data_scarico)) = ?';
            $par[] = (int) $filtri['anno'];
        }
        $testo = trim((string) ($filtri['testo'] ?? ''));
        if ($testo !== '') {
            $like = '%' . addcslashes($testo, '%_\\') . '%';
            $dove[] = '(c.codice_articolo LIKE ? OR a.label_articolo LIKE ?)';
            array_push($par, $like, $like);
        }
        return Db::righe(
            'SELECT c.id_carico_scarico_materiale AS id, c.carico_scarico, c.codice_articolo,
                    IF(c.carico_scarico = \'Carico\', c.pezzi_nuovi, c.pezzi_rottamati) AS pezzi,
                    COALESCE(c.data_carico, c.data_scarico) AS data, c.motivo_scarico, c.nota_scarico,
                    a.label_articolo, a.giacenza
               FROM carico_scarico_magazzino c
               LEFT JOIN (' . self::SQL_ARTICOLI . ') a ON a.codice_articolo = c.codice_articolo'
            . ($dove !== [] ? ' WHERE ' . implode(' AND ', $dove) : '')
            . ' ORDER BY data DESC, c.id_carico_scarico_materiale',
            $par
        );
    }

    /**
     * Pezzi scaricati per motivo in un anno («non-indicato» per gli scarichi
     * registrati senza motivo, prima della 0.17.0).
     *
     * @return array<string,int>
     */
    public static function scarichiPerMotivo(int $anno): array
    {
        Permessi::esigiAccesso();
        $righe = Db::righe("SELECT COALESCE(motivo_scarico, 'non-indicato') AS motivo, SUM(pezzi_rottamati) AS pezzi
                              FROM carico_scarico_magazzino WHERE carico_scarico = 'Scarico' AND YEAR(data_scarico) = ?
                             GROUP BY COALESCE(motivo_scarico, 'non-indicato')", [$anno]);
        return array_map('intval', array_column($righe, 'pezzi', 'motivo'));
    }

    /** @return list<int> gli anni con movimenti, dal più recente */
    public static function anniMovimenti(): array
    {
        Permessi::esigiAccesso();
        return array_map('intval', array_column(Db::righe('SELECT DISTINCT YEAR(COALESCE(data_carico, data_scarico)) AS a FROM carico_scarico_magazzino
                                                             WHERE COALESCE(data_carico, data_scarico) IS NOT NULL ORDER BY a DESC'), 'a'));
    }

    /** @return array<string,mixed>|null */
    public static function movimento(string $id): ?array
    {
        Permessi::esigiAccesso();
        return Db::riga(
            'SELECT id_carico_scarico_materiale AS id, carico_scarico, codice_articolo,
                    IF(carico_scarico = \'Carico\', pezzi_nuovi, pezzi_rottamati) AS pezzi,
                    COALESCE(data_carico, data_scarico) AS data, motivo_scarico, nota_scarico
               FROM carico_scarico_magazzino WHERE id_carico_scarico_materiale = ?',
            [$id]
        );
    }

    /**
     * Registra (id null) o modifica un carico o uno scarico.
     *
     * @return int|null la giacenza che c'era prima di uno scarico più grande
     *         di lei, per l'avviso; null se non c'è niente da segnalare
     * @throws RegolaEccezione
     */
    public static function registraMovimento(?string $id, string $tipo, string $codice, string $pezzi, string $data, string $motivo = '', string $nota = ''): ?int
    {
        Permessi::esigi('carico_scarico');
        if (!in_array($tipo, ['Carico', 'Scarico'], true)) {
            throw new RegolaEccezione('Seleziona Carico o Scarico.');
        }
        if ($codice === '') {
            throw new RegolaEccezione('Seleziona un articolo.');
        }
        $pezzi = trim($pezzi);
        if (!ctype_digit($pezzi) || (int) $pezzi <= 0 || (int) $pezzi > 1000000) {
            throw new RegolaEccezione('Inserisci un numero di pezzi maggiore di 0.');
        }
        $n = (int) $pezzi;
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
        if ($data === '' || $d === false || $d->format('Y-m-d') !== $data) {
            throw new RegolaEccezione('La data è obbligatoria.');
        }
        if ($id !== null && Db::valore('SELECT 1 FROM note_spese_righe WHERE id_carico = ?', [$id])) {
            throw new RegolaEccezione('Questo carico viene dal rimborso di una nota spese: si cambia annullando il rimborso dalla nota.');
        }
        // R-MAG-4: uno scarico dice perché; un carico non ha motivo.
        $motivo = trim($motivo);
        $nota = trim($nota);
        if ($tipo === 'Scarico' && !isset(self::MOTIVI[$motivo])) {
            throw new RegolaEccezione('Indica il motivo dello scarico: rotto, perso, scaduto, ritirato per controllo o altro.');
        }
        if ($tipo === 'Scarico' && $motivo === 'altro' && $nota === '') {
            throw new RegolaEccezione('Con il motivo «Altro» scrivi una nota che spieghi.');
        }
        if (mb_strlen($nota) > 255) {
            throw new RegolaEccezione('La nota non può superare i 255 caratteri.');
        }
        $motivo = $tipo === 'Scarico' ? $motivo : null;
        $nota = $tipo === 'Scarico' && $nota !== '' ? $nota : null;
        return Db::transazione(static function () use ($id, $tipo, $codice, $n, $data, $motivo, $nota): ?int {
            $art = Db::riga('SELECT rottamato FROM materiale WHERE codice_articolo = ? FOR UPDATE', [$codice]);
            if ($art === null) {
                throw new RegolaEccezione('Articolo non trovato.');
            }
            if ($art['rottamato'] && $tipo === 'Carico' && $id === null) {
                throw new RegolaEccezione('L\'articolo è rottamato: per caricarlo di nuovo rimettilo prima in uso dalla sua scheda.');
            }
            // La giacenza senza il movimento che si sta modificando.
            $giacenza = (int) Db::valore(
                'SELECT COALESCE(SUM(numero_per_giacenza), 0) FROM carico_scarico_magazzino
                  WHERE codice_articolo = ? AND id_carico_scarico_materiale <> ?',
                [$codice, $id ?? '']
            );
            $valori = $tipo === 'Carico' ? [$n, null, $data, null, null, null] : [null, $n, null, $data, $motivo, $nota];
            if ($id === null) {
                Db::esegui(
                    'INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, carico_scarico, codice_articolo,
                            pezzi_nuovi, pezzi_rottamati, data_carico, data_scarico, motivo_scarico, nota_scarico) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [Testo::uuid(), $tipo, $codice, ...$valori]
                );
            } else {
                $c = Db::esegui(
                    'UPDATE carico_scarico_magazzino SET carico_scarico = ?, codice_articolo = ?, pezzi_nuovi = ?,
                            pezzi_rottamati = ?, data_carico = ?, data_scarico = ?, motivo_scarico = ?, nota_scarico = ? WHERE id_carico_scarico_materiale = ?',
                    [$tipo, $codice, ...$valori, $id]
                )->rowCount();
                if ($c === 0 && Db::valore('SELECT 1 FROM carico_scarico_magazzino WHERE id_carico_scarico_materiale = ?', [$id]) === null) {
                    throw new RegolaEccezione('Movimento non trovato.');
                }
            }
            return $tipo === 'Scarico' && $n > $giacenza ? $giacenza : null;
        });
    }

    public static function eliminaMovimento(string $id): void
    {
        Permessi::esigi('carico_scarico');
        if (Db::valore('SELECT 1 FROM note_spese_righe WHERE id_carico = ?', [$id])) {
            throw new RegolaEccezione('Questo carico viene dal rimborso di una nota spese: per toglierlo annulla il rimborso dalla nota.');
        }
        Db::esegui('DELETE FROM carico_scarico_magazzino WHERE id_carico_scarico_materiale = ?', [$id]);
    }

    // ------------------------------------------------------------- interni

    /**
     * Gli stessi controlli dei due moduli dell'originale (nuovo e modifica).
     * I campi che non riguardano la tipologia scelta si azzerano.
     *
     * @param array<string,mixed> $d
     * @return array<int,mixed> tipologia, marca, modello, anno, lunghezza, ancoraggio, forma, sicura, note, anno di acquisto
     * @throws RegolaEccezione
     */
    private static function validaArticolo(array $d): array
    {
        $tip = strtoupper(trim((string) ($d['codice_tipologia'] ?? '')));
        if ($tip === '' || Db::valore('SELECT 1 FROM tipologia_materiale WHERE codice_tipologia = ?', [$tip]) === null) {
            throw new RegolaEccezione('Seleziona una tipologia.');
        }
        $anno = trim((string) ($d['anno_fabbricazione'] ?? ''));
        if (!ctype_digit($anno) || (int) $anno < 1950 || (int) $anno > 9999) {
            throw new RegolaEccezione("L'anno di fabbricazione è obbligatorio (intero ≥ 1950).");
        }
        $acquisto = trim((string) ($d['anno_acquisto'] ?? ''));
        if ($acquisto !== '' && (!ctype_digit($acquisto) || (int) $acquisto < (int) $anno || (int) $acquisto > (int) date('Y'))) {
            throw new RegolaEccezione("L'anno di acquisto va da quello di fabbricazione a quello in corso.");
        }
        $prefisso = substr($tip, 0, 3);
        $lunghezza = $ancoraggio = $forma = $sicura = null;
        if (in_array($prefisso, ['CRD', 'CDN', 'FTT'], true)) {
            $l = trim((string) ($d['lunghezza_corda'] ?? ''));
            if (!ctype_digit($l) || (int) $l > 999999) {
                throw new RegolaEccezione('Inserisci una lunghezza valida (intero ≥ 0).');
            }
            $lunghezza = (int) $l;
        } elseif ($prefisso === 'NCR') {
            $ancoraggio = (string) ($d['tipo_ancoraggio'] ?? '');
            if (!in_array($ancoraggio, self::ANCORAGGI, true)) {
                throw new RegolaEccezione('Seleziona il tipo di ancoraggio.');
            }
        } elseif ($prefisso === 'MSC') {
            $forma = (string) ($d['forma_moschettone'] ?? '');
            if (!in_array($forma, self::FORME, true)) {
                throw new RegolaEccezione('Seleziona la forma del moschettone.');
            }
            $s = (string) ($d['sicura_moschettone'] ?? '');
            if ($s !== '0' && $s !== '1') {
                throw new RegolaEccezione('Indica se il moschettone ha la sicura.');
            }
            $sicura = (int) $s;
        }
        $marca = trim((string) ($d['marca'] ?? ''));
        $modello = trim((string) ($d['modello'] ?? ''));
        if (mb_strlen($marca) > 100 || mb_strlen($modello) > 100) {
            throw new RegolaEccezione('Marca e modello non possono superare i 100 caratteri.');
        }
        $note = trim((string) ($d['note'] ?? ''));
        return [$tip, $marca ?: null, $modello ?: null, (int) $anno, $lunghezza, $ancoraggio, $forma, $sicura, $note ?: null, $acquisto === '' ? null : (int) $acquisto];
    }
}
