<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Configurazione.php
 *  Descrizione ..: Impostazioni del gruppo: nome, colori, loghi, visibilità
 *                  dei soci e livelli dei permessi del magazzino.
 *
 *                  Leggere è per tutti, anche senza accesso (policy 43: la
 *                  pagina di login mostra nome, colori e logo). Scrivere è
 *                  solo dell'admin, e lo controlla ogni metodo che scrive.
 *
 *                  I loghi stanno su disco in dati/loghi/ (decisione D7),
 *                  fuori dal database; dati/ ha un .htaccess che nega
 *                  l'accesso diretto e li serve la pagina «logo».
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura: solo gruppo().
 *  0.5.0  2026-12-16  D.Candela  Scrittura: gruppo, interruttori, livelli,
 *                                loghi.
 *  0.7.0  2026-12-16  D.Candela  cartellaDati(), usata anche dall'importazione.
 *  0.23.0 2026-12-23  D.Candela  Interruttore relazioni_solo_proprie (R-REL-1).
 *  0.39.0 2026-12-28  D.Candela  Interruttore certificato_richiesto (R-CER-2).
 * ============================================================================
 */

final class Configurazione
{
    /** I colori modificabili, con etichetta e dove si vedono. */
    public const COLORI = [
        'colore_giallo_logo'   => ['Giallo del logo', 'Pulsanti principali e voce di menu attiva', '#F5C400'],
        'colore_giallo_sfondo' => ['Giallo di sfondo', 'Evidenziazioni', '#FFF1A8'],
        'colore_blu_logo'      => ['Blu del logo', 'Barra del menu, titoli e intestazioni delle stampe', '#1F3A5F'],
        'colore_blu_sfondo'    => ['Blu di sfondo', 'Sfondi secondari', '#BBD6F2'],
    ];

    /** Interruttori sì/no: visibilità dei soci, modifica delle relazioni. */
    public const INTERRUTTORI = ['pagina_soci_utenti', 'contatti_soci_utenti', 'relazioni_solo_proprie', 'certificato_richiesto'];

    public const LIVELLI = [
        'admin'              => 'Solo admin',
        'admin_magazzinieri' => 'Admin e magazzinieri',
        'tutti'              => 'Tutti gli utenti',
    ];

    /** I due loghi: colonna del file e colonna della versione. */
    public const LOGHI = [
        'schermo' => ['logo_file', 'logo_versione'],
        'stampa'  => ['logo_stampa_file', 'logo_stampa_versione'],
    ];

    public const LOGO_MAX_BYTE = 2 * 1024 * 1024;

    /** Il logo che si usa quando il gruppo non ne ha caricato uno. */
    public const LOGO_PREDEFINITO = 'assets/img/icona.png';

    /** @var array<string,mixed>|null */
    private static ?array $gruppo = null;

    /**
     * Policy 43: leggibile anche senza accesso, perché la pagina di login
     * mostra nome e colori del gruppo. Non contiene niente di riservato.
     *
     * @return array<string,mixed>
     */
    public static function gruppo(): array
    {
        if (self::$gruppo === null) {
            self::$gruppo = Db::riga('SELECT * FROM configurazione_gruppo WHERE id = 1') ?? [];
        }
        return self::$gruppo;
    }

    /**
     * Nome e colori. Nell'originale si modificavano solo il nome del gruppo e
     * i colori; qui anche nome dell'app e sottotitolo, che sono nella barra
     * del menu e che l'installazione imposta (vedi docs/ANALISI.md §11).
     *
     * @param array<string,string> $d
     */
    public static function salvaGruppo(array $d): void
    {
        Permessi::esigiAdmin();
        $nomeGruppo = trim($d['nome_gruppo'] ?? '');
        $nomeApp = trim($d['nome_app'] ?? '');
        $sottotitolo = trim($d['sottotitolo'] ?? '');
        if ($nomeApp === '') {
            throw new RegolaEccezione('Il nome dell\'app è obbligatorio: è quello che compare nella barra del menu.');
        }
        if (mb_strlen($nomeApp) > 100 || mb_strlen($sottotitolo) > 200 || mb_strlen($nomeGruppo) > 200) {
            throw new RegolaEccezione('Testo troppo lungo: al massimo 100 caratteri per il nome dell\'app, 200 per gli altri.');
        }
        $valori = [$nomeGruppo, $nomeApp, $sottotitolo];
        foreach (self::COLORI as $col => [$etichetta]) {
            $c = trim($d[$col] ?? '');
            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $c)) {
                throw new RegolaEccezione("Colore non valido per «{$etichetta}»: scrivilo come #RRGGBB, per esempio #1F3A5F.");
            }
            $valori[] = strtoupper($c);
        }
        Db::esegui('UPDATE configurazione_gruppo SET nome_gruppo = ?, nome_app = ?, sottotitolo = ?, colore_giallo_logo = ?,
                    colore_giallo_sfondo = ?, colore_blu_logo = ?, colore_blu_sfondo = ? WHERE id = 1', $valori);
        self::$gruppo = null;
    }

    public static function impostaInterruttore(string $chiave, bool $acceso): void
    {
        Permessi::esigiAdmin();
        if (!in_array($chiave, self::INTERRUTTORI, true)) {
            throw new RegolaEccezione('Impostazione non riconosciuta.');
        }
        Db::esegui("UPDATE configurazione_gruppo SET $chiave = ? WHERE id = 1", [$acceso ? 1 : 0]);
        self::$gruppo = null;
    }

    /** Chi può compiere un'operazione del magazzino. Vale dalla richiesta successiva per tutti. */
    public static function impostaLivello(string $chiave, string $livello): void
    {
        Permessi::esigiAdmin();
        if (!isset(Permessi::CHIAVI[$chiave]) || !isset(self::LIVELLI[$livello])) {
            throw new RegolaEccezione('Permesso o livello non riconosciuto.');
        }
        Db::esegui('UPDATE configurazione_permessi SET livello = ? WHERE chiave = ?', [$livello, $chiave]);
        Permessi::dimentica();
    }

    // ----------------------------------------------------------------- loghi

    public static function cartellaLoghi(): string
    {
        return GIC_ROOT . '/dati/loghi';
    }

    /**
     * Policy 49–51. Solo PNG, al massimo 2 MB, come nell'originale. Il tipo
     * si controlla sul contenuto (firma e getimagesize), non sul nome né sul
     * tipo dichiarato dal browser. Il file prende un nome nuovo, così il
     * browser non tiene in cache quello vecchio; il vecchio si cancella.
     *
     * @param array<string,mixed> $file una voce di $_FILES
     */
    public static function caricaLogo(string $tipo, array $file): void
    {
        Permessi::esigiAdmin();
        [$colFile, $colVer] = self::LOGHI[$tipo] ?? throw new RegolaEccezione('Logo non riconosciuto.');
        $errore = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errore === UPLOAD_ERR_NO_FILE) {
            throw new RegolaEccezione('Scegli un file PNG da caricare.');
        }
        if ($errore === UPLOAD_ERR_INI_SIZE || $errore === UPLOAD_ERR_FORM_SIZE
            || ($errore === UPLOAD_ERR_OK && (int) $file['size'] > self::LOGO_MAX_BYTE)) {
            throw new RegolaEccezione('Il logo è troppo pesante: massimo 2 MB.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($errore !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
            throw new RegolaEccezione('Caricamento non riuscito: riprova.');
        }
        $info = @getimagesize($tmp);
        if (file_get_contents($tmp, false, null, 0, 8) !== "\x89PNG\r\n\x1a\n" || $info === false || $info[2] !== IMAGETYPE_PNG) {
            throw new RegolaEccezione('Il logo deve essere un file PNG (meglio con sfondo trasparente).');
        }
        $cartella = self::preparaCartella();
        $nome = 'logo-' . $tipo . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.png';
        if (!move_uploaded_file($tmp, $cartella . '/' . $nome)) {
            throw new RuntimeException("Impossibile scrivere il logo in $cartella");
        }
        self::sostituisciLogo($colFile, $colVer, $nome);
    }

    /** Torna al logo predefinito (schermo) o a quello dell'app (stampa). */
    public static function rimuoviLogo(string $tipo): void
    {
        Permessi::esigiAdmin();
        [$colFile, $colVer] = self::LOGHI[$tipo] ?? throw new RegolaEccezione('Logo non riconosciuto.');
        self::sostituisciLogo($colFile, $colVer, null);
    }

    /**
     * Il percorso su disco del logo caricato, o null. Il nome viene dal
     * database ma si ricontrolla: dentro un percorso un nome imprevisto
     * potrebbe uscire dalla cartella.
     */
    public static function fileLogo(string $tipo): ?string
    {
        [$colFile] = self::LOGHI[$tipo] ?? [null];
        $nome = $colFile === null ? null : (self::gruppo()[$colFile] ?? null);
        if (!is_string($nome) || !preg_match('/^logo-(schermo|stampa)-[0-9]{14}-[0-9a-f]{8}\.png$/', $nome)) {
            return null;
        }
        $percorso = self::cartellaLoghi() . '/' . $nome;
        return is_file($percorso) ? $percorso : null;
    }

    /** L'indirizzo da mettere in <img>: il logo caricato o quello predefinito. */
    public static function urlLogo(string $tipo = 'schermo'): string
    {
        if ($tipo === 'stampa' && self::fileLogo('stampa') === null) {
            $tipo = 'schermo';   // la stampa usa il logo dell'app, come nell'originale
        }
        if (self::fileLogo($tipo) === null) {
            return self::LOGO_PREDEFINITO;
        }
        $ver = (int) (self::gruppo()[self::LOGHI[$tipo][1]] ?? 0);
        return 'index.php?p=logo&tipo=' . $tipo . '&v=' . $ver;
    }

    private static function sostituisciLogo(string $colFile, string $colVer, ?string $nome): void
    {
        $vecchio = self::gruppo()[$colFile] ?? null;
        $tipo = $colFile === 'logo_file' ? 'schermo' : 'stampa';
        $percorsoVecchio = self::fileLogo($tipo);
        Db::esegui("UPDATE configurazione_gruppo SET $colFile = ?, $colVer = $colVer + 1 WHERE id = 1", [$nome]);
        self::$gruppo = null;
        if ($percorsoVecchio !== null && $vecchio !== $nome && !@unlink($percorsoVecchio)) {
            // Il dato è già a posto: un file rimasto è solo spazio occupato.
            error_log('GIC-PHP: logo vecchio non cancellato: ' . $percorsoVecchio . ' — ' . (error_get_last()['message'] ?? ''));
        }
    }

    private static function preparaCartella(): string
    {
        return self::cartellaDati('loghi');
    }

    /**
     * Una sottocartella di dati/, creata se manca. Alla prima volta nasce
     * anche dati/.htaccess: su Apache i file in dati/ non si aprono
     * dall'indirizzo (i loghi li serve la pagina «logo»; le importazioni
     * in attesa non si servono affatto).
     */
    public static function cartellaDati(string $sotto): string
    {
        if (!preg_match('/^[a-z]+$/', $sotto)) {
            throw new InvalidArgumentException("Nome di cartella non valido: $sotto");
        }
        $cartella = GIC_ROOT . '/dati/' . $sotto;
        if (!is_dir($cartella) && !@mkdir($cartella, 0775, true) && !is_dir($cartella)) {
            throw new RuntimeException("Impossibile creare la cartella $cartella");
        }
        $htaccess = GIC_ROOT . '/dati/.htaccess';
        if (!is_file($htaccess)) {
            file_put_contents($htaccess, "# Creato da GIC-PHP: niente in dati/ si apre dall'indirizzo.\n"
                . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
                . "<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n");
        }
        return $cartella;
    }
}
