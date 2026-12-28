<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/configurazione.php
 *  Descrizione ..: Configurazione, solo admin: permessi del magazzino, nome
 *                  e colori, loghi, visibilità dei soci, copie di sicurezza.
 *
 *                  Ogni sezione ha il suo modulo e la sua «azione»; dopo il
 *                  salvataggio si torna alla stessa sezione (ancora #…).
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.5.0  2026-12-16  D.Candela  Prima stesura.
 *  0.7.0  2026-12-16  D.Candela  Pulsante per importare una copia.
 *  0.8.0  2026-12-16  D.Candela  Pulsante «Avvio guidato».
 *  0.10.0 2026-12-17  D.Candela  Sezione «Contabilità e ricevute».
 *  0.12.0 2026-12-17  D.Candela  Sezione dei rimborsi senza scontrino (art. 17, c. 4, CTS).
 *  0.13.0 2026-12-17  D.Candela  Collegamento a organi, ruoli e regole delle riunioni.
 *  0.14.0 2026-12-17  D.Candela  Sezione Email: server di posta, prova di invio, ultimi invii.
 *  0.21.0 2026-12-17  D.Candela  Sezione Google Drive: credenziali del progetto, collegamento, stato dello specchio.
 *  0.22.0 2026-12-17  D.Candela  Sezione «Backup completo»: pacchetto unico, ripristino, ripristina.php.
 *  0.23.0 2026-12-23  D.Candela  Interruttore «Ognuno modifica solo le proprie relazioni».
 *  0.24.0 2026-12-23  D.Candela  Il modulo delle ricevute sta in app/view/impostazioni-ricevute.php, in comune con la contabilità.
 *  0.28.0 2026-12-23  D.Candela  I dati dell'associazione hanno la loro pagina.
 *  0.35.0 2026-12-23  D.Candela  Collegamento al controllo del server.
 *  0.38.0 2026-12-28  D.Candela  Promemoria automatici.
 *  0.39.0 2026-12-28  D.Candela  Interruttore del certificato medico.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigiAdmin();

const GIC_DETTAGLI_PERMESSI = [
    'tipi_articolo'  => 'Crea, modifica ed elimina le tipologie (corde, moschettoni…) dalla pagina Tipologie.',
    'articoli'       => 'Crea, modifica ed elimina gli articoli del magazzino.',
    'carico_scarico' => 'Registra, modifica ed elimina i movimenti di carico e scarico.',
    'movimentazione' => 'Registra consegne e riconsegne di materiale su attività e progetti.',
];

$errore = '';
$sezioneErrore = '';
$bozza = null;
$bozzaConti = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = is_string($_POST['azione'] ?? null) ? $_POST['azione'] : '';
    $testo = static fn(string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    $sezione = 'configurazione';
    try {
        switch ($azione) {
            case 'livello':
                $sezione = 'permessi';
                Configurazione::impostaLivello($testo('chiave'), $testo('livello'));
                Auth::messaggio('successo', 'Permesso aggiornato: vale da subito per tutti.');
                break;
            case 'gruppo':
            case 'colori-originali':
                $sezione = 'gruppo';
                $bozza = [];
                foreach (['nome_gruppo', 'nome_app', 'sottotitolo'] as $k) {
                    $bozza[$k] = $testo($k);
                }
                foreach (Configurazione::COLORI as $k => [, , $predefinito]) {
                    $bozza[$k] = $azione === 'colori-originali' ? $predefinito : $testo($k);
                }
                Configurazione::salvaGruppo($bozza);
                Auth::messaggio('successo', $azione === 'gruppo' ? 'Nome e colori salvati.' : 'Colori originali ripristinati.');
                break;
            case 'carica-logo':
                $sezione = 'loghi';
                Configurazione::caricaLogo($testo('tipo'), is_array($_FILES['logo'] ?? null) ? $_FILES['logo'] : []);
                Auth::messaggio('successo', 'Logo aggiornato.');
                break;
            case 'rimuovi-logo':
                $sezione = 'loghi';
                Configurazione::rimuoviLogo($testo('tipo'));
                Auth::messaggio('successo', $testo('tipo') === 'stampa' ? 'Le stampe useranno di nuovo il logo dell\'app.' : 'Logo predefinito ripristinato.');
                break;
            case 'interruttore':
                $sezione = ['relazioni_solo_proprie' => 'relazioni', 'certificato_richiesto' => 'certificato'][$testo('chiave')] ?? 'soci';
                Configurazione::impostaInterruttore($testo('chiave'), $testo('acceso') === '1');
                Auth::messaggio('successo', 'Impostazione salvata.');
                break;
            case 'contabilita':
                $sezione = 'contabilita';
                $bozzaConti = $_POST;
                Ricevute::salvaImpostazioni($_POST);
                Auth::messaggio('successo', 'Impostazioni delle ricevute salvate.');
                break;
            case 'autocertificazioni':
                $sezione = 'autocertificazioni';
                $bozzaAutocert = $_POST;
                Rimborsi::salvaAutocert($_POST);
                Auth::messaggio('successo', 'Regole dei rimborsi senza scontrino salvate.');
                break;
            case 'email':
                $sezione = 'email';
                $bozzaEmail = $_POST;
                Posta::salvaImpostazioni($_POST);
                Auth::messaggio('successo', 'Impostazioni della posta salvate.');
                break;
            case 'promemoria':
                $sezione = 'promemoria';
                $bozzaPro = $_POST;
                Promemoria::salva($_POST);
                Auth::messaggio('successo', Promemoria::accesi(Posta::impostazioni()) ? 'Promemoria salvati: partono da domani. Guarda l\'elenco qui sotto.' : 'Promemoria spenti.');
                break;
            case 'email-prova':
                $sezione = 'email';
                $esito = Posta::prova($testo('prova_a'));
                if ($esito['errori'] !== []) {
                    throw new RegolaEccezione('La prova non è partita: ' . $esito['errori'][0]);
                }
                Auth::messaggio('successo', 'Email di prova inviata a ' . $testo('prova_a') . ': controlla la casella (anche nella posta indesiderata).');
                break;
            case 'drive-credenziali':
                $sezione = 'drive';
                Drive::salvaCredenziali($testo('client_id'), $testo('client_secret'));
                Auth::messaggio('successo', 'Credenziali di Google salvate: ora premi «Collega Drive».');
                break;
            case 'drive-collega':
                $sezione = 'drive';
                header('Location: ' . Drive::urlAutorizzazione());
                exit;
            case 'drive-allinea':
                $sezione = 'drive';
                Auth::messaggio('successo', Drive::riallineaTutto() . ' documenti in coda per Drive: si inviano tra poco.');
                break;
            case 'drive-riprova':
                $sezione = 'drive';
                Drive::riprova();
                Auth::messaggio('successo', 'La coda di Drive riparte.');
                break;
            case 'drive-scollega':
                $sezione = 'drive';
                Drive::scollega();
                Auth::messaggio('successo', 'Drive scollegato. I file su Drive sono rimasti dove erano.');
                break;
            case 'crea-backup':
                // Si scarica subito, come nell'originale: la pagina resta questa.
                $id = Backup::crea();
                header('Location: index.php?p=backup-scarica&id=' . $id);
                exit;
            case 'elimina-backup':
                $sezione = 'backup';
                Backup::elimina((int) $testo('id'));
                Auth::messaggio('successo', 'Copia eliminata.');
                break;
            default:
                throw new RegolaEccezione('Azione non riconosciuta.');
        }
        header('Location: index.php?p=configurazione#' . $sezione);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $sezioneErrore = $sezione;
    }
}

$gruppo = Configurazione::gruppo();
$bozza ??= $gruppo;
$livelli = Permessi::livelli();
$copie = Backup::elenco();
$giorni = Backup::giorniDallUltima();
$pacchetti = Pacchetto::sulServer();
$maxPac = Pacchetto::maxCaricamento();
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$avviso = static fn(string $s): string => $errore !== '' && $sezioneErrore === $s
    ? '<div class="alert alert-danger" role="alert" data-gic="errore">' . $e($errore) . '</div>' : '';
$intestazione = static fn(string $icona, string $titolo, string $testo): string =>
    '<h2 class="h5 mb-1"><i class="bi ' . $icona . ' me-1" aria-hidden="true"></i>' . $titolo . '</h2><p class="text-secondary small">' . $testo . '</p>';
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Configurazione</h1>
  <a class="btn btn-sm btn-outline-secondary ms-auto" href="index.php?p=controllo"><i class="bi bi-hdd-network" aria-hidden="true"></i> Controllo del server</a>
  <a class="btn btn-sm btn-outline-secondary" href="index.php?p=avvio" data-gic="apri-avvio"><i class="bi bi-compass" aria-hidden="true"></i> Avvio guidato</a>
</div>
<?php if ($errore !== '' && $sezioneErrore === 'configurazione'): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>

<section id="permessi" class="card card-body mb-4">
  <?= $intestazione('bi-shield-check', 'Permessi del magazzino', 'Scegli chi può compiere ogni operazione. Gli admin possono sempre tutto. «Magazziniere» è un socio con il ruolo di magazziniere attivo e un\'utenza collegata. Le modifiche valgono subito per tutti.') ?>
  <?= $avviso('permessi') ?>
  <?php foreach (Permessi::CHIAVI as $chiave => $nome): ?>
  <form method="post" action="index.php?p=configurazione" class="border-top pt-3 pb-2" data-permesso="<?= $e($chiave) ?>">
    <?= Auth::campoToken() ?>
    <input type="hidden" name="azione" value="livello"><input type="hidden" name="chiave" value="<?= $e($chiave) ?>">
    <div class="fw-semibold"><?= $e($nome) ?></div>
    <p class="small text-secondary mb-2"><?= $e(GIC_DETTAGLI_PERMESSI[$chiave]) ?></p>
    <div class="btn-group flex-wrap" role="group" aria-label="<?= $e($nome) ?>">
      <?php foreach (Configurazione::LIVELLI as $valore => $etichetta): $scelto = ($livelli[$chiave] ?? '') === $valore; ?>
      <button type="submit" name="livello" value="<?= $valore ?>" class="btn btn-sm <?= $scelto ? 'btn-warning fw-semibold' : 'btn-outline-secondary' ?>"<?= $scelto ? ' aria-pressed="true"' : '' ?>><?= $etichetta ?></button>
      <?php endforeach; ?>
    </div>
  </form>
  <?php endforeach; ?>
</section>

<section id="gruppo" class="card card-body mb-4">
  <?= $intestazione('bi-palette', 'Nome e colori', 'Il nome dell\'app e il sottotitolo compaiono nella barra del menu e nel titolo del browser; il nome del gruppo nelle stampe e nei nomi dei file. I colori cambiano tutta l\'app.') ?>
  <?= $avviso('gruppo') ?>
  <form method="post" action="index.php?p=configurazione">
    <?= Auth::campoToken() ?>
    <div class="row g-3">
      <div class="col-md-4"><label class="form-label" for="nome_app">Nome dell'app</label>
        <input class="form-control" id="nome_app" name="nome_app" maxlength="100" required value="<?= $e($bozza['nome_app'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="form-label" for="sottotitolo">Sottotitolo</label>
        <input class="form-control" id="sottotitolo" name="sottotitolo" maxlength="200" value="<?= $e($bozza['sottotitolo'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="form-label" for="nome_gruppo">Nome del gruppo</label>
        <input class="form-control" id="nome_gruppo" name="nome_gruppo" maxlength="200" placeholder="Es. Gruppo Speleologico…" value="<?= $e($bozza['nome_gruppo'] ?? '') ?>"></div>
      <?php foreach (Configurazione::COLORI as $col => [$etichetta, $aiuto]): ?>
      <div class="col-6 col-lg-3">
        <label class="form-label" for="<?= $col ?>"><?= $etichetta ?></label>
        <input class="form-control form-control-color w-100" type="color" id="<?= $col ?>" name="<?= $col ?>" value="<?= $e(strtolower((string) ($bozza[$col] ?? ''))) ?>">
        <div class="form-text"><?= $aiuto ?></div>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-3">
      <button class="btn btn-primary" type="submit" name="azione" value="gruppo">Salva nome e colori</button>
      <button class="btn btn-outline-secondary" type="submit" name="azione" value="colori-originali"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Colori originali</button>
    </div>
  </form>
</section>

<section id="loghi" class="mb-4">
  <?= $avviso('loghi') ?>
  <div class="row g-4">
  <?php foreach ([
      'schermo' => ['Logo dell\'app', 'Si vede nella barra del menu e come icona del browser.', 'Ripristina il logo predefinito'],
      'stampa'  => ['Logo delle stampe', 'Compare nell\'intestazione delle pagine da stampare. Se non ne carichi uno, si usa il logo dell\'app.', 'Usa il logo dell\'app'],
  ] as $tipo => [$nomeLogo, $testo, $ripristina]): $caricato = Configurazione::fileLogo($tipo) !== null; ?>
    <div class="col-md-6"><div class="card card-body h-100" data-logo="<?= $tipo ?>">
      <?= $intestazione('bi-image', $nomeLogo, 'File PNG, massimo 2 MB, meglio con sfondo trasparente. ' . $testo) ?>
      <img src="<?= $e(Configurazione::urlLogo($tipo)) ?>" alt="<?= $e($nomeLogo) ?>" class="gic-anteprima-logo mb-3">
      <form method="post" action="index.php?p=configurazione" enctype="multipart/form-data" class="d-flex flex-wrap gap-2">
        <?= Auth::campoToken() ?>
        <input type="hidden" name="tipo" value="<?= $tipo ?>">
        <input class="form-control form-control-sm" style="max-width: 18rem" type="file" name="logo" accept="image/png" required aria-label="File del <?= $e(mb_strtolower($nomeLogo)) ?>">
        <button class="btn btn-sm btn-primary" type="submit" name="azione" value="carica-logo"><i class="bi bi-upload" aria-hidden="true"></i> Carica</button>
      </form>
      <?php if ($caricato): ?>
      <form method="post" action="index.php?p=configurazione" class="mt-2">
        <?= Auth::campoToken() ?>
        <input type="hidden" name="tipo" value="<?= $tipo ?>">
        <button class="btn btn-sm btn-outline-danger" type="submit" name="azione" value="rimuovi-logo"><i class="bi bi-trash" aria-hidden="true"></i> <?= $ripristina ?></button>
      </form>
      <?php endif; ?>
    </div></div>
  <?php endforeach; ?>
  </div>
</section>

<p class="mb-4"><a class="btn btn-outline-secondary btn-sm" href="index.php?p=organi-configura" data-gic="organi-configura"><i class="bi bi-diagram-3" aria-hidden="true"></i> Organi sociali, ruoli e regole delle riunioni</a></p>

<section id="relazioni" class="card card-body mb-4">
  <?= $intestazione('bi-pencil-square', 'Chi può modificare attività, progetti e uscite', 'Tutti possono sempre leggerle, clonarle, registrarne di nuove e aggiungere uscite a qualunque progetto. La pianificazione resta modificabile da tutti.') ?>
  <?= $avviso('relazioni') ?>
  <?php foreach ([
      'relazioni_solo_proprie' => ['Ognuno modifica solo le proprie', 'Se accesa, modifica ed elimina una relazione solo chi l\'ha compilata; le uscite anche chi ha compilato il progetto. Gli admin possono sempre tutto. Se spenta, ogni utente può modificare ed eliminare quelle di tutti.'],
  ] as $chiave => [$nomeVoce, $testo]): $acceso = (bool) ($gruppo[$chiave] ?? true); ?>
  <form method="post" action="index.php?p=configurazione" class="d-flex justify-content-between align-items-start gap-3 border-top pt-3 pb-2" data-interruttore="<?= $chiave ?>">
    <?= Auth::campoToken() ?>
    <input type="hidden" name="azione" value="interruttore"><input type="hidden" name="chiave" value="<?= $chiave ?>">
    <input type="hidden" name="acceso" value="<?= $acceso ? '0' : '1' ?>">
    <div><div class="fw-semibold"><?= $nomeVoce ?></div><p class="small text-secondary mb-0"><?= $testo ?></p></div>
    <button type="submit" role="switch" aria-checked="<?= $acceso ? 'true' : 'false' ?>" aria-label="<?= $e($nomeVoce) ?>"
      class="btn btn-sm text-nowrap <?= $acceso ? 'btn-success' : 'btn-outline-secondary' ?>"><?= $acceso ? 'Accesa' : 'Spenta' ?></button>
  </form>
  <?php endforeach; ?>
</section>

<section id="soci" class="card card-body mb-4">
  <?= $intestazione('bi-people', 'Visibilità dei soci per gli utenti semplici', 'Gli admin vedono sempre tutto. La data di nascita resta visibile solo all\'admin e al socio stesso.') ?>
  <?= $avviso('soci') ?>
  <?php foreach ([
      'pagina_soci_utenti'   => ['Voce «Soci» nel menu', 'Se spenta, gli utenti semplici non vedono la pagina Soci (i nomi restano nei campi di scelta, per esempio i partecipanti). La propria scheda resta raggiungibile.'],
      'contatti_soci_utenti' => ['Email e telefono dei soci visibili a tutti', 'Se spenta, ognuno vede solo i propri contatti. Se accesa, gli utenti semplici li vedono nella scheda di ogni socio.'],
  ] as $chiave => [$nomeVoce, $testo]): $acceso = (bool) ($gruppo[$chiave] ?? false); ?>
  <form method="post" action="index.php?p=configurazione" class="d-flex justify-content-between align-items-start gap-3 border-top pt-3 pb-2" data-interruttore="<?= $chiave ?>">
    <?= Auth::campoToken() ?>
    <input type="hidden" name="azione" value="interruttore"><input type="hidden" name="chiave" value="<?= $chiave ?>">
    <input type="hidden" name="acceso" value="<?= $acceso ? '0' : '1' ?>">
    <div><div class="fw-semibold"><?= $nomeVoce ?></div><p class="small text-secondary mb-0"><?= $testo ?></p></div>
    <button type="submit" role="switch" aria-checked="<?= $acceso ? 'true' : 'false' ?>" aria-label="<?= $e($nomeVoce) ?>"
      class="btn btn-sm text-nowrap <?= $acceso ? 'btn-success' : 'btn-outline-secondary' ?>"><?= $acceso ? 'Accesa' : 'Spenta' ?></button>
  </form>
  <?php endforeach; ?>
</section>

<section id="certificato" class="card card-body mb-4">
  <?= $intestazione('bi-heart-pulse', 'Certificato medico dei soci', 'La scadenza si scrive nella scheda del socio ed è sempre facoltativa. La vedono solo il socio e gli admin.') ?>
  <?= $avviso('certificato') ?>
  <?php $acceso = !empty($gruppo['certificato_richiesto']); ?>
  <form method="post" action="index.php?p=configurazione" class="d-flex justify-content-between align-items-start gap-3 border-top pt-3 pb-2" data-interruttore="certificato_richiesto">
    <?= Auth::campoToken() ?>
    <input type="hidden" name="azione" value="interruttore"><input type="hidden" name="chiave" value="certificato_richiesto">
    <input type="hidden" name="acceso" value="<?= $acceso ? '0' : '1' ?>">
    <div><div class="fw-semibold">Lo chiediamo a tutti i soci</div><p class="small text-secondary mb-0">Se accesa, a chi manca o è scaduto si dice nella pagina iniziale, e gli admin hanno l'elenco fra le cose da fare. Non blocca mai niente.</p></div>
    <button type="submit" role="switch" aria-checked="<?= $acceso ? 'true' : 'false' ?>" aria-label="Lo chiediamo a tutti i soci"
      class="btn btn-sm text-nowrap <?= $acceso ? 'btn-success' : 'btn-outline-secondary' ?>"><?= $acceso ? 'Accesa' : 'Spenta' ?></button>
  </form>
</section>

<?php $ci = is_array($bozzaConti) && $sezioneErrore === 'contabilita' ? $bozzaConti + Ricevute::impostazioni() : Ricevute::impostazioni(); ?>
<section id="contabilita" class="card card-body mb-4">
  <?= $intestazione('bi-receipt', 'Contabilità e ricevute', 'Firma e regime dell\'imposta di bollo. Valgono per le ricevute emesse da ora in poi: quelle già emesse restano come sono.') ?>
  <?= $avviso('contabilita') ?>
  <?php $ciAzione = 'configurazione'; require GIC_ROOT . '/app/view/impostazioni-ricevute.php'; ?>
</section>

<?php
$ac = Rimborsi::autocert();
if (isset($bozzaAutocert) && $sezioneErrore === 'autocertificazioni') {
    $ac = ['attive' => !empty($bozzaAutocert['autocert_attive']), 'delibera' => (string) ($bozzaAutocert['autocert_delibera'] ?? ''),
           'tipologie' => preg_split('/\R/', (string) ($bozzaAutocert['autocert_tipologie'] ?? '')), 'giorno' => (string) ($bozzaAutocert['autocert_limite_giorno'] ?? ''), 'mese' => (string) ($bozzaAutocert['autocert_limite_mese'] ?? '')];
}
$importoCampo = static fn(string $v): string => str_contains($v, ',') || $v === '' ? $v : Contabilita::euro($v);
?>
<section id="autocertificazioni" class="card card-body mb-4">
  <?= $intestazione('bi-pen', 'Rimborsi ai volontari senza scontrino', 'L\'art. 17, comma 4, del D.Lgs. 117/2017 ammette il rimborso su autocertificazione (art. 46 DPR 445/2000) fino a 10 € al giorno e 150 € al mese per volontario, per le tipologie di spesa e di attività stabilite con delibera dell\'organo sociale. Senza delibera le note spese accettano solo spese con scontrino.') ?>
  <?= $avviso('autocertificazioni') ?>
  <form method="post" action="index.php?p=configurazione#autocertificazioni" data-gic="autocertificazioni">
    <?= Auth::campoToken() ?>
    <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" id="autocert_attive" name="autocert_attive" value="1"<?= $ac['attive'] ? ' checked' : '' ?>>
      <label class="form-check-label" for="autocert_attive">Ammetti le spese autocertificate nelle note spese</label></div>
    <div class="row g-3">
      <div class="col-12"><label class="form-label" for="autocert_delibera">Delibera</label>
        <input class="form-control" id="autocert_delibera" name="autocert_delibera" maxlength="255" value="<?= $e($ac['delibera']) ?>" placeholder="Es. Delibera del Consiglio direttivo del 15/01/2026, verbale n. 3">
        <div class="form-text">Si stampa sulla nota spese, nella dichiarazione del socio.</div></div>
      <div class="col-md-8"><label class="form-label" for="autocert_tipologie">Tipologie di spesa ammesse, una per riga</label>
        <textarea class="form-control" id="autocert_tipologie" name="autocert_tipologie" rows="4" placeholder="Carburante per le uscite in grotta&#10;Pedaggi e parcheggi per le uscite&#10;Carburo per le esplorazioni"><?= $e(implode("\n", $ac['tipologie'])) ?></textarea>
        <div class="form-text">Come scritte nella delibera. Togliere una tipologia non cambia le note già presentate.</div></div>
      <div class="col-md-2"><label class="form-label" for="autocert_limite_giorno">Al giorno (€)</label>
        <input class="form-control text-end" id="autocert_limite_giorno" name="autocert_limite_giorno" inputmode="decimal" value="<?= $e($importoCampo($ac['giorno'])) ?>">
        <div class="form-text">Al più 10,00.</div></div>
      <div class="col-md-2"><label class="form-label" for="autocert_limite_mese">Al mese (€)</label>
        <input class="form-control text-end" id="autocert_limite_mese" name="autocert_limite_mese" inputmode="decimal" value="<?= $e($importoCampo($ac['mese'])) ?>">
        <div class="form-text">Al più 150,00.</div></div>
    </div>
    <p class="small text-body-secondary mt-3 mb-0">Le regole vanno verificate con chi segue i conti dell'associazione: GIC-PHP applica i limiti, non dà consulenza. I rimborsi forfettari restano vietati (art. 17, comma 3).</p>
    <button class="btn btn-primary mt-3" type="submit" name="azione" value="autocertificazioni">Salva</button>
  </form>
</section>

<?php
$em = Posta::impostazioni();
if (isset($bozzaEmail)) {
    $em = array_merge($em, array_map(static fn($v) => is_string($v) ? $v : '', array_intersect_key($bozzaEmail, $em)));
}
$appCorrente = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . preg_replace('/[^A-Za-z0-9.:\[\]-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'))
    . rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
$invii = Posta::registro(10);
?>
<section id="email" class="card card-body mb-4">
  <?= $intestazione('bi-envelope', 'Email', 'Per inviare le convocazioni di assemblee e riunioni ai soci che hanno l\'indirizzo nella scheda. Con la posta dell\'hosting basta il mittente; con un server SMTP (quello della casella dell\'associazione) servono server, porta, utente e password.') ?>
  <?= $avviso('email') ?>
  <form method="post" action="index.php?p=configurazione#email" data-gic="email">
    <?= Auth::campoToken() ?>
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label" for="modo">Invio</label>
        <select class="form-select" id="modo" name="modo"><?php foreach (Posta::MODI as $k => $t): ?><option value="<?= $k ?>"<?= $em['modo'] === $k ? ' selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label" for="indirizzo_app">Indirizzo di GIC-PHP</label>
        <input class="form-control" id="indirizzo_app" name="indirizzo_app" maxlength="255" value="<?= $e($em['indirizzo_app'] ?? '') ?>" placeholder="<?= $e($appCorrente) ?>">
        <div class="form-text">Per il collegamento alla riunione nelle email. Vuoto: nessun collegamento.</div></div>
      <div class="col-md-4"><label class="form-label" for="mittente_email">Mittente</label>
        <input class="form-control" type="email" id="mittente_email" name="mittente_email" maxlength="254" value="<?= $e($em['mittente_email'] ?? '') ?>" placeholder="segreteria@gruppo.it"></div>
      <div class="col-md-4"><label class="form-label" for="mittente_nome">Nome del mittente</label>
        <input class="form-control" id="mittente_nome" name="mittente_nome" maxlength="150" value="<?= $e($em['mittente_nome'] ?? '') ?>" placeholder="<?= $e($gruppo['nome_gruppo'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="form-label" for="rispondi_a">Risposte a</label>
        <input class="form-control" type="email" id="rispondi_a" name="rispondi_a" maxlength="254" value="<?= $e($em['rispondi_a'] ?? '') ?>" placeholder="Se diverso dal mittente"></div>
    </div>
    <fieldset class="border rounded p-3 mt-3"><legend class="fs-6 float-none w-auto px-1 mb-0">Server SMTP</legend>
      <div class="row g-3">
        <div class="col-md-5"><label class="form-label" for="smtp_host">Server</label>
          <input class="form-control" id="smtp_host" name="smtp_host" maxlength="255" value="<?= $e($em['smtp_host'] ?? '') ?>" placeholder="smtp.esempio.it"></div>
        <div class="col-4 col-md-2"><label class="form-label" for="smtp_porta">Porta</label>
          <input class="form-control" inputmode="numeric" id="smtp_porta" name="smtp_porta" value="<?= $e((string) ($em['smtp_porta'] ?? 587)) ?>"></div>
        <div class="col-8 col-md-5"><label class="form-label" for="smtp_sicurezza">Protezione</label>
          <select class="form-select" id="smtp_sicurezza" name="smtp_sicurezza"><?php foreach (Posta::SICUREZZE as $k => $t): ?><option value="<?= $k ?>"<?= ($em['smtp_sicurezza'] ?? 'starttls') === $k ? ' selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label" for="smtp_utente">Utente</label>
          <input class="form-control" id="smtp_utente" name="smtp_utente" maxlength="254" autocomplete="off" value="<?= $e($em['smtp_utente'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label" for="smtp_password">Password</label>
          <input class="form-control" type="password" id="smtp_password" name="smtp_password" autocomplete="new-password" placeholder="<?= $em['ha_password'] ? 'Salvata: lascia vuoto per tenerla' : '' ?>">
          <?php if ($em['ha_password']): ?><div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="togli_password" name="togli_password" value="1"><label class="form-check-label small" for="togli_password">Togli la password salvata</label></div><?php endif; ?>
          <div class="form-text">Si salva cifrata. Non entra nella copia di sicurezza JSON (dopo averla importata altrove va riscritta); il backup completo invece la porta con sé.</div></div>
      </div>
    </fieldset>
    <button class="btn btn-primary mt-3" type="submit" name="azione" value="email">Salva</button>
  </form>
  <?php if ($em['modo'] !== 'spento'): ?>
  <form method="post" action="index.php?p=configurazione#email" class="row g-2 align-items-end mt-3 border-top pt-3" data-gic="email-prova">
    <?= Auth::campoToken() ?>
    <div class="col-md-6"><label class="form-label small" for="prova_a">Invia una email di prova a</label>
      <input class="form-control" type="email" id="prova_a" name="prova_a" required value="<?= $e(Auth::utente()['email'] ?? '') ?>"></div>
    <div class="col-md-3"><button class="btn btn-outline-primary w-100" type="submit" name="azione" value="email-prova"><i class="bi bi-send" aria-hidden="true"></i> Prova</button></div>
  </form>
  <?php endif; ?>
  <?php if ($invii !== []): ?>
  <details class="mt-3"><summary class="small">Ultimi invii</summary>
    <ul class="list-group list-group-flush small mt-2" data-gic="registro-email">
      <?php foreach ($invii as $i): ?>
      <li class="list-group-item px-0"><?= $e(Testo::dataOra((string) $i['inviata_il'])) ?> · <?= $e($i['nome'] ? $i['nome'] . ' <' . $i['destinatario'] . '>' : $i['destinatario']) ?> · <?= $e($i['oggetto']) ?>
        <?= $i['esito'] === 'inviata' ? '<span class="badge text-bg-success">inviata</span>' : '<span class="badge text-bg-danger">errore</span> ' . $e($i['errore']) ?></li>
      <?php endforeach; ?>
    </ul>
  </details>
  <?php endif; ?>
</section>

<?php
$pro = Posta::impostazioni();
$proAccesi = Promemoria::accesi($pro);
$proFermi = Promemoria::fermi($pro);
$proGiorno = ($pro['pro_ultimo'] ?? '') >= date('Y-m-d') ? date('Y-m-d', strtotime('+1 day')) : date('Y-m-d');
$proElenco = $proAccesi && !$proFermi && Posta::attiva() ? Promemoria::daMandare($proGiorno) : null;
if (isset($bozzaPro)) {
    $pro = array_merge($pro, array_fill_keys(array_keys(Promemoria::TIPI), 0), array_map(static fn($v) => is_string($v) ? $v : '', array_intersect_key($bozzaPro, $pro)));
}
$mesi = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
?>
<section id="promemoria" class="card card-body mb-4" data-gic="promemoria">
  <?= $intestazione('bi-bell', 'Promemoria automatici', 'Email che partono da sole, una volta al giorno tra le 8 e le 20, quando qualcuno apre il gestionale. Se in un giorno non lo apre nessuno, partono il giorno dopo.') ?>
  <?= $avviso('promemoria') ?>
  <?php if ($proFermi): ?><div class="alert alert-warning" data-gic="promemoria-fermi">Sono fermi, perché questa installazione è una copia o è stata spostata. Se è quella vera, premi «Salva».</div>
  <?php elseif ($proAccesi && $pro['pro_esito'] !== null): ?><div class="alert alert-warning" data-gic="promemoria-esito">Ultimo giro, <?= Viste::data($pro['pro_ultimo']) ?>: <?= $e($pro['pro_esito']) ?></div><?php endif; ?>
  <form method="post" action="index.php?p=configurazione#promemoria">
    <?= Auth::campoToken() ?>
    <?php foreach (Promemoria::TIPI as $k => [$nomeP, $testoP]): ?>
    <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="<?= $k ?>" name="<?= $k ?>" value="1"<?= (int) $pro[$k] === 1 ? ' checked' : '' ?>>
      <label class="form-check-label" for="<?= $k ?>"><?= $e($nomeP) ?></label><div class="form-text mt-0"><?= $e($testoP) ?></div></div>
    <?php endforeach; ?>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-3"><label for="pro_giorno">Quote e tessere dal</label>
      <input class="form-control" style="width: 5rem" type="number" min="1" max="31" id="pro_giorno" name="pro_giorno" value="<?= $e((string) $pro['pro_giorno']) ?>">
      <select class="form-select" style="width: auto" name="pro_mese" aria-label="Mese"><?php foreach ($mesi as $i => $m): ?><option value="<?= $i + 1 ?>"<?= (int) $pro['pro_mese'] === $i + 1 ? ' selected' : '' ?>><?= $m ?></option><?php endforeach; ?></select></div>
    <button class="btn btn-primary mt-3" type="submit" name="azione" value="promemoria">Salva</button>
  </form>
  <?php if ($proElenco !== null): $quanti = count($proElenco['messaggi']); ?>
  <div class="border-top mt-3 pt-3 small" data-gic="promemoria-elenco">
    <?php if ($quanti === 0): ?><p class="mb-1">Per il <?= Viste::data($proGiorno) ?> non c'è niente da mandare.</p>
    <?php else: ?>
    <details><summary>Il <?= Viste::data($proGiorno) ?> <?= $quanti === 1 ? 'parte 1 promemoria' : 'partono ' . min($quanti, Promemoria::AL_GIORNO) . ' promemoria' ?><?= $quanti > Promemoria::AL_GIORNO ? ', gli altri ' . ($quanti - Promemoria::AL_GIORNO) . ' nei giorni dopo' : '' ?></summary>
      <ul class="mt-2 mb-1"><?php foreach ($proElenco['messaggi'] as $m): ?><li><?= $e($m['nome']) ?>: <?= $e($m['oggetto']) ?></li><?php endforeach; ?></ul></details>
    <?php endif; ?>
    <?php if ($proElenco['senza'] !== []): ?><p class="mb-0 text-body-secondary">Senza email, quindi da avvisare a voce: <?= $e(implode('; ', $proElenco['senza'])) ?>.</p><?php endif; ?>
  </div>
  <?php endif; ?>
</section>

<?php $dr = Drive::impostazioni(); $drCollegato = Drive::collegato(); $drStato = $drCollegato ? Drive::stato() : null; ?>
<section id="drive" class="card card-body mb-4" data-gic="drive">
  <?= $intestazione('bi-google', 'Google Drive', 'Specchio dell\'archivio documenti su Drive, a senso unico: ogni documento caricato, spostato o eliminato qui si aggiorna anche lì. Su Drive due cartelle: «Archivio», da condividere con i soci se vuoi, e «Riservati», con i documenti solo admin, da non condividere mai. Quello che cambi a mano su Drive non torna qui.') ?>
  <?= $avviso('drive') ?>
  <?php if ($drCollegato): ?>
  <p class="mb-2" data-gic="drive-collegato"><span class="badge text-bg-success">Collegato</span> all'account <strong><?= $e($dr['account_email']) ?></strong> dal <?= $e(Csv::data(substr((string) $dr['collegato_il'], 0, 10))) ?>.</p>
  <ul class="small mb-2">
    <li><a href="<?= $e(Drive::linkCartella($dr['id_radice_archivio'])) ?>" target="_blank" rel="noopener">Cartella Archivio</a> — condividila con i soci da Drive, in sola lettura.</li>
    <li><a href="<?= $e(Drive::linkCartella($dr['id_radice_riservati'])) ?>" target="_blank" rel="noopener">Cartella Riservati</a> — certificati, documenti degli allievi e tutto ciò che è «solo admin».</li>
  </ul>
  <p class="small" data-gic="drive-stato"><?= (int) $drStato['inviati'] ?> documenti su Drive · <?= (int) $drStato['in_coda'] ?> in coda</p>
  <?php if ($drStato['errori'] !== []): ?>
  <div class="alert alert-warning small" data-gic="drive-errori"><strong>Non ancora inviati:</strong>
    <ul class="mb-0"><?php foreach ($drStato['errori'] as $x): ?><li><?= $e($x['titolo'] ?? 'documento eliminato') ?> — <?= $e($x['errore']) ?> (tentativo <?= (int) $x['tentativi'] ?>, si riprova alle <?= $e(substr((string) $x['prossimo'], 11, 5)) ?>)</li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <div class="d-flex flex-wrap gap-2">
    <form method="post" action="index.php?p=configurazione#drive"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="drive-riprova"><button class="btn btn-sm btn-outline-primary" type="submit">Riprova ora</button></form>
    <form method="post" action="index.php?p=configurazione#drive"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="drive-allinea"><button class="btn btn-sm btn-outline-primary" type="submit" data-gic="drive-allinea">Riallinea tutto</button></form>
    <details class="d-inline-block"><summary class="btn btn-sm btn-outline-danger">Scollega</summary>
      <form method="post" action="index.php?p=configurazione#drive" class="card card-body mt-2" style="max-width: 26rem"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="drive-scollega">
        <p class="small mb-2">I file restano su Drive, ma GIC smette di aggiornarli e dimentica dove sono. Ricollegando lo stesso account si riparte da lì.</p>
        <button class="btn btn-sm btn-danger" type="submit" data-gic="drive-scollega">Scollega Drive</button></form></details>
  </div>
  <?php else: ?>
  <details class="mb-3"<?= Drive::configurato() ? '' : ' open' ?>><summary class="small fw-semibold">Come si prepara (una volta sola, circa dieci minuti)</summary>
    <ol class="small mt-2">
      <li>Entra con l'account Google del gruppo in <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">console.cloud.google.com</a> e crea un progetto (es. «GIC»).</li>
      <li>In «API e servizi → Libreria» abilita la <strong>Google Drive API</strong>.</li>
      <li>In «Schermata consenso OAuth» (o «Google Auth Platform»): tipo <em>Esterno</em>, nome dell'app, la tua email; tra gli ambiti aggiungi <code>…/auth/drive.file</code>. Poi <strong>pubblica l'app</strong> («In produzione»): finché resta «In prova» il permesso scade dopo 7 giorni.</li>
      <li>In «Credenziali → Crea credenziali → ID client OAuth», tipo <em>Applicazione web</em>; tra gli «URI di reindirizzamento autorizzati» incolla esattamente:<br><code data-gic="drive-ritorno"><?= $e(Drive::indirizzoRitorno()) ?></code><br>(Google lo accetta solo in https, salvo <code>localhost</code>.)</li>
      <li>Copia qui sotto l'ID client e il segreto client, salva e premi «Collega Drive».</li>
    </ol></details>
  <form method="post" action="index.php?p=configurazione#drive" class="row g-3 align-items-end" data-gic="drive-credenziali">
    <?= Auth::campoToken() ?><input type="hidden" name="azione" value="drive-credenziali">
    <div class="col-md-6"><label class="form-label" for="drive_client_id">ID client</label>
      <input class="form-control" id="drive_client_id" name="client_id" maxlength="255" value="<?= $e($dr['client_id'] ?? '') ?>" placeholder="…apps.googleusercontent.com"></div>
    <div class="col-md-4"><label class="form-label" for="drive_segreto">Segreto client</label>
      <input class="form-control" type="password" id="drive_segreto" name="client_secret" maxlength="200" autocomplete="off" placeholder="<?= Drive::configurato() ? 'già salvato: lascia vuoto per tenerlo' : '' ?>"></div>
    <div class="col-md-2"><button class="btn btn-outline-primary w-100" type="submit">Salva</button></div>
  </form>
  <?php if (Drive::configurato()): ?>
  <form method="post" action="index.php?p=configurazione#drive" class="mt-3"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="drive-collega">
    <button class="btn btn-primary" type="submit" data-gic="drive-collega"><i class="bi bi-google" aria-hidden="true"></i> Collega Drive</button>
    <span class="small text-body-secondary ms-2">Si apre Google: entra con l'account del gruppo e concedi l'accesso ai file creati da GIC.</span></form>
  <?php endif; ?>
  <?php endif; ?>
</section>

<section id="backup" class="card card-body mb-4">
  <?= $intestazione('bi-database', 'Copie di sicurezza', 'Salva una copia di tutte le tabelle nel database (si conservano le ultime ' . Backup::CONSERVATE . ') e la scarica sul tuo computer come file. Le password non entrano nella copia. Conserva la copia anche fuori dal server: scaricane una dopo le modifiche importanti e a fine anno.') ?>
  <?= $avviso('backup') ?>
  <?php if ($giorni === null || $giorni > Backup::GIORNI_AVVISO): ?>
  <div class="alert alert-warning py-2"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
    <?= $giorni === null ? 'Non è ancora stata fatta nessuna copia.' : "L'ultima copia risale a $giorni giorni fa." ?></div>
  <?php endif; ?>
  <form method="post" action="index.php?p=configurazione" class="mb-3">
    <?= Auth::campoToken() ?>
    <button class="btn btn-primary" type="submit" name="azione" value="crea-backup"><i class="bi bi-download" aria-hidden="true"></i> Crea copia e scarica</button>
    <a class="btn btn-outline-secondary" href="index.php?p=importa"><i class="bi bi-upload" aria-hidden="true"></i> Importa una copia…</a>
  </form>
  <?php if ($copie !== []): ?>
  <ul class="list-group">
    <?php foreach ($copie as $c): ?>
    <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2" data-backup="<?= (int) $c['id'] ?>">
      <div><div><?= $e(Testo::dataOra((string) $c['creato_il'])) ?></div>
        <div class="small text-secondary"><?= (int) $c['righe'] ?> righe<?= $c['versione_app'] ? ' · versione ' . $e($c['versione_app']) : '' ?></div></div>
      <div class="d-flex gap-2">
        <a class="btn btn-sm btn-outline-primary" href="index.php?p=backup-scarica&amp;id=<?= (int) $c['id'] ?>"><i class="bi bi-download" aria-hidden="true"></i> Scarica</a>
        <details class="d-inline-block">
          <summary class="btn btn-sm btn-outline-danger">Elimina</summary>
          <form method="post" action="index.php?p=configurazione" class="mt-2">
            <?= Auth::campoToken() ?>
            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit" name="azione" value="elimina-backup">Conferma eliminazione</button>
          </form>
        </details>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<section id="pacchetto" class="card card-body mb-4" data-gic="pacchetto">
  <?= $intestazione('bi-box-seam', 'Backup completo', 'Un file unico con tutto: database con le password, archivio dei documenti, loghi, foto e l\'applicativo stesso. Si ripristina da qui, oppure su un server nuovo con ripristina.php. Conservalo in un posto sicuro: chi lo apre ha tutti i dati del gruppo.') ?>
  <form method="post" action="index.php?p=pacchetto" class="row g-2 align-items-end mb-3">
    <?= Auth::campoToken() ?><input type="hidden" name="azione" value="crea">
    <div class="col-md-4"><label class="form-label" for="pac_parola">Parola d'ordine <span class="text-body-secondary">(facoltativa)</span></label>
      <input class="form-control" type="password" id="pac_parola" name="parola" minlength="<?= Pacchetto::PAROLA_MINIMA ?>" autocomplete="new-password"></div>
    <div class="col-md-4"><label class="form-label" for="pac_conferma">Ripetila</label>
      <input class="form-control" type="password" id="pac_conferma" name="conferma" autocomplete="new-password"></div>
    <div class="col-md-4"><button class="btn btn-primary w-100" type="submit" data-gic="crea-pacchetto"><i class="bi bi-download" aria-hidden="true"></i> Crea e scarica</button></div>
    <div class="col-12 form-text">Con la parola d'ordine il contenuto è cifrato (AES-256; si apre anche con 7-Zip). Almeno <?= Pacchetto::PAROLA_MINIMA ?> caratteri. Se la perdi, il pacchetto non si apre più.</div>
  </form>
  <details>
    <summary class="fw-semibold">Ripristina un pacchetto</summary>
    <div class="alert alert-warning mt-2 py-2 small"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
      Il ripristino <strong>sostituisce tutti i dati e i file di adesso</strong> con quelli del pacchetto, utenze e password comprese. Prima si salva da sé una copia di sicurezza dei dati attuali (senza i file). Poi bisogna accedere di nuovo.</div>
    <form method="post" action="index.php?p=pacchetto" enctype="multipart/form-data" class="row g-2">
      <?= Auth::campoToken() ?><input type="hidden" name="azione" value="ripristina">
      <div class="col-md-6"><label class="form-label" for="pac_file">Pacchetto (.zip)</label>
        <input class="form-control" type="file" id="pac_file" name="pacchetto" accept=".zip,application/zip">
        <div class="form-text">Il server accetta dal browser fino a <?= $maxPac > 0 ? $e(number_format($maxPac / 1048576, 0, ',', '.')) . ' MB' : '?' ?>. Se è più grande, caricalo via FTP nella cartella <code>dati/pacchetti/</code> e sceglilo qui sotto.</div></div>
      <?php if ($pacchetti !== []): ?>
      <div class="col-md-6"><label class="form-label" for="pac_server">…oppure uno già sul server</label>
        <select class="form-select" id="pac_server" name="sul_server"><option value="">—</option>
          <?php foreach ($pacchetti as $p): ?><option value="<?= $e($p['nome']) ?>"><?= $e($p['nome']) ?> (<?= $e(number_format($p['byte'] / 1048576, 1, ',', '.')) ?> MB)</option><?php endforeach; ?>
        </select></div>
      <?php endif; ?>
      <div class="col-md-6"><label class="form-label" for="pac_parola_r">Parola d'ordine, se è cifrato</label>
        <input class="form-control" type="password" id="pac_parola_r" name="parola" autocomplete="off"></div>
      <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="pac_capisco" name="capisco" value="1" required>
        <label class="form-check-label" for="pac_capisco">Ho capito che i dati di adesso saranno sostituiti</label></div></div>
      <div class="col-12"><button class="btn btn-danger" type="submit" data-gic="ripristina-pacchetto"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Ripristina</button></div>
    </form>
  </details>
  <details class="mt-2">
    <summary class="fw-semibold">Su un server nuovo</summary>
    <ol class="small mt-2 mb-0">
      <li>Crea un database MySQL o MariaDB vuoto dal pannello dell'hosting.</li>
      <li>Carica nella cartella del sito, via FTP, il pacchetto e <a href="index.php?p=pacchetto&amp;scarica=ripristina" data-gic="scarica-ripristina">ripristina.php</a>.</li>
      <li>Apri <code>ripristina.php</code> dal browser, scrivi i dati del database e, se serve, la parola d'ordine.</li>
      <li>Alla fine ripristina.php cancella sé stesso e il pacchetto. Si entra con le stesse utenze di prima.</li>
    </ol>
  </details>
</section>
