<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Pacchetto.php
 *  Descrizione ..: Il backup completo in un file unico (R-PAC-1…7), sul
 *                  modello di Akeeba Backup: un archivio ZIP con dentro
 *
 *                    gic-pacchetto.json  la descrizione, mai cifrata
 *                    config.json         config.php senza il database
 *                                        (c'è il segreto: con lui si
 *                                        decifrano SMTP e Drive)
 *                    database/<t>.json   ogni tabella, password comprese
 *                    dati/…              archivio, loghi, foto
 *                    codice/…            l'applicativo, per ripristina.php
 *
 *                  Con una parola d'ordine tutto tranne la descrizione è
 *                  cifrato in AES-256 (lo apre anche 7-Zip). Il ripristino
 *                  da Configurazione rimette dati e file; ripristina.php,
 *                  su un server nuovo, anche il codice.
 *
 *                  A differenza della copia di sicurezza JSON (Backup.php)
 *                  qui le password ci sono: il ripristino deve essere
 *                  identico. Il pacchetto va custodito come un dato
 *                  sensibile.
 *  Versione .....: 0.35.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.22.0 2026-12-17  D.Candela  Prima stesura.
 *  0.35.0 2026-12-23  D.Candela  Fuori dal pacchetto il file del controllo del server.
 * ============================================================================
 */

final class Pacchetto
{
    public const FORMATO = 'gic-php-pacchetto';
    public const DESCRIZIONE = 'gic-pacchetto.json';
    public const PAROLA_MINIMA = 10;
    /** Non entrano: le copie JSON (ingombranti, e restano quelle del sito) e il registro dei tentativi di accesso. */
    private const ESCLUSE = ['backup_dati', 'tentativi_accesso'];
    /** Sottocartelle di dati/ che non entrano: file di passaggio. */
    private const DATI_ESCLUSI = ['importazioni', 'pacchetti', 'controllo'];
    private const RIGHE_PER_INSERT = 200;

    // ------------------------------------------------------------ creazione

    /**
     * R-PAC-1/2: crea il pacchetto in un file temporaneo e ne restituisce il percorso.
     * Parola vuota = non cifrato.
     */
    public static function crea(string $parola = '', string $conferma = ''): string
    {
        Permessi::esigiAdmin();
        if ($parola !== '' || $conferma !== '') {
            if (mb_strlen($parola) < self::PAROLA_MINIMA) {
                throw new RegolaEccezione('La parola d\'ordine deve avere almeno ' . self::PAROLA_MINIMA . ' caratteri, oppure lasciala vuota per un pacchetto non cifrato.');
            }
            if ($parola !== $conferma) {
                throw new RegolaEccezione('Le due parole d\'ordine non coincidono.');
            }
        }
        if (!class_exists('ZipArchive')) {
            throw new RegolaEccezione('Su questo server PHP non ha l\'estensione zip: il pacchetto non si può creare.');
        }
        @set_time_limit(0);
        $percorso = (string) tempnam(sys_get_temp_dir(), 'gic-pac');
        $lavoro = $percorso . '-db';
        mkdir($lavoro);
        $zip = new ZipArchive();
        if ($zip->open($percorso, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossibile creare il pacchetto.');
        }
        try {
            $cifra = static function (string $nome) use ($zip, $parola): void {
                if ($parola !== '' && !$zip->setEncryptionName($nome, ZipArchive::EM_AES_256, $parola)) {
                    throw new RuntimeException("Impossibile cifrare $nome.");
                }
            };
            // Il database, una tabella per file.
            $conteggi = [];
            $pdo = Db::pdo();
            foreach (self::tabelle($pdo) as $t) {
                if (in_array($t, self::ESCLUSE, true)) {
                    continue;
                }
                $st = $pdo->query("SELECT * FROM `$t`");
                $colonne = [];
                for ($i = 0; $i < $st->columnCount(); $i++) {
                    $colonne[] = (string) $st->getColumnMeta($i)['name'];
                }
                $f = fopen("$lavoro/$t.json", 'wb');
                fwrite($f, '{"colonne":' . json_encode($colonne) . ',"righe":[');
                $n = 0;
                while (($r = $st->fetch(PDO::FETCH_NUM)) !== false) {
                    fwrite($f, ($n++ > 0 ? ",\n" : "\n") . json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                }
                fwrite($f, "]}\n");
                fclose($f);
                $zip->addFile("$lavoro/$t.json", "database/$t.json");
                $cifra("database/$t.json");
                $conteggi[$t] = $n;
            }
            // La configurazione, senza il database (sul server nuovo sarà un altro).
            $config = is_file(GIC_CONFIG) ? (require GIC_CONFIG) : [];
            unset($config['db']);
            $zip->addFromString('config.json', json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $cifra('config.json');
            // I file: dati/ e l'applicativo.
            $file = $byte = 0;
            foreach (self::fileDi(GIC_ROOT . '/dati', self::DATI_ESCLUSI) as $rel => $assoluto) {
                $zip->addFile($assoluto, "dati/$rel");
                $cifra("dati/$rel");
                $file++;
                $byte += (int) filesize($assoluto);
            }
            foreach (self::fileDelCodice() as $rel => $assoluto) {
                $zip->addFile($assoluto, "codice/$rel");
                $cifra("codice/$rel");
            }
            $zip->addFromString(self::DESCRIZIONE, json_encode([
                'formato' => self::FORMATO,
                'versione_formato' => 1,
                'versione_app' => GIC_VERSIONE,
                'creato_il' => date(DATE_ATOM),
                'gruppo' => (string) (Configurazione::gruppo()['nome_gruppo'] ?? ''),
                'cifrato' => $parola !== '',
                'tabelle' => $conteggi,
                'file' => $file,
                'byte_file' => $byte,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if (!$zip->close()) {
                throw new RuntimeException('Impossibile completare il pacchetto: ' . $zip->getStatusString());
            }
        } catch (Throwable $ex) {
            @$zip->close();
            @unlink($percorso);
            throw $ex;
        } finally {
            foreach (glob("$lavoro/*") ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($lavoro);
        }
        return $percorso;
    }

    /** Il nome con cui scaricarlo: gic-<gruppo>-<data>.zip */
    public static function nomeFile(): string
    {
        $nome = (string) (Configurazione::gruppo()['nome_gruppo'] ?? '');
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome) : $nome;
        $sigla = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
        return 'gic-' . ($sigla !== '' ? $sigla : 'gestionale') . '-' . date('Y-m-d_Hi') . '.zip';
    }

    // ------------------------------------------------------------ lettura

    /**
     * R-PAC-3: apre un pacchetto e controlla che sia di GIC, leggibile con la parola data e
     * non più nuovo dell'applicativo che lo riceve. Restituisce la descrizione e la configurazione.
     *
     * @return array{zip:ZipArchive, descrizione:array<string,mixed>, config:array<string,mixed>}
     */
    public static function apri(string $percorso, string $parola, string $versioneApp): array
    {
        $zip = new ZipArchive();
        if (!class_exists('ZipArchive') || $zip->open($percorso, ZipArchive::RDONLY) !== true) {
            throw new RegolaEccezione('Il file non è un archivio ZIP leggibile.');
        }
        $d = json_decode((string) $zip->getFromName(self::DESCRIZIONE), true);
        if (!is_array($d) || ($d['formato'] ?? '') !== self::FORMATO) {
            $zip->close();
            throw new RegolaEccezione('Questo ZIP non è un pacchetto di GIC-PHP (manca ' . self::DESCRIZIONE . ').');
        }
        if (version_compare((string) ($d['versione_app'] ?? '0'), $versioneApp, '>')) {
            $zip->close();
            throw new RegolaEccezione('Il pacchetto viene dalla versione ' . $d['versione_app'] . " di GIC-PHP, più nuova di questa ($versioneApp): aggiorna prima l'applicativo.");
        }
        if (!empty($d['cifrato'])) {
            if ($parola === '') {
                $zip->close();
                throw new RegolaEccezione('Il pacchetto è cifrato: scrivi la parola d\'ordine.');
            }
            $zip->setPassword($parola);
        }
        $config = $zip->getFromName('config.json');
        $config = $config === false ? null : json_decode($config, true);
        if (!is_array($config)) {
            $zip->close();
            throw new RegolaEccezione(!empty($d['cifrato']) ? 'Parola d\'ordine sbagliata.' : 'Il pacchetto è rovinato: config.json non si legge.');
        }
        return ['zip' => $zip, 'descrizione' => $d, 'config' => $config];
    }

    // ------------------------------------------------------------ ripristino

    /**
     * R-PAC-4: ripristino da Configurazione, sul sito che c'è. Rimette tabelle e dati/ come
     * nel pacchetto; il codice resta questo. Prima salva una copia JSON dei dati di adesso.
     *
     * @return array<string,mixed> la descrizione del pacchetto
     */
    public static function ripristina(string $percorso, string $parola): array
    {
        Permessi::esigiAdmin();
        @set_time_limit(0);
        ['zip' => $zip, 'descrizione' => $d, 'config' => $config] = self::apri($percorso, $parola, GIC_VERSIONE);
        $pdo = Db::pdo();
        if ((int) $pdo->query("SELECT GET_LOCK('gic_ripristino', 0)")->fetchColumn() !== 1) {
            $zip->close();
            throw new RegolaEccezione('Un altro ripristino è in corso.');
        }
        $nuova = GIC_ROOT . '/dati-ripristino-' . bin2hex(random_bytes(4));
        $vecchia = GIC_ROOT . '/dati-precedenti-' . bin2hex(random_bytes(4));
        try {
            // Prima i file in una cartella a parte: se il pacchetto è rovinato, niente è stato toccato.
            self::estrai($zip, 'dati/', $nuova);
            Backup::crea();
            self::caricaDatabase($pdo, $zip);
            // Poi lo scambio delle cartelle di dati/.
            $dati = GIC_ROOT . '/dati';
            if (!is_dir($dati)) {
                mkdir($dati, 0775, true);
            }
            mkdir($vecchia, 0775);
            foreach (scandir($dati) ?: [] as $voce) {
                if ($voce !== '.' && $voce !== '..' && $voce !== '.htaccess' && !in_array($voce, self::DATI_ESCLUSI, true)) {
                    rename("$dati/$voce", "$vecchia/$voce");
                }
            }
            foreach (scandir($nuova) ?: [] as $voce) {
                if ($voce !== '.' && $voce !== '..' && !in_array($voce, self::DATI_ESCLUSI, true) && !file_exists("$dati/$voce")) {
                    rename("$nuova/$voce", "$dati/$voce");
                }
            }
            // Il segreto del pacchetto: senza, le password di SMTP e Drive non si decifrano.
            $segreto = $config['sicurezza']['segreto'] ?? null;
            if (is_string($segreto) && $segreto !== '' && $segreto !== Config::testo('sicurezza.segreto') && is_file(GIC_CONFIG)) {
                $attuale = require GIC_CONFIG;
                $attuale['sicurezza']['segreto'] = $segreto;
                Config::scrivi(GIC_CONFIG, $attuale);
                Config::carica(GIC_CONFIG);
            }
        } finally {
            $zip->close();
            self::rimuovi($nuova);
            self::rimuovi($vecchia);
            $pdo->query("SELECT RELEASE_LOCK('gic_ripristino')")->fetchAll();
        }
        if (Drive::collegato()) {
            Drive::riallineaTutto();
        }
        return $d;
    }

    /**
     * R-PAC-5: svuota le tabelle e le riempie con quelle del pacchetto, in una transazione.
     * Le tabelle che il pacchetto non ha (venute con versioni successive) restano vuote; delle
     * colonne si caricano quelle che esistono in entrambi. Lo usa anche ripristina.php.
     */
    public static function caricaDatabase(PDO $pdo, ZipArchive $zip): void
    {
        $nelPacchetto = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (preg_match('~^database/([a-z0-9_]+)\.json$~', (string) $zip->getNameIndex($i), $m)) {
                $nelPacchetto[$m[1]] = true;
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $pdo->beginTransaction();
        try {
            foreach (self::tabelle($pdo) as $t) {
                if (in_array($t, self::ESCLUSE, true)) {
                    continue;
                }
                $pdo->exec("DELETE FROM `$t`");
                if (!isset($nelPacchetto[$t])) {
                    continue;
                }
                $j = json_decode((string) $zip->getFromName("database/$t.json"), true);
                if (!is_array($j) || !is_array($j['colonne'] ?? null) || !is_array($j['righe'] ?? null)) {
                    throw new RegolaEccezione("Il pacchetto è rovinato: la tabella $t non si legge.");
                }
                $esistenti = array_column($pdo->query("SELECT column_name AS c FROM information_schema.columns
                    WHERE table_schema = DATABASE() AND table_name = '$t' AND extra NOT LIKE '%GENERATED%'")->fetchAll(PDO::FETCH_ASSOC), 'c');
                // Le colonne calcolate (label_socio…) le rifà il database.
                $tieni = array_values(array_intersect($j['colonne'], $esistenti));
                $posizioni = array_map(static fn(string $c): int => (int) array_search($c, $j['colonne'], true), $tieni);
                if ($tieni === []) {
                    continue;
                }
                $elenco = implode(', ', array_map(static fn(string $c): string => "`$c`", $tieni));
                $segnaposto = '(' . implode(', ', array_fill(0, count($tieni), '?')) . ')';
                foreach (array_chunk($j['righe'], self::RIGHE_PER_INSERT) as $blocco) {
                    $valori = [];
                    foreach ($blocco as $r) {
                        foreach ($posizioni as $p) {
                            $valori[] = $r[$p] ?? null;
                        }
                    }
                    $pdo->prepare("INSERT INTO `$t` ($elenco) VALUES " . implode(', ', array_fill(0, count($blocco), $segnaposto)))->execute($valori);
                }
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex instanceof PDOException ? new RegolaEccezione('Il database non ha accettato i dati del pacchetto: niente è cambiato. (' . ($ex->errorInfo[2] ?? $ex->getMessage()) . ')') : $ex;
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * R-PAC-6: estrae le voci che cominciano con $prefisso dentro $destinazione, togliendo il
     * prefisso. Rifiuta percorsi che escono dalla cartella. Lo usa anche ripristina.php.
     *
     * @param list<string> $salta percorsi (dopo il prefisso) da non estrarre
     */
    public static function estrai(ZipArchive $zip, string $prefisso, string $destinazione, array $salta = []): int
    {
        $n = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nome = (string) $zip->getNameIndex($i);
            if (!str_starts_with($nome, $prefisso) || str_ends_with($nome, '/')) {
                continue;
            }
            $rel = substr($nome, strlen($prefisso));
            if ($rel === '' || in_array($rel, $salta, true)) {
                continue;
            }
            if (str_contains($rel, '\\') || preg_match('~(^|/)\.\.?(/|$)~', $rel) || str_starts_with($rel, '/') || str_contains($rel, ':')) {
                throw new RegolaEccezione("Il pacchetto contiene un percorso non valido: $nome");
            }
            $contenuto = $zip->getFromIndex($i);
            if ($contenuto === false) {
                throw new RegolaEccezione("Il pacchetto è rovinato: $nome non si legge.");
            }
            $dove = "$destinazione/$rel";
            if (!is_dir(dirname($dove)) && !mkdir(dirname($dove), 0775, true) && !is_dir(dirname($dove))) {
                throw new RuntimeException('Impossibile creare la cartella ' . dirname($dove));
            }
            if (file_put_contents($dove, $contenuto) === false) {
                throw new RuntimeException("Impossibile scrivere $dove");
            }
            $n++;
        }
        return $n;
    }

    // ------------------------------------------------------------ sul server

    /** Il pacchetto più grande che si può caricare dal browser, in byte (0 = non si sa). */
    public static function maxCaricamento(): int
    {
        $ini = static function (string $k): int {
            $v = trim((string) ini_get($k));
            $n = (int) $v;
            return match (strtolower(substr($v, -1))) { "g" => $n << 30, "m" => $n << 20, "k" => $n << 10, default => $n };
        };
        $limiti = array_filter([$ini("upload_max_filesize"), $ini("post_max_size")], static fn(int $n): bool => $n > 0);
        return $limiti === [] ? 0 : min($limiti);
    }

    /**
     * R-PAC-7: i pacchetti messi in dati/pacchetti/ (per esempio via FTP, quando sono troppo
     * grossi per il caricamento dal browser).
     *
     * @return list<array{nome:string, byte:int, quando:int}>
     */
    public static function sulServer(): array
    {
        $elenco = [];
        foreach (glob(Configurazione::cartellaDati("pacchetti") . "/*.zip") ?: [] as $f) {
            $elenco[] = ["nome" => basename($f), "byte" => (int) filesize($f), "quando" => (int) filemtime($f)];
        }
        usort($elenco, static fn(array $a, array $b): int => $b["quando"] <=> $a["quando"]);
        return $elenco;
    }

    /** Il percorso di un pacchetto in dati/pacchetti/, solo se esiste e ha un nome sano. */
    public static function percorsoSulServer(string $nome): string
    {
        $p = Configurazione::cartellaDati("pacchetti") . "/" . $nome;
        if (!preg_match("/^[A-Za-z0-9._-]+\.zip$/", $nome) || !is_file($p)) {
            throw new RegolaEccezione("Pacchetto non trovato sul server.");
        }
        return $p;
    }

    // ------------------------------------------------------------ appoggi
    /** @return list<string> */
    private static function tabelle(PDO $pdo): array
    {
        $t = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
        return array_values(array_filter(array_map('strval', $t), static fn(string $x): bool => (bool) preg_match('/^[a-z0-9_]+$/', $x)));
    }

    /**
     * I file di una cartella, percorso relativo → assoluto.
     *
     * @param list<string> $escluse sottocartelle di primo livello da saltare
     * @return array<string,string>
     */
    private static function fileDi(string $cartella, array $escluse = []): array
    {
        $file = [];
        if (!is_dir($cartella)) {
            return $file;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cartella, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($cartella) + 1));
            if (in_array(explode('/', $rel)[0], $escluse, true)) {
                continue;
            }
            $file[$rel] = $f->getPathname();
        }
        ksort($file);
        return $file;
    }

    /** @return array<string,string> l'applicativo, senza dati, configurazione, git e cartelle di passaggio */
    private static function fileDelCodice(): array
    {
        $file = [];
        foreach (self::fileDi(GIC_ROOT) as $rel => $assoluto) {
            $primo = explode('/', $rel)[0];
            if (in_array($primo, ['dati', '.git'], true) || preg_match('/^(dati-|config\.php($|\.(?!dist$)))/', $primo)
                || ($primo === $rel && str_ends_with(strtolower($rel), '.zip'))) {
                continue;
            }
            $file[$rel] = $assoluto;
        }
        return $file;
    }

    private static function rimuovi(string $cartella): void
    {
        if (!is_dir($cartella)) {
            return;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cartella, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($cartella);
    }
}
