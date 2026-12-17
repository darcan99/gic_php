<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/pacchetto.php
 *  Descrizione ..: Backup completo (R-PAC): crea e scarica il pacchetto,
 *                  lo ripristina, consegna ripristina.php per un server
 *                  nuovo. Solo admin; il modulo sta in Configurazione.
 *  Versione .....: 0.22.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.22.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$torna = static function (): never {
    header('Location: index.php?p=configurazione#pacchetto');
    exit;
};
$campo = static fn(string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (($_GET['scarica'] ?? '') === 'ripristina') {
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="ripristina.php"');
        header('Cache-Control: no-store');
        readfile(GIC_ROOT . '/strumenti/ripristina.php');
        exit;
    }
    $torna();
}

try {
    switch ($campo('azione')) {
        case 'crea':
            $file = Pacchetto::crea($campo('parola'), $campo('conferma'));
            // Il file va al browser a pezzi, non dentro il buffer della pagina: può pesare centinaia di MB.
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/zip');
            header('Content-Length: ' . filesize($file));
            header('Content-Disposition: attachment; filename="' . Pacchetto::nomeFile() . '"');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($file);
            @unlink($file);
            exit;
        case 'ripristina':
            if ($campo('capisco') !== '1') {
                throw new RegolaEccezione('Conferma di aver capito che il ripristino sostituisce tutti i dati di adesso.');
            }
            $caricato = $_FILES['pacchetto'] ?? null;
            $errore = is_array($caricato) ? (int) ($caricato['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
            $temporaneo = null;
            if ($errore === UPLOAD_ERR_INI_SIZE || $errore === UPLOAD_ERR_FORM_SIZE) {
                throw new RegolaEccezione('Il pacchetto è più grande di quanto il server accetta dal browser: caricalo via FTP in dati/pacchetti/ e sceglilo dall\'elenco.');
            }
            if ($errore === UPLOAD_ERR_OK && is_uploaded_file((string) $caricato['tmp_name'])) {
                $temporaneo = Configurazione::cartellaDati('pacchetti') . '/caricato-' . bin2hex(random_bytes(6)) . '.zip';
                move_uploaded_file((string) $caricato['tmp_name'], $temporaneo);
                $percorso = $temporaneo;
            } elseif ($errore === UPLOAD_ERR_NO_FILE && $campo('sul_server') !== '') {
                $percorso = Pacchetto::percorsoSulServer($campo('sul_server'));
            } else {
                throw new RegolaEccezione($errore === UPLOAD_ERR_NO_FILE ? 'Scegli il pacchetto da ripristinare.' : 'Caricamento del pacchetto non riuscito: riprova.');
            }
            try {
                $d = Pacchetto::ripristina($percorso, $campo('parola'));
            } finally {
                if ($temporaneo !== null) {
                    @unlink($temporaneo);
                }
            }
            Auth::logout();
            Auth::messaggio('successo', 'Ripristino completato: i dati sono quelli del ' . Testo::dataOra((string) $d['creato_il'])
                . '. Accedi di nuovo con la password che avevi allora.');
            header('Location: index.php?p=login');
            exit;
        default:
            $torna();
    }
} catch (RegolaEccezione $ex) {
    Auth::messaggio('errore', $ex->getMessage());
    $torna();
}
