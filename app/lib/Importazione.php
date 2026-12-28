<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Importazione.php
 *  Descrizione ..: Carica i dati da una copia di sicurezza, SOSTITUENDO quelli
 *                  presenti. Legge il file «gestionale-speleo-backup» sia
 *                  dell'originale su Supabase sia di GIC-PHP (docs/ANALISI.md
 *                  §6 e §13).
 *
 *                  Come ripristino_da_backup.sql dell'originale: si
 *                  sostituiscono soci, magazzino, attività, progetti,
 *                  pianificazione e movimentazione; della configurazione si
 *                  copiano nome del gruppo, colori, interruttori dei soci e
 *                  livelli dei permessi; NON si toccano le utenze (le
 *                  password di Supabase non sono esportabili, quelle di
 *                  GIC-PHP non stanno nelle copie) né i loghi.
 *
 *                  Differenze tra i due formati, gestite qui:
 *                  - l'originale tiene i partecipanti in tre array per
 *                    scheda (id_partecipanti, ospiti_partecipanti,
 *                    soci_partecipanti): diventano righe di «partecipanti»
 *                    passando da Partecipanti::salva (R-PART-2);
 *                  - le date-ora di PostgreSQL (ISO con fuso) diventano UTC;
 *                  - i vero/falso diventano 1/0;
 *                  - le colonne che qui non esistono si ignorano e si
 *                    elencano nell'anteprima.
 *
 *                  Sicurezza: solo admin; prima di sostituire si crea una
 *                  copia di sicurezza dei dati attuali; tutto in una
 *                  transazione con le chiavi esterne attive, quindi un
 *                  errore lascia i dati com'erano.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.7.0  2026-12-16  D.Candela  Prima stesura.
 *  0.10.0 2026-12-17  D.Candela  La contabilità si importa solo se il file la contiene.
 *  0.11.0 2026-12-17  D.Candela  Le note spese seguono la contabilità nell'importazione. Il legame dell'articolo alla spesa d'acquisto si rimette dopo la contabilità.
 *  0.13.0 2026-12-17  D.Candela  Organi sociali, cariche e riunioni si importano solo se il file li contiene; altrimenti si dice quanti legami ai soci si perdono.
 *  0.14.0 2026-12-17  D.Candela  Il registro delle email segue le riunioni; le impostazioni della posta restano quelle del server.
 *  0.15.0 2026-12-17  D.Candela  Enti e iscrizioni si importano se il file li contiene; altrimenti le iscrizioni attuali si rimettono ai soci che restano.
 *  0.19.0 2026-12-17  D.Candela  L'archivio documenti non si importa: schede e file restano come sono.
 *  0.20.0 2026-12-17  D.Candela  Scuola di speleologia: si importa se c'è nel file, altrimenti resta legata ai soci che ci sono ancora.
 *  0.21.0 2026-12-17  D.Candela  Le tabelle dello specchio su Drive non si importano.
 *  0.23.0 2026-12-23  D.Candela  Si importa anche l'impostazione su chi modifica le relazioni.
 *  0.28.0 2026-12-23  D.Candela  Tipologie di socio, affiliazioni e materiale previsto.
 *  0.39.0 2026-12-28  D.Candela  Interruttore del certificato medico.
 * ============================================================================
 */

final class Importazione
{
    /** Tabelle sostituite, nell'ordine delle chiavi esterne (si svuotano al contrario). */
    public const TABELLE = [
        'tipologia_materiale', 'soci', 'soci_riservati', 'soci_periodi_attivita', 'magazzinieri',
        'materiale', 'carico_scarico_magazzino', 'progetti', 'attivita', 'uscite_di_progetto',
        'pianificazione', 'pianificazione_materiale',
        'trasferimento_materiale_attivita', 'dettaglio_trasferimento_attivita',
        'trasferimento_materiale_progetto', 'dettaglio_trasferimento_progetti', 'materiale_previsto',
    ];

    /** Tipologie di socio (0.28.0): se il file non le ha restano quelle attuali, e i soci prendono la prima. */
    public const TIPOLOGIE = ['tipologie_socio'];

    /** Affiliazioni dell'associazione (0.28.0): se il file non le ha restano, ma i pagamenti seguono la prima nota. */
    public const AFFILIAZIONI = ['affiliazioni', 'affiliazioni_pagamenti'];

    /**
     * La contabilità (0.10.0): si sostituisce solo se il file la contiene.
     * Una copia dell'originale, o di GIC-PHP prima della 0.10.0, non ne
     * ha: allora la contabilità attuale resta com'è.
     */
    public const CONTABILITA = ['contabilita_impostazioni', 'contabilita_conti', 'contabilita_movimenti', 'ricevute', 'note_spese', 'note_spese_righe'];

    /**
     * Organi sociali e riunioni (0.13.0): come la contabilità, si sostituiscono
     * solo se il file li contiene.
     */
    public const ORGANI = ['organi_impostazioni', 'organi', 'organi_ruoli', 'riunioni', 'riunioni_punti', 'delibere', 'presenze', 'cariche', 'email_invii'];

    /**
     * Tesseramenti (0.15.0): si sostituiscono solo se il file li contiene.
     * Le iscrizioni cadono con i soci (CASCADE): se il file non le ha, si
     * tengono da parte e si rimettono ai soci che ci sono ancora.
     */
    public const TESSERAMENTI = ['enti', 'iscrizioni_enti'];

    /** La scuola di speleologia (0.20.0), nell'ordine delle chiavi esterne. */
    public const SCUOLA = ['scuola_qualifiche', 'corsi', 'corsi_istruttori', 'allievi', 'corsi_iscritti', 'corsi_lezioni', 'corsi_presenze', 'corsi_lezioni_istruttori', 'corsi_pagamenti'];

    /** Schede con partecipanti: tabella → [tipo per Partecipanti, colonna id]. */
    private const SCHEDE = [
        'attivita'           => ['attivita', 'id_attivita'],
        'uscite_di_progetto' => ['uscita', 'id_uscita'],
        'progetti'           => ['progetto', 'id_progetto'],
        'pianificazione'     => ['pianificazione', 'id_pianificazione'],
    ];

    /** Colonne dell'originale che diventano «partecipanti»: non si segnalano come ignorate. */
    private const ARRAY_PARTECIPANTI = ['soci_partecipanti', 'id_partecipanti', 'ospiti_partecipanti'];

    /** Tabelle del file che si leggono a parte o si lasciano fuori di proposito. */
    private const NON_DATI = ['configurazione_gruppo', 'configurazione_permessi', 'partecipanti', 'utenti', 'profili_utenti',
                              'schema_versione', 'backup_dati', 'tentativi_accesso', 'email_impostazioni',
                              'archivio_cartelle', 'documenti', 'drive_impostazioni', 'drive_cartelle', 'drive_file', 'drive_coda'];

    public const MAX_BYTE = 64 * 1024 * 1024;

    // ------------------------------------------------------- file in attesa

    /**
     * Controlla il file caricato e lo mette in dati/importazioni/ in attesa
     * della conferma. Restituisce il nome con cui ritrovarlo.
     */
    public static function accogli(string $percorsoTemporaneo, int $byte): string
    {
        Permessi::esigiAdmin();
        if ($byte <= 0 || $byte > self::MAX_BYTE) {
            throw new RegolaEccezione('Il file è vuoto o supera i ' . (self::MAX_BYTE >> 20) . ' MB.');
        }
        self::leggi((string) file_get_contents($percorsoTemporaneo));
        $nome = 'import-' . gmdate('YmdHis') . '-' . bin2hex(random_bytes(6)) . '.json';
        $destinazione = Configurazione::cartellaDati('importazioni') . '/' . $nome;
        if (!@copy($percorsoTemporaneo, $destinazione)) {
            throw new RuntimeException('Impossibile salvare il file da importare in dati/importazioni/.');
        }
        self::pulisciVecchi($nome);
        return $nome;
    }

    /** Il contenuto di un file in attesa, già controllato. @return array<string,mixed> */
    public static function inAttesa(string $nome): array
    {
        Permessi::esigiAdmin();
        return self::leggi((string) file_get_contents(self::percorso($nome)));
    }

    public static function scarta(string $nome): void
    {
        Permessi::esigiAdmin();
        $p = self::percorso($nome);
        if (is_file($p)) {
            @unlink($p);
        }
    }

    // ----------------------------------------------------------- anteprima

    /**
     * Cosa succederebbe: righe nel file e righe attuali per tabella,
     * colonne ignorate, avvisi. Non scrive niente.
     *
     * @param array<string,mixed> $dati
     * @return array{origine:string,versione:string,creato:string,tabelle:list<array{tabella:string,nel_file:int,attuali:int}>,ignorate:array<string,list<string>>,avvisi:list<string>}
     */
    public static function anteprima(array $dati): array
    {
        Permessi::esigiAdmin();
        $t = $dati['tabelle'];
        $tabelle = [];
        $ignorate = [];
        foreach ([...self::TIPOLOGIE, ...self::TABELLE, 'partecipanti', ...self::AFFILIAZIONI, ...self::CONTABILITA, ...self::ORGANI, ...self::TESSERAMENTI, ...self::SCUOLA] as $nome) {
            if ((in_array($nome, self::TIPOLOGIE, true) && !self::conTipologie($t)) || (in_array($nome, self::AFFILIAZIONI, true) && !self::conAffiliazioni($t))
                || (in_array($nome, self::CONTABILITA, true) && !self::conContabilita($t)) || (in_array($nome, self::ORGANI, true) && !self::conOrgani($t))
                || (in_array($nome, self::TESSERAMENTI, true) && !self::conTesseramenti($t)) || (in_array($nome, self::SCUOLA, true) && !self::conScuola($t))) {
                continue;
            }
            $nelFile = $nome === 'partecipanti' ? self::contaPartecipanti($t) : count($t[$nome] ?? []);
            $tabelle[] = ['tabella' => $nome, 'nel_file' => $nelFile, 'attuali' => (int) Db::valore("SELECT COUNT(*) FROM `$nome`")];
            if ($nome !== 'partecipanti' && !empty($t[$nome])) {
                // Anche le colonne calcolate (label_socio, numero_per_in_giro…): non si copiano, si ricalcolano, quindi non sono «ignorate».
                $colonne = array_column(Db::righe('SELECT column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?', [$nome]), 'c');
                $extra = array_diff(array_keys((array) $t[$nome][0]), $colonne, self::ARRAY_PARTECIPANTI);
                if ($extra !== []) {
                    $ignorate[$nome] = array_values($extra);
                }
            }
        }
        $avvisi = [];
        $mancanti = array_values(array_filter(['soci', 'materiale', 'attivita', 'progetti'], static fn(string $n): bool => !array_key_exists($n, $t)));
        if ($mancanti !== []) {
            $avvisi[] = 'Il file non contiene le tabelle ' . implode(', ', $mancanti) . ': dopo l\'importazione resteranno vuote.';
        }
        if (!self::conContabilita($t)) {
            $avvisi[] = 'Il file non contiene la contabilità: prima nota, conti e ricevute attuali restano come sono.';
        }
        if (!self::conOrgani($t)) {
            $avvisi[] = 'Il file non contiene organi sociali e riunioni: cariche, verbali e delibere attuali restano come sono.';
        }
        if (!self::conTesseramenti($t)) {
            $avvisi[] = 'Il file non contiene i tesseramenti (SSI, CAI…): gli enti restano, e le iscrizioni attuali restano ai soci che hanno lo stesso numero nel file.';
        }
        if (!self::conScuola($t)) {
            $avvisi[] = 'Il file non contiene la scuola di speleologia: corsi, allievi e qualifiche attuali restano, legati ai soci che hanno lo stesso numero nel file.';
        }
        if ((int) Db::valore('SELECT COUNT(*) FROM documenti') > 0) {
            $avvisi[] = 'L\'archivio documenti non si importa: documenti e file attuali restano come sono.';
        }
        $sconosciute = array_values(array_diff(array_keys($t), self::TIPOLOGIE, self::TABELLE, self::AFFILIAZIONI, self::NON_DATI, self::CONTABILITA, self::ORGANI, self::TESSERAMENTI, self::SCUOLA));
        if ($sconosciute !== []) {
            $avvisi[] = 'Tabelle del file che GIC-PHP non conosce e non importa: ' . implode(', ', $sconosciute) . '.';
        }
        return [
            'origine'  => self::daGicPhp($t) ? 'GIC-PHP' : 'Gestionale Speleo (Supabase)',
            'versione' => (string) ($dati['versione_app'] ?? '?'),
            'creato'   => (string) ($dati['creato_il'] ?? '?'),
            'tabelle'  => $tabelle,
            'ignorate' => $ignorate,
            'avvisi'   => $avvisi,
        ];
    }

    // -------------------------------------------------------- importazione

    /**
     * Sostituisce i dati. Prima crea una copia di sicurezza di quelli
     * attuali; poi, in una transazione, svuota e ricarica le tabelle.
     *
     * @param array<string,mixed> $dati
     * @return array{backup:int,righe:array<string,int>,avvisi:list<string>}
     */
    public static function importa(array $dati): array
    {
        Permessi::esigiAdmin();
        @set_time_limit(300);
        $backup = Backup::crea();
        $t = $dati['tabelle'];
        $avvisi = [];

        $righe = Db::transazione(static function () use ($t, &$avvisi): array {
            // Le utenze restano: si ricorda a che socio era collegata ognuna, per ricollegarla dopo.
            $collegamenti = Db::righe('SELECT id_utente, id_socio FROM utenti WHERE id_socio IS NOT NULL');
            $contabilita = self::conContabilita($t);
            // Senza contabilità nel file, i legami ai soci di movimenti e ricevute
            // cadranno con i soci (ON DELETE SET NULL): si contano per dirlo.
            $legamiSoci = $contabilita ? 0 : (int) Db::valore('SELECT (SELECT COUNT(*) FROM contabilita_movimenti WHERE id_socio IS NOT NULL) + (SELECT COUNT(*) FROM ricevute WHERE id_socio IS NOT NULL)
                 + (SELECT COUNT(*) FROM note_spese WHERE id_socio IS NOT NULL) + (SELECT COUNT(*) FROM note_spese_righe WHERE codice_articolo IS NOT NULL OR id_carico IS NOT NULL)');
            // La scuola si toglie per prima: tiene soci, attività e ricevute.
            $scuola = self::conScuola($t);
            $scuolaPrima = [];
            foreach (self::SCUOLA as $nome) {
                $scuolaPrima[$nome] = $scuola ? [] : Db::righe("SELECT * FROM `$nome`");
            }
            foreach (array_reverse(self::SCUOLA) as $nome) {
                Db::esegui("DELETE FROM `$nome`");
            }
            $organi = self::conOrgani($t);
            $legamiOrgani = $organi ? 0 : (int) Db::valore('SELECT (SELECT COUNT(*) FROM cariche WHERE id_socio IS NOT NULL) + (SELECT COUNT(*) FROM presenze WHERE id_socio IS NOT NULL)');
            if ($organi) {
                foreach (array_reverse(self::ORGANI) as $nome) {
                    Db::esegui("DELETE FROM `$nome`");
                }
            }
            $tesseramenti = self::conTesseramenti($t);
            $iscrizioni = $tesseramenti ? [] : Db::righe('SELECT * FROM iscrizioni_enti');
            foreach (array_reverse(self::TESSERAMENTI) as $nome) {
                if ($tesseramenti || $nome === 'iscrizioni_enti') {
                    Db::esegui("DELETE FROM `$nome`");
                }
            }
            $affiliazioni = self::conAffiliazioni($t);
            if ($affiliazioni) {
                foreach (array_reverse(self::AFFILIAZIONI) as $nome) {
                    Db::esegui("DELETE FROM `$nome`");
                }
            }
            if ($contabilita) {
                foreach (array_reverse(self::CONTABILITA) as $nome) {
                    Db::esegui("DELETE FROM `$nome`");
                }
            }
            Db::esegui('DELETE FROM partecipanti');
            foreach (array_reverse(self::TABELLE) as $nome) {
                Db::esegui("DELETE FROM `$nome`");
            }
            $contate = [];
            if (self::conTipologie($t)) {
                Db::esegui('DELETE FROM tipologie_socio');
                $contate['tipologie_socio'] = self::caricaTabella('tipologie_socio', (array) $t['tipologie_socio']);
            }
            $spese = [];
            foreach ((array) ($t['materiale'] ?? []) as $i => $r) {
                if (!empty($r['id_movimento_acquisto'])) {
                    $spese[(string) $r['codice_articolo']] = (string) $r['id_movimento_acquisto'];
                }
                if (is_array($r)) {
                    unset($t['materiale'][$i]['id_movimento_acquisto']);
                }
            }
            foreach (self::TABELLE as $nome) {
                $contate[$nome] = self::caricaTabella($nome, (array) ($t[$nome] ?? []));
            }
            Db::esegui('UPDATE soci SET id_tipologia = (SELECT MIN(id_tipologia) FROM tipologie_socio) WHERE id_tipologia IS NULL');
            $contate['partecipanti'] = self::caricaPartecipanti($t, $avvisi);
            self::caricaConfigurazione($t);
            if ($contabilita) {
                foreach (self::CONTABILITA as $nome) {
                    $contate[$nome] = self::caricaTabella($nome, (array) ($t[$nome] ?? []));
                }
            }
            if ($contabilita) {
                // I file prima della 0.28.0 non hanno l'anno della quota: era quello della ricevuta.
                Db::esegui("UPDATE ricevute SET anno_quota = anno WHERE tipo = 'quota' AND anno_quota IS NULL");
            }
            if ($affiliazioni) {
                foreach (self::AFFILIAZIONI as $nome) {
                    $contate[$nome] = self::caricaTabella($nome, (array) ($t[$nome] ?? []));
                }
            }
            if ($organi) {
                foreach (self::ORGANI as $nome) {
                    $contate[$nome] = self::caricaTabella($nome, (array) ($t[$nome] ?? []));
                }
                Db::esegui('INSERT IGNORE INTO organi_impostazioni (id) VALUES (1)');
            } elseif ($legamiOrgani > 0) {
                $avvisi[] = "$legamiOrgani cariche o presenze alle riunioni erano legate a un socio: il legame si è perso con la sostituzione dei soci (i nomi restano).";
            }
            if ($tesseramenti) {
                foreach (self::TESSERAMENTI as $nome) {
                    $contate[$nome] = self::caricaTabella($nome, (array) ($t[$nome] ?? []));
                }
            } else {
                $perse = 0;
                foreach ($iscrizioni as $i) {
                    if (Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [$i['id_socio']]) === null) {
                        $perse++;
                        continue;
                    }
                    Db::esegui('INSERT INTO iscrizioni_enti (' . implode(', ', array_keys($i)) . ') VALUES (' . implode(', ', array_fill(0, count($i), '?')) . ')', array_values($i));
                }
                if ($perse > 0) {
                    $avvisi[] = "$perse iscrizioni a SSI, CAI o altri enti erano di soci che nel file non ci sono: si sono perse.";
                }
            }
            if ($scuola) {
                foreach (self::SCUOLA as $nome) {
                    $contate[$nome] = self::caricaTabella($nome, (array) ($t[$nome] ?? []));
                }
            } else {
                $perse = 0;
                foreach ($scuolaPrima as $nome => $righeScuola) {
                    foreach ($righeScuola as $r) {
                        if ($nome === 'corsi_lezioni' && $r['id_attivita'] !== null && Db::valore('SELECT 1 FROM attivita WHERE id_attivita = ?', [$r['id_attivita']]) === null) {
                            $r['id_attivita'] = null;
                        }
                        // I legami facoltativi verso ciò che nel file non c'è più si svuotano; gli obbligatori fanno perdere la riga.
                        foreach (['allievi' => ['id_socio' => 'soci'], 'corsi' => ['id_direttore' => 'soci', 'id_ente' => 'enti'], 'scuola_qualifiche' => ['id_ente' => 'enti']][$nome] ?? [] as $col => $tab) {
                            $chiave = $tab === 'soci' ? 'id_socio' : 'id_ente';
                            if ($r[$col] !== null && Db::valore("SELECT 1 FROM `$tab` WHERE $chiave = ?", [$r[$col]]) === null) {
                                $r[$col] = null;
                            }
                        }
                        try {
                            Db::esegui("INSERT INTO `$nome` (" . implode(', ', array_keys($r)) . ') VALUES (' . implode(', ', array_fill(0, count($r), '?')) . ')', array_values($r));
                        } catch (PDOException) {
                            $perse++;
                        }
                    }
                }
                if ($perse > 0) {
                    $avvisi[] = "$perse righe della scuola (qualifiche, iscrizioni, presenze, pagamenti…) erano legate a soci o ricevute che nel file non ci sono: si sono perse.";
                }
            }
            // Il materiale è arrivato prima delle uscite: il legame alla spesa d'acquisto si rimette ora, se l'uscita c'è.
            foreach ($spese as $codice => $mov) {
                Db::esegui('UPDATE materiale SET id_movimento_acquisto = ? WHERE codice_articolo = ? AND EXISTS (SELECT 1 FROM contabilita_movimenti WHERE id_movimento = ?)', [$mov, $codice, $mov]);
            }
            if (!$contabilita && $legamiSoci > 0) {
                $avvisi[] = "$legamiSoci movimenti o ricevute erano legati a un socio o a un articolo: il legame si è perso con la sostituzione dei dati (nomi e importi restano).";
            }

            $persi = 0;
            foreach ($collegamenti as $c) {
                if (Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [$c['id_socio']]) !== null) {
                    Db::esegui('UPDATE utenti SET id_socio = ? WHERE id_utente = ?', [$c['id_socio'], $c['id_utente']]);
                } else {
                    $persi++;
                }
            }
            if ($persi > 0) {
                $avvisi[] = "$persi utenze erano collegate a soci che nel file non ci sono: vanno ricollegate dalla pagina Utenze.";
            }
            return $contate;
        });

        // R-GIRO: i dati dell'originale li garantiva un trigger, ma un file
        // vecchio o ritoccato a mano può avere saldi negativi. Si segnala.
        foreach (['attivita' => 'id_attivita', 'progetto' => 'id_progetto'] as $tipo => $col) {
            $tab = $tipo === 'attivita' ? 'attivita' : 'progetti';
            foreach (array_column(Db::righe("SELECT $col AS id FROM $tab"), 'id') as $id) {
                try {
                    Movimentazione::verificaInGiro($tipo, (string) $id);
                } catch (RegolaEccezione $ex) {
                    $avvisi[] = $ex->getMessage();
                }
            }
        }
        Permessi::dimentica();
        return ['backup' => $backup, 'righe' => $righe, 'avvisi' => $avvisi];
    }

    // ---------------------------------------------------------------- interni

    /** @return array<string,mixed> */
    private static function leggi(string $testo): array
    {
        try {
            $dati = json_decode($testo, true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            throw new RegolaEccezione('Il file non è un JSON valido: è una copia di sicurezza scaricata da Configurazione?');
        }
        if (!is_array($dati) || ($dati['formato'] ?? null) !== 'gestionale-speleo-backup' || !is_array($dati['tabelle'] ?? null)) {
            throw new RegolaEccezione('Il file non è una copia di sicurezza di Gestionale Speleo o di GIC-PHP (manca «formato: gestionale-speleo-backup»).');
        }
        foreach ($dati['tabelle'] as $nome => $righe) {
            if (!is_array($righe) || ($righe !== [] && !array_is_list($righe))) {
                throw new RegolaEccezione("Nel file la tabella «{$nome}» non è un elenco di righe.");
            }
        }
        return $dati;
    }

    private static function conContabilita(array $t): bool
    {
        return array_key_exists('ricevute', $t) && array_key_exists('contabilita_movimenti', $t);
    }

    private static function conTipologie(array $t): bool
    {
        return !empty($t['tipologie_socio']);
    }

    /** I pagamenti puntano alla prima nota: senza contabilità nel file non si possono riportare. */
    private static function conAffiliazioni(array $t): bool
    {
        return array_key_exists('affiliazioni', $t) && self::conContabilita($t);
    }

    private static function conOrgani(array $t): bool
    {
        return array_key_exists('organi', $t) && array_key_exists('riunioni', $t) && array_key_exists('cariche', $t);
    }

    private static function conScuola(array $t): bool
    {
        return array_key_exists('corsi', $t) && array_key_exists('corsi_iscritti', $t);
    }

    private static function conTesseramenti(array $t): bool
    {
        return array_key_exists('enti', $t) && array_key_exists('iscrizioni_enti', $t);
    }

    private static function daGicPhp(array $t): bool
    {
        return array_key_exists('partecipanti', $t) || array_key_exists('utenti', $t);
    }

    private static function contaPartecipanti(array $t): int
    {
        if (self::daGicPhp($t)) {
            return count($t['partecipanti'] ?? []);
        }
        $n = 0;
        foreach (array_keys(self::SCHEDE) as $tab) {
            foreach ((array) ($t[$tab] ?? []) as $r) {
                $n += max(count((array) ($r['id_partecipanti'] ?? [])) + count((array) ($r['ospiti_partecipanti'] ?? [])),
                          count((array) ($r['soci_partecipanti'] ?? [])));
            }
        }
        return $n;
    }

    /** Colonne scrivibili della tabella con il loro tipo. @return array<string,string> */
    private static function colonne(string $tabella): array
    {
        static $cache = [];
        return $cache[$tabella] ??= array_column(Db::righe(
            "SELECT column_name AS c, data_type AS t FROM information_schema.columns
              WHERE table_schema = DATABASE() AND table_name = ? AND extra NOT LIKE '%GENERATED%'
              ORDER BY ordinal_position", [$tabella]), 't', 'c');
    }

    /** @param list<array<string,mixed>> $righe */
    private static function caricaTabella(string $tabella, array $righe): int
    {
        $colonne = self::colonne($tabella);
        $preparate = [];
        foreach ($righe as $i => $r) {
            $usate = array_values(array_intersect(array_keys((array) $r), array_keys($colonne)));
            if ($usate === []) {
                continue;
            }
            $firma = implode(',', $usate);
            $preparate[$firma] ??= Db::pdo()->prepare("INSERT INTO `$tabella` (`" . implode('`, `', $usate) . '`) VALUES ('
                . implode(', ', array_fill(0, count($usate), '?')) . ')');
            $valori = array_map(static fn(string $c) => self::valore($r[$c], $colonne[$c]), $usate);
            try {
                $preparate[$firma]->execute($valori);
            } catch (PDOException $ex) {
                throw new RegolaEccezione("Importazione annullata, i dati non sono cambiati. Tabella «{$tabella}», riga " . ($i + 1)
                    . ': ' . self::spiega($ex));
            }
        }
        return count($righe);
    }

    private static function valore(mixed $v, string $tipo): mixed
    {
        if ($v === null) {
            return null;
        }
        if (is_bool($v)) {
            return $v ? 1 : 0;
        }
        if (is_array($v)) {
            return json_encode($v, JSON_UNESCAPED_UNICODE);
        }
        switch ($tipo) {
            case 'date':
                return substr((string) $v, 0, 10);
            case 'datetime':
            case 'timestamp':
                try {
                    return (new DateTimeImmutable((string) $v, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                } catch (Exception) {
                    return null;
                }
            case 'tinyint':
                return in_array($v, ['t', 'true'], true) ? 1 : (in_array($v, ['f', 'false'], true) ? 0 : $v);
        }
        return $v;
    }

    /** Un messaggio comprensibile per gli errori più probabili. */
    private static function spiega(PDOException $ex): string
    {
        $codice = (int) ($ex->errorInfo[1] ?? 0);
        return match ($codice) {
            1062 => 'una riga ripete un valore che deve essere unico (' . ($ex->errorInfo[2] ?? '') . ').',
            1452 => 'la riga rimanda a un dato che nel file non c\'è (' . ($ex->errorInfo[2] ?? '') . ').',
            3819 => 'la riga non rispetta un controllo dei dati (' . ($ex->errorInfo[2] ?? '') . ').',
            default => (string) ($ex->errorInfo[2] ?? $ex->getMessage()),
        };
    }

    /** @param list<string> $avvisi */
    private static function caricaPartecipanti(array $t, array &$avvisi): int
    {
        if (self::daGicPhp($t)) {
            return self::caricaTabella('partecipanti', (array) ($t['partecipanti'] ?? []));
        }
        $socio = array_flip(array_map('intval', array_column(Db::righe('SELECT id_socio FROM soci'), 'id_socio')));
        $n = 0;
        $scartati = 0;
        foreach (self::SCHEDE as $tab => [$tipo, $colId]) {
            foreach ((array) ($t[$tab] ?? []) as $r) {
                $ids = array_map('intval', array_filter((array) ($r['id_partecipanti'] ?? []), 'is_numeric'));
                $buoni = array_values(array_filter($ids, static fn(int $id): bool => isset($socio[$id])));
                $scartati += count($ids) - count($buoni);
                $ospiti = array_values(array_filter(array_map('strval', (array) ($r['ospiti_partecipanti'] ?? [])), static fn(string $s): bool => trim($s) !== ''));
                if ($ids === [] && $ospiti === []) {
                    // Schede più vecchie dei due array: solo i nomi, che R-PART-2 riconduce ai soci.
                    $ospiti = array_values(array_filter(array_map('strval', (array) ($r['soci_partecipanti'] ?? [])), static fn(string $s): bool => trim($s) !== ''));
                }
                if ($buoni === [] && $ospiti === []) {
                    continue;
                }
                Partecipanti::salva($tipo, (string) $r[$colId], ['soci' => $buoni, 'ospiti' => $ospiti]);
                $n += (int) Db::valore('SELECT COUNT(*) FROM partecipanti WHERE ' . Partecipanti::COLONNE[$tipo] . ' = ?', [$r[$colId]]);
            }
        }
        if ($scartati > 0) {
            $avvisi[] = "$scartati partecipanti rimandavano a soci che nel file non ci sono: sono stati tralasciati.";
        }
        return $n;
    }

    private static function caricaConfigurazione(array $t): void
    {
        $g = $t['configurazione_gruppo'][0] ?? null;
        if (is_array($g)) {
            $campi = [];
            $valori = [];
            foreach (['nome_gruppo', 'colore_giallo_logo', 'colore_giallo_sfondo', 'colore_blu_logo', 'colore_blu_sfondo'] as $c) {
                $v = $g[$c] ?? null;
                if (is_string($v) && $v !== '' && ($c === 'nome_gruppo' || preg_match('/^#[0-9A-Fa-f]{6}$/', $v))) {
                    $campi[] = "$c = ?";
                    $valori[] = $c === 'nome_gruppo' ? mb_substr(trim($v), 0, 200) : $v;
                }
            }
            foreach (['pagina_soci_utenti', 'contatti_soci_utenti', 'relazioni_solo_proprie', 'certificato_richiesto'] as $c) {
                if (isset($g[$c])) {
                    $campi[] = "$c = ?";
                    $valori[] = self::valore($g[$c], 'tinyint') ? 1 : 0;
                }
            }
            if ($campi !== []) {
                Db::esegui('UPDATE configurazione_gruppo SET ' . implode(', ', $campi) . ' WHERE id = 1', $valori);
            }
        }
        foreach ((array) ($t['configurazione_permessi'] ?? []) as $p) {
            if (is_string($p['chiave'] ?? null) && isset(Configurazione::LIVELLI[$p['livello'] ?? ''])) {
                Db::esegui('UPDATE configurazione_permessi SET livello = ? WHERE chiave = ?', [$p['livello'], $p['chiave']]);
            }
        }
    }

    private static function percorso(string $nome): string
    {
        if (!preg_match('/^import-\d{14}-[0-9a-f]{12}\.json$/', $nome)) {
            throw new RegolaEccezione('File da importare non trovato: caricalo di nuovo.');
        }
        $p = Configurazione::cartellaDati('importazioni') . '/' . $nome;
        if (!is_file($p)) {
            throw new RegolaEccezione('File da importare non trovato: caricalo di nuovo.');
        }
        return $p;
    }

    /** I file in attesa da più di un giorno si cancellano. */
    private static function pulisciVecchi(string $tranne): void
    {
        foreach (glob(Configurazione::cartellaDati('importazioni') . '/import-*.json') ?: [] as $f) {
            if (basename($f) !== $tranne && filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
    }
}
