<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: index.php
 *  Descrizione ..: Front controller, unico punto d'ingresso: sceglie la
 *                  pagina da ?p=, controlla accesso e permesso, la esegue e
 *                  la mette nel layout.
 *
 *                  Pagine via querystring e non URL riscritti: niente
 *                  mod_rewrite, quindi funziona su qualunque hosting.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura: accesso, password, utenze.
 *  0.3.0  2026-12-16  D.Candela  Pagine dei soci; pagine «grezze» senza layout (CSV).
 *  0.4.0  2026-12-16  D.Candela  Pagine del magazzino.
 *  0.5.0  2026-12-16  D.Candela  Configurazione, copie di sicurezza, logo.
 *  0.6.0  2026-12-16  D.Candela  Pagine di attività, progetti, uscite e movimentazione.
 *  0.7.0  2026-12-16  D.Candela  Rotte di rendiconto, CSV, stampa e importazione.
 *  0.8.0  2026-12-16  D.Candela  Rotta dell'avvio guidato; lo si propone all'admin dopo l'accesso.
 *  0.9.0  2026-12-16  D.Candela  Rotte della pianificazione.
 *  0.10.0 2026-12-17  D.Candela  Rotte della contabilità e delle ricevute; aggiornamento automatico dello schema.
 *  0.11.0 2026-12-17  D.Candela  Rotte dei rimborsi spese.
 *  0.13.0 2026-12-17  D.Candela  Rotte di organi sociali e riunioni.
 *  0.15.0 2026-12-17  D.Candela  Tesseramenti e foto del socio.
 *  0.16.0 2026-12-17  D.Candela  Prima nota, rendiconto per cassa e ricevute (le proprie) in lettura a tutti i soci.
 *  0.18.0 2026-12-17  D.Candela  Rotta del tesserino.
 *  0.19.0 2026-12-17  D.Candela  Rotte dell'archivio documenti.
 *  0.20.0 2026-12-17  D.Candela  Rotte della scuola di speleologia.
 *  0.21.0 2026-12-17  D.Candela  Rotta drive-ritorno; la coda dello specchio su Drive si lavora dopo le pagine.
 *  0.22.0 2026-12-17  D.Candela  Rotta del backup completo.
 *  0.24.0 2026-12-23  D.Candela  Accesso «contabile» (admin e tesoriere) per le pagine della contabilità; impostazioni delle ricevute.
 *  0.25.0 2026-12-23  D.Candela  Rotte consegna-articolo e socio-csv.
 *  0.27.0 2026-12-23  D.Candela  Rotta riconsegna.
 *  0.28.0 2026-12-23  D.Candela  Rotte quote, associazione, associazione-modulo e affiliazione.
 *  0.35.0 2026-12-23  D.Candela  Rotta del controllo del server.
 *  0.36.0 2026-12-28  D.Candela  Rotta pianificazione-ics.
 *  0.37.0 2026-12-28  D.Candela  Rotta pianificazione-sicurezza.
 *  0.38.0 2026-12-28  D.Candela  Promemoria automatici.
 *  0.39.0 2026-12-28  D.Candela  Rotte delle stampe nuove.
 * ============================================================================
 */

require_once __DIR__ . '/app/bootstrap.php';

if (!Config::caricata()) {
    header('Location: installa.php');
    exit;
}

// Dopo un aggiornamento dei file, le tabelle nuove si creano da sé.
Schema::aggiorna(Db::pdo());

/**
 * Le pagine ammesse. Il parametro ?p= non diventa mai un percorso: si sceglie
 * solo fra queste chiavi.
 *
 * accesso = null      pagina pubblica
 *           'utente'  serve una sessione
 *           'admin'   serve una sessione da amministratore
 *           'contabile' amministratore o tesoriere (R-TES-1)
 * libera  = raggiungibile anche da chi deve ancora cambiare la password
 * menu    = la voce del menu da evidenziare, se non è la pagina stessa
 * grezza  = la pagina manda da sé la risposta (un file da scaricare), senza layout
 */
$pagine = [
    'login'           => ['file' => 'login.php',           'accesso' => null,     'titolo' => 'Accesso'],
    'esci'            => ['file' => 'esci.php',            'accesso' => null,     'titolo' => 'Uscita'],
    'cambia-password' => ['file' => 'cambia-password.php', 'accesso' => 'utente', 'titolo' => 'Cambia password', 'libera' => true],
    'home'            => ['file' => 'home.php',            'accesso' => 'utente', 'titolo' => 'Pagina iniziale'],
    'magazzino'       => ['file' => 'magazzino.php',       'accesso' => 'utente', 'titolo' => 'Magazzino'],
    'magazzino-csv'   => ['file' => 'magazzino-csv.php',   'accesso' => 'utente', 'titolo' => 'Magazzino', 'grezza' => true],
    'magazzino-stampa' => ['file' => 'magazzino-stampa.php', 'accesso' => 'utente', 'titolo' => 'Giacenza', 'grezza' => true],
    'articolo'        => ['file' => 'articolo.php',        'accesso' => 'utente', 'titolo' => 'Articolo', 'menu' => 'magazzino'],
    'articolo-modulo' => ['file' => 'articolo-modulo.php', 'accesso' => 'utente', 'titolo' => 'Articolo', 'menu' => 'magazzino'],
    'carico-scarico'  => ['file' => 'carico-scarico.php',  'accesso' => 'utente', 'titolo' => 'Carico/Scarico'],
    'carico-scarico-csv' => ['file' => 'carico-scarico-csv.php', 'accesso' => 'utente', 'titolo' => 'Carico/Scarico', 'grezza' => true],
    'movimento'       => ['file' => 'movimento.php',       'accesso' => 'utente', 'titolo' => 'Movimento', 'menu' => 'carico-scarico'],
    'magazzinieri'    => ['file' => 'magazzinieri.php',    'accesso' => 'utente', 'titolo' => 'Magazzinieri'],
    'tipologie'       => ['file' => 'tipologie.php',       'accesso' => 'utente', 'titolo' => 'Tipologie articoli'],
    'attivita'        => ['file' => 'attivita.php',        'accesso' => 'utente', 'titolo' => 'Attività'],
    'attivita-csv'    => ['file' => 'attivita-csv.php',    'accesso' => 'utente', 'titolo' => 'Attività', 'grezza' => true],
    'attivita-scheda' => ['file' => 'attivita-scheda.php', 'accesso' => 'utente', 'titolo' => 'Attività', 'menu' => 'attivita'],
    'attivita-modulo' => ['file' => 'attivita-modulo.php', 'accesso' => 'utente', 'titolo' => 'Attività', 'menu' => 'attivita'],
    'progetti'        => ['file' => 'progetti.php',        'accesso' => 'utente', 'titolo' => 'Progetti'],
    'progetti-csv'    => ['file' => 'progetti-csv.php',    'accesso' => 'utente', 'titolo' => 'Progetti', 'grezza' => true],
    'progetto'        => ['file' => 'progetto.php',        'accesso' => 'utente', 'titolo' => 'Progetto', 'menu' => 'progetti'],
    'progetto-modulo' => ['file' => 'progetto-modulo.php', 'accesso' => 'utente', 'titolo' => 'Progetto', 'menu' => 'progetti'],
    'uscita'          => ['file' => 'uscita.php',          'accesso' => 'utente', 'titolo' => 'Uscita di progetto', 'menu' => 'progetti'],
    'trasferimento'   => ['file' => 'trasferimento.php',   'accesso' => 'utente', 'titolo' => 'Trasferimento di materiale'],
    'consegna-articolo' => ['file' => 'consegna-articolo.php', 'accesso' => 'utente', 'titolo' => 'Consegna di materiale', 'menu' => 'magazzino'],
    'riconsegna'      => ['file' => 'riconsegna.php',      'accesso' => 'utente', 'titolo' => 'Riconsegna di materiale'],
    'riga-materiale'  => ['file' => 'riga-materiale.php',  'accesso' => 'utente', 'titolo' => 'Movimento di materiale'],
    'materiale-csv'   => ['file' => 'materiale-csv.php',   'accesso' => 'utente', 'titolo' => 'Materiale', 'grezza' => true],
    'pianificazione'  => ['file' => 'pianificazione.php',  'accesso' => 'utente', 'titolo' => 'Pianificazione'],
    'pianificazione-scheda'   => ['file' => 'pianificazione-scheda.php',   'accesso' => 'utente', 'titolo' => 'Pianificazione', 'menu' => 'pianificazione'],
    'pianificazione-modulo'   => ['file' => 'pianificazione-modulo.php',   'accesso' => 'utente', 'titolo' => 'Pianificazione', 'menu' => 'pianificazione'],
    'pianificazione-registra' => ['file' => 'pianificazione-registra.php', 'accesso' => 'utente', 'titolo' => 'Registra come…', 'menu' => 'pianificazione'],
    'pianificazione-csv'      => ['file' => 'pianificazione-csv.php',      'accesso' => 'utente', 'titolo' => 'Pianificazione', 'grezza' => true],
    'pianificazione-ics'      => ['file' => 'pianificazione-ics.php',      'accesso' => 'utente', 'titolo' => 'Pianificazione', 'grezza' => true],
    'pianificazione-sicurezza' => ['file' => 'pianificazione-sicurezza.php', 'accesso' => 'utente', 'titolo' => 'Pianificazione', 'grezza' => true],
    'pianificazione-stampa'   => ['file' => 'pianificazione-stampa.php',   'accesso' => 'utente', 'titolo' => 'Pianificazione', 'grezza' => true],
    'rendiconto'      => ['file' => 'rendiconto.php',      'accesso' => 'utente', 'titolo' => 'Rendiconto'],
    'rendiconto-csv'  => ['file' => 'rendiconto-csv.php',  'accesso' => 'utente', 'titolo' => 'Rendiconto', 'grezza' => true],
    'rendiconto-stampa' => ['file' => 'rendiconto-stampa.php', 'accesso' => 'utente', 'titolo' => 'Rendiconto', 'grezza' => true],
    'contabilita'     => ['file' => 'contabilita.php',     'accesso' => 'utente',  'titolo' => 'Contabilità'],
    'contabilita-csv' => ['file' => 'contabilita-csv.php', 'accesso' => 'utente',  'titolo' => 'Contabilità', 'grezza' => true],
    'contabilita-movimento' => ['file' => 'contabilita-movimento.php', 'accesso' => 'contabile', 'titolo' => 'Movimento', 'menu' => 'contabilita'],
    'contabilita-conti'     => ['file' => 'contabilita-conti.php',     'accesso' => 'contabile', 'titolo' => 'Conti', 'menu' => 'contabilita'],
    'contabilita-impostazioni' => ['file' => 'contabilita-impostazioni.php', 'accesso' => 'contabile', 'titolo' => 'Impostazioni delle ricevute', 'menu' => 'contabilita'],
    'contabilita-rendiconto' => ['file' => 'contabilita-rendiconto.php', 'accesso' => 'utente', 'titolo' => 'Rendiconto per cassa', 'menu' => 'contabilita'],
    'contabilita-rendiconto-stampa' => ['file' => 'contabilita-rendiconto-stampa.php', 'accesso' => 'utente', 'titolo' => 'Rendiconto per cassa', 'grezza' => true],
    'contabilita-rendiconto-csv'    => ['file' => 'contabilita-rendiconto-csv.php',    'accesso' => 'utente', 'titolo' => 'Rendiconto per cassa', 'grezza' => true],
    'ricevute'        => ['file' => 'ricevute.php',        'accesso' => 'utente',  'titolo' => 'Ricevute', 'menu' => 'contabilita'],
    'ricevute-csv'    => ['file' => 'ricevute-csv.php',    'accesso' => 'contabile',  'titolo' => 'Ricevute', 'grezza' => true],
    'ricevuta'        => ['file' => 'ricevuta.php',        'accesso' => 'utente',  'titolo' => 'Ricevuta', 'menu' => 'contabilita'],
    'ricevuta-modulo' => ['file' => 'ricevuta-modulo.php', 'accesso' => 'contabile',  'titolo' => 'Nuova ricevuta', 'menu' => 'contabilita'],
    'ricevuta-stampa' => ['file' => 'ricevuta-stampa.php', 'accesso' => 'utente',  'titolo' => 'Ricevuta', 'grezza' => true],
    'elenco-stampa' => ['file' => 'elenco-stampa.php', 'accesso' => 'utente', 'titolo' => 'Elenco', 'grezza' => true],
    'soci-libro' => ['file' => 'soci-libro.php', 'accesso' => 'admin', 'titolo' => 'Libro degli associati', 'grezza' => true],
    'socio-stampa' => ['file' => 'socio-stampa.php', 'accesso' => 'utente', 'titolo' => 'Socio', 'grezza' => true],
    'organi-stampa' => ['file' => 'organi-stampa.php', 'accesso' => 'utente', 'titolo' => 'Organi sociali', 'grezza' => true],
    'delibere-stampa' => ['file' => 'delibere-stampa.php', 'accesso' => 'utente', 'titolo' => 'Delibere', 'grezza' => true],
    'associazione-stampa' => ['file' => 'associazione-stampa.php', 'accesso' => 'utente', 'titolo' => 'Dati associativi', 'grezza' => true],
    'scheda-stampa' => ['file' => 'scheda-stampa.php', 'accesso' => 'utente', 'titolo' => 'Scheda', 'grezza' => true],
    'quote'           => ['file' => 'quote.php',           'accesso' => 'contabile', 'titolo' => 'Quote associative'],
    'associazione'    => ['file' => 'associazione.php',    'accesso' => 'utente', 'titolo' => 'Dati associativi'],
    'associazione-modulo' => ['file' => 'associazione-modulo.php', 'accesso' => 'contabile', 'titolo' => 'Dati dell\'associazione', 'menu' => 'associazione'],
    'affiliazione'    => ['file' => 'affiliazione.php',    'accesso' => 'contabile', 'titolo' => 'Affiliazione', 'menu' => 'associazione'],
    'tesseramenti'    => ['file' => 'tesseramenti.php',    'accesso' => 'admin',  'titolo' => 'Tesseramenti'],
    'tesseramenti-csv' => ['file' => 'tesseramenti-csv.php', 'accesso' => 'admin', 'titolo' => 'Tesseramenti', 'grezza' => true],
    'tesseramenti-stampa' => ['file' => 'tesseramenti-stampa.php', 'accesso' => 'admin', 'titolo' => 'Tesseramenti', 'grezza' => true],
    'tesserino'       => ['file' => 'tesserino.php',       'accesso' => 'utente', 'titolo' => 'Tesserino', 'grezza' => true],
    'corsi'           => ['file' => 'corsi.php', 'accesso' => 'utente', 'titolo' => 'Corsi'],
    'corso'           => ['file' => 'corso.php', 'accesso' => 'utente', 'titolo' => 'Corso', 'menu' => 'corsi'],
    'corso-modulo'    => ['file' => 'corso-modulo.php', 'accesso' => 'utente', 'titolo' => 'Corso', 'menu' => 'corsi'],
    'iscritto'        => ['file' => 'iscritto.php', 'accesso' => 'utente', 'titolo' => 'Iscrizione al corso', 'menu' => 'corsi'],
    'lezione'         => ['file' => 'lezione.php', 'accesso' => 'utente', 'titolo' => 'Lezione', 'menu' => 'corsi'],
    'corso-esiti'     => ['file' => 'corso-esiti.php', 'accesso' => 'utente', 'titolo' => 'Esiti di fine corso', 'menu' => 'corsi'],
    'corso-registro'  => ['file' => 'corso-registro.php', 'accesso' => 'utente', 'titolo' => 'Registro del corso', 'grezza' => true],
    'attestato'       => ['file' => 'attestato.php', 'accesso' => 'utente', 'titolo' => 'Attestato', 'grezza' => true],
    'allievi'         => ['file' => 'allievi.php', 'accesso' => 'utente', 'titolo' => 'Allievi'],
    'allievo'         => ['file' => 'allievo.php', 'accesso' => 'utente', 'titolo' => 'Allievo', 'menu' => 'allievi'],
    'allievo-modulo'  => ['file' => 'allievo-modulo.php', 'accesso' => 'utente', 'titolo' => 'Allievo', 'menu' => 'allievi'],
    'istruttori'      => ['file' => 'istruttori.php', 'accesso' => 'utente', 'titolo' => 'Istruttori'],
    'archivio'        => ['file' => 'archivio.php',        'accesso' => 'utente', 'titolo' => 'Archivio documenti'],
    'documento-modulo' => ['file' => 'documento-modulo.php', 'accesso' => 'utente', 'titolo' => 'Documento', 'menu' => 'archivio'],
    'documento-file'  => ['file' => 'documento-file.php',  'accesso' => 'utente', 'titolo' => 'Documento', 'grezza' => true],
    'archivio-cartelle' => ['file' => 'archivio-cartelle.php', 'accesso' => 'admin', 'titolo' => 'Cartelle dell\'archivio', 'menu' => 'archivio'],
    'archivio-zip'    => ['file' => 'archivio-zip.php',    'accesso' => 'admin',  'titolo' => 'Archivio', 'grezza' => true],
    'foto-socio'      => ['file' => 'foto-socio.php',      'accesso' => 'utente', 'titolo' => 'Foto', 'grezza' => true],
    'organi'          => ['file' => 'organi.php',          'accesso' => 'utente', 'titolo' => 'Organi sociali'],
    'carica-modulo'   => ['file' => 'carica-modulo.php',   'accesso' => 'admin',  'titolo' => 'Carica', 'menu' => 'organi'],
    'organi-configura' => ['file' => 'organi-configura.php', 'accesso' => 'admin', 'titolo' => 'Organi, ruoli e regole', 'menu' => 'organi'],
    'riunioni'        => ['file' => 'riunioni.php',        'accesso' => 'utente', 'titolo' => 'Assemblee e riunioni'],
    'riunione'        => ['file' => 'riunione.php',        'accesso' => 'utente', 'titolo' => 'Riunione', 'menu' => 'riunioni'],
    'riunione-modulo' => ['file' => 'riunione-modulo.php', 'accesso' => 'admin',  'titolo' => 'Convocazione', 'menu' => 'riunioni'],
    'riunione-stampa' => ['file' => 'riunione-stampa.php', 'accesso' => 'utente', 'titolo' => 'Riunione', 'grezza' => true],
    'delibere'        => ['file' => 'delibere.php',        'accesso' => 'utente', 'titolo' => 'Registro delle delibere', 'menu' => 'riunioni'],
    'rimborsi'        => ['file' => 'rimborsi.php',        'accesso' => 'utente', 'titolo' => 'Rimborsi spese'],
    'rimborso'        => ['file' => 'rimborso.php',        'accesso' => 'utente', 'titolo' => 'Nota spese', 'menu' => 'rimborsi'],
    'rimborso-modulo' => ['file' => 'rimborso-modulo.php', 'accesso' => 'utente', 'titolo' => 'Nota spese', 'menu' => 'rimborsi'],
    'rimborso-stampa' => ['file' => 'rimborso-stampa.php', 'accesso' => 'utente', 'titolo' => 'Nota spese', 'grezza' => true],
    'importa'         => ['file' => 'importa.php',         'accesso' => 'admin',  'titolo' => 'Importa una copia', 'menu' => 'configurazione'],
    'soci'            => ['file' => 'soci.php',            'accesso' => 'utente', 'titolo' => 'Soci'],
    'soci-csv'        => ['file' => 'soci-csv.php',        'accesso' => 'utente', 'titolo' => 'Soci', 'grezza' => true],
    'socio-csv'       => ['file' => 'socio-csv.php',       'accesso' => 'utente', 'titolo' => 'Socio', 'grezza' => true],
    'socio'           => ['file' => 'socio.php',           'accesso' => 'utente', 'titolo' => 'Socio', 'menu' => 'soci'],
    'socio-modulo'    => ['file' => 'socio-modulo.php',    'accesso' => 'admin',  'titolo' => 'Socio', 'menu' => 'soci'],
    'controllo'       => ['file' => 'controllo.php',       'accesso' => 'admin',  'titolo' => 'Controllo del server', 'menu' => 'configurazione'],
    'configurazione'  => ['file' => 'configurazione.php',  'accesso' => 'admin',  'titolo' => 'Configurazione'],
    'drive-ritorno'   => ['file' => 'drive-ritorno.php',   'accesso' => 'admin',  'titolo' => 'Google Drive', 'menu' => 'configurazione'],
    'pacchetto'       => ['file' => 'pacchetto.php',       'accesso' => 'admin',  'titolo' => 'Backup completo', 'grezza' => true],
    'backup-scarica'  => ['file' => 'backup-scarica.php',  'accesso' => 'admin',  'titolo' => 'Copia di sicurezza', 'grezza' => true],
    'logo'            => ['file' => 'logo.php',            'accesso' => null,     'titolo' => 'Logo', 'grezza' => true, 'libera' => true],
    'avvio'           => ['file' => 'avvio.php',           'accesso' => 'admin',  'titolo' => 'Avvio guidato', 'menu' => 'configurazione'],
    'utenze'          => ['file' => 'utenze.php',          'accesso' => 'admin',  'titolo' => 'Utenze'],
];

$richiesta = isset($_GET['p']) && is_string($_GET['p']) ? $_GET['p'] : 'home';
if (!isset($pagine[$richiesta])) {
    $richiesta = 'home';
}
$pagina = $pagine[$richiesta];
$utente = Auth::utente();

// --------------------------------------------------------------- controlli

if ($pagina['accesso'] !== null && $utente === null) {
    header('Location: index.php?p=login');
    exit;
}

/*
 * Chi è entrato con una password temporanea la deve cambiare prima di
 * fare qualunque altra cosa, come nell'originale (must_change_password).
 * Uscire resta possibile.
 */
if ($utente !== null && $utente['deve_cambiare_password'] && empty($pagina['libera']) && $richiesta !== 'esci') {
    header('Location: index.php?p=cambia-password');
    exit;
}

if ($richiesta === 'login' && $utente !== null) {
    header('Location: index.php');
    exit;
}

/*
 * Avvio guidato: dopo l'accesso si propone all'admin, una volta per
 * accesso, finché non è concluso (come App.tsx dell'originale).
 */
if ($utente !== null && $richiesta === 'home' && $_SERVER['REQUEST_METHOD'] === 'GET' && Avvio::daProporre()) {
    header('Location: index.php?p=avvio');
    exit;
}

// Specchio su Drive: se la coda aspetta, ci si lavora dopo aver mandato la pagina.
if ($utente !== null) {
    Drive::programma();
}

// Promemoria via email: la prima pagina della giornata li fa partire, chiunque la apra.
Promemoria::programma();

$titolo = $pagina['titolo'];
$paginaAttiva = $pagina['menu'] ?? $richiesta;

// --------------------------------------------------------------- esecuzione

try {
    if ($pagina['accesso'] === 'admin') {
        Permessi::esigiAdmin();
    } elseif ($pagina['accesso'] === 'contabile') {
        Permessi::esigiContabile();
    }
    // Ogni POST porta il gettone, login compreso: un modulo di accesso
    // inviato da un altro sito farebbe entrare l'utente nell'utenza di altri.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        Auth::esigiToken();
    }
    ob_start();
    require __DIR__ . '/app/pagine/' . $pagina['file'];
    if (!empty($pagina['grezza'])) {
        ob_end_flush();
        exit;
    }
    $contenuto = (string) ob_get_clean();
} catch (AuthEccezione $e) {
    ob_end_clean();
    http_response_code(403);
    $titolo = 'Operazione non consentita';
    $contenuto = gicErrore($titolo, $e->getMessage());
} catch (Throwable $e) {
    ob_end_clean();
    http_response_code(500);
    error_log('GIC-PHP: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    $titolo = 'Errore';
    $contenuto = gicErrore('Si è verificato un errore', Config::booleano('sistema.debug')
        ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
        : 'L\'errore è stato registrato nel log del server. Per vedere il dettaglio attiva il debug in config.php.');
}

require __DIR__ . '/app/view/layout.php';

/** Riquadro d'errore. Sta qui perché deve funzionare anche se una classe non si carica. */
function gicErrore(string $titolo, string $messaggio): string
{
    return '<div class="alert alert-danger"><h1 class="h5">' . Testo::esc($titolo) . '</h1>'
         . '<p class="mb-2">' . Testo::esc($messaggio) . '</p>'
         . '<a href="index.php" class="alert-link">Torna alla pagina iniziale</a></div>';
}
