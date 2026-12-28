<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Soci.php
 *  Descrizione ..: Soci, dati riservati e periodi di attività.
 *
 *                  Qui stanno le regole che nell'originale erano trigger
 *                  (R-SOCI-1…6, vedi docs/ANALISI.md §4) e la funzione
 *                  contatti_socio (F-05). Ogni metodo che scrive controlla
 *                  da sé chi lo chiama: la pagina non è l'unica strada.
 *
 *                  Le scritture che toccano più tabelle (socio, periodi,
 *                  magazziniere, dati riservati) stanno in una transazione:
 *                  nell'originale le teneva insieme il trigger, qui la
 *                  transazione, così un errore a metà non lascia un socio
 *                  attivo senza periodo aperto.
 *  Versione .....: 0.40.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.3.0  2026-12-16  D.Candela  Prima stesura.
 *  0.11.0 2026-12-17  D.Candela  Un socio con note spese non si elimina.
 *  0.13.0 2026-12-17  D.Candela  Un socio con cariche o presenze alle riunioni non si elimina.
 *  0.15.0 2026-12-17  D.Candela  Codice socio, anagrafica completa con il controllo del codice fiscale (R-SOCI-7), foto (R-SOCI-8); un socio con iscrizioni agli enti non si elimina.
 *  0.19.0 2026-12-17  D.Candela  Un socio con documenti in archivio non si elimina (R-ARCH-6).
 *  0.20.0 2026-12-17  D.Candela  Un socio con un ruolo o un'iscrizione nella scuola non si elimina.
 *  0.25.0 2026-12-23  D.Candela  vicini() per le frecce della scheda, storico() con i filtri in comune fra scheda e CSV.
 *  0.28.0 2026-12-23  D.Candela  Tipologia di socio.
 *  0.37.0 2026-12-28  D.Candela  Contatto di emergenza tra i dati riservati.
 *  0.39.0 2026-12-28  D.Candela  Certificato medico nella scheda (R-CER-1…3).
 *  0.40.0 2026-12-28  D.Candela  Date precise di ammissione e cessazione (R-SOCI-9, R-SOCI-10).
 * ============================================================================
 */

final class Soci
{
    public const ANNO_MINIMO = 1950;
    public const STATI = ['attivi' => 'Attivi', 'non-attivi' => 'Non attivi', 'tutti' => 'Tutti'];

    /** I dati riservati che si scrivono dal modulo (cf_forzato e foto a parte). */
    public const CAMPI_RISERVATI = ['email', 'numero_telefono', 'data_di_nascita', 'sesso', 'luogo_nascita', 'provincia_nascita',
                                    'codice_fiscale', 'indirizzo', 'cap', 'comune', 'provincia', 'emergenza_nome', 'emergenza_telefono', 'certificato_scadenza'];
    public const CERTIFICATO = ['' => 'Tutti', 'manca' => 'Manca o scaduto', 'valido' => 'Valido'];
    public const FOTO_MAX_BYTE = 8 * 1024 * 1024;

    // ------------------------------------------------------------ lettura

    /**
     * La pagina Soci: sempre per gli admin, per gli altri se la
     * configurazione la lascia visibile (pagina_soci_utenti). La tabella
     * resta comunque leggibile a tutti (policy 36), perché serve agli
     * elenchi dei partecipanti: si nasconde la pagina, non il dato.
     */
    public static function paginaVisibile(): bool
    {
        return Permessi::isAdmin() || (bool) (Configurazione::gruppo()['pagina_soci_utenti'] ?? true);
    }

    /** La propria scheda si apre sempre: serve a correggere i propri contatti. */
    public static function puoAprire(int $idSocio): bool
    {
        return self::paginaVisibile() || self::eIlMio($idSocio);
    }

    public static function eIlMio(int $idSocio): bool
    {
        $io = Auth::utente();
        return $io !== null && $io['id_socio'] !== null && (int) $io['id_socio'] === $idSocio;
    }

    /**
     * Elenco filtrato. La ricerca su email e telefono c'è solo per gli
     * admin, che sono gli unici a vederli nell'elenco: altrimenti un
     * utente potrebbe scoprire di chi è un numero cercandolo.
     *
     * @param array{testo?:string,stato?:string,anno?:string,certificato?:string} $filtri
     * @return array<int,array<string,mixed>>
     */
    public static function elenco(array $filtri = []): array
    {
        Permessi::esigiAccesso();
        if (!self::paginaVisibile()) {
            throw new AuthEccezione('La pagina dei soci è riservata agli amministratori.');
        }
        $admin = Permessi::isAdmin();
        $dove = [];
        $par = [];

        $stato = $filtri['stato'] ?? 'attivi';
        if ($stato === 'attivi') {
            $dove[] = 's.attivo = 1';
        } elseif ($stato === 'non-attivi') {
            $dove[] = 's.attivo = 0';
        }
        $anno = trim((string) ($filtri['anno'] ?? ''));
        if ($anno !== '' && ctype_digit($anno)) {
            $dove[] = 's.anno_di_associazione = ?';
            $par[] = (int) $anno;
        }
        $testo = trim((string) ($filtri['testo'] ?? ''));
        if ($testo !== '') {
            // La collation _ci rende il confronto insensibile a maiuscole e
            // accenti, come lower() nell'originale. I caratteri jolly di LIKE
            // scritti dall'utente valgono come testo.
            $like = '%' . addcslashes($testo, '%_\\') . '%';
            $campi = ['s.label_socio', 's.nome', 's.cognome', 's.codice_socio'];
            if ($admin) {
                $campi[] = 'r.email';
                $campi[] = 'r.numero_telefono';
                $campi[] = 'r.codice_fiscale';
            }
            $dove[] = '(' . implode(' OR ', array_map(static fn($c) => "$c LIKE ?", $campi)) . ')';
            array_push($par, ...array_fill(0, count($campi), $like));
        }

        $colonne = 's.id_socio, s.codice_socio, s.nome, s.cognome, s.label_socio, s.anno_di_associazione, s.attivo';
        if ($admin) {
            $colonne .= ', r.email, r.numero_telefono, r.data_di_nascita, r.codice_fiscale, r.comune, r.provincia, u.ruolo, ce.scade AS certificato';
            $certificato = $filtri['certificato'] ?? '';
            if ($certificato === 'manca') {
                $dove[] = '(ce.scade IS NULL OR ce.scade < CURDATE())';
            } elseif ($certificato === 'valido') {
                $dove[] = 'ce.scade >= CURDATE()';
            }
        }
        return Db::righe(
            "SELECT $colonne
               FROM soci s
               LEFT JOIN soci_riservati r ON r.id_socio = s.id_socio
               LEFT JOIN utenti u ON u.id_socio = s.id_socio"
            . ($admin ? ' LEFT JOIN ' . self::sqlCertificati() . ' ce ON ce.id_socio = s.id_socio' : '')
            . ($dove !== [] ? ' WHERE ' . implode(' AND ', $dove) : '')
            . ' ORDER BY s.label_socio',
            $par
        );
    }

    /** @return array<int,int> gli anni di associazione presenti, dal più recente */
    public static function anni(): array
    {
        Permessi::esigiAccesso();
        return array_map('intval', array_column(Db::righe(
            'SELECT DISTINCT anno_di_associazione AS a FROM soci WHERE anno_di_associazione IS NOT NULL ORDER BY a DESC'
        ), 'a'));
    }

    /** @return array<string,mixed>|null */
    public static function scheda(int $idSocio): ?array
    {
        Permessi::esigiAccesso();
        if (!self::puoAprire($idSocio)) {
            throw new AuthEccezione('La pagina dei soci è riservata agli amministratori.');
        }
        return Db::riga(
            'SELECT s.id_socio, s.codice_socio, s.nome, s.cognome, s.label_socio, s.anno_di_associazione, s.data_associazione, s.attivo, s.id_tipologia, t.nome AS tipologia,
                    u.ruolo, m.attivo AS magazziniere_attivo
               FROM soci s
               LEFT JOIN utenti u ON u.id_socio = s.id_socio
               LEFT JOIN magazzinieri m ON m.id_socio = s.id_socio
               LEFT JOIN tipologie_socio t ON t.id_tipologia = s.id_tipologia
              WHERE s.id_socio = ?',
            [$idSocio]
        );
    }

    /**
     * Policy 40/41 e F-05 in un solo punto.
     *
     * - admin o il socio stesso: tutto (email, telefono, data di nascita);
     * - gli altri, se la configurazione condivide i contatti: email e
     *   telefono, mai la data di nascita;
     * - altrimenti niente.
     *
     * @return array{livello:string,email:?string,numero_telefono:?string,data_di_nascita:?string}|null
     *         null quando chi guarda non ha diritto a vedere niente
     */
    public static function riservati(int $idSocio): ?array
    {
        Permessi::esigiAccesso();
        if (Permessi::isAdmin() || self::eIlMio($idSocio)) {
            $livello = 'tutto';
        } elseif ((bool) (Configurazione::gruppo()['contatti_soci_utenti'] ?? false)) {
            $livello = 'contatti';
        } else {
            return null;
        }
        $r = Db::riga('SELECT ' . implode(', ', self::CAMPI_RISERVATI) . ', cf_forzato, foto_file FROM soci_riservati WHERE id_socio = ?', [$idSocio])
            ?? array_fill_keys([...self::CAMPI_RISERVATI, 'cf_forzato', 'foto_file'], null);
        if ($livello === 'tutto') {
            $r['certificato_scadenza'] = self::certificato($idSocio);
        }
        if ($livello === 'contatti') {
            // Agli altri soci solo i contatti: mai nascita, residenza, codice fiscale, foto.
            $r = ['email' => $r['email'], 'numero_telefono' => $r['numero_telefono']] + array_fill_keys(array_diff([...self::CAMPI_RISERVATI, 'cf_forzato', 'foto_file'], ['email', 'numero_telefono']), null);
        }
        return ['livello' => $livello] + $r;
    }

    /**
     * R-CER-1: la scadenza del certificato medico di un socio è una sola, la
     * più lontana fra quella della scheda e quelle date per i corsi: chi l'ha
     * portato per il corso non lo ridice. È facoltativo; se la configurazione
     * lo richiede (R-CER-2) si segnala a chi manca, ma non blocca niente.
     */
    public static function sqlCertificati(): string
    {
        return '(SELECT c.id_socio, MAX(c.scade) AS scade FROM (
                    SELECT id_socio, certificato_scadenza AS scade FROM soci_riservati WHERE certificato_scadenza IS NOT NULL
                    UNION ALL
                    SELECT id_socio, certificato_scadenza FROM corsi_iscritti WHERE id_socio IS NOT NULL AND certificato_scadenza IS NOT NULL) c
                 GROUP BY c.id_socio)';
    }

    /** Solo per chi ha già controllato di poterlo mostrare: è un dato sanitario. */
    public static function certificato(int $idSocio): ?string
    {
        $d = Db::valore('SELECT scade FROM ' . self::sqlCertificati() . ' ce WHERE ce.id_socio = ?', [$idSocio]);
        return is_string($d) ? $d : null;
    }

    /** R-CER-3: scritto in un posto vale dappertutto, anche quando si corregge all'indietro. */
    public static function allineaCertificato(int $idSocio, ?string $scadenza): void
    {
        Db::esegui('INSERT INTO soci_riservati (id_socio, certificato_scadenza) VALUES (?, ?) ON DUPLICATE KEY UPDATE certificato_scadenza = VALUES(certificato_scadenza)', [$idSocio, $scadenza]);
        Db::esegui('UPDATE corsi_iscritti SET certificato_scadenza = ? WHERE id_socio = ? AND certificato_scadenza > ?', [$scadenza, $idSocio, $scadenza ?? '1000-01-01']);
    }

    /** «Via, CAP Comune (PR)». @param array<string,mixed> $r */
    public static function residenza(array $r): string
    {
        $comune = trim(($r['cap'] ?? '') . ' ' . ($r['comune'] ?? '') . (($r['provincia'] ?? '') !== '' ? ' (' . $r['provincia'] . ')' : ''));
        return implode(', ', array_filter([(string) ($r['indirizzo'] ?? ''), $comune]));
    }

    /** «data, Luogo (PR)». @param array<string,mixed> $r */
    public static function nascita(array $r): string
    {
        $luogo = (string) ($r['luogo_nascita'] ?? '') . (($r['provincia_nascita'] ?? '') !== '' ? ' (' . $r['provincia_nascita'] . ')' : '');
        return implode(', ', array_filter([Csv::data($r['data_di_nascita'] ?? null), trim($luogo)]));
    }

    /** Il giorno, se si sa; altrimenti l'anno; altrimenti niente. */
    public static function quando(?string $data, mixed $anno): string
    {
        return $data !== null && $data !== '' ? Csv::data($data) : (string) ($anno ?? '');
    }

    /**
     * R-STA-4: il libro degli associati, nell'ordine del codice socio.
     * «ammesso» e «cessato» hanno il giorno dove si conosce, sennò l'anno;
     * «periodi» c'è solo per chi è uscito e rientrato; «impreciso» segna chi
     * ha una data ancora da completare.
     *
     * @return list<array<string,mixed>>
     */
    public static function libro(string $stato = 'tutti'): array
    {
        Permessi::esigiAdmin();
        $dove = ['attivi' => 'WHERE s.attivo = 1', 'non-attivi' => 'WHERE s.attivo = 0'][$stato] ?? '';
        $soci = Db::righe("SELECT s.id_socio, s.codice_socio, s.nome, s.cognome, s.attivo, s.anno_di_associazione, s.data_associazione, t.nome AS tipologia, r.data_di_nascita, r.luogo_nascita,
                                  r.provincia_nascita, r.codice_fiscale, r.indirizzo, r.cap, r.comune, r.provincia
                             FROM soci s LEFT JOIN soci_riservati r ON r.id_socio = s.id_socio LEFT JOIN tipologie_socio t ON t.id_tipologia = s.id_tipologia $dove
                            ORDER BY s.codice_socio IS NULL, CHAR_LENGTH(s.codice_socio), s.codice_socio, s.cognome, s.nome");
        $periodi = [];
        foreach (Db::righe('SELECT * FROM soci_periodi_attivita ORDER BY id_socio, anno_inizio, data_inizio') as $p) {
            $periodi[$p['id_socio']][] = $p;
        }
        foreach ($soci as &$s) {
            $suoi = $periodi[$s['id_socio']] ?? [];
            $primo = $suoi[0] ?? null;
            $ultimo = $s['attivo'] || $suoi === [] ? null : $suoi[count($suoi) - 1];
            $s['ammesso'] = $s['anno_di_associazione'] !== null ? self::quando($s['data_associazione'], $s['anno_di_associazione']) : self::quando($primo['data_inizio'] ?? null, $primo['anno_inizio'] ?? null);
            $s['cessato'] = self::quando($ultimo['data_fine'] ?? null, $ultimo['anno_fine'] ?? null);
            $s['periodi'] = count($suoi) < 2 ? [] : array_map(static fn(array $p): string => self::quando($p['data_inizio'], $p['anno_inizio']) . ' – ' . self::quando($p['data_fine'], $p['anno_fine']), $suoi);
            $s['impreciso'] = strlen($s['ammesso']) < 10 || (!$s['attivo'] && strlen($s['cessato']) < 10);
        }
        unset($s);
        return $soci;
    }

    /** Quanti soci attivi non hanno un certificato in corso di validità. */
    public static function senzaCertificato(): int
    {
        Permessi::esigiAdmin();
        return (int) Db::valore('SELECT COUNT(*) FROM soci s LEFT JOIN ' . self::sqlCertificati() . ' ce ON ce.id_socio = s.id_socio
                                  WHERE s.attivo = 1 AND (ce.scade IS NULL OR ce.scade < CURDATE())');
    }

    /** @return array<int,array<string,mixed>> */
    public static function periodi(int $idSocio): array
    {
        Permessi::esigiAccesso();
        return Db::righe(
            'SELECT id_periodo, anno_inizio, anno_fine, data_inizio, data_fine, provvisorio FROM soci_periodi_attivita
              WHERE id_socio = ? ORDER BY anno_inizio',
            [$idSocio]
        );
    }

    /**
     * Attività e uscite di progetto in cui il socio compare, con il ruolo.
     *
     * Come nell'originale, «organizzatore» è il testo del campo omonimo
     * confrontato col nome del socio (senza maiuscole e spazi ai bordi);
     * id_socio di quelle tabelle è il compilatore, non l'organizzatore.
     * «Partecipante» invece viene dalla tabella partecipanti.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function partecipazioni(int $idSocio): array
    {
        Permessi::esigiAccesso();
        $righe = Db::righe(
            "SELECT * FROM (
               SELECT 'Attività' AS origine, a.id_attivita AS id, a.data_attivita AS data,
                      a.tipo_attivita AS tipo, a.topos_attivita AS luogo,
                      NULL AS id_progetto, NULL AS progetto,
                      TRIM(a.organizzatore) = s.label_chiave AS organizza,
                      EXISTS (SELECT 1 FROM partecipanti p WHERE p.id_attivita = a.id_attivita AND p.id_socio = s.id_socio) AS partecipa
                 FROM attivita a JOIN soci s ON s.id_socio = :id1
               UNION ALL
               SELECT 'Uscita di progetto', u.id_uscita, u.data_uscita,
                      u.tipo_uscita, u.topos_uscita,
                      u.progetto_padre, " . self::SQL_LABEL_PROGETTO . ",
                      TRIM(u.organizzatore) = s.label_chiave,
                      EXISTS (SELECT 1 FROM partecipanti p WHERE p.id_uscita = u.id_uscita AND p.id_socio = s.id_socio)
                 FROM uscite_di_progetto u JOIN soci s ON s.id_socio = :id2
                 LEFT JOIN progetti pr ON pr.id_progetto = u.progetto_padre
             ) x
             WHERE organizza = 1 OR partecipa = 1
             ORDER BY data DESC, id",
            ['id1' => $idSocio, 'id2' => $idSocio]
        );
        foreach ($righe as &$r) {
            $r['ruolo'] = self::ruolo((bool) $r['organizza'], (bool) $r['partecipa']);
        }
        return $righe;
    }

    /**
     * Le partecipazioni con i filtri della scheda (anno, voce). Li usano la
     * pagina e il CSV, che così esporta esattamente quello che si vede.
     *
     * @param list<array<string,mixed>> $tutte da partecipazioni()
     * @return list<array<string,mixed>>
     */
    public static function storico(array $tutte, string $anno, string $origine): array
    {
        return array_values(array_filter($tutte, static fn(array $p): bool => ($anno === '' || str_starts_with((string) $p['data'], $anno . '-'))
                                                                      && ($origine === '' || $p['origine'] === $origine)));
    }

    /**
     * Il socio prima e quello dopo in ordine alfabetico, fra quelli dello
     * stesso stato (attivi o no). Solo per chi può aprire l'elenco.
     *
     * @return array{0:?array<string,mixed>,1:?array<string,mixed>}
     */
    public static function vicini(int $idSocio, bool $attivo): array
    {
        if (!self::paginaVisibile()) {
            return [null, null];
        }
        $tutti = self::elenco(['stato' => $attivo ? 'attivi' : 'non-attivi']);
        $i = array_search($idSocio, array_map('intval', array_column($tutti, 'id_socio')), true);
        return $i === false ? [null, null] : [$tutti[$i - 1] ?? null, $tutti[$i + 1] ?? null];
    }

    /** @return array<int,array<string,mixed>> */
    public static function progetti(int $idSocio): array
    {
        Permessi::esigiAccesso();
        $righe = Db::righe(
            'SELECT pr.id_progetto, pr.descrizione_progetto, ' . self::SQL_LABEL_PROGETTO . ' AS label_progetto,
                    pr.tipo_progetto, pr.anno_progetto, pr.chiuso,
                    TRIM(pr.organizzatore) = s.label_chiave AS organizza,
                    EXISTS (SELECT 1 FROM partecipanti p WHERE p.id_progetto = pr.id_progetto AND p.id_socio = s.id_socio) AS partecipa
               FROM progetti pr JOIN soci s ON s.id_socio = ?
             HAVING organizza = 1 OR partecipa = 1
              ORDER BY pr.anno_progetto DESC',
            [$idSocio]
        );
        foreach ($righe as &$r) {
            $r['ruolo'] = self::ruolo((bool) $r['organizza'], (bool) $r['partecipa']);
        }
        return $righe;
    }

    /** label_progetto della vista progetti_v dell'originale. */
    private const SQL_LABEL_PROGETTO =
        "CONCAT_WS(' ', DATE_FORMAT(pr.data_inizio_progetto, '%Y/%m/%d'), pr.tipo_progetto, NULLIF(pr.topos_progetto, ''))";

    private static function ruolo(bool $organizza, bool $partecipa): string
    {
        return $organizza && $partecipa ? 'Partecipante e organizzatore' : ($organizza ? 'Organizzatore' : 'Partecipante');
    }

    // ----------------------------------------------------------- scrittura

    /**
     * Crea (idSocio null) o modifica un socio, policy 37.
     *
     * @param array<string,mixed> $dati nome, cognome, anno_di_associazione,
     *        attivo, e i dati riservati email, numero_telefono, data_di_nascita
     * @return int l'id del socio
     * @throws RegolaEccezione
     */
    public static function salva(?int $idSocio, array $dati): int
    {
        Permessi::esigiAdmin();
        $nome = trim((string) ($dati['nome'] ?? ''));
        $cognome = trim((string) ($dati['cognome'] ?? ''));
        if ($nome === '') {
            throw new RegolaEccezione('Il nome è obbligatorio.');
        }
        if ($cognome === '') {
            throw new RegolaEccezione('Il cognome è obbligatorio.');
        }
        if (mb_strlen($nome) > 100 || mb_strlen($cognome) > 100) {
            throw new RegolaEccezione('Nome e cognome non possono superare i 100 caratteri.');
        }
        [$anno, $ammesso] = self::annoOData($dati['anno_di_associazione'] ?? '', 'Associato dal');
        $cessato = self::annoOData($dati['cessato_il'] ?? '', 'Cessato il');
        if (($cessato[0] ?? 0) > (int) date('Y')) {
            throw new RegolaEccezione('«Cessato il»: l\'anno è nel futuro.');
        }
        $attivo = !empty($dati['attivo']);
        $codice = self::validaCodice($dati['codice_socio'] ?? '');
        $riservati = self::validaRiservati($dati, $cognome, $nome, $idSocio);
        // Non indicata: un socio nuovo prende la prima, uno esistente tiene la sua.
        $tipologia = (int) ($dati['id_tipologia'] ?? 0) ?: ($idSocio === null ? Associazione::tipologiaDiSerie() : null);
        if ($tipologia !== null && Db::valore('SELECT 1 FROM tipologie_socio WHERE id_tipologia = ?', [$tipologia]) === null) {
            throw new RegolaEccezione('Tipologia di socio non trovata.');
        }

        try {
            return Db::transazione(static function () use ($idSocio, $nome, $cognome, $anno, $ammesso, $cessato, $attivo, $riservati, $codice, $tipologia): int {
                if ($idSocio === null) {
                    // R-SOCI-1: senza anno di associazione nasce non attivo.
                    if ($anno === null) {
                        $attivo = false;
                    }
                    Db::esegui('INSERT INTO soci (codice_socio, nome, cognome, anno_di_associazione, data_associazione, attivo, id_tipologia) VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [$codice, $nome, $cognome, $anno, $ammesso, (int) $attivo, $tipologia]);
                    $id = (int) Db::pdo()->lastInsertId();
                    // R-SOCI-2, inserimento: un attivo con anno ha un periodo aperto da quell'anno.
                    if ($attivo && $anno !== null) {
                        Db::esegui('INSERT INTO soci_periodi_attivita (id_socio, anno_inizio, data_inizio) VALUES (?, ?, ?)',
                            [$id, $anno, $ammesso]);
                    }
                } else {
                    $prima = Db::riga('SELECT attivo, anno_di_associazione FROM soci WHERE id_socio = ? FOR UPDATE', [$idSocio]);
                    if ($prima === null) {
                        throw new RegolaEccezione('Socio non trovato.');
                    }
                    // R-SOCI-3: l'anno di associazione non può venire dopo il primo periodo.
                    if ($anno !== null) {
                        $primo = Db::valore('SELECT MIN(anno_inizio) FROM soci_periodi_attivita WHERE id_socio = ?', [$idSocio]);
                        if ($primo !== null && (int) $primo < $anno) {
                            throw new RegolaEccezione("L'anno di associazione ($anno) è posteriore al primo anno di attività ($primo): correggi prima i periodi di attività.");
                        }
                    }
                    Db::esegui('UPDATE soci SET codice_socio = ?, nome = ?, cognome = ?, anno_di_associazione = ?, data_associazione = ?, attivo = ?, id_tipologia = COALESCE(?, id_tipologia) WHERE id_socio = ?',
                        [$codice, $nome, $cognome, $anno, $ammesso, (int) $attivo, $tipologia, $idSocio]);
                    // R-SOCI-9: la data di ammissione è anche l'inizio del primo periodo.
                    if ($anno !== null) {
                        $fine = Db::valore('SELECT data_fine FROM soci_periodi_attivita WHERE id_socio = ? AND anno_inizio = ? ORDER BY id_periodo LIMIT 1', [$idSocio, $anno]);
                        if ($ammesso !== null && $fine !== null && $fine < $ammesso) {
                            throw new RegolaEccezione('La data di ammissione viene dopo la cessazione (' . Csv::data($fine) . ').');
                        }
                        Db::esegui('UPDATE soci_periodi_attivita SET data_inizio = ? WHERE id_socio = ? AND anno_inizio = ? ORDER BY id_periodo LIMIT 1', [$ammesso, $idSocio, $anno]);
                    }
                    if ($attivo && $prima['attivo'] && $cessato[0] !== null) {
                        throw new RegolaEccezione('Hai scritto la data di cessazione ma il socio è ancora attivo: metti «Attivo» su No.');
                    }
                    if ($attivo !== (bool) $prima['attivo']) {
                        self::cambiaStato($idSocio, $attivo, $cessato[0] !== null ? $cessato : null);
                    } elseif (!$attivo && $cessato[0] !== null) {
                        self::chiudi($idSocio, $cessato);
                    }
                    $id = $idSocio;
                }
                self::scriviRiservati($id, $riservati);
                return $id;
            });
        } catch (PDOException $e) {
            throw self::traduci($e);
        }
    }

    /**
     * «Segna come non attivo», proposto quando un socio non si può
     * eliminare. Stessi effetti del passaggio a non attivo in salva().
     */
    public static function segnaNonAttivo(int $idSocio): void
    {
        Permessi::esigiAdmin();
        Db::transazione(static function () use ($idSocio): void {
            $attivo = Db::valore('SELECT attivo FROM soci WHERE id_socio = ? FOR UPDATE', [$idSocio]);
            if ($attivo === null) {
                throw new RegolaEccezione('Socio non trovato.');
            }
            if ((int) $attivo === 1) {
                Db::esegui('UPDATE soci SET attivo = 0 WHERE id_socio = ?', [$idSocio]);
                self::cambiaStato($idSocio, false);
            }
        });
    }

    /**
     * R-SOCI-6 e chiavi esterne. Prima di tentare si guarda dove compare il
     * socio, per un messaggio che dica cosa fare invece di un codice
     * d'errore del database.
     *
     * @throws RegolaEccezione con il messaggio da mostrare
     */
    public static function elimina(int $idSocio): void
    {
        Permessi::esigiAdmin();
        if (self::eIlMio($idSocio)) {
            throw new RegolaEccezione('Non puoi eliminare il socio collegato alla tua utenza.');
        }
        $label = Db::valore('SELECT label_socio FROM soci WHERE id_socio = ?', [$idSocio]);
        if ($label === null) {
            throw new RegolaEccezione('Socio non trovato.');
        }
        Archivio::bloccaSeCollegati('socio', (string) $idSocio, "Il socio $label");
        Scuola::bloccaSocio($idSocio, (string) $label);
        $dove = [];
        foreach (['id_attivita' => 'attività', 'id_uscita' => 'uscite di progetto',
                  'id_progetto' => 'progetti', 'id_pianificazione' => 'pianificazione'] as $colonna => $nome) {
            if (Db::valore("SELECT 1 FROM partecipanti WHERE id_socio = ? AND $colonna IS NOT NULL LIMIT 1", [$idSocio])) {
                $dove[] = $nome;
            }
        }
        if ($dove !== []) {
            throw new RegolaEccezione("Il socio $label compare come partecipante in: " . implode(', ', $dove)
                . '. Segnalo come non attivo invece di eliminarlo.');
        }
        if (Db::valore('SELECT 1 FROM cariche WHERE id_socio = ? UNION ALL SELECT 1 FROM presenze WHERE id_socio = ? OR id_delegato = ? LIMIT 1', [$idSocio, $idSocio, $idSocio])) {
            throw new RegolaEccezione("Il socio $label ha cariche sociali o presenze nei verbali. Segnalo come non attivo invece di eliminarlo.");
        }
        if (Db::valore('SELECT 1 FROM note_spese WHERE id_socio = ? LIMIT 1', [$idSocio])) {
            throw new RegolaEccezione("Il socio $label ha delle note spese. Segnalo come non attivo invece di eliminarlo.");
        }
        if (Db::valore('SELECT 1 FROM iscrizioni_enti WHERE id_socio = ? LIMIT 1', [$idSocio])) {
            throw new RegolaEccezione("Il socio $label ha iscrizioni a SSI, CAI o altri enti. Segnalo come non attivo invece di eliminarlo.");
        }
        $foto = self::fileFoto($idSocio);
        try {
            Db::esegui('DELETE FROM soci WHERE id_socio = ?', [$idSocio]);
            if ($foto !== null) {
                @unlink($foto);
            }
        } catch (PDOException $e) {
            // Compilatore di schede, magazziniere, trasferimenti di materiale:
            // le chiavi esterne senza CASCADE fermano la cancellazione.
            if (($e->errorInfo[1] ?? 0) === 1451) {
                throw new RegolaEccezione('Il socio è collegato a progetti, attività o al ruolo di magazziniere: segnalo come non attivo invece di eliminarlo.');
            }
            throw $e;
        }
    }

    /**
     * Policy 40/41: email, telefono e data di nascita li modifica l'admin
     * o il socio stesso.
     *
     * @param array<string,mixed> $dati
     */
    public static function salvaRiservati(int $idSocio, array $dati): void
    {
        Permessi::esigiAccesso();
        if (!Permessi::isAdmin() && !self::eIlMio($idSocio)) {
            throw new AuthEccezione('Puoi modificare solo i tuoi dati.');
        }
        $s = Db::riga('SELECT nome, cognome FROM soci WHERE id_socio = ?', [$idSocio]) ?? throw new RegolaEccezione('Socio non trovato.');
        try {
            self::scriviRiservati($idSocio, self::validaRiservati($dati, (string) $s['cognome'], (string) $s['nome'], $idSocio));
        } catch (PDOException $e) {
            throw self::traduci($e);
        }
    }

    /**
     * Policy 39, con R-SOCI-4 e il controllo di sovrapposizione che
     * nell'originale stava nel componente PeriodiAttivita.
     *
     * @throws RegolaEccezione
     */
    public static function salvaPeriodo(int $idSocio, ?int $idPeriodo, string $inizio, string $fine): void
    {
        Permessi::esigiAdmin();
        [$a, $dal] = self::annoOData($inizio, 'Dal');
        if ($a === null) {
            throw new RegolaEccezione('L\'inizio del periodo è obbligatorio: la data, o almeno l\'anno.');
        }
        [$b, $al] = self::annoOData($fine, 'Al');
        if ($b !== null && ($b < $a || ($dal !== null && $al !== null && $al < $dal))) {
            throw new RegolaEccezione('La fine del periodo non può precedere l\'inizio.');
        }
        Db::transazione(static function () use ($idSocio, $idPeriodo, $a, $b, $dal, $al): void {
            $assoc = Db::riga('SELECT anno_di_associazione FROM soci WHERE id_socio = ? FOR UPDATE', [$idSocio]);
            if ($assoc === null) {
                throw new RegolaEccezione('Socio non trovato.');
            }
            // R-SOCI-4
            if ($assoc['anno_di_associazione'] !== null && $a < (int) $assoc['anno_di_associazione']) {
                throw new RegolaEccezione("Il primo anno di attività non può precedere l'anno di associazione ({$assoc['anno_di_associazione']}). Se serve, correggi prima l'anno di associazione del socio.");
            }
            foreach (self::periodiGrezzi($idSocio) as $p) {
                if ($idPeriodo !== null && (int) $p['id_periodo'] === $idPeriodo) {
                    continue;
                }
                $pFine = $p['anno_fine'] === null ? 9999 : (int) $p['anno_fine'];
                if ($a <= $pFine && ($b ?? 9999) >= (int) $p['anno_inizio']) {
                    throw new RegolaEccezione('Si sovrappone al periodo ' . $p['anno_inizio'] . ' – ' . ($p['anno_fine'] ?? 'in corso') . '.');
                }
            }
            if ($idPeriodo === null) {
                Db::esegui('INSERT INTO soci_periodi_attivita (id_socio, anno_inizio, anno_fine, data_inizio, data_fine) VALUES (?, ?, ?, ?, ?)', [$idSocio, $a, $b, $dal, $al]);
            } else {
                $n = Db::esegui('UPDATE soci_periodi_attivita SET anno_inizio = ?, anno_fine = ?, data_inizio = ?, data_fine = ?, provvisorio = 0
                                  WHERE id_periodo = ? AND id_socio = ?', [$a, $b, $dal, $al, $idPeriodo, $idSocio])->rowCount();
                if ($n === 0 && Db::valore('SELECT 1 FROM soci_periodi_attivita WHERE id_periodo = ? AND id_socio = ?', [$idPeriodo, $idSocio]) === null) {
                    throw new RegolaEccezione('Periodo non trovato.');
                }
            }
            // R-SOCI-9, dall'altra parte: il primo periodo porta la data di ammissione.
            Db::esegui('UPDATE soci SET data_associazione = ? WHERE id_socio = ? AND anno_di_associazione = ?', [$dal, $idSocio, $a]);
        });
    }

    public static function eliminaPeriodo(int $idSocio, int $idPeriodo): void
    {
        Permessi::esigiAdmin();
        Db::esegui('DELETE FROM soci_periodi_attivita WHERE id_periodo = ? AND id_socio = ?', [$idPeriodo, $idSocio]);
    }

    // ------------------------------------------------------------- interni

    /**
     * R-SOCI-2 (cambio di stato) e R-SOCI-5. Da chiamare dentro la
     * transazione, dopo aver scritto il nuovo valore di «attivo».
     */
    private static function cambiaStato(int $idSocio, bool $attivo, ?array $cessato = null): void
    {
        $anno = (int) date('Y');
        if ($attivo) {
            // Un periodo già aperto (dati incoerenti, magari importati) resta
            // com'è: aprirne un secondo violerebbe il vincolo «uno solo aperto».
            if (Db::valore('SELECT 1 FROM soci_periodi_attivita WHERE id_socio = ? AND anno_fine IS NULL', [$idSocio]) !== null) {
                return;
            }
            // Riattivato nello stesso anno in cui era stato chiuso: si riapre
            // quel periodo invece di aprirne uno nuovo.
            $chiusoQuestAnno = Db::valore(
                'SELECT id_periodo FROM soci_periodi_attivita WHERE id_socio = ? AND anno_fine = ? ORDER BY anno_inizio DESC LIMIT 1',
                [$idSocio, $anno]
            );
            if ($chiusoQuestAnno !== null) {
                Db::esegui('UPDATE soci_periodi_attivita SET anno_fine = NULL, data_fine = NULL WHERE id_periodo = ?', [$chiusoQuestAnno]);
            } else {
                Db::esegui('INSERT INTO soci_periodi_attivita (id_socio, anno_inizio, data_inizio) VALUES (?, ?, CURDATE())', [$idSocio, $anno]);
            }
        } else {
            if ($cessato !== null) {
                self::chiudi($idSocio, $cessato);
            } else {
                // Senza indicazioni cessa oggi. (Un periodo che comincia l'anno prossimo si chiude in quell'anno.)
                Db::esegui('UPDATE soci_periodi_attivita SET data_fine = IF(anno_inizio > ?, NULL, CURDATE()), anno_fine = GREATEST(anno_inizio, ?) WHERE id_socio = ? AND anno_fine IS NULL',
                    [$anno, $anno, $idSocio]);
            }
            // R-SOCI-5
            Db::esegui('UPDATE magazzinieri SET attivo = 0 WHERE id_socio = ? AND attivo = 1', [$idSocio]);
        }
    }


    /**
     * R-SOCI-10: la cessazione chiude il periodo in corso o, se il socio è già
     * cessato, corregge l'ultimo. Senza periodi se ne crea uno dall'ammissione.
     *
     * @param array{0:?int,1:?string} $cessato
     */
    private static function chiudi(int $idSocio, array $cessato): void
    {
        [$anno, $giorno] = $cessato;
        $p = Db::riga('SELECT * FROM soci_periodi_attivita WHERE id_socio = ? ORDER BY anno_fine IS NULL DESC, anno_inizio DESC LIMIT 1', [$idSocio]);
        if ($p === null) {
            $s = Db::riga('SELECT anno_di_associazione, data_associazione FROM soci WHERE id_socio = ?', [$idSocio]);
            if ($s['anno_di_associazione'] === null) {
                throw new RegolaEccezione('Per scrivere la cessazione serve anche da quando era socio.');
            }
            $p = ['id_periodo' => null, 'anno_inizio' => $s['anno_di_associazione'], 'data_inizio' => $s['data_associazione']];
        }
        if ($anno < (int) $p['anno_inizio'] || ($giorno !== null && $p['data_inizio'] !== null && $giorno < $p['data_inizio'])) {
            throw new RegolaEccezione('La cessazione non può precedere l\'inizio del periodo (' . self::quando($p['data_inizio'], $p['anno_inizio']) . ').');
        }
        if ($p['id_periodo'] === null) {
            Db::esegui('INSERT INTO soci_periodi_attivita (id_socio, anno_inizio, data_inizio, anno_fine, data_fine) VALUES (?, ?, ?, ?, ?)', [$idSocio, $p['anno_inizio'], $p['data_inizio'], $anno, $giorno]);
        } else {
            Db::esegui('UPDATE soci_periodi_attivita SET anno_fine = ?, data_fine = ? WHERE id_periodo = ?', [$anno, $giorno, $p['id_periodo']]);
        }
    }

    /** @return array<int,array<string,mixed>> */
    private static function periodiGrezzi(int $idSocio): array
    {
        return Db::righe('SELECT id_periodo, anno_inizio, anno_fine, data_inizio, data_fine FROM soci_periodi_attivita WHERE id_socio = ?', [$idSocio]);
    }

    /**
     * «12/03/2015» o solo «2015»: di molti soci di vecchia data il giorno non
     * si sa più, e non deve impedire di registrarli.
     *
     * @return array{0:?int,1:?string} anno e, se c'è, giorno
     */
    private static function annoOData(mixed $valore, string $campo): array
    {
        $t = trim((string) $valore);
        if ($t === '') {
            return [null, null];
        }
        $anno = ctype_digit($t) ? (int) $t : 0;
        $giorno = null;
        if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/', $t, $m) || preg_match('/^(?<a>\d{4})-(?<m>\d{2})-(?<g>\d{2})$/', $t, $m)) {
            [$g, $mese, $a] = isset($m['a']) ? [(int) $m['g'], (int) $m['m'], (int) $m['a']] : [(int) $m[1], (int) $m[2], (int) $m[3]];
            if (checkdate($mese, $g, $a)) {
                [$anno, $giorno] = [$a, sprintf('%04d-%02d-%02d', $a, $mese, $g)];
            }
        }
        if ($anno < self::ANNO_MINIMO || $anno > 9999) {
            throw new RegolaEccezione("«{$campo}»: scrivi la data (per esempio 12/03/2015) o almeno l'anno, dal " . self::ANNO_MINIMO . ' in poi.');
        }
        if ($giorno !== null && $giorno > date('Y-m-d')) {
            throw new RegolaEccezione("«{$campo}»: la data è nel futuro.");
        }
        return [$anno, $giorno];
    }

    /** Codice socio: libero, corto, unico (l'unicità la garantisce l'indice). */
    private static function validaCodice(mixed $v): ?string
    {
        $c = trim(is_string($v) ? $v : '');
        if ($c === '') {
            return null;
        }
        if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9./-]{0,19}$#', $c)) {
            throw new RegolaEccezione('Il codice socio va da 1 a 20 caratteri fra lettere, cifre, punto, trattino e barra.');
        }
        return $c;
    }

    /**
     * Il codice da proporre a un socio nuovo: se i codici usati sono tutti
     * numeri, il successivo con le stesse cifre (0042 → 0043); altrimenti
     * niente, perché non si sa indovinare lo schema del gruppo.
     */
    public static function prossimoCodice(): string
    {
        $codici = array_column(Db::righe('SELECT codice_socio FROM soci WHERE codice_socio IS NOT NULL'), 'codice_socio');
        if ($codici === [] || array_filter($codici, static fn(string $c): bool => !ctype_digit($c)) !== []) {
            return $codici === [] ? '1' : '';
        }
        $massimo = max(array_map('intval', $codici));
        return str_pad((string) ($massimo + 1), max(array_map('strlen', $codici)), '0', STR_PAD_LEFT);
    }

    /**
     * R-SOCI-7. Valida i dati riservati. Il codice fiscale: formato e
     * carattere di controllo sempre (un errore di battitura non si forza);
     * l'omocodia è già prevista; se non torna con cognome, nome, data di
     * nascita o sesso, o è un codice provvisorio di 11 cifre, lo accetta
     * solo un admin con «forza_cf». Un codice già accettato e non cambiato
     * resta accettato. Data di nascita e sesso mancanti si prendono dal
     * codice.
     *
     * @param array<string,mixed> $dati
     * @return array<string,mixed> i campi di CAMPI_RISERVATI più cf_forzato
     * @throws RegolaEccezione
     */
    private static function validaRiservati(array $dati, string $cognome, string $nome, ?int $idSocio): array
    {
        $t = static fn(string $k): string => trim(is_string($dati[$k] ?? null) ? $dati[$k] : '');
        $r = [];
        foreach (self::CAMPI_RISERVATI as $k) {
            $r[$k] = $t($k);
        }
        if ($r['email'] !== '' && filter_var($r['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new RegolaEccezione("L'email non è valida.");
        }
        if (mb_strlen($r['numero_telefono']) > 40) {
            throw new RegolaEccezione('Il numero di telefono è troppo lungo.');
        }
        if (mb_strlen($r['emergenza_nome']) > 120 || mb_strlen($r['emergenza_telefono']) > 40) {
            throw new RegolaEccezione('Il contatto di emergenza è troppo lungo: 120 caratteri per il nome, 40 per il telefono.');
        }
        if ($r['emergenza_nome'] !== '' && $r['emergenza_telefono'] === '') {
            throw new RegolaEccezione('Del contatto di emergenza serve anche il telefono.');
        }
        if ($r['data_di_nascita'] !== '') {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $r['data_di_nascita']);
            if ($d === false || $d->format('Y-m-d') !== $r['data_di_nascita'] || $r['data_di_nascita'] < '1900-01-01' || $r['data_di_nascita'] > date('Y-m-d')) {
                throw new RegolaEccezione('La data di nascita non è valida.');
            }
        }
        if (!Permessi::isAdmin()) {
            // Il certificato lo registra chi lo riceve, non il socio.
            $r['certificato_scadenza'] = (string) ($idSocio === null ? '' : self::certificato($idSocio));
        } elseif ($r['certificato_scadenza'] !== '') {
            Campi::data($r['certificato_scadenza'], 'La scadenza del certificato medico non è valida.');
            if ($r['certificato_scadenza'] < '2000-01-01' || $r['certificato_scadenza'] > date('Y-m-d', strtotime('+5 years'))) {
                throw new RegolaEccezione('La scadenza del certificato medico non torna: controlla l\'anno.');
            }
        }
        if ($r['sesso'] !== '' && !in_array($r['sesso'], ['M', 'F'], true)) {
            throw new RegolaEccezione('Il sesso è M o F.');
        }
        foreach (['provincia_nascita' => 'di nascita', 'provincia' => 'di residenza'] as $k => $cosa) {
            $r[$k] = strtoupper($r[$k]);
            if ($r[$k] !== '' && !preg_match('/^[A-Z]{2}$/', $r[$k])) {
                throw new RegolaEccezione("La provincia $cosa è la sigla di due lettere (EE per l'estero).");
            }
        }
        foreach (['luogo_nascita' => [100, 'Il luogo di nascita'], 'indirizzo' => [200, "L'indirizzo"], 'comune' => [100, 'Il comune']] as $k => [$max, $cosa]) {
            if (mb_strlen($r[$k]) > $max) {
                throw new RegolaEccezione("$cosa supera i $max caratteri.");
            }
        }
        if ($r['cap'] !== '' && ($r['provincia'] === 'EE' ? mb_strlen($r['cap']) > 10 : !preg_match('/^[0-9]{5}$/', $r['cap']))) {
            throw new RegolaEccezione('Il CAP è di 5 cifre.');
        }
        $r['cf_forzato'] = 0;
        $cf = CodiceFiscale::normalizza($r['codice_fiscale']);
        $r['codice_fiscale'] = $cf;
        if ($cf !== '') {
            $prima = $idSocio === null ? null : Db::riga('SELECT codice_fiscale, cf_forzato FROM soci_riservati WHERE id_socio = ?', [$idSocio]);
            $giaAccettato = $prima !== null && $prima['codice_fiscale'] === $cf && (int) $prima['cf_forzato'] === 1;
            $forza = !empty($dati['forza_cf']) && Permessi::isAdmin();
            if (strlen($cf) === 11 && ctype_digit($cf)) {
                if (!CodiceFiscale::provvisorioValido($cf)) {
                    throw new RegolaEccezione('Il codice fiscale provvisorio di 11 cifre ha un errore di battitura: l\'ultima cifra non torna.');
                }
                $problemi = ['è un codice provvisorio di 11 cifre'];
            } else {
                CodiceFiscale::valida($cf);
                $nascita = CodiceFiscale::decodifica($cf);
                $r['data_di_nascita'] = $r['data_di_nascita'] !== '' ? $r['data_di_nascita'] : $nascita['data'];
                $r['sesso'] = $r['sesso'] !== '' ? $r['sesso'] : $nascita['sesso'];
                $problemi = CodiceFiscale::incongruenze($cf, $cognome, $nome, $r['data_di_nascita'], $r['sesso']);
            }
            if ($problemi !== []) {
                if (!$giaAccettato && !$forza) {
                    throw new RegolaEccezione('Il codice fiscale non torna: ' . implode('; ', $problemi) . '. Controlla i dati. Se il codice è giusto così, '
                        . (Permessi::isAdmin() ? 'spunta «Accetta comunque il codice fiscale».' : 'chiedi a un amministratore di accettarlo.'));
                }
                $r['cf_forzato'] = 1;
            }
        }
        return array_map(static fn($v) => $v === '' ? null : $v, $r);
    }

    /** @param array<string,mixed> $r */
    private static function scriviRiservati(int $idSocio, array $r): void
    {
        $campi = [...self::CAMPI_RISERVATI, 'cf_forzato'];
        Db::esegui(
            'INSERT INTO soci_riservati (id_socio, ' . implode(', ', $campi) . ') VALUES (?' . str_repeat(', ?', count($campi)) . ')
             ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn(string $c): string => "$c = VALUES($c)", $campi)),
            [$idSocio, ...array_map(static fn(string $c) => $c === 'cf_forzato' ? (int) $r[$c] : $r[$c], $campi)]
        );
        self::allineaCertificato($idSocio, $r['certificato_scadenza']);
    }

    // ---------------------------------------------------------------- foto

    public static function puoVedereFoto(int $idSocio): bool
    {
        return Permessi::isAdmin() || self::eIlMio($idSocio);
    }

    /** Il file della foto, o null. Il nome viene dal database e si ricontrolla. */
    public static function fileFoto(int $idSocio): ?string
    {
        $nome = Db::valore('SELECT foto_file FROM soci_riservati WHERE id_socio = ?', [$idSocio]);
        if (!is_string($nome) || !preg_match('/^foto-' . $idSocio . '-[0-9]{14}-[0-9a-f]{8}\.jpg$/', $nome)) {
            return null;
        }
        $percorso = GIC_ROOT . '/dati/foto/' . $nome;
        return is_file($percorso) ? $percorso : null;
    }

    public static function urlFoto(int $idSocio): ?string
    {
        $f = self::fileFoto($idSocio);
        return $f === null ? null : 'index.php?p=foto-socio&id=' . $idSocio . '&v=' . substr(basename($f), -12, 8);
    }

    /**
     * R-SOCI-8. JPEG, PNG o WebP fino a 8 MB; si controlla il contenuto, si
     * raddrizza secondo l'EXIF, si riduce a 600×800 e si salva di nuovo in
     * JPEG: dal file nuovo spariscono i metadati (posizione GPS compresa) e
     * qualunque cosa non sia l'immagine.
     *
     * @param array<string,mixed> $file una voce di $_FILES
     */
    public static function caricaFoto(int $idSocio, array $file): void
    {
        Permessi::esigiAccesso();
        if (!self::puoVedereFoto($idSocio)) {
            throw new AuthEccezione('Puoi cambiare solo la tua foto.');
        }
        if (Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [$idSocio]) === null) {
            throw new RegolaEccezione('Socio non trovato.');
        }
        if (!function_exists('imagecreatefromjpeg')) {
            throw new RegolaEccezione('Sul server manca l\'estensione GD di PHP: le foto non si possono caricare.');
        }
        $errore = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errore === UPLOAD_ERR_NO_FILE) {
            throw new RegolaEccezione('Scegli la foto da caricare.');
        }
        if ($errore === UPLOAD_ERR_INI_SIZE || $errore === UPLOAD_ERR_FORM_SIZE || ($errore === UPLOAD_ERR_OK && (int) $file['size'] > self::FOTO_MAX_BYTE)) {
            throw new RegolaEccezione('La foto è troppo pesante: massimo 8 MB.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($errore !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
            throw new RegolaEccezione('Caricamento non riuscito: riprova.');
        }
        $info = @getimagesize($tmp);
        $img = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
            IMAGETYPE_PNG  => @imagecreatefrompng($tmp),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
            default        => false,
        };
        if ($img === false) {
            throw new RegolaEccezione('La foto deve essere un\'immagine JPEG, PNG o WebP.');
        }
        if (($info[2] ?? null) === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $gradi = [3 => 180, 6 => -90, 8 => 90][(int) ((@exif_read_data($tmp) ?: [])['Orientation'] ?? 1)] ?? 0;
            if ($gradi !== 0) {
                $img = imagerotate($img, $gradi, 0) ?: $img;
            }
        }
        $l = imagesx($img);
        $a = imagesy($img);
        $scala = min(1, 600 / $l, 800 / $a);
        $nl = max(1, (int) round($l * $scala));
        $na = max(1, (int) round($a * $scala));
        $nuova = imagecreatetruecolor($nl, $na);
        imagefill($nuova, 0, 0, (int) imagecolorallocate($nuova, 255, 255, 255));
        imagecopyresampled($nuova, $img, 0, 0, 0, 0, $nl, $na, $l, $a);
        $cartella = Configurazione::cartellaDati('foto');
        $nome = 'foto-' . $idSocio . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.jpg';
        if (!imagejpeg($nuova, $cartella . '/' . $nome, 85)) {
            throw new RuntimeException("Impossibile scrivere la foto in $cartella");
        }
        self::sostituisciFoto($idSocio, $nome);
    }

    public static function togliFoto(int $idSocio): void
    {
        Permessi::esigiAccesso();
        if (!self::puoVedereFoto($idSocio)) {
            throw new AuthEccezione('Puoi togliere solo la tua foto.');
        }
        self::sostituisciFoto($idSocio, null);
    }

    private static function sostituisciFoto(int $idSocio, ?string $nome): void
    {
        $vecchia = self::fileFoto($idSocio);
        Db::esegui('INSERT INTO soci_riservati (id_socio, foto_file) VALUES (?, ?) ON DUPLICATE KEY UPDATE foto_file = VALUES(foto_file)', [$idSocio, $nome]);
        if ($vecchia !== null && basename($vecchia) !== $nome) {
            @unlink($vecchia);
        }
    }

    private static function traduci(PDOException $e): RuntimeException
    {
        if (($e->errorInfo[1] ?? 0) === 1062) {
            $messaggio = (string) ($e->errorInfo[2] ?? '');
            if (str_contains($messaggio, 'soci_codice_uq')) {
                return new RegolaEccezione('Il codice socio è già di un altro socio.');
            }
            if (str_contains($messaggio, 'soci_riservati_cf_uq')) {
                return new RegolaEccezione('Questo codice fiscale è già di un altro socio.');
            }
            return new RegolaEccezione('Esiste già un socio con lo stesso cognome e nome.');
        }
        return $e;
    }
}
