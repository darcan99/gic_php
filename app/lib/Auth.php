<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Auth.php
 *  Descrizione ..: Sessione, accesso, uscita, cambio della propria password,
 *                  gettone anti-CSRF e messaggi fra una pagina e l'altra.
 *                  Sostituisce Supabase Auth (decisione D6 di ANALISI.md).
 *
 *                  In sessione si tiene SOLO l'id dell'utente e un'impronta
 *                  della sua password; ruolo e collegamento al socio si
 *                  rileggono dal database a ogni richiesta. Costa una query,
 *                  e compra due cose: un'utenza revocata esce subito, e un
 *                  cambio di ruolo vale dalla richiesta successiva invece che
 *                  dal prossimo accesso.
 *  Versione .....: 0.35.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 *  0.27.0 2026-12-23  D.Candela  I messaggi possono indicare la sezione della pagina in cui mostrarli.
 *  0.35.0 2026-12-23  D.Candela  https riconosciuto anche dietro un proxy.
 * ============================================================================
 */

final class Auth
{
    private const NOME_SESSIONE = 'gic_sessione';
    private const K_UTENTE      = 'gic_id_utente';
    private const K_IMPRONTA    = 'gic_impronta';
    private const K_ULTIMA      = 'gic_ultima_attivita';
    private const K_TOKEN       = 'gic_token';
    private const K_MESSAGGI    = 'gic_messaggi';

    /**
     * Hash fittizio, per spendere in password_verify() lo stesso tempo anche
     * quando l'email non esiste: senza, la durata della risposta direbbe
     * quali email hanno un'utenza. Deve essere un bcrypt VERO (di una
     * stringa casuale buttata): con un hash malformato password_verify()
     * risponde subito, e il risparmio di tempo è proprio la spia da evitare.
     */
    private const HASH_FITTIZIO = '$2y$10$SKqFLXlG9x8Hrejoy8iJie6vp3z0NSQszUn3lwaD7jzHssuPz5dCW';

    /** @var array<string,mixed>|null|false  false = non ancora letto in questa richiesta */
    private static $utente = false;

    // ----------------------------------------------------------------- sessione

    public static function avviaSessione(): void
    {
        if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name(self::NOME_SESSIONE);
        /*
         * SameSite=Lax e non Strict: Strict non manda il cookie quando si
         * arriva da un collegamento su un altro sito (una email, per
         * esempio), e si finirebbe sul login pur avendo una sessione. Contro
         * il CSRF la difesa è il gettone su ogni POST, non il cookie.
         */
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => self::percorsoBase(),
            'secure'   => self::inHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        // Scadenza per inattività: il browser può tenere il cookie per giorni.
        $durata = max(5, Config::intero('sicurezza.durataSessioneMinuti', 120)) * 60;
        $ultima = (int) ($_SESSION[self::K_ULTIMA] ?? 0);
        if ($ultima > 0 && time() - $ultima > $durata && isset($_SESSION[self::K_UTENTE])) {
            self::svuota();
            self::messaggio('avviso', 'Sessione scaduta per inattività: accedi di nuovo.');
        }
        $_SESSION[self::K_ULTIMA] = time();
    }

    // ------------------------------------------------------------------ accesso

    /**
     * Tenta l'accesso. Il messaggio non distingue fra email sconosciuta e
     * password sbagliata: dirlo permetterebbe di scoprire chi ha un'utenza.
     *
     * @return array{ok:bool,messaggio:string}
     */
    public static function login(string $email, string $password): array
    {
        $email = trim($email);
        if ($email === '' || $password === '') {
            return ['ok' => false, 'messaggio' => 'Inserisci email e password.'];
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $minuti = Freno::minutiDiBlocco($email, $ip);
        if ($minuti > 0) {
            return ['ok' => false, 'messaggio' => "Troppi tentativi falliti. Riprova fra {$minuti} minuti."];
        }

        $riga = Db::riga('SELECT id_utente, password_hash FROM utenti WHERE email = ?', [$email]);
        $valida = password_verify($password, $riga['password_hash'] ?? self::HASH_FITTIZIO);

        if ($riga === null || !$valida) {
            Freno::registraFallimento($email, $ip);
            return ['ok' => false, 'messaggio' => 'Email o password non corrette.'];
        }

        Freno::azzera($email);

        $hash = (string) $riga['password_hash'];
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $hash = Password::hash($password);
            Db::esegui('UPDATE utenti SET password_hash = ? WHERE id_utente = ?', [$hash, $riga['id_utente']]);
        }
        Db::esegui('UPDATE utenti SET ultimo_accesso_il = NOW() WHERE id_utente = ?', [$riga['id_utente']]);

        // Id di sessione nuovo: una sessione creata prima dell'accesso non
        // deve diventare autenticata (fissazione della sessione).
        session_regenerate_id(true);
        $_SESSION[self::K_UTENTE]   = (string) $riga['id_utente'];
        $_SESSION[self::K_IMPRONTA] = self::impronta($hash);
        unset($_SESSION[self::K_TOKEN]);
        self::$utente = false;

        return ['ok' => true, 'messaggio' => ''];
    }

    /** Esce e apre una sessione nuova e vuota, che porta il messaggio di saluto. */
    public static function logout(): void
    {
        self::svuota();
        session_regenerate_id(true);
    }

    /**
     * Cambia la password dell'utente collegato.
     *
     * Se il cambio è facoltativo serve la password attuale: chi trovasse un
     * computer lasciato aperto non deve poter prendersi l'utenza. Se è
     * obbligatorio (password temporanea appena usata per entrare) non la si
     * richiede, perché l'utente l'ha appena digitata.
     *
     * @throws RegolaEccezione
     */
    public static function cambiaPassword(string $attuale, string $nuova, string $conferma): void
    {
        $utente = self::utente();
        if ($utente === null) {
            throw new AuthEccezione('Accesso richiesto.');
        }
        $hash = (string) Db::valore('SELECT password_hash FROM utenti WHERE id_utente = ?', [$utente['id_utente']]);

        if (!$utente['deve_cambiare_password'] && !password_verify($attuale, $hash)) {
            throw new RegolaEccezione('La password attuale non è corretta.');
        }
        Password::verificaNuova($nuova, $conferma);
        if (password_verify($nuova, $hash)) {
            throw new RegolaEccezione('La nuova password deve essere diversa da quella attuale.');
        }

        $nuovoHash = Password::hash($nuova);
        Db::esegui(
            'UPDATE utenti SET password_hash = ?, deve_cambiare_password = 0 WHERE id_utente = ?',
            [$nuovoHash, $utente['id_utente']]
        );
        // Le altre sessioni aperte con la password vecchia decadono (vedi
        // utente()); questa resta valida con l'impronta nuova.
        session_regenerate_id(true);
        $_SESSION[self::K_IMPRONTA] = self::impronta($nuovoHash);
        self::$utente = false;
    }

    // ------------------------------------------------------------ chi è collegato

    /**
     * L'utente collegato, riletto dal database una volta per richiesta.
     *
     * Torna null, e chiude la sessione, se l'utenza è stata revocata o se la
     * password è cambiata altrove: una password reimpostata dall'admin deve
     * buttare fuori chi stava usando quella vecchia.
     *
     * @return array{id_utente:string,email:string,ruolo:string,id_socio:?int,deve_cambiare_password:bool,label_socio:?string}|null
     */
    public static function utente(): ?array
    {
        if (self::$utente !== false) {
            return self::$utente;
        }
        self::$utente = null;

        $id = $_SESSION[self::K_UTENTE] ?? null;
        if (!is_string($id) || $id === '') {
            return null;
        }
        $r = Db::riga(
            'SELECT u.id_utente, u.email, u.ruolo, u.id_socio, u.deve_cambiare_password,
                    u.password_hash, s.label_socio
               FROM utenti u LEFT JOIN soci s ON s.id_socio = u.id_socio
              WHERE u.id_utente = ?',
            [$id]
        );
        if ($r === null || !hash_equals((string) ($_SESSION[self::K_IMPRONTA] ?? ''), self::impronta((string) $r['password_hash']))) {
            self::svuota();
            self::messaggio('avviso', 'La sessione non è più valida: accedi di nuovo.');
            return null;
        }
        unset($r['password_hash']);
        $r['id_socio'] = $r['id_socio'] === null ? null : (int) $r['id_socio'];
        $r['deve_cambiare_password'] = (bool) $r['deve_cambiare_password'];
        self::$utente = $r;
        return $r;
    }

    public static function autenticato(): bool
    {
        return self::utente() !== null;
    }

    // --------------------------------------------------------------------- CSRF

    public static function token(): string
    {
        if (empty($_SESSION[self::K_TOKEN]) || !is_string($_SESSION[self::K_TOKEN])) {
            $_SESSION[self::K_TOKEN] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::K_TOKEN];
    }

    /** Campo nascosto da mettere in ogni modulo POST. */
    public static function campoToken(): string
    {
        return '<input type="hidden" name="_token" value="' . Testo::esc(self::token()) . '">';
    }

    /** @throws AuthEccezione */
    public static function esigiToken(): void
    {
        $atteso = (string) ($_SESSION[self::K_TOKEN] ?? '');
        $ricevuto = isset($_POST['_token']) && is_string($_POST['_token']) ? $_POST['_token'] : '';
        if ($atteso === '' || !hash_equals($atteso, $ricevuto)) {
            throw new AuthEccezione('Richiesta non valida o scaduta: ricarica la pagina e riprova.');
        }
    }

    // ----------------------------------------------------------------- messaggi

    /**
     * @param string $tipo successo | avviso | errore | info
     * @param string $dove la sezione che lo mostra (es. «materiale»); se la pagina non ce l'ha, o vuoto, in cima
     */
    public static function messaggio(string $tipo, string $testo, string $dove = ''): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::K_MESSAGGI][] = ['tipo' => $tipo, 'testo' => $testo, 'dove' => $dove];
        }
    }

    /**
     * Li toglie dalla coda. Con $dove solo quelli di quella sezione: la pagina
     * si compone prima della cornice, che poi mostra in cima tutti gli altri.
     *
     * @return array<int,array{tipo:string,testo:string}>
     */
    public static function messaggi(?string $dove = null): array
    {
        $m = $_SESSION[self::K_MESSAGGI] ?? [];
        $m = is_array($m) ? $m : [];
        $miei = $dove === null ? $m : array_filter($m, static fn(array $x): bool => ($x['dove'] ?? '') === $dove);
        $resto = array_values(array_diff_key($m, $miei));
        if ($resto === []) {
            unset($_SESSION[self::K_MESSAGGI]);
        } else {
            $_SESSION[self::K_MESSAGGI] = $resto;
        }
        return array_values($miei);
    }

    // ------------------------------------------------------------------ interni

    /**
     * Impronta della password per la sessione. Non è l'hash: è un suo HMAC,
     * così nemmeno chi leggesse i file di sessione sul server troverebbe
     * l'hash da attaccare.
     */
    private static function impronta(string $hash): string
    {
        return hash_hmac('sha256', $hash, Config::testo('sicurezza.segreto', 'gic'));
    }

    /** Toglie l'utente dalla sessione senza chiuderla, così i messaggi sopravvivono. */
    private static function svuota(): void
    {
        $messaggi = $_SESSION[self::K_MESSAGGI] ?? [];
        $_SESSION = [self::K_MESSAGGI => $messaggi, self::K_ULTIMA => time()];
        self::$utente = null;
    }

    /** Anche dietro il proxy dell'hosting, che parla in http con PHP. Un'intestazione falsa danneggia solo chi la manda. */
    public static function inHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        return (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    /**
     * Cartella dell'applicativo, per limitare il cookie a quella. Su Windows
     * dirname('/index.php') vale '\': senza normalizzare il RISULTATO il
     * percorso diventerebbe '\/', il browser scarterebbe il cookie e ogni
     * POST fallirebbe il controllo del gettone (trappola già pagata in
     * CATAGEO).
     */
    private static function percorsoBase(): string
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
        $base = rtrim(str_replace('\\', '/', dirname($script)), '/');
        return $base === '' ? '/' : $base . '/';
    }
}
