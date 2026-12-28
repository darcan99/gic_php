<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Drive.php
 *  Descrizione ..: Specchio dell'archivio documenti su Google Drive, a senso
 *                  unico (R-DRV-1…7). GIC-PHP è l'originale: ogni documento
 *                  caricato, spostato, rinominato o eliminato si mette in
 *                  coda e la coda si svuota subito dopo la risposta, o alle
 *                  pagine successive se Google non risponde. Niente cron.
 *
 *                  Su Drive due cartelle radice: «Archivio» (da condividere
 *                  con i soci) e «Riservati» (documenti solo admin: mai
 *                  condivisa). Sotto, le stesse cartelle per argomento e
 *                  anno dell'archivio; i file hanno il titolo del documento.
 *
 *                  Permesso OAuth «drive.file»: GIC vede solo i file che ha
 *                  creato lui, e Google non chiede la verifica dell'app.
 *                  Solo HTTP con curl, nessuna libreria.
 *  Versione .....: 0.38.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.21.0 2026-12-17  D.Candela  Prima stesura.
 *  0.35.0 2026-12-23  D.Candela  Riconoscimento di https in un punto solo.
 *  0.38.0 2026-12-28  D.Candela  chiudiRisposta() serve anche ai promemoria.
 * ============================================================================
 */

final class Drive
{
    public const SCOPE = 'https://www.googleapis.com/auth/drive.file';
    private const CARTELLA = 'application/vnd.google-apps.folder';
    /** Pezzi da 8 MB: multipli di 256 KB, come vuole Google. */
    public const PEZZO = 8 * 1024 * 1024;
    /** Minuti di attesa dopo il 1°, 2°, 3°, 4° errore e oltre. */
    private const ATTESE = [1, 5, 30, 120];
    /** Secondi di lavoro dopo una modifica, e alle pagine successive. */
    private const SUBITO = 20;
    private const DOPO = 8;

    private static bool $programmato = false;

    // ------------------------------------------------------------ stato

    /** @return array<string,mixed> */
    public static function impostazioni(): array
    {
        return Db::riga('SELECT * FROM drive_impostazioni WHERE id = 1') ?? [];
    }

    /** Ci sono client_id e segreto del progetto Google. */
    public static function configurato(): bool
    {
        $i = self::impostazioni();
        return ($i['client_id'] ?? null) !== null && ($i['client_secret_cifrato'] ?? null) !== null;
    }

    /** È collegato un account: lo specchio è attivo. */
    public static function collegato(): bool
    {
        return (bool) Db::valore('SELECT 1 FROM drive_impostazioni WHERE id = 1 AND refresh_token_cifrato IS NOT NULL AND id_radice_archivio IS NOT NULL');
    }

    /** @return array{inviati:int,in_coda:int,errori:list<array<string,mixed>>} */
    public static function stato(): array
    {
        return [
            'inviati' => (int) Db::valore('SELECT COUNT(*) FROM drive_file'),
            'in_coda' => (int) Db::valore('SELECT COUNT(*) FROM drive_coda'),
            'errori'  => Db::righe('SELECT c.id_documento, c.tentativi, c.errore, c.prossimo, d.titolo FROM drive_coda c
                                      LEFT JOIN documenti d ON d.id_documento = c.id_documento
                                     WHERE c.errore IS NOT NULL ORDER BY c.tentativi DESC, c.accodato_il LIMIT 10'),
        ];
    }

    /** Il collegamento alla copia su Drive di un documento, o null. */
    public static function link(string $idDocumento): ?string
    {
        $id = Db::valore('SELECT id_drive FROM drive_file WHERE id_documento = ?', [$idDocumento]);
        return $id === null ? null : 'https://drive.google.com/file/d/' . rawurlencode((string) $id) . '/view';
    }

    public static function linkCartella(?string $id): ?string
    {
        return $id === null ? null : 'https://drive.google.com/drive/folders/' . rawurlencode($id);
    }

    // ------------------------------------------------------------ collegamento

    /** L'indirizzo di ritorno da registrare nel progetto Google. */
    public static function indirizzoRitorno(): string
    {
        $fisso = Config::testo('drive.ritorno');
        if ($fisso !== '') {
            return $fisso;
        }
        $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
        return (Auth::inHttps() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir . '/drive-ritorno.php';
    }

    /** R-DRV-1: le credenziali del progetto Google; il segreto si cifra e, lasciato vuoto, resta quello di prima. */
    public static function salvaCredenziali(string $clientId, string $segreto): void
    {
        Permessi::esigiAdmin();
        $clientId = trim($clientId);
        $segreto = trim($segreto);
        if (!preg_match('/^[0-9A-Za-z._-]{10,200}\.apps\.googleusercontent\.com$/', $clientId)) {
            throw new RegolaEccezione('L\'ID client è quello che finisce con «.apps.googleusercontent.com».');
        }
        if ($segreto === '' && !self::configurato()) {
            throw new RegolaEccezione('Scrivi il segreto client.');
        }
        if ($segreto !== '' && !preg_match('/^[\x21-\x7e]{10,200}$/', $segreto)) {
            throw new RegolaEccezione('Il segreto client non sembra giusto: copialo di nuovo dalla console di Google.');
        }
        Db::esegui('UPDATE drive_impostazioni SET client_id = ?' . ($segreto !== '' ? ', client_secret_cifrato = ?' : '') . ' WHERE id = 1',
            $segreto !== '' ? [$clientId, self::cifra($segreto)] : [$clientId]);
    }

    /** L'indirizzo di Google a cui mandare l'admin per dare il permesso. */
    public static function urlAutorizzazione(): string
    {
        Permessi::esigiAdmin();
        if (!self::configurato()) {
            throw new RegolaEccezione('Prima scrivi ID e segreto client del progetto Google.');
        }
        $_SESSION['gic_drive_stato'] = bin2hex(random_bytes(16));
        return self::url('accesso') . '/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => self::impostazioni()['client_id'], 'redirect_uri' => self::indirizzoRitorno(), 'response_type' => 'code',
            'scope' => self::SCOPE, 'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'false',
            'state' => $_SESSION['gic_drive_stato'],
        ]);
    }

    /**
     * R-DRV-2: al ritorno da Google si scambia il codice con i token, si
     * legge l'account e si creano le due cartelle radice. Un account diverso
     * dal precedente riparte da zero; poi si accoda tutto l'archivio.
     */
    public static function completaCollegamento(string $codice, string $stato): string
    {
        Permessi::esigiAdmin();
        $atteso = (string) ($_SESSION['gic_drive_stato'] ?? '');
        unset($_SESSION['gic_drive_stato']);
        if ($atteso === '' || !hash_equals($atteso, $stato)) {
            throw new RegolaEccezione('Il ritorno da Google non corrisponde alla richiesta partita da qui: riprova da Configurazione.');
        }
        $imp = self::impostazioni();
        $r = self::http('POST', self::url('token') . '/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'code' => $codice, 'client_id' => $imp['client_id'], 'client_secret' => self::decifra($imp['client_secret_cifrato']),
            'redirect_uri' => self::indirizzoRitorno(), 'grant_type' => 'authorization_code',
        ]));
        if ($r['stato'] !== 200 || !is_string($r['json']['access_token'] ?? null)) {
            throw new RegolaEccezione('Google non ha accettato il collegamento: ' . self::erroreGoogle($r) . '. Controlla ID, segreto e indirizzo di ritorno.');
        }
        if (!is_string($r['json']['refresh_token'] ?? null)) {
            throw new RegolaEccezione('Google non ha dato il permesso permanente. Togli l\'accesso di GIC dall\'account Google (Sicurezza → App di terze parti) e collega di nuovo.');
        }
        Db::esegui('UPDATE drive_impostazioni SET refresh_token_cifrato = ?, access_token_cifrato = ?, access_scade_il = NOW() + INTERVAL ? SECOND WHERE id = 1',
            [self::cifra($r['json']['refresh_token']), self::cifra($r['json']['access_token']), max(60, (int) ($r['json']['expires_in'] ?? 3600) - 60)]);
        $about = self::api('GET', '/drive/v3/about', ['fields' => 'user(emailAddress)']);
        $email = (string) ($about['json']['user']['emailAddress'] ?? '');
        if ($about['stato'] !== 200 || $email === '') {
            throw new RegolaEccezione('Collegato, ma Drive non risponde: ' . self::erroreGoogle($about) . '. Hai abilitato la «Google Drive API» nel progetto?');
        }
        if ($email !== (string) ($imp['account_email'] ?? '')) {
            self::dimentica();
        }
        Db::esegui('UPDATE drive_impostazioni SET account_email = ?, collegato_il = NOW() WHERE id = 1', [$email]);
        self::radice('archivio');
        self::radice('riservati');
        self::riallineaTutto();
        return $email;
    }

    /** Scollega: i file restano su Drive; GIC smette di aggiornarli e dimentica dove sono. */
    public static function scollega(): void
    {
        Permessi::esigiAdmin();
        $imp = self::impostazioni();
        if (($imp['refresh_token_cifrato'] ?? null) !== null) {
            try {
                self::http('POST', self::url('token') . '/revoke', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['token' => self::decifra($imp['refresh_token_cifrato'])]));
            } catch (Throwable) {
                // Il permesso si toglie comunque dall'account Google; qui basta dimenticarlo.
            }
        }
        self::dimentica();
        Db::esegui('UPDATE drive_impostazioni SET refresh_token_cifrato = NULL, access_token_cifrato = NULL, access_scade_il = NULL, account_email = NULL, collegato_il = NULL WHERE id = 1');
    }

    private static function dimentica(): void
    {
        Db::esegui('UPDATE drive_impostazioni SET id_radice_archivio = NULL, id_radice_riservati = NULL WHERE id = 1');
        Db::esegui('DELETE FROM drive_cartelle');
        Db::esegui('DELETE FROM drive_file');
        Db::esegui('DELETE FROM drive_coda');
    }

    // ------------------------------------------------------------ coda

    /** R-DRV-3: il documento va riallineato; la coda si svuota a fine richiesta. */
    public static function accoda(string $idDocumento): void
    {
        if (!self::collegato()) {
            return;
        }
        Db::esegui('INSERT INTO drive_coda (id_documento, prossimo, accodato_il) VALUES (?, NOW(), NOW(6))
                    ON DUPLICATE KEY UPDATE prossimo = NOW(), tentativi = 0, errore = NULL, sessione = NULL, inviati = 0, accodato_il = NOW(6)', [$idDocumento]);
        self::dopoLaRisposta(self::SUBITO);
    }

    /** Tutto l'archivio in coda: i documenti con un file e le copie di quelli che non ci sono più. */
    public static function riallineaTutto(): int
    {
        Permessi::esigiAdmin();
        $ids = array_column(Db::righe('SELECT id_documento FROM documenti WHERE file_percorso IS NOT NULL
                                       UNION SELECT f.id_documento FROM drive_file f LEFT JOIN documenti d ON d.id_documento = f.id_documento WHERE d.file_percorso IS NULL'), 'id_documento');
        foreach ($ids as $id) {
            Db::esegui('INSERT INTO drive_coda (id_documento, prossimo, accodato_il) VALUES (?, NOW(), NOW(6)) ON DUPLICATE KEY UPDATE prossimo = NOW(), tentativi = 0, errore = NULL', [$id]);
        }
        if ($ids !== []) {
            self::dopoLaRisposta(self::SUBITO);
        }
        return count($ids);
    }

    /** Riprova subito quelli in errore. */
    public static function riprova(): void
    {
        Permessi::esigiAdmin();
        Db::esegui('UPDATE drive_coda SET prossimo = NOW()');
        self::dopoLaRisposta(self::SUBITO);
    }

    /** Da index.php: se c'è coda scaduta e nessuno ci lavora da mezzo minuto, ci si lavora dopo questa pagina. */
    public static function programma(): void
    {
        if (self::collegato() && Db::valore('SELECT 1 FROM drive_coda c, drive_impostazioni i WHERE i.id = 1 AND c.prossimo <= NOW()
                                               AND (i.ultimo_giro IS NULL OR i.ultimo_giro < NOW() - INTERVAL 30 SECOND) LIMIT 1') !== null) {
            self::dopoLaRisposta(self::DOPO);
        }
    }

    private static function dopoLaRisposta(int $secondi): void
    {
        if (self::$programmato) {
            return;
        }
        self::$programmato = true;
        register_shutdown_function(static function () use ($secondi): void {
            if (!Config::booleano('drive.attendi')) {
                self::chiudiRisposta();
            }
            ignore_user_abort(true);
            @set_time_limit($secondi + 120);
            try {
                self::lavora($secondi);
            } catch (Throwable) {
                // Gli errori dei singoli documenti restano in coda; qui non c'è più nessuno a cui dirli.
            }
        });
    }

    /** Manda al browser la pagina già pronta e chiude la connessione, poi si continua a lavorare. */
    public static function chiudiRisposta(): void
    {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
            return;
        }
        if (!headers_sent() && !ini_get('zlib.output_compression')) {
            $corpo = '';
            while (ob_get_level() > 0) {
                $corpo = ob_get_clean() . $corpo;
            }
            header('Content-Length: ' . strlen($corpo));
            header('Connection: close');
            echo $corpo;
        }
        flush();
    }

    /**
     * R-DRV-4: si lavora la coda per al più $secondi. Un documento riuscito
     * esce dalla coda (se nel frattempo non è stato riaccodato); uno fallito
     * aspetta 1, 5, 30 minuti e poi 2 ore, con l'errore in vista.
     */
    public static function lavora(int $secondi): int
    {
        if (!self::collegato() || (int) Db::valore("SELECT GET_LOCK('gic_drive', 0)") !== 1) {
            return 0;
        }
        $fatti = 0;
        try {
            Db::esegui('UPDATE drive_impostazioni SET ultimo_giro = NOW() WHERE id = 1');
            $fine = microtime(true) + $secondi;
            while (microtime(true) < $fine) {
                $c = Db::riga('SELECT * FROM drive_coda WHERE prossimo <= NOW() ORDER BY prossimo, accodato_il LIMIT 1');
                if ($c === null) {
                    break;
                }
                try {
                    if (!self::allinea($c, $fine)) {
                        break;
                    }
                    Db::esegui('DELETE FROM drive_coda WHERE id_documento = ? AND accodato_il = ?', [$c['id_documento'], $c['accodato_il']]);
                    $fatti++;
                } catch (Throwable $ex) {
                    $t = (int) $c['tentativi'] + 1;
                    Db::esegui('UPDATE drive_coda SET tentativi = ?, prossimo = NOW() + INTERVAL ? MINUTE, errore = ? WHERE id_documento = ?',
                        [$t, self::ATTESE[min($t, count(self::ATTESE)) - 1], mb_substr($ex->getMessage(), 0, 500), $c['id_documento']]);
                    if ($ex instanceof AuthEccezione) {
                        break;
                    }
                }
            }
        } finally {
            Db::valore("SELECT RELEASE_LOCK('gic_drive')");
        }
        return $fatti;
    }

    /**
     * R-DRV-5: porta un documento com'è adesso. Sparito o senza file: la
     * copia va nel cestino di Drive. Altrimenti sta in Archivio o Riservati
     * secondo la visibilità, nella cartella argomento/anno, con il titolo
     * come nome; se il contenuto è cambiato si ricarica.
     *
     * @return bool false se il tempo è finito a metà di un invio
     */
    private static function allinea(array $c, float $fine): bool
    {
        $id = (string) $c['id_documento'];
        $d = Db::riga('SELECT id_documento, titolo, visibilita, file_percorso, tipo_mime, dimensione, impronta FROM documenti WHERE id_documento = ?', [$id]);
        $m = Db::riga('SELECT * FROM drive_file WHERE id_documento = ?', [$id]);
        if ($d === null || $d['file_percorso'] === null) {
            if ($m !== null) {
                $r = self::api('PATCH', '/drive/v3/files/' . rawurlencode($m['id_drive']), ['fields' => 'id'], ['trashed' => true]);
                if ($r['stato'] !== 200 && $r['stato'] !== 404) {
                    throw new RuntimeException('Cestinare su Drive: ' . self::erroreGoogle($r));
                }
                Db::esegui('DELETE FROM drive_file WHERE id_documento = ?', [$id]);
            }
            return true;
        }
        $file = Archivio::file($d);
        if ($file === null || !is_file($file)) {
            throw new RuntimeException('Il file di «' . $d['titolo'] . '» non c\'è più sul server.');
        }
        $radice = $d['visibilita'] === 'admin' ? 'riservati' : 'archivio';
        $percorso = dirname((string) $d['file_percorso']);
        $est = strtolower(pathinfo((string) $d['file_percorso'], PATHINFO_EXTENSION));
        $nome = trim(str_replace(['/', '\\'], '-', (string) $d['titolo'])) . '.' . $est;
        $mime = (string) ($d['tipo_mime'] ?: (Archivio::ESTENSIONI[$est] ?? 'application/octet-stream'));

        for ($prova = 1; ; $prova++) {
            try {
                $cartella = self::cartella($radice, $percorso);
                if ($m !== null && ($m['id_cartella'] !== $cartella || $m['nome'] !== $nome)) {
                    $q = ['fields' => 'id,trashed'];
                    if ($m['id_cartella'] !== $cartella) {
                        $q += ['addParents' => $cartella, 'removeParents' => $m['id_cartella']];
                    }
                    $r = self::api('PATCH', '/drive/v3/files/' . rawurlencode($m['id_drive']), $q, ['name' => $nome]);
                    if ($r['stato'] === 404 || ($r['json']['trashed'] ?? false) === true) {
                        $m = null;
                        Db::esegui('DELETE FROM drive_file WHERE id_documento = ?', [$id]);
                    } elseif ($r['stato'] !== 200) {
                        throw new RuntimeException('Spostare su Drive: ' . self::erroreGoogle($r));
                    } else {
                        Db::esegui('UPDATE drive_file SET id_cartella = ?, nome = ? WHERE id_documento = ?', [$cartella, $nome, $id]);
                        $m['id_cartella'] = $cartella;
                        $m['nome'] = $nome;
                    }
                }
                if ($m !== null && $m['impronta'] === $d['impronta']) {
                    $r = self::api('GET', '/drive/v3/files/' . rawurlencode($m['id_drive']), ['fields' => 'id,trashed']);
                    if ($r['stato'] === 200 && ($r['json']['trashed'] ?? false) !== true) {
                        return true;
                    }
                    if ($r['stato'] !== 404 && $r['stato'] !== 200) {
                        throw new RuntimeException('Controllare la copia su Drive: ' . self::erroreGoogle($r));
                    }
                    $m = null;
                    Db::esegui('DELETE FROM drive_file WHERE id_documento = ?', [$id]);
                }
                if ($m === null && ($gia = self::trova($nome, $cartella, false, (string) md5_file($file))) !== null) {
                    // Una copia identica c'è già (per esempio dopo aver scollegato e ricollegato lo stesso account): si riadotta.
                    Db::esegui('REPLACE INTO drive_file (id_documento, id_drive, id_cartella, nome, impronta, inviato_il) VALUES (?, ?, ?, ?, ?, NOW())',
                        [$id, $gia, $cartella, $nome, (string) $d['impronta']]);
                    return true;
                }
                $idDrive = self::invia($c, $m['id_drive'] ?? null, ['name' => $nome, 'parents' => [$cartella], 'mimeType' => $mime], $file, $mime, $fine);
                if ($idDrive === null) {
                    return false;
                }
                Db::esegui('REPLACE INTO drive_file (id_documento, id_drive, id_cartella, nome, impronta, inviato_il) VALUES (?, ?, ?, ?, ?, NOW())',
                    [$id, $idDrive, $cartella, $nome, (string) $d['impronta']]);
                return true;
            } catch (DriveSparito $ex) {
                // Qualcuno ha cancellato su Drive il file o una cartella: si ricrea, una volta.
                if ($prova > 1) {
                    throw new RuntimeException($ex->getMessage());
                }
                if ($ex->cosa === 'file') {
                    $m = null;
                    Db::esegui('DELETE FROM drive_file WHERE id_documento = ?', [$id]);
                } else {
                    Db::esegui('DELETE FROM drive_cartelle WHERE radice = ?', [$radice]);
                }
                Db::esegui('UPDATE drive_coda SET sessione = NULL, inviati = 0 WHERE id_documento = ?', [$id]);
                $c['sessione'] = null;
                $c['inviati'] = 0;
            }
        }
    }

    /**
     * Caricamento «resumable» a pezzi: la sessione e i byte inviati restano
     * nella coda, così un file grosso su un hosting lento finisce in più giri.
     *
     * @return ?string l'id del file su Drive, o null se il tempo è finito
     */
    private static function invia(array &$c, ?string $idDrive, array $meta, string $file, string $mime, float $fine): ?string
    {
        $peso = (int) filesize($file);
        $sessione = $c['sessione'] ?? null;
        $inviati = (int) ($c['inviati'] ?? 0);
        if ($sessione !== null) {
            $r = self::http('PUT', $sessione, ['Content-Range: bytes */' . $peso], '');
            if (($r['stato'] === 200 || $r['stato'] === 201) && is_string($r['json']['id'] ?? null)) {
                return $r['json']['id'];
            }
            if ($r['stato'] === 308) {
                $inviati = preg_match('/bytes=0-(\d+)/', (string) ($r['testa']['range'] ?? ''), $x) ? (int) $x[1] + 1 : 0;
            } else {
                $sessione = null;
            }
        }
        if ($sessione === null) {
            $testa = ['Content-Type: application/json; charset=UTF-8', 'X-Upload-Content-Type: ' . $mime, 'X-Upload-Content-Length: ' . $peso];
            $r = $idDrive === null
                ? self::api('POST', '/upload/drive/v3/files', ['uploadType' => 'resumable', 'fields' => 'id'], $meta, $testa)
                : self::api('PATCH', '/upload/drive/v3/files/' . rawurlencode($idDrive), ['uploadType' => 'resumable', 'fields' => 'id'], (object) [], $testa);
            if ($r['stato'] === 404) {
                throw new DriveSparito($idDrive === null ? 'cartella' : 'file', 'Su Drive manca ' . ($idDrive === null ? 'la cartella' : 'il file') . ' di destinazione.');
            }
            $sessione = (string) ($r['testa']['location'] ?? '');
            if ($r['stato'] !== 200 || $sessione === '') {
                throw new RuntimeException('Inviare a Drive: ' . self::erroreGoogle($r));
            }
            $inviati = 0;
            Db::esegui('UPDATE drive_coda SET sessione = ?, inviati = 0 WHERE id_documento = ?', [$sessione, $c['id_documento']]);
            $c['sessione'] = $sessione;
        }
        $h = fopen($file, 'rb') ?: throw new RuntimeException('Il file sul server non si apre.');
        try {
            while (true) {
                if (microtime(true) >= $fine && $inviati > 0) {
                    return null;
                }
                fseek($h, $inviati);
                $pezzo = $peso > 0 ? (string) fread($h, min(self::pezzo(), $peso - $inviati)) : '';
                $intervallo = $peso === 0 ? 'bytes */0' : sprintf('bytes %d-%d/%d', $inviati, $inviati + strlen($pezzo) - 1, $peso);
                $r = self::http('PUT', $sessione, ['Content-Type: ' . $mime, 'Content-Range: ' . $intervallo], $pezzo);
                if ($r['stato'] === 200 || $r['stato'] === 201) {
                    $id = (string) ($r['json']['id'] ?? '');
                    if ($id === '') {
                        throw new RuntimeException('Drive ha ricevuto il file ma non ha detto con quale codice.');
                    }
                    return $id;
                }
                if ($r['stato'] === 308) {
                    $inviati = preg_match('/bytes=0-(\d+)/', (string) ($r['testa']['range'] ?? ''), $x) ? (int) $x[1] + 1 : 0;
                    Db::esegui('UPDATE drive_coda SET inviati = ? WHERE id_documento = ?', [$inviati, $c['id_documento']]);
                    $c['inviati'] = $inviati;
                    continue;
                }
                if ($r['stato'] >= 500 || $r['stato'] === 429) {
                    // Google è in difficoltà: la sessione resta e al prossimo giro si riprende da qui.
                    throw new RuntimeException('Invio interrotto da Drive: ' . self::erroreGoogle($r));
                }
                // Sessione scaduta (una settimana) o rifiutata: si ricomincia al prossimo giro.
                Db::esegui('UPDATE drive_coda SET sessione = NULL, inviati = 0 WHERE id_documento = ?', [$c['id_documento']]);
                throw new RuntimeException('Invio interrotto da Drive: ' . self::erroreGoogle($r));
            }
        } finally {
            fclose($h);
        }
    }

    /** La misura dei pezzi: 8 MB, o quella di config.php (drive.pezzo) arrotondata a 256 KB. */
    private static function pezzo(): int
    {
        return max(1, intdiv(Config::intero('drive.pezzo', self::PEZZO), 262144)) * 262144;
    }

    // ------------------------------------------------------------ cartelle

    /** L'id della cartella radice, creata se manca. */
    private static function radice(string $quale): string
    {
        $col = $quale === 'riservati' ? 'id_radice_riservati' : 'id_radice_archivio';
        $id = Db::valore("SELECT $col FROM drive_impostazioni WHERE id = 1");
        if ($id !== null) {
            return (string) $id;
        }
        $gruppo = trim((string) (Configurazione::gruppo()['nome_gruppo'] ?? '')) ?: 'Gruppo';
        $nome = $gruppo . ($quale === 'riservati' ? ' — Riservati (GIC)' : ' — Archivio (GIC)');
        $id = self::trova($nome, 'root', true) ?? self::creaCartella($nome, null);
        Db::esegui("UPDATE drive_impostazioni SET $col = ? WHERE id = 1", [$id]);
        Db::esegui('DELETE FROM drive_cartelle WHERE radice = ?', [$quale]);
        return $id;
    }

    /** L'id della cartella «verbali/2026» sotto la radice, creando i pezzi che mancano. */
    private static function cartella(string $radice, string $percorso): string
    {
        $padre = self::radice($radice);
        $finora = '';
        foreach (explode('/', $percorso) as $pezzo) {
            $finora = $finora === '' ? $pezzo : "$finora/$pezzo";
            $id = Db::valore('SELECT id_drive FROM drive_cartelle WHERE radice = ? AND percorso = ?', [$radice, $finora]);
            if ($id === null) {
                try {
                    $id = self::trova($pezzo, $padre, true) ?? self::creaCartella($pezzo, $padre);
                } catch (DriveSparito $ex) {
                    if ($finora !== $pezzo) {
                        throw $ex;
                    }
                    // Manca la radice stessa: se ne crea un'altra e si riparte.
                    Db::esegui('UPDATE drive_impostazioni SET ' . ($radice === 'riservati' ? 'id_radice_riservati' : 'id_radice_archivio') . ' = NULL WHERE id = 1');
                    $padre = self::radice($radice);
                    $id = self::creaCartella($pezzo, $padre);
                }
                Db::esegui('INSERT INTO drive_cartelle (radice, percorso, id_drive) VALUES (?, ?, ?)', [$radice, $finora, $id]);
            }
            $padre = (string) $id;
        }
        return $padre;
    }

    /**
     * Una cartella (o un file con quel contenuto) già creata da GIC dentro $padre: con il permesso
     * drive.file Drive mostra solo quelle. Così ricollegare non duplica niente.
     */
    private static function trova(string $nome, string $padre, bool $cartella, ?string $md5 = null): ?string
    {
        $q = "name = '" . addcslashes($nome, "\\'") . "' and '" . addcslashes($padre, "\\'") . "' in parents and trashed = false and mimeType "
           . ($cartella ? '=' : '!=') . " '" . self::CARTELLA . "'";
        $r = self::api('GET', '/drive/v3/files', ['q' => $q, 'fields' => 'files(id,md5Checksum)', 'spaces' => 'drive', 'pageSize' => 50]);
        if ($r['stato'] !== 200) {
            throw new RuntimeException('Cercare su Drive: ' . self::erroreGoogle($r));
        }
        foreach ((array) ($r['json']['files'] ?? []) as $x) {
            if (is_string($x['id'] ?? null) && ($md5 === null || ($x['md5Checksum'] ?? null) === $md5)) {
                return $x['id'];
            }
        }
        return null;
    }

    private static function creaCartella(string $nome, ?string $padre): string
    {
        $meta = ['name' => $nome, 'mimeType' => self::CARTELLA] + ($padre !== null ? ['parents' => [$padre]] : []);
        $r = self::api('POST', '/drive/v3/files', ['fields' => 'id'], $meta);
        if ($r['stato'] === 404) {
            throw new DriveSparito('cartella', 'Su Drive manca la cartella in cui crearne una nuova.');
        }
        if ($r['stato'] !== 200 || !is_string($r['json']['id'] ?? null)) {
            throw new RuntimeException('Creare la cartella «' . $nome . '» su Drive: ' . self::erroreGoogle($r));
        }
        return $r['json']['id'];
    }

    // ------------------------------------------------------------ HTTP

    /** Indirizzi di Google; nelle prove config.php li manda a un Drive finto. */
    private static function url(string $chi): string
    {
        $predefiniti = ['accesso' => 'https://accounts.google.com', 'token' => 'https://oauth2.googleapis.com', 'api' => 'https://www.googleapis.com'];
        return rtrim(Config::testo("drive.$chi", $predefiniti[$chi]), '/');
    }

    /** L'access token valido, rinnovato con il refresh token quando scade. */
    private static function token(bool $rinnova = false): string
    {
        $imp = self::impostazioni();
        if (!$rinnova && ($imp['access_token_cifrato'] ?? null) !== null && Db::valore('SELECT access_scade_il > NOW() FROM drive_impostazioni WHERE id = 1')) {
            return self::decifra($imp['access_token_cifrato']);
        }
        if (($imp['refresh_token_cifrato'] ?? null) === null) {
            throw new AuthEccezione('Drive non è collegato.');
        }
        $r = self::http('POST', self::url('token') . '/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'client_id' => $imp['client_id'], 'client_secret' => self::decifra($imp['client_secret_cifrato']),
            'refresh_token' => self::decifra($imp['refresh_token_cifrato']), 'grant_type' => 'refresh_token',
        ]));
        if ($r['stato'] !== 200 || !is_string($r['json']['access_token'] ?? null)) {
            // invalid_grant: permesso tolto dall'account, o app Google rimasta «in prova» (scade dopo 7 giorni).
            throw new AuthEccezione('Google ha rifiutato il rinnovo del permesso (' . self::erroreGoogle($r) . '): collega di nuovo Drive da Configurazione.');
        }
        Db::esegui('UPDATE drive_impostazioni SET access_token_cifrato = ?, access_scade_il = NOW() + INTERVAL ? SECOND WHERE id = 1',
            [self::cifra($r['json']['access_token']), max(60, (int) ($r['json']['expires_in'] ?? 3600) - 60)]);
        return $r['json']['access_token'];
    }

    /** @return array{stato:int,testa:array<string,string>,corpo:string,json:mixed} */
    private static function api(string $metodo, string $percorso, array $query = [], array|object|null $json = null, array $testa = []): array
    {
        $url = self::url('api') . $percorso . ($query !== [] ? '?' . http_build_query($query) : '');
        $corpo = $json === null ? null : json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($testa === [] && $corpo !== null) {
            $testa = ['Content-Type: application/json; charset=UTF-8'];
        }
        $r = self::http($metodo, $url, [...$testa, 'Authorization: Bearer ' . self::token()], $corpo);
        if ($r['stato'] === 401) {
            $r = self::http($metodo, $url, [...$testa, 'Authorization: Bearer ' . self::token(true)], $corpo);
        }
        return $r;
    }

    /** @return array{stato:int,testa:array<string,string>,corpo:string,json:mixed} */
    private static function http(string $metodo, string $url, array $testa, ?string $corpo = null): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Per Drive serve l\'estensione curl di PHP: chiedila all\'hosting.');
        }
        $h = curl_init($url);
        $opzioni = [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
                    CURLOPT_HTTPHEADER => [...$testa, 'Expect:'], CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 300,
                    CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'GIC-PHP/' . GIC_VERSIONE];
        if ($corpo !== null) {
            $opzioni[CURLOPT_POSTFIELDS] = $corpo;
        }
        if (Config::testo('drive.certificati') !== '') {
            $opzioni[CURLOPT_CAINFO] = Config::testo('drive.certificati');
        }
        curl_setopt_array($h, $opzioni);
        $risposta = curl_exec($h);
        if ($risposta === false) {
            $err = curl_error($h);
            curl_close($h);
            throw new RuntimeException('Google non risponde (' . $err . ').');
        }
        $stato = (int) curl_getinfo($h, CURLINFO_RESPONSE_CODE);
        $lunga = (int) curl_getinfo($h, CURLINFO_HEADER_SIZE);
        curl_close($h);
        $intestazioni = [];
        foreach (preg_split('/\r?\n/', substr((string) $risposta, 0, $lunga)) as $riga) {
            if (str_contains($riga, ':')) {
                [$k, $v] = explode(':', $riga, 2);
                $intestazioni[strtolower(trim($k))] = trim($v);
            }
        }
        $testo = substr((string) $risposta, $lunga);
        return ['stato' => $stato, 'testa' => $intestazioni, 'corpo' => $testo, 'json' => json_decode($testo, true)];
    }

    private static function erroreGoogle(array $r): string
    {
        $j = $r['json'];
        $msg = is_array($j) ? ($j['error']['message'] ?? $j['error_description'] ?? (is_string($j['error'] ?? null) ? $j['error'] : null)) : null;
        return 'HTTP ' . $r['stato'] . (is_string($msg) && $msg !== '' ? ' — ' . mb_substr($msg, 0, 200) : '');
    }

    // ------------------------------------------------------------ cifratura

    /** Come la password SMTP: AES-256-GCM con una chiave tratta dal segreto di config.php. */
    private static function chiave(): string
    {
        return hash('sha256', 'gic-drive|' . Config::testo('sicurezza.segreto', 'gic'), true);
    }

    private static function cifra(string $chiaro): string
    {
        $iv = random_bytes(12);
        $cifrato = openssl_encrypt($chiaro, 'aes-256-gcm', self::chiave(), OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $cifrato);
    }

    private static function decifra(?string $dato): string
    {
        $b = base64_decode((string) $dato, true);
        $chiaro = $b === false || strlen($b) < 29 ? false
            : openssl_decrypt(substr($b, 28), 'aes-256-gcm', self::chiave(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
        if ($chiaro === false) {
            throw new AuthEccezione('Le credenziali di Drive non si leggono più (è cambiato il segreto in config.php?): scrivile di nuovo e ricollega.');
        }
        return $chiaro;
    }
}

/** Su Drive manca qualcosa che GIC aveva creato: un file o una cartella. */
final class DriveSparito extends RuntimeException
{
    public function __construct(public readonly string $cosa, string $messaggio)
    {
        parent::__construct($messaggio);
    }
}
