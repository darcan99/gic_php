<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Scuola.php
 *  Descrizione ..: Scuola di speleologia (R-SCU-1…9): corsi con direttore e
 *                  istruttori, allievi soci o esterni, requisiti, lezioni e
 *                  uscite con le presenze, quote pagate con ricevuta, esito
 *                  e attestato; registro delle qualifiche degli istruttori.
 *
 *                  Chi fa cosa (R-SCU-1): l'admin tutto; il direttore del
 *                  corso gestisce il suo corso; gli istruttori del corso lo
 *                  vedono per intero e segnano le presenze; gli altri soci
 *                  vedono i corsi e il calendario, non gli allievi.
 *  Versione .....: 0.40.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 *  0.24.0 2026-12-23  D.Candela  Il tesoriere registra le quote; degli iscritti vede solo nome e pagamenti (R-TES-5).
 *  0.32.0 2026-12-23  D.Candela  Esiti di fine corso in blocco (R-SCU-12).
 *  0.34.0 2026-12-23  D.Candela  Attività creata dalla lezione (R-SCU-13).
 *  0.37.0 2026-12-28  D.Candela  Il genitore dell'allievo diventa il contatto di emergenza del socio.
 *  0.39.0 2026-12-28  D.Candela  Il certificato medico del socio è quello della sua scheda.
 *  0.40.0 2026-12-28  D.Candela  Chi diventa socio ha la data di ammissione, non solo l'anno.
 * ============================================================================
 */

final class Scuola
{
    public const STATI = ['preparazione' => 'In preparazione', 'iscrizioni' => 'Iscrizioni aperte', 'in-corso' => 'In corso',
                          'concluso' => 'Concluso', 'annullato' => 'Annullato'];
    public const LIVELLI = ['Corso di introduzione alla speleologia', 'Corso di secondo livello', 'Corso di progressione su corda',
                            'Corso di topografia e rilievo', 'Corso di speleologia per ragazzi', 'Aggiornamento istruttori'];
    public const RUOLI = ['vicedirettore' => 'Vicedirettore', 'istruttore' => 'Istruttore', 'aiuto' => 'Aiuto istruttore'];
    public const TIPI_LEZIONE = ['teoria' => 'Lezione teorica', 'palestra' => 'Palestra di roccia', 'grotta' => 'Uscita in grotta', 'altro' => 'Altro'];
    public const ESITI = ['idoneo' => 'Idoneo', 'non-idoneo' => 'Non idoneo', 'frequenza' => 'Frequenza insufficiente', 'ritirato' => 'Ritirato'];
    /** R-SCU-5: i requisiti dell'allievo; «genitore» solo per i minori. */
    public const REQUISITI = ['certificato_scadenza' => 'Certificato medico', 'assicurazione_il' => 'Assicurazione', 'privacy_il' => 'Consenso privacy',
                              'liberatoria_il' => 'Liberatoria', 'genitore_il' => 'Consenso del genitore'];
    public const GIORNI_AVVISO_QUALIFICA = 90;

    // ------------------------------------------------------------ permessi

    private static function io(): ?int
    {
        $s = Auth::utente()['id_socio'] ?? null;
        return $s === null ? null : (int) $s;
    }

    /** R-SCU-1: admin o direttore del corso. */
    public static function puoGestire(array $corso): bool
    {
        return Permessi::isAdmin() || (self::io() !== null && (int) ($corso['id_direttore'] ?? 0) === self::io());
    }

    /** Admin, direttore o istruttore del corso: vede gli allievi e segna le presenze. */
    public static function puoSeguire(array $corso): bool
    {
        if (self::puoGestire($corso)) {
            return true;
        }
        return self::io() !== null && Db::valore('SELECT 1 FROM corsi_istruttori WHERE id_corso = ? AND id_socio = ?', [$corso['id_corso'], self::io()]) !== null;
    }

    public static function esigiGestione(array $corso): void
    {
        if (!self::puoGestire($corso)) {
            throw new AuthEccezione('Questo lo fanno gli amministratori e il direttore del corso.');
        }
    }

    /** È direttore di almeno un corso (anche concluso). */
    public static function eDirettore(): bool
    {
        return self::io() !== null && Db::valore('SELECT 1 FROM corsi WHERE id_direttore = ? LIMIT 1', [self::io()]) !== null;
    }

    /** Ha un ruolo nella scuola: la voce «Allievi» del menu. */
    public static function haRuolo(): bool
    {
        if (Permessi::isAdmin() || self::eDirettore()) {
            return true;
        }
        return self::io() !== null && Db::valore('SELECT 1 FROM corsi_istruttori WHERE id_socio = ? LIMIT 1', [self::io()]) !== null;
    }

    /** SQL: i corsi che seguo (direttore o istruttore). */
    private static function sqlMieiCorsi(): string
    {
        return '(SELECT c.id_corso FROM corsi c WHERE c.id_direttore = ? UNION SELECT ci.id_corso FROM corsi_istruttori ci WHERE ci.id_socio = ?)';
    }

    /**
     * R-SCU-2: un allievo esterno lo vedono l'admin, i direttori (devono
     * poter iscrivere chi torna per un altro corso) e gli istruttori dei
     * corsi a cui è iscritto.
     */
    public static function puoVedereAllievo(string $id): bool
    {
        if (Permessi::isAdmin() || self::eDirettore()) {
            return true;
        }
        $io = self::io();
        return $io !== null && Db::valore('SELECT 1 FROM corsi_iscritti WHERE id_allievo = ? AND id_corso IN ' . self::sqlMieiCorsi() . ' LIMIT 1', [$id, $io, $io]) !== null;
    }

    /** L'allievo lo modifica l'admin o il direttore di un corso a cui è iscritto (o è appena nato). */
    public static function puoModificareAllievo(string $id): bool
    {
        if (Permessi::isAdmin()) {
            return true;
        }
        $io = self::io();
        return $io !== null && Db::valore('SELECT 1 FROM corsi_iscritti i JOIN corsi c ON c.id_corso = i.id_corso WHERE i.id_allievo = ? AND c.id_direttore = ? LIMIT 1', [$id, $io]) !== null;
    }

    /** Per l'archivio: chi può collegare documenti a un corso o a un allievo. */
    public static function puoGestireRif(string $tipo, string $id): bool
    {
        if ($tipo === 'corso') {
            $c = Db::riga('SELECT id_corso, id_direttore FROM corsi WHERE id_corso = ?', [$id]);
            return $c !== null && self::puoGestire($c);
        }
        return $tipo === 'allievo' && self::puoModificareAllievo($id);
    }

    /** Per l'archivio: chi vede i documenti collegati a un corso o a un allievo anche se riservati. */
    public static function puoVedereRif(string $tipo, string $id): bool
    {
        if ($tipo === 'corso') {
            $c = Db::riga('SELECT id_corso, id_direttore FROM corsi WHERE id_corso = ?', [$id]);
            return $c !== null && self::puoSeguire($c);
        }
        if ($tipo === 'allievo') {
            $io = self::io();
            return Permessi::isAdmin() || ($io !== null && Db::valore('SELECT 1 FROM corsi_iscritti WHERE id_allievo = ? AND id_corso IN ' . self::sqlMieiCorsi() . ' LIMIT 1', [$id, $io, $io]) !== null);
        }
        return false;
    }

    /** Per l'archivio: la condizione SQL dei documenti di corsi e allievi che seguo. @return array{0:string,1:list<mixed>} */
    public static function sqlRifVisibili(string $a): array
    {
        $io = self::io() ?? 0;
        return ["(($a.rif_tipo = 'corso' AND $a.rif_id IN " . self::sqlMieiCorsi() . ") OR ($a.rif_tipo = 'allievo' AND $a.rif_id IN (SELECT id_allievo FROM corsi_iscritti WHERE id_allievo IS NOT NULL AND id_corso IN " . self::sqlMieiCorsi() . ')))',
                [$io, $io, $io, $io]];
    }

    /** R-SCU-9: un socio con un ruolo o un'iscrizione nella scuola non si elimina. */
    public static function bloccaSocio(int $id, string $label): void
    {
        $dove = [];
        foreach (['scuola_qualifiche' => 'qualifiche da istruttore', 'corsi_istruttori' => 'istruttori di un corso', 'corsi_iscritti' => 'iscritti a un corso'] as $t => $n) {
            if (Db::valore("SELECT 1 FROM $t WHERE id_socio = ? LIMIT 1", [$id])) {
                $dove[] = $n;
            }
        }
        if (Db::valore('SELECT 1 FROM corsi WHERE id_direttore = ? LIMIT 1', [$id])) {
            $dove[] = 'direttore di un corso';
        }
        if ($dove !== []) {
            throw new RegolaEccezione("Il socio $label compare nella scuola (" . implode(', ', $dove) . '). Segnalo come non attivo invece di eliminarlo.');
        }
    }

    // ------------------------------------------------------------ corsi

    private const SQL_CORSI = "SELECT c.*, d.label_socio AS direttore, e.sigla AS ente,
            (SELECT COUNT(*) FROM corsi_iscritti i WHERE i.id_corso = c.id_corso AND i.ritirato_il IS NULL) AS n_iscritti,
            (SELECT COUNT(*) FROM corsi_lezioni l WHERE l.id_corso = c.id_corso) AS n_lezioni
         FROM corsi c LEFT JOIN soci d ON d.id_socio = c.id_direttore LEFT JOIN enti e ON e.id_ente = c.id_ente";

    /** @return list<array<string,mixed>> */
    public static function corsi(string $anno = '', string $stato = ''): array
    {
        Permessi::esigiAccesso();
        $dove = [];
        $par = [];
        if ($anno !== '' && ctype_digit($anno)) {
            $dove[] = 'c.anno = ?';
            $par[] = (int) $anno;
        }
        if (isset(self::STATI[$stato])) {
            $dove[] = 'c.stato = ?';
            $par[] = $stato;
        }
        return Db::righe(self::SQL_CORSI . ($dove !== [] ? ' WHERE ' . implode(' AND ', $dove) : '') . ' ORDER BY c.data_inizio DESC, c.titolo', $par);
    }

    /** @return list<int> */
    public static function anni(): array
    {
        return array_map('intval', array_column(Db::righe('SELECT DISTINCT anno FROM corsi ORDER BY anno DESC'), 'anno'));
    }

    public static function corso(string $id): ?array
    {
        Permessi::esigiAccesso();
        return Db::riga(self::SQL_CORSI . ' WHERE c.id_corso = ?', [$id]);
    }

    /**
     * R-SCU-3: titolo, date coerenti, direttore socio; la quota e i posti
     * facoltativi. Il corso nuovo e il cambio di direttore sono dell'admin;
     * il resto lo può cambiare anche il direttore.
     */
    public static function salvaCorso(?string $id, array $d): string
    {
        Permessi::esigiAccesso();
        $vecchio = null;
        if ($id === null) {
            Permessi::esigiAdmin();
        } else {
            $vecchio = Db::riga('SELECT * FROM corsi WHERE id_corso = ?', [$id]) ?? throw new RegolaEccezione('Corso non trovato.');
            self::esigiGestione($vecchio);
        }
        $titolo = Campi::testo($d['titolo'] ?? '', 150, 'Titolo') ?? throw new RegolaEccezione('Il titolo del corso è obbligatorio.');
        $inizio = Campi::data($d['data_inizio'] ?? '', 'La data di inizio è obbligatoria e deve essere valida.');
        $fine = Campi::data($d['data_fine'] ?? '', 'La data di fine non è valida.', false);
        if ($fine !== null && $fine < $inizio) {
            throw new RegolaEccezione('Il corso non può finire prima di cominciare.');
        }
        $ente = (int) ($d['id_ente'] ?? 0);
        if ($ente > 0 && Db::valore('SELECT 1 FROM enti WHERE id_ente = ?', [$ente]) === null) {
            throw new RegolaEccezione('Ente non trovato.');
        }
        $direttore = (int) ($d['id_direttore'] ?? 0);
        if (!Permessi::isAdmin()) {
            $direttore = (int) $vecchio['id_direttore'];
        }
        if ($direttore > 0 && Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [$direttore]) === null) {
            throw new RegolaEccezione('Il direttore deve essere un socio.');
        }
        $quota = trim((string) ($d['quota'] ?? '')) === '' ? null : Contabilita::importo($d['quota'], 'Quota', true);
        $posti = trim((string) ($d['posti'] ?? ''));
        if ($posti !== '' && (!ctype_digit($posti) || (int) $posti < 1 || (int) $posti > 999)) {
            throw new RegolaEccezione('I posti sono un numero da 1 a 999 (vuoto: nessun limite).');
        }
        $minime = trim((string) ($d['presenze_minime'] ?? '75'));
        if (!ctype_digit($minime) || (int) $minime > 100) {
            throw new RegolaEccezione('La frequenza minima è una percentuale da 0 a 100.');
        }
        $stato = (string) ($d['stato'] ?? 'preparazione');
        if (!isset(self::STATI[$stato])) {
            throw new RegolaEccezione('Stato del corso non valido.');
        }
        $riga = [
            'titolo' => $titolo, 'livello' => Campi::testo($d['livello'] ?? '', 80, 'Livello'), 'id_ente' => $ente > 0 ? $ente : null,
            'anno' => (int) substr($inizio, 0, 4), 'data_inizio' => $inizio, 'data_fine' => $fine, 'luogo' => Campi::testo($d['luogo'] ?? '', 255, 'Luogo'),
            'id_direttore' => $direttore > 0 ? $direttore : null, 'quota' => $quota, 'posti' => $posti !== '' ? (int) $posti : null,
            'presenze_minime' => (int) $minime, 'stato' => $stato, 'descrizione' => Campi::testo($d['descrizione'] ?? '', 5000, 'Descrizione'),
        ];
        if ($id === null) {
            $id = Testo::uuid();
            Db::esegui('INSERT INTO corsi (id_corso, ' . implode(', ', array_keys($riga)) . ') VALUES (?' . str_repeat(', ?', count($riga)) . ')', [$id, ...array_values($riga)]);
        } else {
            Db::esegui('UPDATE corsi SET ' . implode(', ', array_map(static fn($c) => "$c = ?", array_keys($riga))) . ' WHERE id_corso = ?', [...array_values($riga), $id]);
        }
        if ($riga['id_direttore'] !== null) {
            // Il direttore non è anche «istruttore» nello stesso corso.
            Db::esegui('DELETE FROM corsi_istruttori WHERE id_corso = ? AND id_socio = ?', [$id, $riga['id_direttore']]);
        }
        return $id;
    }

    /** Si elimina solo un corso senza iscritti né documenti; altrimenti si annulla. */
    public static function eliminaCorso(string $id): void
    {
        Permessi::esigiAdmin();
        $c = self::corso($id) ?? throw new RegolaEccezione('Corso non trovato.');
        if ((int) Db::valore('SELECT COUNT(*) FROM corsi_iscritti WHERE id_corso = ?', [$id]) > 0) {
            throw new RegolaEccezione('Il corso ha degli iscritti: segnalo come «annullato» invece di eliminarlo.');
        }
        Archivio::bloccaSeCollegati('corso', $id, 'Il corso');
        Db::esegui('DELETE FROM corsi WHERE id_corso = ?', [$id]);
    }

    // ------------------------------------------------------------ istruttori del corso

    /** @return list<array<string,mixed>> */
    public static function istruttori(string $corso): array
    {
        return Db::righe("SELECT ci.*, s.label_socio,
                (SELECT GROUP_CONCAT(q.titolo ORDER BY q.conseguita SEPARATOR ', ') FROM scuola_qualifiche q
                  WHERE q.id_socio = ci.id_socio AND (q.scadenza IS NULL OR q.scadenza >= CURDATE())) AS qualifiche
              FROM corsi_istruttori ci JOIN soci s ON s.id_socio = ci.id_socio WHERE ci.id_corso = ?
             ORDER BY FIELD(ci.ruolo, 'vicedirettore', 'istruttore', 'aiuto'), s.label_socio", [$corso]);
    }

    public static function aggiungiIstruttore(array $corso, int $socio, string $ruolo): void
    {
        self::esigiGestione($corso);
        if (!isset(self::RUOLI[$ruolo])) {
            throw new RegolaEccezione('Ruolo non valido.');
        }
        if (Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [$socio]) === null) {
            throw new RegolaEccezione('Scegli un socio.');
        }
        if ((int) $corso['id_direttore'] === $socio) {
            throw new RegolaEccezione('È già il direttore del corso.');
        }
        Db::esegui('INSERT INTO corsi_istruttori (id_corso, id_socio, ruolo) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE ruolo = VALUES(ruolo)', [$corso['id_corso'], $socio, $ruolo]);
    }

    public static function togliIstruttore(array $corso, int $socio): void
    {
        self::esigiGestione($corso);
        Db::esegui('DELETE FROM corsi_istruttori WHERE id_corso = ? AND id_socio = ?', [$corso['id_corso'], $socio]);
    }

    // ------------------------------------------------------------ allievi esterni

    public const CAMPI_ALLIEVO = ['nome', 'cognome', 'sesso', 'data_nascita', 'luogo_nascita', 'codice_fiscale', 'email', 'telefono',
                                  'indirizzo', 'cap', 'comune', 'provincia', 'genitore', 'genitore_telefono', 'note'];

    /** @return list<array<string,mixed>> */
    public static function allievi(string $testo = ''): array
    {
        Permessi::esigiAccesso();
        if (!self::haRuolo()) {
            throw new AuthEccezione('Gli allievi li vedono gli amministratori, i direttori e gli istruttori dei corsi.');
        }
        $dove = [];
        $par = [];
        if (!Permessi::isAdmin() && !self::eDirettore()) {
            $io = self::io();
            $dove[] = 'a.id_allievo IN (SELECT id_allievo FROM corsi_iscritti WHERE id_allievo IS NOT NULL AND id_corso IN ' . self::sqlMieiCorsi() . ')';
            array_push($par, $io, $io);
        }
        if (trim($testo) !== '') {
            $like = '%' . addcslashes(trim($testo), '%_\\') . '%';
            $dove[] = '(a.nome LIKE ? OR a.cognome LIKE ? OR a.codice_fiscale LIKE ? OR a.email LIKE ?)';
            array_push($par, $like, $like, $like, $like);
        }
        return Db::righe("SELECT a.*, s.codice_socio,
                (SELECT GROUP_CONCAT(CONCAT(c.titolo, ' ', c.anno) ORDER BY c.data_inizio SEPARATOR ' · ') FROM corsi_iscritti i JOIN corsi c ON c.id_corso = i.id_corso WHERE i.id_allievo = a.id_allievo) AS corsi
              FROM allievi a LEFT JOIN soci s ON s.id_socio = a.id_socio"
            . ($dove !== [] ? ' WHERE ' . implode(' AND ', $dove) : '') . ' ORDER BY a.cognome, a.nome', $par);
    }

    public static function allievo(string $id): ?array
    {
        Permessi::esigiAccesso();
        if (!self::puoVedereAllievo($id)) {
            return null;
        }
        return Db::riga('SELECT a.*, s.codice_socio, s.label_socio FROM allievi a LEFT JOIN soci s ON s.id_socio = a.id_socio WHERE a.id_allievo = ?', [$id]);
    }

    /** R-SCU-4: nome e cognome obbligatori; codice fiscale controllato e unico; email valida. */
    public static function salvaAllievo(?string $id, array $d): string
    {
        Permessi::esigiAccesso();
        if ($id === null ? !(Permessi::isAdmin() || self::eDirettore()) : !self::puoModificareAllievo($id)) {
            throw new AuthEccezione('Gli allievi li registrano gli amministratori e i direttori dei corsi.');
        }
        if ($id !== null && Db::valore('SELECT 1 FROM allievi WHERE id_allievo = ?', [$id]) === null) {
            throw new RegolaEccezione('Allievo non trovato.');
        }
        $v = [];
        $v['nome'] = Campi::testo($d['nome'] ?? '', 100, 'Nome') ?? throw new RegolaEccezione('Il nome è obbligatorio.');
        $v['cognome'] = Campi::testo($d['cognome'] ?? '', 100, 'Cognome') ?? throw new RegolaEccezione('Il cognome è obbligatorio.');
        $sesso = (string) ($d['sesso'] ?? '');
        $v['sesso'] = in_array($sesso, ['M', 'F'], true) ? $sesso : null;
        $v['data_nascita'] = Campi::data($d['data_nascita'] ?? '', 'La data di nascita non è valida.', false);
        if ($v['data_nascita'] !== null && $v['data_nascita'] > date('Y-m-d')) {
            throw new RegolaEccezione('La data di nascita è nel futuro.');
        }
        $v['luogo_nascita'] = Campi::testo($d['luogo_nascita'] ?? '', 100, 'Luogo di nascita');
        $cf = CodiceFiscale::normalizza((string) ($d['codice_fiscale'] ?? ''));
        if ($cf !== '') {
            if (strlen($cf) === 11) {
                if (!CodiceFiscale::provvisorioValido($cf)) {
                    throw new RegolaEccezione('Il codice fiscale provvisorio di 11 cifre non è valido.');
                }
            } else {
                CodiceFiscale::valida($cf);
            }
            if (Db::valore('SELECT 1 FROM allievi WHERE codice_fiscale = ? AND id_allievo <> ?', [$cf, $id ?? '']) !== null) {
                throw new RegolaEccezione("C'è già un allievo con il codice fiscale $cf.");
            }
        }
        $v['codice_fiscale'] = $cf !== '' ? $cf : null;
        $email = Campi::testo($d['email'] ?? '', 255, 'Email');
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RegolaEccezione('L\'indirizzo email non è valido.');
        }
        $v['email'] = $email;
        $v['telefono'] = Campi::testo($d['telefono'] ?? '', 50, 'Telefono');
        $v['indirizzo'] = Campi::testo($d['indirizzo'] ?? '', 255, 'Indirizzo');
        $v['cap'] = Campi::testo($d['cap'] ?? '', 10, 'CAP');
        $v['comune'] = Campi::testo($d['comune'] ?? '', 100, 'Comune');
        $prov = strtoupper(trim((string) ($d['provincia'] ?? '')));
        if ($prov !== '' && !preg_match('/^[A-Z]{2}$/', $prov)) {
            throw new RegolaEccezione('La provincia è la sigla di due lettere.');
        }
        $v['provincia'] = $prov !== '' ? $prov : null;
        $v['genitore'] = Campi::testo($d['genitore'] ?? '', 200, 'Genitore');
        $v['genitore_telefono'] = Campi::testo($d['genitore_telefono'] ?? '', 50, 'Telefono del genitore');
        $v['note'] = Campi::testo($d['note'] ?? '', 5000, 'Note');
        if ($id === null) {
            $id = Testo::uuid();
            Db::esegui('INSERT INTO allievi (id_allievo, ' . implode(', ', array_keys($v)) . ') VALUES (?' . str_repeat(', ?', count($v)) . ')', [$id, ...array_values($v)]);
        } else {
            Db::esegui('UPDATE allievi SET ' . implode(', ', array_map(static fn($c) => "$c = ?", array_keys($v))) . ' WHERE id_allievo = ?', [...array_values($v), $id]);
        }
        return $id;
    }

    public static function eliminaAllievo(string $id): void
    {
        Permessi::esigiAdmin();
        if (Db::valore('SELECT 1 FROM corsi_iscritti WHERE id_allievo = ? LIMIT 1', [$id]) !== null) {
            throw new RegolaEccezione('L\'allievo è iscritto a dei corsi: toglilo prima dai corsi.');
        }
        Archivio::bloccaSeCollegati('allievo', $id, 'L\'allievo');
        Db::esegui('DELETE FROM allievi WHERE id_allievo = ?', [$id]);
    }

    /**
     * R-SCU-8: l'allievo diventa socio (solo admin). Si crea il socio con i
     * dati dell'allievo e il prossimo codice socio; la scheda dell'allievo
     * resta, legata al socio, con lo storico dei corsi.
     */
    public static function trasformaInSocio(string $id): int
    {
        Permessi::esigiAdmin();
        $a = Db::riga('SELECT * FROM allievi WHERE id_allievo = ?', [$id]) ?? throw new RegolaEccezione('Allievo non trovato.');
        if ($a['id_socio'] !== null) {
            throw new RegolaEccezione('L\'allievo è già socio.');
        }
        return Db::transazione(static function () use ($a, $id): int {
            $socio = Soci::salva(null, [
                'nome' => $a['nome'], 'cognome' => $a['cognome'], 'anno_di_associazione' => date('d/m/Y'), 'attivo' => '1', 'codice_socio' => Soci::prossimoCodice(),
                'email' => $a['email'] ?? '', 'numero_telefono' => $a['telefono'] ?? '', 'data_di_nascita' => $a['data_nascita'] ?? '', 'sesso' => $a['sesso'] ?? '',
                'luogo_nascita' => $a['luogo_nascita'] ?? '', 'provincia_nascita' => '', 'codice_fiscale' => $a['codice_fiscale'] ?? '',
                'indirizzo' => $a['indirizzo'] ?? '', 'cap' => $a['cap'] ?? '', 'comune' => $a['comune'] ?? '', 'provincia' => $a['provincia'] ?? '',
                // Il genitore già scritto nella scheda dell'allievo è il suo contatto di emergenza.
                'emergenza_nome' => ($a['genitore_telefono'] ?? '') !== '' ? $a['genitore'] ?? '' : '', 'emergenza_telefono' => $a['genitore_telefono'] ?? '',
                'certificato_scadenza' => (string) Db::valore('SELECT MAX(certificato_scadenza) FROM corsi_iscritti WHERE id_allievo = ?', [$id]),
            ]);
            Db::esegui('UPDATE allievi SET id_socio = ? WHERE id_allievo = ?', [$socio, $id]);
            return $socio;
        });
    }

    // ------------------------------------------------------------ iscrizioni

    private const SQL_ISCRITTI = "SELECT i.*, COALESCE(CONCAT(a.cognome, ' ', a.nome), CONCAT(s.cognome, ' ', s.nome)) AS nome,
            COALESCE(a.data_nascita, r.data_di_nascita) AS data_nascita, COALESCE(a.codice_fiscale, r.codice_fiscale) AS codice_fiscale,
            COALESCE(a.email, r.email) AS email, COALESCE(a.telefono, r.numero_telefono) AS telefono, a.genitore, a.genitore_telefono,
            s.codice_socio, a.id_socio AS diventato_socio, r.certificato_scadenza AS certificato_socio,
            (SELECT COUNT(*) FROM corsi_presenze p WHERE p.id_iscritto = i.id_iscritto) AS presenze,
            (SELECT COALESCE(SUM(rc.importo), 0) FROM corsi_pagamenti cp JOIN ricevute rc ON rc.id_ricevuta = cp.id_ricevuta
              WHERE cp.id_iscritto = i.id_iscritto AND rc.annullata = 0) AS pagato
         FROM corsi_iscritti i LEFT JOIN allievi a ON a.id_allievo = i.id_allievo
         LEFT JOIN soci s ON s.id_socio = i.id_socio LEFT JOIN soci_riservati r ON r.id_socio = i.id_socio";

    /** @return list<array<string,mixed>> */
    public static function iscritti(array $corso): array
    {
        $segue = self::puoSeguire($corso);
        if (!$segue && !Permessi::isContabile()) {
            return [];
        }
        $righe = Db::righe(self::SQL_ISCRITTI . ' WHERE i.id_corso = ? ORDER BY i.ritirato_il IS NOT NULL, nome', [$corso['id_corso']]);
        $svolte = self::lezioniSvolte($corso['id_corso']);
        foreach ($righe as &$r) {
            $r = self::completa($r, $corso, $svolte);
            if (!$segue) {
                $r = self::soloConti($r);
            }
        }
        return $righe;
    }

    public static function iscritto(string $id): ?array
    {
        Permessi::esigiAccesso();
        $r = Db::riga(self::SQL_ISCRITTI . ' WHERE i.id_iscritto = ?', [$id]);
        if ($r === null) {
            return null;
        }
        $corso = self::corso($r['id_corso']);
        $mio = $r['id_socio'] !== null && self::io() === (int) $r['id_socio'];
        if ($corso === null) {
            return null;
        }
        $tutto = $mio || self::puoSeguire($corso);
        if (!$tutto && !Permessi::isContabile()) {
            return null;
        }
        $r = self::completa($r, $corso, self::lezioniSvolte($corso['id_corso']));
        if (!$tutto) {
            $r = self::soloConti($r);
        }
        $r['corso'] = $corso;
        return $r;
    }

    /**
     * R-TES-5: al tesoriere che non segue il corso servono nome, quota,
     * genitore e codice fiscale (per intestare la ricevuta). Requisiti,
     * recapiti, frequenza, esito e note non escono da qui.
     */
    private static function soloConti(array $r): array
    {
        foreach ([...array_keys(self::REQUISITI), 'data_nascita', 'email', 'telefono', 'genitore_telefono', 'note', 'esito', 'frequenza'] as $c) {
            $r[$c] = null;
        }
        $r['mancanti'] = [];
        $r['presenze'] = $r['svolte'] = 0;
        $r['solo_conti'] = true;
        return $r;
    }

    /** L'iscrizione del socio collegato all'utenza, per mostrargliela. */
    public static function miaIscrizione(string $corso): ?array
    {
        $io = self::io();
        $id = $io === null ? null : Db::valore('SELECT id_iscritto FROM corsi_iscritti WHERE id_corso = ? AND id_socio = ?', [$corso, $io]);
        return $id === null ? null : self::iscritto((string) $id);
    }

    private static function lezioniSvolte(string $corso): int
    {
        return (int) Db::valore('SELECT COUNT(*) FROM corsi_lezioni WHERE id_corso = ? AND presenze_segnate = 1', [$corso]);
    }

    /** Minore, frequenza, requisiti mancanti, quota da pagare. */
    private static function completa(array $r, array $corso, int $svolte): array
    {
        $r['minore'] = $r['data_nascita'] !== null && (new DateTimeImmutable((string) $r['data_nascita']))->diff(new DateTimeImmutable((string) $corso['data_inizio']))->y < 18;
        // R-CER-1: per un socio vale anche il certificato della scheda.
        $r['certificato_scadenza'] = max($r['certificato_scadenza'], $r['certificato_socio']);
        unset($r['certificato_socio']);
        $r['svolte'] = $svolte;
        $r['frequenza'] = $svolte > 0 ? (int) round(100 * (int) $r['presenze'] / $svolte) : null;
        $r['mancanti'] = self::requisitiMancanti($r, $corso);
        $r['da_pagare'] = $r['quota'] !== null ? max(0, (float) $r['quota'] - (float) $r['pagato']) : 0.0;
        return $r;
    }

    /**
     * R-SCU-5: mancano i requisiti non registrati; il certificato medico
     * manca anche se scade prima della fine del corso (o del suo inizio,
     * se il corso non ha una data di fine). Il consenso del genitore serve ai
     * minori all'inizio del corso.
     *
     * @return list<string>
     */
    public static function requisitiMancanti(array $r, array $corso): array
    {
        $mancanti = [];
        $limite = (string) ($corso['data_fine'] ?? $corso['data_inizio']);
        foreach (self::REQUISITI as $campo => $nome) {
            if ($campo === 'genitore_il' && empty($r['minore'])) {
                continue;
            }
            if ($r[$campo] === null) {
                $mancanti[] = $nome;
            } elseif ($campo === 'certificato_scadenza' && $r[$campo] < $limite) {
                $mancanti[] = 'Certificato medico (scade il ' . Csv::data($r[$campo]) . ')';
            }
        }
        return $mancanti;
    }

    /** R-SCU-6: iscrive un socio o un allievo esterno, una volta sola, nei posti disponibili. */
    public static function iscrivi(array $corso, string $tipo, string $chi): string
    {
        self::esigiGestione($corso);
        if (in_array($corso['stato'], ['concluso', 'annullato'], true)) {
            throw new RegolaEccezione('Il corso è ' . strtolower(self::STATI[$corso['stato']]) . ': non si iscrive più nessuno.');
        }
        if ($corso['posti'] !== null && (int) $corso['n_iscritti'] >= (int) $corso['posti']) {
            throw new RegolaEccezione("Il corso è pieno: {$corso['posti']} posti su {$corso['posti']}.");
        }
        if ($tipo === 'socio') {
            if (!ctype_digit($chi) || Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [(int) $chi]) === null) {
                throw new RegolaEccezione('Scegli il socio da iscrivere.');
            }
            $colonna = 'id_socio';
            $valore = (int) $chi;
        } else {
            if (Db::valore('SELECT 1 FROM allievi WHERE id_allievo = ?', [$chi]) === null || !self::puoVedereAllievo($chi)) {
                throw new RegolaEccezione('Scegli l\'allievo da iscrivere.');
            }
            $socioOra = Db::valore('SELECT id_socio FROM allievi WHERE id_allievo = ?', [$chi]);
            if ($socioOra !== null) {
                // Diventato socio: si iscrive come socio, la scheda resta per lo storico.
                $colonna = 'id_socio';
                $valore = (int) $socioOra;
            } else {
                $colonna = 'id_allievo';
                $valore = $chi;
            }
        }
        if (Db::valore("SELECT 1 FROM corsi_iscritti WHERE id_corso = ? AND $colonna = ?", [$corso['id_corso'], $valore]) !== null) {
            throw new RegolaEccezione('È già iscritto a questo corso.');
        }
        $id = Testo::uuid();
        Db::esegui("INSERT INTO corsi_iscritti (id_iscritto, id_corso, $colonna, data_iscrizione, quota) VALUES (?, ?, ?, ?, ?)",
            [$id, $corso['id_corso'], $valore, date('Y-m-d'), $corso['quota']]);
        return $id;
    }

    /** Quota, requisiti, ritiro, esito e note di un iscritto (gestione). */
    public static function salvaIscritto(array $i, array $d): void
    {
        self::esigiGestione($i['corso']);
        $v = ['quota' => trim((string) ($d['quota'] ?? '')) === '' ? null : Contabilita::importo($d['quota'], 'Quota', true)];
        foreach (self::REQUISITI as $campo => $nome) {
            $v[$campo] = Campi::data($d[$campo] ?? '', "La data per «{$nome}» non è valida.", false);
        }
        $v['ritirato_il'] = Campi::data($d['ritirato_il'] ?? '', 'La data del ritiro non è valida.', false);
        $esito = (string) ($d['esito'] ?? '');
        if ($esito !== '' && !isset(self::ESITI[$esito])) {
            throw new RegolaEccezione('Esito non valido.');
        }
        if ($v['ritirato_il'] !== null && $esito !== '' && $esito !== 'ritirato') {
            throw new RegolaEccezione('Chi si è ritirato ha come esito «Ritirato».');
        }
        $mancanti = self::requisitiMancanti($v + $i, $i['corso']);
        if ($esito === 'idoneo' && $mancanti !== [] && ($d['forza'] ?? '') !== '1') {
            throw new RegolaEccezione('Per l\'idoneità mancano: ' . implode(', ', $mancanti) . '. Registrali, o conferma «idoneo lo stesso».');
        }
        $v['esito'] = $esito !== '' ? $esito : ($v['ritirato_il'] !== null ? 'ritirato' : null);
        $v['note'] = Campi::testo($d['note'] ?? '', 5000, 'Note');
        Db::transazione(static function () use ($v, $i): void {
            Db::esegui('UPDATE corsi_iscritti SET ' . implode(', ', array_map(static fn($c) => "$c = ?", array_keys($v))) . ' WHERE id_iscritto = ?', [...array_values($v), $i['id_iscritto']]);
            if ($i['id_socio'] !== null) {
                Soci::allineaCertificato((int) $i['id_socio'], $v['certificato_scadenza']);
            }
        });
    }

    /**
     * L'esito suggerito a fine corso: frequenza sotto il minimo →
     * «frequenza insufficiente»; frequenza e requisiti a posto → «idoneo».
     * Se manca qualche dato niente proposta: decide il direttore.
     */
    public static function esitoProposto(array $i, array $corso): string
    {
        if ($i['frequenza'] === null) {
            return '';
        }
        if ($i['frequenza'] < (int) $corso['presenze_minime']) {
            return 'frequenza';
        }
        return $i['mancanti'] === [] ? 'idoneo' : '';
    }

    /**
     * R-SCU-12: gli esiti di tutto il corso insieme, tutti o nessuno. Vale
     * R-SCU-11 per quelli che cambiano; chi si è ritirato non si tocca.
     *
     * @param array<string,string> $scelti iscritto → esito ('' = da decidere)
     * @param list<string> $forzati iscritti idonei anche senza tutti i requisiti
     * @return int quanti esiti sono cambiati
     * @throws RegolaEccezione
     */
    public static function salvaEsiti(array $corso, array $scelti, array $forzati, bool $concludi): int
    {
        self::esigiGestione($corso);
        return Db::transazione(static function () use ($corso, $scelti, $forzati, $concludi): int {
            $errori = [];
            $cambiati = 0;
            foreach (self::iscritti($corso) as $i) {
                $c = (string) $i['id_iscritto'];
                $esito = $scelti[$c] ?? null;
                if ($i['ritirato_il'] !== null || $esito === null || $esito === (string) $i['esito']) {
                    continue;
                }
                if ($esito !== '' && (!isset(self::ESITI[$esito]) || $esito === 'ritirato')) {
                    throw new RegolaEccezione("Esito di {$i['nome']} non valido.");
                }
                if ($esito === 'idoneo' && $i['mancanti'] !== [] && !in_array($c, $forzati, true)) {
                    $errori[] = "{$i['nome']} (" . implode(', ', $i['mancanti']) . ')';
                    continue;
                }
                Db::esegui('UPDATE corsi_iscritti SET esito = ? WHERE id_iscritto = ?', [$esito !== '' ? $esito : null, $c]);
                $cambiati++;
            }
            if ($errori !== []) {
                throw new RegolaEccezione('Per l\'idoneità mancano requisiti a: ' . implode('; ', $errori) . '. Registrali, o spunta «idoneo anche se manca qualcosa». Non è stato salvato niente.');
            }
            if ($concludi) {
                Db::esegui("UPDATE corsi SET stato = 'concluso' WHERE id_corso = ? AND stato <> 'annullato'", [$corso['id_corso']]);
            }
            return $cambiati;
        });
    }

    /** I corsi finiti che chi guarda gestisce, con allievi ancora senza esito. @return list<array<string,mixed>> */
    public static function esitiDaSegnare(): array
    {
        $admin = Permessi::isAdmin();
        return Db::righe("SELECT c.id_corso, c.titolo, COUNT(*) AS quanti FROM corsi c JOIN corsi_iscritti i ON i.id_corso = c.id_corso
                           WHERE c.stato <> 'annullato' AND c.data_fine < CURDATE() AND i.esito IS NULL AND i.ritirato_il IS NULL"
            . ($admin ? '' : ' AND c.id_direttore = ?') . ' GROUP BY c.id_corso, c.titolo, c.data_fine ORDER BY c.data_fine', $admin ? [] : [self::io() ?? 0]);
    }

    public static function eliminaIscritto(array $i): void
    {
        self::esigiGestione($i['corso']);
        if (Db::valore('SELECT 1 FROM corsi_pagamenti WHERE id_iscritto = ? LIMIT 1', [$i['id_iscritto']]) !== null) {
            throw new RegolaEccezione('L\'iscritto ha pagato: segnalo come ritirato invece di toglierlo.');
        }
        if ((int) $i['presenze'] > 0) {
            throw new RegolaEccezione('L\'iscritto ha già delle presenze: segnalo come ritirato invece di toglierlo.');
        }
        Db::esegui('DELETE FROM corsi_iscritti WHERE id_iscritto = ?', [$i['id_iscritto']]);
    }

    // ------------------------------------------------------------ pagamenti

    /** @return list<array<string,mixed>> le ricevute della quota, anche annullate */
    public static function pagamenti(string $iscritto): array
    {
        return Db::righe('SELECT r.id_ricevuta, r.anno, r.numero, r.data, r.importo, r.annullata, r.metodo FROM corsi_pagamenti cp
                          JOIN ricevute r ON r.id_ricevuta = cp.id_ricevuta WHERE cp.id_iscritto = ? ORDER BY r.data, r.numero', [$iscritto]);
    }

    /**
     * R-SCU-7: il pagamento della quota è un'entrata in prima nota con la
     * sua ricevuta (tipo «corso»), intestata all'allievo o, per un minore,
     * al genitore indicato. Admin e tesoriere, come tutta la prima nota.
     */
    public static function registraPagamento(array $i, array $d): string
    {
        Permessi::esigiContabile();
        $intestatario = trim((string) ($d['intestatario'] ?? ''));
        if ($intestatario === '') {
            $intestatario = $i['minore'] && $i['genitore'] !== null ? (string) $i['genitore'] : (string) $i['nome'];
        }
        $cf = trim((string) ($d['codice_fiscale'] ?? ''));
        if ($cf === '' && !$i['minore']) {
            $cf = (string) ($i['codice_fiscale'] ?? '');
        }
        return Db::transazione(static function () use ($i, $d, $intestatario, $cf): string {
            $ricevuta = Ricevute::emetti([
                'tipo' => 'corso', 'id_socio' => $i['id_socio'] ?? '', 'intestatario' => $intestatario, 'codice_fiscale' => $cf,
                'causale' => 'Quota di iscrizione al ' . $i['corso']['titolo'] . ' ' . $i['corso']['anno'] . ($intestatario !== $i['nome'] ? ' per ' . $i['nome'] : ''),
                'data' => $d['data'] ?? '', 'importo' => $d['importo'] ?? '', 'id_conto' => $d['id_conto'] ?? 0, 'metodo' => $d['metodo'] ?? '',
                'voce' => $i['id_socio'] !== null ? 'E-A3' : 'E-A7',
            ]);
            Db::esegui('INSERT INTO corsi_pagamenti (id_ricevuta, id_iscritto) VALUES (?, ?)', [$ricevuta, $i['id_iscritto']]);
            return $ricevuta;
        });
    }

    // ------------------------------------------------------------ lezioni

    /** @return list<array<string,mixed>> */
    public static function lezioni(string $corso): array
    {
        return Db::righe("SELECT l.*, (SELECT COUNT(*) FROM corsi_presenze p WHERE p.id_lezione = l.id_lezione) AS presenti,
                (SELECT GROUP_CONCAT(s.label_socio ORDER BY s.label_socio SEPARATOR '; ') FROM corsi_lezioni_istruttori li JOIN soci s ON s.id_socio = li.id_socio
                  WHERE li.id_lezione = l.id_lezione) AS istruttori, a.topos_attivita
              FROM corsi_lezioni l LEFT JOIN attivita a ON a.id_attivita = l.id_attivita WHERE l.id_corso = ? ORDER BY l.data, l.ora", [$corso]);
    }

    public static function lezione(string $id): ?array
    {
        $l = Db::riga('SELECT * FROM corsi_lezioni WHERE id_lezione = ?', [$id]);
        if ($l === null) {
            return null;
        }
        $l['presenti'] = array_column(Db::righe('SELECT id_iscritto FROM corsi_presenze WHERE id_lezione = ?', [$id]), 'id_iscritto');
        $l['istruttori'] = array_map('intval', array_column(Db::righe('SELECT id_socio FROM corsi_lezioni_istruttori WHERE id_lezione = ?', [$id]), 'id_socio'));
        return $l;
    }

    /** R-SCU-6b: tipo, data e titolo obbligatori; l'attività collegata deve esistere. */
    public static function salvaLezione(array $corso, ?string $id, array $d): string
    {
        self::esigiGestione($corso);
        $tipo = (string) ($d['tipo'] ?? '');
        if (!isset(self::TIPI_LEZIONE[$tipo])) {
            throw new RegolaEccezione('Scegli il tipo: lezione teorica, palestra, grotta o altro.');
        }
        $data = Campi::data($d['data'] ?? '', 'La data è obbligatoria e deve essere valida.');
        $ora = trim((string) ($d['ora'] ?? ''));
        if ($ora !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $ora)) {
            throw new RegolaEccezione('L\'ora va scritta come 20:30.');
        }
        $titolo = Campi::testo($d['titolo'] ?? '', 150, 'Argomento') ?? throw new RegolaEccezione('Scrivi l\'argomento o la meta.');
        $attivita = trim((string) ($d['id_attivita'] ?? ''));
        if ($attivita !== '' && Db::valore('SELECT 1 FROM attivita WHERE id_attivita = ?', [$attivita]) === null) {
            throw new RegolaEccezione('Attività non trovata.');
        }
        $v = ['tipo' => $tipo, 'data' => $data, 'ora' => $ora !== '' ? $ora : null, 'titolo' => $titolo,
              'luogo' => Campi::testo($d['luogo'] ?? '', 255, 'Luogo'), 'id_attivita' => $attivita !== '' ? $attivita : null,
              'note' => Campi::testo($d['note'] ?? '', 5000, 'Note')];
        if ($id === null) {
            $id = Testo::uuid();
            Db::esegui('INSERT INTO corsi_lezioni (id_lezione, id_corso, ' . implode(', ', array_keys($v)) . ') VALUES (?, ?' . str_repeat(', ?', count($v)) . ')', [$id, $corso['id_corso'], ...array_values($v)]);
        } else {
            Db::esegui('UPDATE corsi_lezioni SET ' . implode(', ', array_map(static fn($c) => "$c = ?", array_keys($v))) . ' WHERE id_lezione = ? AND id_corso = ?', [...array_values($v), $id, $corso['id_corso']]);
        }
        return $id;
    }

    /**
     * L'attività già compilata da una lezione: data, luogo, descrizione,
     * organizzatore e chi c'era. Senza presenze segnate si propongono tutti
     * gli iscritti e gli istruttori del corso.
     *
     * @return array{campi:array<string,string>,partecipanti:array{soci:list<int>,ospiti:list<string>}}
     */
    public static function attivitaDaLezione(array $corso, array $l): array
    {
        self::esigiGestione($corso);
        $segnate = (bool) $l['presenze_segnate'];
        $soci = $segnate ? $l['istruttori']
            : [...($corso['id_direttore'] !== null ? [(int) $corso['id_direttore']] : []), ...array_map('intval', array_column(self::istruttori($corso['id_corso']), 'id_socio'))];
        $ospiti = [];
        foreach (Db::righe("SELECT i.id_iscritto, i.ritirato_il, COALESCE(i.id_socio, a.id_socio) AS id_socio, TRIM(CONCAT(a.nome, ' ', a.cognome)) AS nome
                              FROM corsi_iscritti i LEFT JOIN allievi a ON a.id_allievo = i.id_allievo
                             WHERE i.id_corso = ? ORDER BY a.cognome, a.nome", [$corso['id_corso']]) as $i) {
            if ($segnate ? !in_array($i['id_iscritto'], $l['presenti'], true) : $i['ritirato_il'] !== null) {
                continue;
            }
            if ($i['id_socio'] !== null) {
                $soci[] = (int) $i['id_socio'];
            } else {
                $ospiti[] = (string) $i['nome'];
            }
        }
        return [
            'campi' => [
                'data_attivita' => (string) $l['data'], 'tipo_attivita' => $l['tipo'] === 'palestra' ? 'Palestra' : 'Corso',
                'topos_attivita' => (string) ($l['luogo'] ?? $l['titolo']), 'descrizione_attivita' => $l['titolo'] . ' — ' . $corso['titolo'],
                'organizzatore' => (string) ($corso['direttore'] ?? ''),
            ],
            'partecipanti' => ['soci' => array_values(array_unique($soci)), 'ospiti' => $ospiti],
        ];
    }

    /**
     * R-SCU-13: crea l'attività e la collega alla lezione, tutto o niente.
     * Una lezione ha una sola attività.
     *
     * @param array<string,mixed> $d
     * @param array{soci:list<int>,ospiti:list<string>} $partecipanti
     * @throws RegolaEccezione
     */
    public static function creaAttivita(array $corso, string $lezione, array $d, array $partecipanti): string
    {
        self::esigiGestione($corso);
        return Db::transazione(static function () use ($corso, $lezione, $d, $partecipanti): string {
            $l = Db::riga('SELECT id_attivita FROM corsi_lezioni WHERE id_lezione = ? AND id_corso = ? FOR UPDATE', [$lezione, $corso['id_corso']])
                ?? throw new RegolaEccezione('Lezione non trovata.');
            if ($l['id_attivita'] !== null) {
                throw new RegolaEccezione('Questa lezione ha già la sua attività.');
            }
            $id = Attivita::salva(null, $d, $partecipanti);
            Db::esegui('UPDATE corsi_lezioni SET id_attivita = ? WHERE id_lezione = ?', [$id, $lezione]);
            return $id;
        });
    }

    public static function eliminaLezione(array $corso, string $id): void
    {
        self::esigiGestione($corso);
        Db::esegui('DELETE FROM corsi_lezioni WHERE id_lezione = ? AND id_corso = ?', [$id, $corso['id_corso']]);
    }

    /** Presenze di allievi e istruttori: le segnano anche gli istruttori del corso. */
    public static function segnaPresenze(array $corso, string $lezione, array $iscritti, array $istruttori): void
    {
        if (!self::puoSeguire($corso)) {
            throw new AuthEccezione('Le presenze le segnano direttore e istruttori del corso.');
        }
        if (Db::valore('SELECT 1 FROM corsi_lezioni WHERE id_lezione = ? AND id_corso = ?', [$lezione, $corso['id_corso']]) === null) {
            throw new RegolaEccezione('Lezione non trovata.');
        }
        $validi = array_column(Db::righe('SELECT id_iscritto FROM corsi_iscritti WHERE id_corso = ?', [$corso['id_corso']]), 'id_iscritto');
        $staff = array_map('intval', [...array_column(Db::righe('SELECT id_socio FROM corsi_istruttori WHERE id_corso = ?', [$corso['id_corso']]), 'id_socio'),
                                      ...($corso['id_direttore'] !== null ? [(int) $corso['id_direttore']] : [])]);
        Db::transazione(static function () use ($lezione, $iscritti, $istruttori, $validi, $staff): void {
            Db::esegui('DELETE FROM corsi_presenze WHERE id_lezione = ?', [$lezione]);
            foreach (array_unique(array_filter($iscritti, 'is_string')) as $i) {
                if (in_array($i, $validi, true)) {
                    Db::esegui('INSERT INTO corsi_presenze (id_lezione, id_iscritto) VALUES (?, ?)', [$lezione, $i]);
                }
            }
            Db::esegui('DELETE FROM corsi_lezioni_istruttori WHERE id_lezione = ?', [$lezione]);
            foreach (array_unique(array_map('intval', array_filter($istruttori, static fn($x) => is_string($x) && ctype_digit($x)))) as $s) {
                if (in_array($s, $staff, true)) {
                    Db::esegui('INSERT INTO corsi_lezioni_istruttori (id_lezione, id_socio) VALUES (?, ?)', [$lezione, $s]);
                }
            }
            Db::esegui('UPDATE corsi_lezioni SET presenze_segnate = 1 WHERE id_lezione = ?', [$lezione]);
        });
    }

    // ------------------------------------------------------------ qualifiche

    /** Il registro: tutti i soci con qualifiche, e i loro corsi; lo vedono tutti i soci. @return list<array<string,mixed>> */
    public static function qualifiche(): array
    {
        Permessi::esigiAccesso();
        return Db::righe("SELECT q.*, s.label_socio, s.attivo, e.sigla AS ente,
                CASE WHEN q.scadenza IS NULL THEN 'valida' WHEN q.scadenza < CURDATE() THEN 'scaduta'
                     WHEN q.scadenza <= CURDATE() + INTERVAL " . self::GIORNI_AVVISO_QUALIFICA . " DAY THEN 'in-scadenza' ELSE 'valida' END AS stato
              FROM scuola_qualifiche q JOIN soci s ON s.id_socio = q.id_socio LEFT JOIN enti e ON e.id_ente = q.id_ente
             ORDER BY s.label_socio, q.conseguita DESC");
    }

    /** R-SCU-10: solo admin; titolo obbligatorio, scadenza non prima del conseguimento. */
    public static function salvaQualifica(?string $id, array $d): string
    {
        Permessi::esigiAdmin();
        $socio = (int) ($d['id_socio'] ?? 0);
        if (Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [$socio]) === null) {
            throw new RegolaEccezione('Scegli il socio.');
        }
        $ente = (int) ($d['id_ente'] ?? 0);
        if ($ente > 0 && Db::valore('SELECT 1 FROM enti WHERE id_ente = ?', [$ente]) === null) {
            throw new RegolaEccezione('Ente non trovato.');
        }
        $titolo = Campi::testo($d['titolo'] ?? '', 100, 'Qualifica') ?? throw new RegolaEccezione('Scrivi la qualifica (es. «IS — Istruttore di speleologia»).');
        $da = Campi::data($d['conseguita'] ?? '', 'La data di conseguimento non è valida.', false);
        $a = Campi::data($d['scadenza'] ?? '', 'La data di scadenza non è valida.', false);
        if ($da !== null && $a !== null && $a < $da) {
            throw new RegolaEccezione('La qualifica non può scadere prima di essere conseguita.');
        }
        $v = [$socio, $ente > 0 ? $ente : null, $titolo, $da, $a, Campi::testo($d['note'] ?? '', 255, 'Note')];
        if ($id === null) {
            $id = Testo::uuid();
            Db::esegui('INSERT INTO scuola_qualifiche (id_qualifica, id_socio, id_ente, titolo, conseguita, scadenza, note) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, ...$v]);
        } else {
            Db::esegui('UPDATE scuola_qualifiche SET id_socio = ?, id_ente = ?, titolo = ?, conseguita = ?, scadenza = ?, note = ? WHERE id_qualifica = ?', [...$v, $id]);
        }
        return $id;
    }

    public static function eliminaQualifica(string $id): void
    {
        Permessi::esigiAdmin();
        Db::esegui('DELETE FROM scuola_qualifiche WHERE id_qualifica = ?', [$id]);
    }

    /** Quante qualifiche sono scadute o scadono entro 90 giorni (per l'avviso agli admin). */
    public static function qualificheDaRinnovare(): int
    {
        return (int) Db::valore('SELECT COUNT(*) FROM scuola_qualifiche q JOIN soci s ON s.id_socio = q.id_socio
                                  WHERE s.attivo = 1 AND q.scadenza IS NOT NULL AND q.scadenza <= CURDATE() + INTERVAL ' . self::GIORNI_AVVISO_QUALIFICA . ' DAY');
    }

    /** I soci attivi per gli elenchi a scelta. @return list<array{id_socio:int,label_socio:string}> */
    public static function soci(): array
    {
        return Db::righe('SELECT id_socio, label_socio FROM soci WHERE attivo = 1 ORDER BY label_socio');
    }
}
