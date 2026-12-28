<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Posta.php
 *  Descrizione ..: Invio delle email: impostazioni, password cifrata, un
 *                  client SMTP minimo (STARTTLS o SSL, AUTH LOGIN) o la
 *                  funzione mail() dell'hosting, registro degli invii.
 *                  Messaggi di solo testo in UTF-8. Modulo nuovo.
 *
 *                  Regole:
 *                    R-MAIL-1  la password SMTP si salva cifrata con il
 *                              segreto di config.php, non si rimostra nel
 *                              modulo e non entra nelle copie di sicurezza;
 *                    R-MAIL-2  indirizzi controllati e intestazioni senza
 *                              a capo: nessuno può aggiungere destinatari
 *                              attraverso un nome o un oggetto;
 *                    R-MAIL-3  ogni messaggio, riuscito o no, finisce nel
 *                              registro; un destinatario rifiutato non ferma
 *                              gli altri.
 *  Versione .....: 0.38.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.14.0 2026-12-17  D.Candela  Prima stesura.
 *  0.36.0 2026-12-28  D.Candela  Inviti per il calendario.
 *  0.38.0 2026-12-28  D.Candela  Promemoria automatici nel registro.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

final class Posta
{
    public const MODI = ['spento' => 'Nessun invio', 'mail' => 'Posta dell\'hosting (funzione mail di PHP)', 'smtp' => 'Server SMTP'];
    public const SICUREZZE = ['starttls' => 'STARTTLS (di solito porta 587)', 'ssl' => 'SSL/TLS (di solito porta 465)', 'nessuna' => 'Nessuna (solo in rete locale)'];

    /** Secondi di attesa del server SMTP. */
    private const ATTESA = 20;

    /** @var resource|null */
    private $flusso = null;
    private array $imp;

    // ------------------------------------------------------- impostazioni

    /** @return array<string,mixed> senza la password; con «ha_password» */
    public static function impostazioni(): array
    {
        $r = Db::riga('SELECT * FROM email_impostazioni WHERE id = 1') ?? ['modo' => 'spento'];
        $r['ha_password'] = !empty($r['smtp_password_cifrata']);
        unset($r['smtp_password_cifrata']);
        return $r;
    }

    public static function attiva(): bool
    {
        return (Db::valore('SELECT modo FROM email_impostazioni WHERE id = 1') ?? 'spento') !== 'spento';
    }

    /** @throws RegolaEccezione */
    public static function salvaImpostazioni(array $d): void
    {
        Permessi::esigiAdmin();
        $t = static fn(string $k): string => trim(is_string($d[$k] ?? null) ? $d[$k] : '');
        $modo = $t('modo');
        if (!isset(self::MODI[$modo])) {
            throw new RegolaEccezione('Scegli come inviare le email.');
        }
        $mittente = $t('mittente_email');
        $rispondi = $t('rispondi_a');
        foreach (['Il mittente' => $mittente, 'L\'indirizzo per le risposte' => $rispondi] as $cosa => $v) {
            if ($v !== '' && !self::indirizzoValido($v)) {
                throw new RegolaEccezione("$cosa non è un indirizzo email valido.");
            }
        }
        if ($modo !== 'spento' && $mittente === '') {
            throw new RegolaEccezione('Indica l\'indirizzo del mittente.');
        }
        $app = rtrim($t('indirizzo_app'), '/');
        if ($app !== '' && !preg_match('#^https?://[^\s"<>]+$#i', $app)) {
            throw new RegolaEccezione('L\'indirizzo di GIC-PHP comincia con http:// o https://.');
        }
        $host = $t('smtp_host');
        $porta = $t('smtp_porta');
        $sicurezza = $t('smtp_sicurezza');
        if ($host !== '' && !preg_match('/^[A-Za-z0-9.-]{1,255}$/', $host)) {
            throw new RegolaEccezione('Il nome del server SMTP non è valido.');
        }
        if (!ctype_digit($porta) || (int) $porta < 1 || (int) $porta > 65535) {
            throw new RegolaEccezione('La porta SMTP va da 1 a 65535.');
        }
        if (!isset(self::SICUREZZE[$sicurezza])) {
            throw new RegolaEccezione('Scegli la protezione della connessione.');
        }
        if ($modo === 'smtp' && $host === '') {
            throw new RegolaEccezione('Indica il server SMTP.');
        }
        $nome = Campi::testo(self::unaRiga($t('mittente_nome')), 150, 'Nome del mittente');
        $utente = Campi::testo($t('smtp_utente'), 254, 'Utente SMTP');
        $password = is_string($d['smtp_password'] ?? null) ? $d['smtp_password'] : '';
        $sql = 'UPDATE email_impostazioni SET modo = ?, mittente_email = ?, mittente_nome = ?, rispondi_a = ?, indirizzo_app = ?, smtp_host = ?, smtp_porta = ?, smtp_sicurezza = ?, smtp_utente = ?';
        $par = [$modo, $mittente ?: null, $nome, $rispondi ?: null, $app ?: null, $host ?: null, (int) $porta, $sicurezza, $utente];
        if (!empty($d['togli_password'])) {
            $sql .= ', smtp_password_cifrata = NULL';
        } elseif ($password !== '') {
            $sql .= ', smtp_password_cifrata = ?';
            $par[] = self::cifra($password);
        }
        Db::esegui($sql . ' WHERE id = 1', $par);
    }

    /** R-MAIL-1: AES-256-GCM con una chiave tratta dal segreto di config.php. */
    private static function chiave(): string
    {
        return hash('sha256', 'gic-posta|' . Config::testo('sicurezza.segreto', 'gic'), true);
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
        if ($b === false || strlen($b) < 29) {
            return '';
        }
        $chiaro = openssl_decrypt(substr($b, 28), 'aes-256-gcm', self::chiave(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
        if ($chiaro === false) {
            throw new RegolaEccezione('La password SMTP non si legge più (è cambiato il segreto in config.php?): scrivila di nuovo in Configurazione.');
        }
        return $chiaro;
    }

    public static function indirizzoValido(string $a): bool
    {
        return strlen($a) <= 254 && filter_var($a, FILTER_VALIDATE_EMAIL) !== false && !preg_match('/[\r\n<>,;]/', $a);
    }

    private static function unaRiga(string $s): string
    {
        return trim(preg_replace('/[\r\n\t]+/', ' ', $s));
    }

    // ---------------------------------------------------------------- invio

    /**
     * Invia una serie di messaggi, tutti con una connessione, e li scrive nel
     * registro (R-MAIL-3).
     *
     * @param list<array{a:string,nome:?string,oggetto:string,testo:string,id_socio?:?int,id_riunione?:?string,chiave?:string,calendario?:array{metodo:string,ics:string}}> $messaggi
     * @param array{tipo:string,id_riunione?:?string} $registro
     * @return array{inviate:int,errori:list<string>}
     * @throws RegolaEccezione se l'invio è spento o il server non risponde
     */
    public static function invia(array $messaggi, array $registro): array
    {
        $imp = Db::riga('SELECT * FROM email_impostazioni WHERE id = 1');
        if ($imp === null || $imp['modo'] === 'spento') {
            throw new RegolaEccezione('L\'invio delle email è spento: si accende in Configurazione.');
        }
        @set_time_limit(300);
        $posta = new self($imp);
        $esito = ['inviate' => 0, 'errori' => []];
        // I promemoria partono da soli: chi ha aperto la pagina non c'entra.
        $chi = $registro['tipo'] === 'promemoria' ? 'automatico' : (Auth::utente()['email'] ?? null);
        try {
            foreach ($messaggi as $m) {
                $errore = null;
                try {
                    $posta->uno($m);
                    $esito['inviate']++;
                } catch (RegolaEccezione $ex) {
                    $errore = $ex->getMessage();
                    $esito['errori'][] = ($m['nome'] ?? $m['a']) . ': ' . $errore;
                    if ($posta->flusso === null && $imp['modo'] === 'smtp') {
                        // Connessione caduta: i successivi non partirebbero.
                        $posta->connetti();
                    }
                } finally {
                    Db::esegui('INSERT INTO email_invii (id_invio, tipo, id_riunione, id_socio, nome, destinatario, oggetto, esito, errore, inviata_il, inviata_da, chiave)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?)',
                        [Testo::uuid(), $registro['tipo'], $m['id_riunione'] ?? $registro['id_riunione'] ?? null, $m['id_socio'] ?? null, $m['nome'] ?? null, mb_substr($m['a'], 0, 254),
                         mb_substr($m['oggetto'], 0, 255), $errore === null ? 'inviata' : 'errore', $errore === null ? null : mb_substr($errore, 0, 500), $chi, $m['chiave'] ?? null]);
                }
            }
        } finally {
            $posta->chiudi();
        }
        return $esito;
    }

    /** Messaggio di prova all'indirizzo indicato. */
    public static function prova(string $a): array
    {
        Permessi::esigiAdmin();
        if (!self::indirizzoValido($a)) {
            throw new RegolaEccezione('Indica un indirizzo valido per la prova.');
        }
        $nome = (string) (Configurazione::gruppo()['nome_gruppo'] ?? 'GIC-PHP');
        return self::invia([['a' => $a, 'nome' => null, 'oggetto' => "Prova di invio da $nome",
            'testo' => "Questa è una email di prova inviata da GIC-PHP.\nSe la leggi, l'invio delle convocazioni funziona.\n"]], ['tipo' => 'prova']);
    }

    /** @return list<array<string,mixed>> gli ultimi invii */
    public static function registro(int $quanti = 20, ?string $riunione = null): array
    {
        return $riunione === null
            ? Db::righe('SELECT * FROM email_invii ORDER BY inviata_il DESC LIMIT ' . max(1, $quanti))
            : Db::righe('SELECT * FROM email_invii WHERE id_riunione = ? ORDER BY inviata_il DESC, nome', [$riunione]);
    }

    // ------------------------------------------------------ dentro l'invio

    private function __construct(array $imp)
    {
        $this->imp = $imp;
        if ($imp['modo'] === 'smtp') {
            $this->connetti();
        }
    }

    /** @param array{a:string,nome:?string,oggetto:string,testo:string} $m */
    private function uno(array $m): void
    {
        if (!self::indirizzoValido($m['a'])) {
            throw new RegolaEccezione('indirizzo non valido');
        }
        $da = (string) $this->imp['mittente_email'];
        $intestazioni = [
            'Date: ' . date('r'),
            'From: ' . $this->conNome($da, $this->imp['mittente_nome']),
            'To: ' . $this->conNome($m['a'], $m['nome'] ?? null),
            'Subject: ' . $this->codifica(self::unaRiga($m['oggetto'])),
            'Message-ID: <' . Testo::uuid() . '@' . (substr(strrchr($da, '@') ?: '@gic.local', 1)) . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'X-Mailer: GIC-PHP ' . GIC_VERSIONE,
        ];
        if (!empty($this->imp['rispondi_a'])) {
            $intestazioni[] = 'Reply-To: ' . $this->imp['rispondi_a'];
        }
        $base64 = static fn(string $s): string => rtrim(chunk_split(base64_encode(str_replace("\n", "\r\n", str_replace("\r\n", "\n", $s))), 76, "\r\n"));
        $corpo = $base64($m['testo']);
        if (isset($m['calendario'])) {
            // Testo e invito sono due forme dello stesso messaggio: così i programmi di posta riconoscono l'appuntamento.
            $confine = 'gic-' . bin2hex(random_bytes(12));
            $parte = static fn(string $tipo, string $testo): string => "--$confine\r\nContent-Type: $tipo\r\nContent-Transfer-Encoding: base64\r\n\r\n$testo\r\n";
            $corpo = $parte('text/plain; charset=UTF-8', $corpo)
                . $parte('text/calendar; charset=UTF-8; method=' . $m['calendario']['metodo'], $base64($m['calendario']['ics'])) . "--$confine--";
            $intestazioni = array_values(array_filter($intestazioni, static fn(string $h): bool => !str_starts_with($h, 'Content-')));
            $intestazioni[] = "Content-Type: multipart/alternative; boundary=\"$confine\"";
        }
        if ($this->imp['modo'] === 'mail') {
            // mail() vuole destinatario e oggetto a parte.
            $altre = array_values(array_filter($intestazioni, static fn(string $h): bool => !str_starts_with($h, 'To: ') && !str_starts_with($h, 'Subject: ')));
            if (!@mail($m['a'], $this->codifica(self::unaRiga($m['oggetto'])), $corpo, implode("\r\n", $altre))) {
                throw new RegolaEccezione('la posta dell\'hosting ha rifiutato il messaggio');
            }
            return;
        }
        $this->comando('MAIL FROM:<' . $da . '>', [250]);
        try {
            $this->comando('RCPT TO:<' . $m['a'] . '>', [250, 251]);
        } catch (RegolaEccezione $ex) {
            $this->comando('RSET', [250]);
            throw $ex;
        }
        $this->comando('DATA', [354]);
        // Il corpo è in base64 (e i confini cominciano con --): nessuna riga comincia con un punto.
        $this->comando(implode("\r\n", $intestazioni) . "\r\n\r\n" . $corpo . "\r\n.", [250]);
    }

    private function conNome(string $indirizzo, ?string $nome): string
    {
        $nome = self::unaRiga((string) $nome);
        return $nome === '' ? $indirizzo : $this->codifica($nome) . ' <' . $indirizzo . '>';
    }

    /**
     * Testo libero in un'intestazione: se ha caratteri non ASCII o speciali
     * (la virgola di «Rossi, Mario» separerebbe due indirizzi) si codifica
     * per intero in base64 (RFC 2047), a pezzi che non spezzano i caratteri.
     */
    private function codifica(string $s): string
    {
        if (preg_match('/^[A-Za-z0-9 !#$%&\'*+\/=?^_`{|}~-]*$/', $s)) {
            return $s;
        }
        $pezzi = [''];
        foreach (mb_str_split($s, 1, 'UTF-8') as $carattere) {
            if (strlen(end($pezzi) . $carattere) > 45) {
                $pezzi[] = '';
            }
            $pezzi[count($pezzi) - 1] .= $carattere;
        }
        return implode("\r\n ", array_map(static fn(string $p): string => '=?UTF-8?B?' . base64_encode($p) . '?=', $pezzi));
    }

    private function connetti(): void
    {
        $i = $this->imp;
        $sicurezza = $i['smtp_sicurezza'];
        $indirizzo = ($sicurezza === 'ssl' ? 'ssl://' : 'tcp://') . $i['smtp_host'] . ':' . (int) $i['smtp_porta'];
        $contesto = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $flusso = @stream_socket_client($indirizzo, $codice, $messaggio, self::ATTESA, STREAM_CLIENT_CONNECT, $contesto);
        if ($flusso === false) {
            throw new RegolaEccezione("Il server di posta {$i['smtp_host']}:{$i['smtp_porta']} non risponde ($messaggio).");
        }
        stream_set_timeout($flusso, self::ATTESA);
        $this->flusso = $flusso;
        $this->risposta([220]);
        $nome = preg_replace('/[^A-Za-z0-9.-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? '')) ?: 'localhost';
        $this->comando("EHLO $nome", [250]);
        if ($sicurezza === 'starttls') {
            $this->comando('STARTTLS', [220]);
            if (!@stream_socket_enable_crypto($this->flusso, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                $this->chiudi();
                throw new RegolaEccezione('La connessione protetta (STARTTLS) col server di posta non è riuscita: controlla nome del server e porta.');
            }
            $this->comando("EHLO $nome", [250]);
        }
        if (!empty($i['smtp_utente'])) {
            $this->comando('AUTH LOGIN', [334]);
            $this->comando(base64_encode((string) $i['smtp_utente']), [334]);
            try {
                $this->comando(base64_encode(self::decifra($i['smtp_password_cifrata'])), [235], true);
            } catch (RegolaEccezione $ex) {
                $this->chiudi();
                throw new RegolaEccezione('Il server di posta non accetta utente e password: ' . $ex->getMessage());
            }
        }
    }

    /** @param list<int> $attesi */
    private function comando(string $riga, array $attesi, bool $segreto = false): string
    {
        if ($this->flusso === null) {
            throw new RegolaEccezione('connessione col server di posta chiusa');
        }
        if (@fwrite($this->flusso, $riga . "\r\n") === false) {
            $this->chiudi();
            throw new RegolaEccezione('connessione col server di posta interrotta');
        }
        return $this->risposta($attesi, $segreto ? '' : strtok($riga, "\r\n"));
    }

    /** @param list<int> $attesi */
    private function risposta(array $attesi, string $comando = ''): string
    {
        $testo = '';
        while (true) {
            $riga = $this->flusso === null ? false : fgets($this->flusso, 1024);
            if ($riga === false) {
                $this->chiudi();
                throw new RegolaEccezione('il server di posta non risponde' . ($comando !== '' ? " a «" . substr($comando, 0, 30) . "»" : ''));
            }
            $testo .= $riga;
            if (strlen($riga) < 4 || $riga[3] !== '-') {
                break;
            }
        }
        $codice = (int) substr($testo, 0, 3);
        if (!in_array($codice, $attesi, true)) {
            throw new RegolaEccezione('il server ha risposto ' . trim(mb_substr(preg_replace('/\s+/', ' ', $testo), 0, 200)));
        }
        return $testo;
    }

    private function chiudi(): void
    {
        if ($this->flusso !== null) {
            @fwrite($this->flusso, "QUIT\r\n");
            @fclose($this->flusso);
            $this->flusso = null;
        }
    }
}
