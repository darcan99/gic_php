<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Archivio.php
 *  Descrizione ..: Archivio documenti in locale (R-ARCH-1…6). I file stanno
 *                  in dati/archivio/<cartella>/<anno>/<titolo>-<codice>.<est>:
 *                  chi apre la cartella sul server li trova già in ordine,
 *                  senza il programma. Il database tiene cartelle e schede.
 *  Versione .....: 0.21.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.19.0 2026-12-17  D.Candela  Prima stesura.
 *  0.20.0 2026-12-17  D.Candela  Documenti collegati a corsi e allievi della scuola: li caricano e li vedono anche direttori e istruttori.
 *  0.21.0 2026-12-17  D.Candela  Ogni documento caricato, cambiato o eliminato va in coda per lo specchio su Google Drive.
 * ============================================================================
 */

final class Archivio
{
    /** Tetto proprio; vale il più basso tra questo e i limiti di PHP. */
    public const MAX_BYTE = 50 * 1024 * 1024;

    public const VISIBILITA = ['soci' => 'Tutti i soci', 'admin' => 'Solo gli amministratori'];

    public const RIFERIMENTI = ['socio' => 'Socio', 'articolo' => 'Articolo di magazzino', 'riunione' => 'Riunione', 'corso' => 'Corso', 'allievo' => 'Allievo'];

    /**
     * R-ARCH-3: estensioni ammesse e tipo con cui il file si serve. Il tipo
     * viene da qui, non dal contenuto: un file non decide da sé come il
     * browser lo apre. In linea solo PDF e immagini, il resto si scarica.
     */
    public const ESTENSIONI = [
        'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif',
        'txt' => 'text/plain', 'csv' => 'text/csv', 'rtf' => 'application/rtf',
        'odt' => 'application/vnd.oasis.opendocument.text', 'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'odp' => 'application/vnd.oasis.opendocument.presentation', 'odg' => 'application/vnd.oasis.opendocument.graphics',
        'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'zip' => 'application/zip', '7z' => 'application/x-7z-compressed',
        'dxf' => 'application/dxf', 'kml' => 'application/vnd.google-earth.kml+xml', 'kmz' => 'application/vnd.google-earth.kmz',
        'gpx' => 'application/gpx+xml', 'th' => 'text/plain', 'th2' => 'text/plain', 'svx' => 'text/plain', 'tro' => 'text/plain',
        'dat' => 'text/plain', 'top' => 'application/octet-stream',
    ];
    private const IN_LINEA = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif'];

    // ------------------------------------------------------------ cartelle

    /** Le cartelle, con quanti documenti vede chi guarda. @return list<array<string,mixed>> */
    public static function cartelle(): array
    {
        [$dove, $par] = self::visibili('d');
        return Db::righe("SELECT c.*, (SELECT COUNT(*) FROM documenti d WHERE d.id_cartella = c.id_cartella AND $dove) AS n_documenti
                            FROM archivio_cartelle c ORDER BY c.posizione, c.nome", $par);
    }

    public static function cartella(int $id): ?array
    {
        return Db::riga('SELECT * FROM archivio_cartelle WHERE id_cartella = ?', [$id]);
    }

    /**
     * R-ARCH-1: il codice è il nome della cartella su disco (minuscole,
     * cifre e trattini) e non cambia più: si cambia il nome, i file restano
     * dove sono.
     */
    public static function salvaCartella(?int $id, string $codice, string $nome, bool $riservata, int $posizione = 0): int
    {
        Permessi::esigiAdmin();
        $nome = trim($nome);
        if ($nome === '' || mb_strlen($nome) > 80) {
            throw new RegolaEccezione('Il nome della cartella è obbligatorio (al massimo 80 caratteri).');
        }
        if ($id !== null) {
            if (self::cartella($id) === null) {
                throw new RegolaEccezione('Cartella non trovata.');
            }
            Db::esegui('UPDATE archivio_cartelle SET nome = ?, riservata = ?, posizione = ? WHERE id_cartella = ?', [$nome, (int) $riservata, $posizione, $id]);
            return $id;
        }
        $codice = trim($codice) !== '' ? trim($codice) : self::slug($nome, 30);
        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $codice) || strlen($codice) > 30) {
            throw new RegolaEccezione('Il codice della cartella usa solo lettere minuscole, cifre e trattini (al massimo 30).');
        }
        if (Db::valore('SELECT 1 FROM archivio_cartelle WHERE codice = ?', [$codice]) !== null) {
            throw new RegolaEccezione("Esiste già una cartella con il codice «{$codice}».");
        }
        if ($posizione === 0) {
            $posizione = (int) Db::valore('SELECT COALESCE(MAX(posizione), 0) + 1 FROM archivio_cartelle');
        }
        Db::esegui('INSERT INTO archivio_cartelle (codice, nome, posizione, riservata) VALUES (?, ?, ?, ?)', [$codice, $nome, $posizione, (int) $riservata]);
        return (int) Db::pdo()->lastInsertId();
    }

    public static function eliminaCartella(int $id): void
    {
        Permessi::esigiAdmin();
        $c = self::cartella($id) ?? throw new RegolaEccezione('Cartella non trovata.');
        $n = (int) Db::valore('SELECT COUNT(*) FROM documenti WHERE id_cartella = ?', [$id]);
        if ($n > 0) {
            throw new RegolaEccezione("La cartella «{$c['nome']}» contiene $n documenti: spostali o eliminali prima.");
        }
        Db::esegui('DELETE FROM archivio_cartelle WHERE id_cartella = ?', [$id]);
        $dir = self::base() . '/' . $c['codice'];
        if (is_dir($dir)) {
            self::togliVuote($dir, true);
        }
    }

    // ------------------------------------------------------------ lettura

    /**
     * R-ARCH-2: l'admin vede tutto; un socio vede i documenti per tutti i
     * soci e quelli collegati a lui. Un documento collegato a un socio non
     * lo vede nessun altro socio, qualunque visibilità abbia.
     *
     * @return array{0:string,1:list<mixed>}
     */
    private static function visibili(string $a): array
    {
        if (Permessi::isAdmin()) {
            return ['1 = 1', []];
        }
        $io = Auth::utente()['id_socio'] ?? null;
        [$scuola, $parScuola] = Scuola::sqlRifVisibili($a);
        return ["(($a.visibilita = 'soci' AND ($a.rif_tipo IS NULL OR $a.rif_tipo NOT IN ('socio', 'allievo'))) OR ($a.rif_tipo = 'socio' AND $a.rif_id = ?) OR $scuola)",
                [$io === null ? '' : (string) $io, ...$parScuola]];
    }

    public static function puoVedere(array $d): bool
    {
        if (Permessi::isAdmin()) {
            return true;
        }
        if ($d['rif_tipo'] === 'socio') {
            return ctype_digit((string) $d['rif_id']) && Soci::eIlMio((int) $d['rif_id']);
        }
        if (in_array($d['rif_tipo'], ['corso', 'allievo'], true) && Scuola::puoVedereRif($d['rif_tipo'], (string) $d['rif_id'])) {
            return true;
        }
        return $d['visibilita'] === 'soci' && $d['rif_tipo'] !== 'allievo';
    }

    /** R-ARCH-4: il socio modifica ed elimina solo ciò che ha caricato lui sulla propria scheda. */
    public static function puoModificare(array $d): bool
    {
        if (Permessi::isAdmin()) {
            return true;
        }
        $io = Auth::utente();
        if ($io === null || $d['caricato_da'] === null || !hash_equals((string) $d['caricato_da'], (string) $io['id_utente'])) {
            return false;
        }
        return ($d['rif_tipo'] === 'socio' && ctype_digit((string) $d['rif_id']) && Soci::eIlMio((int) $d['rif_id']))
            || (in_array($d['rif_tipo'], ['corso', 'allievo'], true) && Scuola::puoGestireRif($d['rif_tipo'], (string) $d['rif_id']));
    }

    private const SQL = 'SELECT d.*, c.codice AS cartella_codice, c.nome AS cartella FROM documenti d JOIN archivio_cartelle c ON c.id_cartella = d.id_cartella';

    /** @param array{cartella?:int,anno?:string,testo?:string,rif?:string} $f @return list<array<string,mixed>> */
    public static function elenco(array $f = []): array
    {
        Permessi::esigiAccesso();
        [$dove, $par] = self::visibili('d');
        $dove = [$dove];
        if (!empty($f['cartella'])) {
            $dove[] = 'd.id_cartella = ?';
            $par[] = (int) $f['cartella'];
        }
        if (($f['anno'] ?? '') !== '' && ctype_digit((string) $f['anno'])) {
            $dove[] = 'd.anno = ?';
            $par[] = (int) $f['anno'];
        }
        if (isset(self::RIFERIMENTI[$f['rif'] ?? ''])) {
            $dove[] = 'd.rif_tipo = ?';
            $par[] = $f['rif'];
        }
        $testo = trim((string) ($f['testo'] ?? ''));
        if ($testo !== '') {
            $like = '%' . addcslashes($testo, '%_\\') . '%';
            $dove[] = '(d.titolo LIKE ? OR d.descrizione LIKE ? OR d.nome_originale LIKE ?)';
            array_push($par, $like, $like, $like);
        }
        return Db::righe(self::SQL . ' WHERE ' . implode(' AND ', $dove) . ' ORDER BY c.posizione, c.nome, d.anno DESC, COALESCE(d.data_documento, DATE(d.caricato_il)) DESC, d.titolo', $par);
    }

    /** @return list<int> gli anni con documenti visibili, dal più recente */
    public static function anni(): array
    {
        [$dove, $par] = self::visibili('d');
        return array_map('intval', array_column(Db::righe("SELECT DISTINCT d.anno FROM documenti d WHERE $dove ORDER BY d.anno DESC", $par), 'anno'));
    }

    public static function documento(string $id): ?array
    {
        Permessi::esigiAccesso();
        $d = Db::riga(self::SQL . ' WHERE d.id_documento = ?', [$id]);
        return $d !== null && self::puoVedere($d) ? $d : null;
    }

    /** I documenti collegati a un socio, un articolo o una riunione, che chi guarda può vedere. */
    public static function collegati(string $tipo, string $id): array
    {
        Permessi::esigiAccesso();
        [$dove, $par] = self::visibili('d');
        return Db::righe(self::SQL . " WHERE d.rif_tipo = ? AND d.rif_id = ? AND $dove ORDER BY d.anno DESC, d.titolo", [$tipo, $id, ...$par]);
    }

    /** R-ARCH-6: chi ha documenti collegati non si elimina, perché i documenti non resterebbero orfani. */
    public static function bloccaSeCollegati(string $tipo, string $id, string $chi): void
    {
        $n = (int) Db::valore('SELECT COUNT(*) FROM documenti WHERE rif_tipo = ? AND rif_id = ?', [$tipo, $id]);
        if ($n > 0) {
            throw new RegolaEccezione("$chi ha $n documenti nell'archivio: eliminali o scollegali prima.");
        }
    }

    /** Il nome leggibile di ciò a cui è collegato un documento, o null se non c'è più. */
    public static function nomeRiferimento(?string $tipo, ?string $id): ?string
    {
        return match ($tipo) {
            'socio' => ctype_digit((string) $id) ? Db::valore('SELECT label_socio FROM soci WHERE id_socio = ?', [(int) $id]) : null,
            'articolo' => ($a = Magazzino::articolo((string) $id)) !== null ? $a['codice_articolo'] . ' · ' . $a['label_articolo'] : null,
            'corso' => ($c = Db::riga('SELECT titolo, anno FROM corsi WHERE id_corso = ?', [$id])) !== null ? $c['titolo'] . ' ' . $c['anno'] : null,
            'allievo' => ($al = Db::riga('SELECT nome, cognome FROM allievi WHERE id_allievo = ?', [$id])) !== null ? $al['cognome'] . ' ' . $al['nome'] : null,
            'riunione' => ($r = Riunioni::scheda((string) $id)) !== null ? Riunioni::titolo($r) . ' del ' . substr((string) $r['prima_convocazione'], 8, 2) . '/' . substr((string) $r['prima_convocazione'], 5, 2) . '/' . substr((string) $r['prima_convocazione'], 0, 4) : null,
            default => null,
        };
    }

    public static function urlRiferimento(string $tipo, string $id): string
    {
        return match ($tipo) {
            'socio' => 'index.php?p=socio&id=' . rawurlencode($id),
            'articolo' => 'index.php?p=articolo&codice=' . rawurlencode($id),
            'corso' => 'index.php?p=corso&id=' . rawurlencode($id),
            'allievo' => 'index.php?p=allievo&id=' . rawurlencode($id),
            default => 'index.php?p=riunione&id=' . rawurlencode($id),
        };
    }

    // ------------------------------------------------------------ scrittura

    /** Il tetto effettivo del caricamento, in byte. */
    public static function maxByte(): int
    {
        $ini = static function (string $k): int {
            $v = trim((string) ini_get($k));
            $n = (int) $v;
            return match (strtolower(substr($v, -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
        };
        return min(self::MAX_BYTE, ...array_filter([$ini('upload_max_filesize'), $ini('post_max_size')], static fn(int $n): bool => $n > 0));
    }

    /**
     * R-ARCH-5. Crea o modifica un documento; $file è una voce di $_FILES
     * (facoltativa in modifica: se c'è, sostituisce il file).
     *
     * @param array<string,mixed> $d titolo, id_cartella, anno, data_documento, descrizione, visibilita, collegamento, rif_tipo, rif_id
     * @param array<string,mixed>|null $file
     */
    public static function salva(?string $id, array $d, ?array $file): string
    {
        Permessi::esigiAccesso();
        $admin = Permessi::isAdmin();
        $io = Auth::utente();
        $vecchio = null;
        if ($id !== null) {
            $vecchio = Db::riga(self::SQL . ' WHERE d.id_documento = ?', [$id]) ?? throw new RegolaEccezione('Documento non trovato.');
            if (!self::puoModificare($vecchio)) {
                throw new AuthEccezione('Puoi modificare solo i documenti che hai caricato sulla tua scheda.');
            }
        }

        $titolo = trim((string) ($d['titolo'] ?? ''));
        if ($titolo === '' || mb_strlen($titolo) > 200) {
            throw new RegolaEccezione('Il titolo è obbligatorio (al massimo 200 caratteri).');
        }
        $cartella = ctype_digit((string) ($d['id_cartella'] ?? '')) ? self::cartella((int) $d['id_cartella']) : null;
        if ($cartella === null) {
            throw new RegolaEccezione('Scegli la cartella.');
        }
        $data = trim((string) ($d['data_documento'] ?? ''));
        if ($data !== '') {
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
            if ($dt === false || $dt->format('Y-m-d') !== $data) {
                throw new RegolaEccezione('La data del documento non è valida.');
            }
        }
        $anno = trim((string) ($d['anno'] ?? ''));
        $anno = $anno !== '' ? $anno : ($data !== '' ? substr($data, 0, 4) : date('Y'));
        if (!ctype_digit($anno) || (int) $anno < 1900 || (int) $anno > 2100) {
            throw new RegolaEccezione('L\'anno deve essere tra 1900 e 2100.');
        }
        $descrizione = trim((string) ($d['descrizione'] ?? ''));
        if (mb_strlen($descrizione) > 5000) {
            throw new RegolaEccezione('La descrizione è troppo lunga (al massimo 5000 caratteri).');
        }
        $collegamento = trim((string) ($d['collegamento'] ?? ''));
        if ($collegamento !== '' && (strlen($collegamento) > 500 || !preg_match('~^https?://[^\s/$.?#][^\s]*$~i', $collegamento) || filter_var($collegamento, FILTER_VALIDATE_URL) === false)) {
            throw new RegolaEccezione('Il collegamento esterno deve essere un indirizzo http:// o https:// (al massimo 500 caratteri).');
        }
        $rifTipo = (string) ($d['rif_tipo'] ?? '');
        $rifId = trim((string) ($d['rif_id'] ?? ''));
        if (!$admin && in_array($rifTipo, ['corso', 'allievo'], true) && Scuola::puoGestireRif($rifTipo, $rifId)) {
            // Il direttore carica sul suo corso e sui suoi allievi.
            $visibilita = $rifTipo === 'corso' && isset(self::VISIBILITA[$d['visibilita'] ?? '']) ? (string) $d['visibilita'] : ($rifTipo === 'corso' ? 'soci' : 'admin');
        } elseif (!$admin) {
            // Il socio carica solo sulla propria scheda, e solo per sé e gli admin.
            $rifTipo = 'socio';
            $rifId = (string) ($io['id_socio'] ?? '');
            if ($rifId === '') {
                throw new AuthEccezione('La tua utenza non è collegata a un socio.');
            }
            $visibilita = 'admin';
        } else {
            $visibilita = isset(self::VISIBILITA[$d['visibilita'] ?? '']) ? (string) $d['visibilita'] : ($cartella['riservata'] ? 'admin' : 'soci');
        }
        if ($rifTipo === '' || $rifId === '') {
            $rifTipo = $rifId = null;
        } elseif (!isset(self::RIFERIMENTI[$rifTipo]) || self::nomeRiferimento($rifTipo, $rifId) === null) {
            throw new RegolaEccezione('Il collegamento scelto (socio, articolo o riunione) non esiste.');
        }
        if ($rifTipo === 'socio' || $rifTipo === 'allievo') {
            $visibilita = 'admin';
        }

        $nuovoFile = $file !== null && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? self::controllaFile($file, $id) : null;
        if ($nuovoFile === null && $collegamento === '' && ($vecchio === null || $vecchio['file_percorso'] === null)) {
            throw new RegolaEccezione('Carica un file o indica un collegamento esterno.');
        }

        // Dove va il file: cartella, anno e titolo decidono il percorso.
        $base = self::base();
        $percorso = null;
        $daTogliere = null;
        if ($nuovoFile !== null) {
            $percorso = self::nuovoPercorso($cartella['codice'], (int) $anno, $titolo, $nuovoFile['est']);
            self::preparaCartella(dirname($base . '/' . $percorso));
            if (!move_uploaded_file($nuovoFile['tmp'], $base . '/' . $percorso)) {
                throw new RuntimeException('Impossibile salvare il file nell\'archivio.');
            }
            @chmod($base . '/' . $percorso, 0664);
            $daTogliere = $vecchio['file_percorso'] ?? null;
        } elseif ($vecchio !== null && $vecchio['file_percorso'] !== null) {
            $percorso = $vecchio['file_percorso'];
            $est = strtolower(pathinfo($percorso, PATHINFO_EXTENSION));
            if ((int) $vecchio['id_cartella'] !== (int) $cartella['id_cartella'] || (int) $vecchio['anno'] !== (int) $anno || $vecchio['titolo'] !== $titolo) {
                // Spostato o rinominato: il file segue la scheda.
                $percorso = self::nuovoPercorso($cartella['codice'], (int) $anno, $titolo, $est);
                self::preparaCartella(dirname($base . '/' . $percorso));
                if (!@rename($base . '/' . $vecchio['file_percorso'], $base . '/' . $percorso)) {
                    throw new RuntimeException('Impossibile spostare il file nell\'archivio.');
                }
                self::togliVuote(dirname($base . '/' . $vecchio['file_percorso']));
            }
        }

        $valori = [
            'id_cartella' => (int) $cartella['id_cartella'], 'anno' => (int) $anno, 'titolo' => $titolo,
            'descrizione' => $descrizione !== '' ? $descrizione : null, 'data_documento' => $data !== '' ? $data : null,
            'visibilita' => $visibilita, 'rif_tipo' => $rifTipo, 'rif_id' => $rifId, 'collegamento' => $collegamento !== '' ? $collegamento : null,
            'file_percorso' => $percorso,
        ];
        if ($nuovoFile !== null) {
            $valori += ['nome_originale' => $nuovoFile['nome'], 'tipo_mime' => self::ESTENSIONI[$nuovoFile['est']], 'dimensione' => $nuovoFile['byte'], 'impronta' => $nuovoFile['impronta']];
        }
        try {
            if ($id === null) {
                $id = Testo::uuid();
                $valori += ['id_documento' => $id, 'caricato_da' => $io['id_utente'] ?? null];
                Db::esegui('INSERT INTO documenti (' . implode(', ', array_keys($valori)) . ') VALUES (' . implode(', ', array_fill(0, count($valori), '?')) . ')', array_values($valori));
            } else {
                Db::esegui('UPDATE documenti SET ' . implode(', ', array_map(static fn(string $c): string => "$c = ?", array_keys($valori))) . ' WHERE id_documento = ?', [...array_values($valori), $id]);
            }
        } catch (Throwable $ex) {
            if ($nuovoFile !== null && $percorso !== null) {
                @unlink($base . '/' . $percorso);
            }
            throw $ex;
        }
        if ($daTogliere !== null && $daTogliere !== $percorso) {
            @unlink($base . '/' . $daTogliere);
            self::togliVuote(dirname($base . '/' . $daTogliere));
        }
        Drive::accoda($id);
        return $id;
    }

    public static function elimina(string $id): void
    {
        Permessi::esigiAccesso();
        $d = Db::riga('SELECT * FROM documenti WHERE id_documento = ?', [$id]) ?? throw new RegolaEccezione('Documento non trovato.');
        if (!self::puoModificare($d)) {
            throw new AuthEccezione('Puoi eliminare solo i documenti che hai caricato sulla tua scheda.');
        }
        Db::esegui('DELETE FROM documenti WHERE id_documento = ?', [$id]);
        if ($d['file_percorso'] !== null) {
            $f = self::base() . '/' . $d['file_percorso'];
            @unlink($f);
            self::togliVuote(dirname($f));
        }
        Drive::accoda($id);
    }

    // ------------------------------------------------------------ file

    public static function base(): string
    {
        return Configurazione::cartellaDati('archivio');
    }

    /** Il file su disco di un documento visibile, o null. Il percorso si ricontrolla. */
    public static function file(array $d): ?string
    {
        $p = (string) ($d['file_percorso'] ?? '');
        if ($p === '' || !preg_match('~^[a-z0-9-]+/[0-9]{4}/[a-z0-9-]+\.[a-z0-9]+$~', $p)) {
            return null;
        }
        $f = self::base() . '/' . $p;
        return is_file($f) ? $f : null;
    }

    /** Manda il file al browser: in linea PDF e immagini, il resto da scaricare. */
    public static function invia(array $d, bool $scarica = false): void
    {
        $f = self::file($d) ?? throw new RegolaEccezione('Il file non c\'è più nell\'archivio.');
        $est = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        $nome = (string) ($d['nome_originale'] ?? basename($f));
        $inLinea = !$scarica && in_array($est, self::IN_LINEA, true);
        header('Content-Type: ' . (self::ESTENSIONI[$est] ?? 'application/octet-stream'));
        header('Content-Length: ' . filesize($f));
        header('Content-Disposition: ' . ($inLinea ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $nome)
             . '"; filename*=UTF-8\'\'' . rawurlencode($nome));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
        header('Cache-Control: private, max-age=0');
        readfile($f);
    }

    /**
     * R-ARCH-3: estensione ammessa, peso nei limiti, contenuto che non sia
     * una pagina web o un programma PHP travestito, e non già in archivio.
     *
     * @return array{tmp:string,nome:string,est:string,byte:int,impronta:string}
     */
    private static function controllaFile(array $file, ?string $id): array
    {
        $errore = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        $max = self::maxByte();
        if ($errore === UPLOAD_ERR_INI_SIZE || $errore === UPLOAD_ERR_FORM_SIZE || ($errore === UPLOAD_ERR_OK && (int) $file['size'] > $max)) {
            throw new RegolaEccezione('Il file è troppo pesante: al massimo ' . self::peso($max) . '.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($errore !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
            throw new RegolaEccezione('Caricamento non riuscito: riprova.');
        }
        $nome = trim(str_replace(["\0", '/', '\\'], '', (string) ($file['name'] ?? '')));
        $nome = mb_substr($nome !== '' ? $nome : 'documento', -255);
        $est = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        if (!isset(self::ESTENSIONI[$est])) {
            throw new RegolaEccezione('Tipo di file non ammesso' . ($est !== '' ? " (.$est)" : '') . '. Ammessi: PDF, immagini, documenti di testo e fogli di calcolo, archivi ZIP/7z, rilievi e tracce (DXF, KML, GPX, Therion, Compass, Visual Topo).');
        }
        $byte = (int) filesize($tmp);
        if ($byte === 0) {
            throw new RegolaEccezione('Il file è vuoto.');
        }
        $inizio = (string) file_get_contents($tmp, false, null, 0, 4096);
        $mime = function_exists('finfo_open') ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp) : '';
        if (stripos($inizio, '<?php') !== false || preg_match('~^\s*<(!doctype html|html|script|svg)~i', $inizio) || in_array($mime, ['text/html', 'text/x-php', 'application/x-php', 'application/x-httpd-php', 'image/svg+xml'], true)) {
            throw new RegolaEccezione('Il contenuto del file non è ammesso (pagina web o programma).');
        }
        $firme = ['pdf' => '%PDF', 'png' => "\x89PNG", 'jpg' => "\xFF\xD8\xFF", 'jpeg' => "\xFF\xD8\xFF", 'gif' => 'GIF8', 'zip' => "PK\x03\x04",
                  'docx' => "PK\x03\x04", 'xlsx' => "PK\x03\x04", 'pptx' => "PK\x03\x04", 'odt' => "PK\x03\x04", 'ods' => "PK\x03\x04", 'odp' => "PK\x03\x04"];
        if (isset($firme[$est]) && !str_starts_with($inizio, $firme[$est])) {
            throw new RegolaEccezione("Il contenuto non corrisponde a un file .$est.");
        }
        $impronta = hash_file('sha256', $tmp);
        $doppio = Db::riga('SELECT d.id_documento, d.titolo, c.nome AS cartella, d.anno FROM documenti d JOIN archivio_cartelle c ON c.id_cartella = d.id_cartella
                             WHERE d.impronta = ?' . ($id !== null ? ' AND d.id_documento <> ?' : '') . ' LIMIT 1', $id !== null ? [$impronta, $id] : [$impronta]);
        if ($doppio !== null) {
            throw new RegolaEccezione("Lo stesso file è già nell'archivio: «{$doppio['titolo']}» ({$doppio['cartella']}, {$doppio['anno']}).");
        }
        return ['tmp' => $tmp, 'nome' => $nome, 'est' => $est, 'byte' => $byte, 'impronta' => $impronta];
    }

    private static function nuovoPercorso(string $cartella, int $anno, string $titolo, string $est): string
    {
        return sprintf('%s/%04d/%s-%s.%s', $cartella, $anno, self::slug($titolo, 60) ?: 'documento', bin2hex(random_bytes(4)), $est);
    }

    private static function preparaCartella(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Impossibile creare la cartella $dir");
        }
    }

    /** Toglie le cartelle rimaste vuote, risalendo fino alla base dell'archivio (esclusa). */
    private static function togliVuote(string $dir, bool $anchePrima = false): void
    {
        $base = realpath(self::base());
        $dir = realpath($dir);
        while ($dir !== false && $base !== false && $dir !== $base && str_starts_with($dir, $base . DIRECTORY_SEPARATOR)) {
            if ($anchePrima) {
                foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $sotto) {
                    self::togliVuote($sotto, true);
                }
                $anchePrima = false;
            }
            if ((scandir($dir) ?: []) !== ['.', '..'] || !@rmdir($dir)) {
                return;
            }
            $dir = dirname($dir);
        }
    }

    /** «Verbale dell'assemblea 2026» → «verbale-dell-assemblea-2026». */
    public static function slug(string $testo, int $max): string
    {
        $t = function_exists('transliterator_transliterate') ? (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $testo)
           : (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $testo);
        $t = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($t)), '-');
        return rtrim(substr($t, 0, $max), '-');
    }

    public static function peso(?int $byte): string
    {
        if ($byte === null) {
            return '';
        }
        return $byte >= 1048576 ? number_format($byte / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($byte / 1024)) . ' kB';
    }

    /** Icona Bootstrap per l'estensione. */
    public static function icona(?string $percorso): string
    {
        $est = strtolower(pathinfo((string) $percorso, PATHINFO_EXTENSION));
        return match (true) {
            $percorso === null => 'bi-link-45deg',
            $est === 'pdf' => 'bi-file-earmark-pdf',
            in_array($est, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) => 'bi-file-earmark-image',
            in_array($est, ['doc', 'docx', 'odt', 'rtf', 'txt'], true) => 'bi-file-earmark-text',
            in_array($est, ['xls', 'xlsx', 'ods', 'csv'], true) => 'bi-file-earmark-spreadsheet',
            in_array($est, ['zip', '7z', 'kmz'], true) => 'bi-file-earmark-zip',
            default => 'bi-file-earmark',
        };
    }

    /**
     * Tutto l'archivio in un file ZIP, con le stesse cartelle del disco e
     * un indice.csv delle schede: serve come copia di sicurezza dei file,
     * che la copia dei dati (JSON) non contiene.
     */
    public static function zip(): string
    {
        Permessi::esigiAdmin();
        if (!class_exists('ZipArchive')) {
            throw new RegolaEccezione('Sul server manca l\'estensione zip di PHP.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'gic-archivio-');
        $zip = new ZipArchive();
        if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossibile creare il file ZIP.');
        }
        $righe = [];
        foreach (Db::righe(self::SQL . ' ORDER BY c.posizione, d.anno, d.titolo') as $d) {
            if (($f = self::file($d)) !== null) {
                $zip->addFile($f, 'archivio/' . $d['file_percorso']);
            }
            $righe[] = [$d['cartella'], $d['anno'], $d['titolo'], Csv::data($d['data_documento']), $d['file_percorso'] ?? '', $d['nome_originale'] ?? '',
                        $d['collegamento'] ?? '', self::VISIBILITA[$d['visibilita']], $d['rif_tipo'] !== null ? self::RIFERIMENTI[$d['rif_tipo']] . ' ' . (self::nomeRiferimento($d['rif_tipo'], $d['rif_id']) ?? $d['rif_id']) : '',
                        $d['descrizione'] ?? ''];
        }
        $zip->addFromString('archivio/indice.csv', Csv::testo(['Cartella', 'Anno', 'Titolo', 'Data', 'File', 'Nome originale', 'Collegamento', 'Visibilità', 'Collegato a', 'Descrizione'], $righe));
        $zip->close();
        return $tmp;
    }
}
