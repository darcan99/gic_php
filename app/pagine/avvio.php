<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/avvio.php
 *  Descrizione ..: Avvio guidato, solo admin: dieci passi come
 *                  nell'originale. Al posto della finestra sopra le pagine
 *                  è una pagina a sé; i pulsanti «Apri …» portano alla
 *                  pagina giusta e lasciano il pulsante fisso «Torna
 *                  all'avvio guidato» (vedi app/lib/Avvio.php).
 *
 *                  ?passo=N        passo da mostrare (da 0)
 *                  ?vai=CHIAVE     va a Avvio::DESTINAZIONI[CHIAVE]
 *                  ?tardi=1        «Più tardi»
 *                  POST collega    F-27, collega l'account dell'admin a un socio
 *                  POST concludi   avvio_completato = 1
 *  Versione .....: 0.8.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.8.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigiAdmin();
$errore = '';
$numero = static fn(mixed $v): int => is_string($v) && ctype_digit($v) ? (int) $v : 0;
const GIC_PASSI_AVVIO = 10;
$passo = min($numero($_GET['passo'] ?? null), GIC_PASSI_AVVIO - 1);

if (isset($_GET['tardi'])) {
    Avvio::rimanda();
    header('Location: index.php');
    exit;
}
if (is_string($_GET['vai'] ?? null) && isset(Avvio::DESTINAZIONI[$_GET['vai']])) {
    Avvio::riduci($passo);
    header('Location: ' . Avvio::DESTINAZIONI[$_GET['vai']]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        switch ($_POST['azione'] ?? '') {
            case 'collega':
                Utenti::collegaMioAccount($numero($_POST['id_socio'] ?? null));
                Auth::messaggio('successo', 'Il tuo account è collegato al tuo socio.');
                header('Location: index.php?p=avvio&passo=' . $passo);
                exit;
            case 'concludi':
                Avvio::concludi();
                Auth::messaggio('successo', 'Avvio guidato concluso. Lo ritrovi in Configurazione, se ti serve di nuovo.');
                header('Location: index.php');
                exit;
            default:
                throw new RegolaEccezione('Azione non riconosciuta.');
        }
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$stato = Avvio::stato();
$gruppo = Configurazione::gruppo();
$utente = Auth::utente();
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$vai = static fn(string $chiave, string $testo): string => '<a class="btn btn-primary" data-gic="vai" href="index.php?p=avvio&amp;vai=' . $chiave . '&amp;passo=' . $passo
    . '">' . $testo . ' <i class="bi bi-chevron-right" aria-hidden="true"></i></a>';
$nota = static fn(string $t): string => '<p class="text-body-secondary">' . $t . '</p>';

// Collegamento dell'account (passo 7).
if ($utente['id_socio'] !== null) {
    $collega = '<p class="text-success fw-semibold">Fatto: il tuo account è collegato a ' . $e($utente['label_socio']) . '.</p>';
} elseif ($stato['soci'] === 0) {
    $collega = $nota('Il tuo accesso non è ancora collegato a un socio. Prima inserisci almeno il tuo socio (passo precedente).');
} else {
    $opzioni = '';
    foreach (Db::righe('SELECT s.id_socio, s.label_socio FROM soci s LEFT JOIN utenti u ON u.id_socio = s.id_socio
                         WHERE u.id_utente IS NULL ORDER BY s.label_socio') as $s) {
        $opzioni .= '<option value="' . (int) $s['id_socio'] . '">' . $e($s['label_socio']) . '</option>';
    }
    $collega = '<p>Il tuo accesso di amministratore non è ancora collegato a un socio: collegandolo, l\'app sa chi sei (per esempio come compilatore delle relazioni).</p>'
        . '<form method="post" action="index.php?p=avvio&amp;passo=' . $passo . '" class="d-flex flex-wrap gap-2">' . Auth::campoToken()
        . '<select class="form-select w-auto" name="id_socio" required aria-label="Il tuo socio"><option value="">Scegli il tuo nome…</option>' . $opzioni . '</select>'
        . '<button class="btn btn-primary" type="submit" name="azione" value="collega">Collega</button></form>';
}

/** Ogni passo: titolo, breve, fatto (true/false controllato, null solo informativo), corpo HTML. */
$passi = [
    ['Benvenuto', 'Benvenuto', null,
        '<p>Questa procedura ti guida nella prima configurazione del gestionale del tuo gruppo, in pochi passi. Alcuni passi si spuntano da soli quando l\'operazione è stata fatta.</p>'
        . '<p>Puoi uscire e riprendere quando vuoi: «Più tardi» la ripropone al prossimo accesso, mentre «Concludi» (all\'ultimo passo) la nasconde. Si riapre in qualunque momento da <b>Configurazione → Avvio guidato</b>.</p>'
        . '<p>Se il gruppo usava già Gestionale Speleo su Supabase, puoi portare qui tutti i dati da <b>Configurazione → Copie di sicurezza → Importa una copia</b> e poi controllare i passi.</p>'
        . $nota('Versione dell\'app: ' . $e(GIC_VERSIONE) . '.')],
    ['Nome del gruppo e colori', 'Nome e colori', trim((string) ($gruppo['nome_gruppo'] ?? '')) !== '',
        '<p>In <b>Configurazione</b> scrivi il nome del tuo gruppo e scegli i quattro colori. Compaiono nella schermata di accesso, nella barra e nelle stampe.</p>'
        . $nota('Dopo aver scritto tutto premi «Salva nome e colori».') . $vai('gruppo', 'Apri Configurazione')],
    ['Loghi', 'Loghi', Configurazione::fileLogo('schermo') !== null,
        '<p>Sempre in <b>Configurazione</b> carica due loghi in formato PNG (massimo 2 MB ciascuno): uno per lo schermo, meglio quadrato e con sfondo trasparente, e uno più largo per l\'intestazione delle stampe. Se non carichi il secondo, le stampe usano il primo.</p>'
        . $vai('loghi', 'Apri Configurazione')],
    ['Permessi del magazzino', 'Permessi', null,
        '<p>In <b>Configurazione</b> decidi chi può gestire articoli, tipologie, carico/scarico e movimentazione (solo admin, admin e magazzinieri, oppure tutti) e se la pagina Soci e i contatti dei soci sono visibili agli utenti semplici. I valori predefiniti sono prudenti: controllali.</p>'
        . $vai('permessi', 'Apri Configurazione')],
    ['Tipologie di articoli', 'Tipologie', $stato['tipologie'] > 0,
        '<p>Le tipologie sono le categorie del materiale (corde, moschettoni, ancoraggi…). Ne trovi già una serie di uso comune: controllale, modifica i nomi, aggiungi quelle che mancano ed elimina quelle che non ti servono (se non hanno articoli). Ogni articolo appartiene a una tipologia.</p>'
        . $nota('Tipologie presenti: ' . $stato['tipologie'] . '.') . $vai('tipologie', 'Apri Tipologie articoli')],
    ['Soci', 'Soci', $stato['soci'] > 0,
        '<p>Inserisci i soci del gruppo, a partire da te. Indica l\'anno di associazione: un socio senza anno nasce non attivo e senza periodo di attività. I periodi di attività si gestiscono dalla scheda del socio.</p>'
        . $nota('Soci presenti: ' . $stato['soci'] . '.') . $vai('soci', 'Apri Soci')],
    ['Collega il tuo account al tuo socio', 'Il tuo account', $utente['id_socio'] !== null, $collega],
    ['Magazzinieri', 'Magazzinieri', $stato['magazzinieri'] > 0,
        '<p>Indica i soci che gestiscono il materiale: potranno registrare consegne e riconsegne, secondo i permessi impostati. Un magazziniere deve essere un socio attivo.</p>'
        . $nota('Magazzinieri presenti: ' . $stato['magazzinieri'] . '.') . $vai('magazzinieri', 'Apri Magazzinieri')],
    ['Utenze per gli altri soci', 'Utenze', $stato['utenti'] > 1,
        '<p>Chi deve accedere all\'app ha bisogno di un\'utenza. Si crea dalla pagina <b>Utenze</b>: scegli il socio, scrivi l\'email e il ruolo; l\'app mostra una password temporanea da consegnare, che il socio cambia al primo accesso. Non esiste registrazione libera: solo un admin crea gli accessi.</p>'
        . $nota('Utenze presenti (compresa la tua): ' . $stato['utenti'] . '.') . $vai('utenze', 'Apri Utenze')],
    ['Fine', 'Fine', null,
        '<p>Ottimo: l\'app è pronta. Qualche promemoria utile:</p><ul>'
        . '<li><b>Copie di sicurezza:</b> da <b>Configurazione → Copie di sicurezza</b> crei e scarichi una copia di tutti i dati. Fallo dopo le modifiche importanti e a fine anno, e conservala anche fuori dal server.</li>'
        . '<li><b>Copie dell\'hosting:</b> se il tuo hosting fa copie del database e dei file, tienile attive: la cartella <code>dati/</code> contiene i loghi, che le copie dell\'app non includono.</li>'
        . '<li><b>Aggiornamenti:</b> leggi le novità nel file CHANGELOG del progetto prima di aggiornare.</li></ul>'],
];

$n = count($passi);
Avvio::apri($passo);
$visti = Avvio::visti();
[$nome, , $fatto, $corpo] = $passi[$passo];
$ultimo = $passo === $n - 1;
?>
<div class="card shadow-sm mx-auto" style="max-width: 46rem" data-gic="avvio">
  <div class="card-header bg-white d-flex align-items-center gap-3">
    <i class="bi bi-compass fs-4 gic-blu" aria-hidden="true"></i>
    <div>
      <div class="small text-body-secondary">Avvio guidato · passo <?= $passo + 1 ?> di <?= $n ?></div>
      <h1 class="h5 mb-0 gic-blu"><?= $e($nome) ?></h1>
    </div>
    <a class="btn-close ms-auto" href="index.php?p=avvio&amp;tardi=1" title="Più tardi" aria-label="Più tardi"></a>
  </div>
  <nav class="d-flex gap-1 px-3 py-2 border-bottom overflow-auto" aria-label="Passi">
    <?php foreach ($passi as $i => [, $breve, $f]):
        $spunta = $i !== $passo && ($f === true || ($f === null && in_array($i, $visti, true)));
        $classe = $i === $passo ? 'gic-passo-corrente' : ($spunta ? 'gic-passo-fatto' : ''); ?>
    <a class="gic-passo <?= $classe ?>" href="index.php?p=avvio&amp;passo=<?= $i ?>" title="<?= $e($breve) ?>"<?= $i === $passo ? ' aria-current="step"' : '' ?>
       data-passo="<?= $i ?>"<?= $spunta ? ' data-fatto="1"' : '' ?>><?= $spunta ? '<i class="bi bi-check-lg" aria-hidden="true"></i><span class="visually-hidden">' . ($i + 1) . ' (fatto)</span>' : $i + 1 ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="card-body">
    <?php if ($fatto === true): ?><span class="badge rounded-pill text-bg-success mb-3" data-gic="gia-fatto"><i class="bi bi-check-lg" aria-hidden="true"></i> Già fatto</span><?php endif; ?>
    <?= $corpo ?>
    <?php if ($errore !== ''): ?><div class="alert alert-danger mt-3 mb-0" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
  </div>
  <div class="card-footer bg-white d-flex align-items-center gap-2">
    <?php if ($passo > 0): ?>
    <a class="btn btn-outline-secondary" href="index.php?p=avvio&amp;passo=<?= $passo - 1 ?>"><i class="bi bi-chevron-left" aria-hidden="true"></i> Indietro</a>
    <?php endif; ?>
    <a class="ms-auto link-secondary px-2" href="index.php?p=avvio&amp;tardi=1">Più tardi</a>
    <?php if ($ultimo): ?>
    <form method="post" action="index.php?p=avvio&amp;passo=<?= $passo ?>"><?= Auth::campoToken() ?>
      <button class="btn btn-primary" type="submit" name="azione" value="concludi">Concludi</button></form>
    <?php else: ?>
    <a class="btn btn-primary" href="index.php?p=avvio&amp;passo=<?= $passo + 1 ?>">Avanti <i class="bi bi-chevron-right" aria-hidden="true"></i></a>
    <?php endif; ?>
  </div>
</div>
