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
 *  Versione .....: 0.13.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.3.0  2026-12-16  D.Candela  Prima stesura.
 *  0.11.0 2026-12-17  D.Candela  Un socio con note spese non si elimina.
 *  0.13.0 2026-12-17  D.Candela  Un socio con cariche o presenze alle riunioni non si elimina.
 * ============================================================================
 */

final class Soci
{
    public const ANNO_MINIMO = 1950;
    public const STATI = ['attivi' => 'Attivi', 'non-attivi' => 'Non attivi', 'tutti' => 'Tutti'];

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
     * @param array{testo?:string,stato?:string,anno?:string} $filtri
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
            $campi = ['s.label_socio', 's.nome', 's.cognome'];
            if ($admin) {
                $campi[] = 'r.email';
                $campi[] = 'r.numero_telefono';
            }
            $dove[] = '(' . implode(' OR ', array_map(static fn($c) => "$c LIKE ?", $campi)) . ')';
            array_push($par, ...array_fill(0, count($campi), $like));
        }

        $colonne = 's.id_socio, s.nome, s.cognome, s.label_socio, s.anno_di_associazione, s.attivo';
        if ($admin) {
            $colonne .= ', r.email, r.numero_telefono, r.data_di_nascita, u.ruolo';
        }
        return Db::righe(
            "SELECT $colonne
               FROM soci s
               LEFT JOIN soci_riservati r ON r.id_socio = s.id_socio
               LEFT JOIN utenti u ON u.id_socio = s.id_socio"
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
            'SELECT s.id_socio, s.nome, s.cognome, s.label_socio, s.anno_di_associazione, s.attivo,
                    u.ruolo, m.attivo AS magazziniere_attivo
               FROM soci s
               LEFT JOIN utenti u ON u.id_socio = s.id_socio
               LEFT JOIN magazzinieri m ON m.id_socio = s.id_socio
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
        $r = Db::riga('SELECT email, numero_telefono, data_di_nascita FROM soci_riservati WHERE id_socio = ?', [$idSocio])
            ?? ['email' => null, 'numero_telefono' => null, 'data_di_nascita' => null];
        if ($livello === 'contatti') {
            $r['data_di_nascita'] = null;
        }
        return ['livello' => $livello] + $r;
    }

    /** @return array<int,array<string,mixed>> */
    public static function periodi(int $idSocio): array
    {
        Permessi::esigiAccesso();
        return Db::righe(
            'SELECT id_periodo, anno_inizio, anno_fine, provvisorio FROM soci_periodi_attivita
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
        $anno = self::annoFacoltativo($dati['anno_di_associazione'] ?? '', "L'anno di associazione");
        $attivo = !empty($dati['attivo']);
        $riservati = self::validaRiservati($dati);

        try {
            return Db::transazione(static function () use ($idSocio, $nome, $cognome, $anno, $attivo, $riservati): int {
                if ($idSocio === null) {
                    // R-SOCI-1: senza anno di associazione nasce non attivo.
                    if ($anno === null) {
                        $attivo = false;
                    }
                    Db::esegui('INSERT INTO soci (nome, cognome, anno_di_associazione, attivo) VALUES (?, ?, ?, ?)',
                        [$nome, $cognome, $anno, (int) $attivo]);
                    $id = (int) Db::pdo()->lastInsertId();
                    // R-SOCI-2, inserimento: un attivo con anno ha un periodo aperto da quell'anno.
                    if ($attivo && $anno !== null) {
                        Db::esegui('INSERT INTO soci_periodi_attivita (id_socio, anno_inizio) VALUES (?, ?)',
                            [$id, max($anno, self::ANNO_MINIMO)]);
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
                    Db::esegui('UPDATE soci SET nome = ?, cognome = ?, anno_di_associazione = ?, attivo = ? WHERE id_socio = ?',
                        [$nome, $cognome, $anno, (int) $attivo, $idSocio]);
                    if ($attivo !== (bool) $prima['attivo']) {
                        self::cambiaStato($idSocio, $attivo);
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
        try {
            Db::esegui('DELETE FROM soci WHERE id_socio = ?', [$idSocio]);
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
        if (Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [$idSocio]) === null) {
            throw new RegolaEccezione('Socio non trovato.');
        }
        self::scriviRiservati($idSocio, self::validaRiservati($dati));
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
        $a = self::annoFacoltativo($inizio, "L'anno di inizio");
        if ($a === null) {
            throw new RegolaEccezione("L'anno di inizio è obbligatorio.");
        }
        $b = self::annoFacoltativo($fine, "L'anno di fine");
        if ($b !== null && $b < $a) {
            throw new RegolaEccezione("L'anno di fine non può precedere quello di inizio.");
        }
        Db::transazione(static function () use ($idSocio, $idPeriodo, $a, $b): void {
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
                Db::esegui('INSERT INTO soci_periodi_attivita (id_socio, anno_inizio, anno_fine) VALUES (?, ?, ?)', [$idSocio, $a, $b]);
            } else {
                $n = Db::esegui('UPDATE soci_periodi_attivita SET anno_inizio = ?, anno_fine = ?, provvisorio = 0
                                  WHERE id_periodo = ? AND id_socio = ?', [$a, $b, $idPeriodo, $idSocio])->rowCount();
                if ($n === 0 && Db::valore('SELECT 1 FROM soci_periodi_attivita WHERE id_periodo = ? AND id_socio = ?', [$idPeriodo, $idSocio]) === null) {
                    throw new RegolaEccezione('Periodo non trovato.');
                }
            }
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
    private static function cambiaStato(int $idSocio, bool $attivo): void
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
                Db::esegui('UPDATE soci_periodi_attivita SET anno_fine = NULL WHERE id_periodo = ?', [$chiusoQuestAnno]);
            } else {
                Db::esegui('INSERT INTO soci_periodi_attivita (id_socio, anno_inizio) VALUES (?, ?)', [$idSocio, $anno]);
            }
        } else {
            Db::esegui('UPDATE soci_periodi_attivita SET anno_fine = GREATEST(anno_inizio, ?) WHERE id_socio = ? AND anno_fine IS NULL',
                [$anno, $idSocio]);
            // R-SOCI-5
            Db::esegui('UPDATE magazzinieri SET attivo = 0 WHERE id_socio = ? AND attivo = 1', [$idSocio]);
        }
    }

    /** @return array<int,array<string,mixed>> */
    private static function periodiGrezzi(int $idSocio): array
    {
        return Db::righe('SELECT id_periodo, anno_inizio, anno_fine FROM soci_periodi_attivita WHERE id_socio = ?', [$idSocio]);
    }

    /** @throws RegolaEccezione */
    private static function annoFacoltativo(mixed $valore, string $cosa): ?int
    {
        $t = trim((string) $valore);
        if ($t === '') {
            return null;
        }
        if (!ctype_digit($t) || (int) $t < self::ANNO_MINIMO || (int) $t > 9999) {
            throw new RegolaEccezione("$cosa deve essere un intero di almeno " . self::ANNO_MINIMO . '.');
        }
        return (int) $t;
    }

    /**
     * @param array<string,mixed> $dati
     * @return array{0:?string,1:?string,2:?string} email, telefono, data di nascita
     * @throws RegolaEccezione
     */
    private static function validaRiservati(array $dati): array
    {
        $email = trim((string) ($dati['email'] ?? ''));
        $telefono = trim((string) ($dati['numero_telefono'] ?? ''));
        $nascita = trim((string) ($dati['data_di_nascita'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RegolaEccezione("L'email non è valida.");
        }
        if (mb_strlen($telefono) > 40) {
            throw new RegolaEccezione('Il numero di telefono è troppo lungo.');
        }
        if ($nascita !== '') {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $nascita);
            if ($d === false || $d->format('Y-m-d') !== $nascita) {
                throw new RegolaEccezione('La data di nascita non è valida.');
            }
        }
        return [$email ?: null, $telefono ?: null, $nascita ?: null];
    }

    /** @param array{0:?string,1:?string,2:?string} $r */
    private static function scriviRiservati(int $idSocio, array $r): void
    {
        Db::esegui(
            'INSERT INTO soci_riservati (id_socio, email, numero_telefono, data_di_nascita) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE email = VALUES(email), numero_telefono = VALUES(numero_telefono),
                                     data_di_nascita = VALUES(data_di_nascita)',
            [$idSocio, ...$r]
        );
    }

    private static function traduci(PDOException $e): RuntimeException
    {
        if (($e->errorInfo[1] ?? 0) === 1062) {
            return new RegolaEccezione('Esiste già un socio con lo stesso cognome e nome.');
        }
        return $e;
    }
}
