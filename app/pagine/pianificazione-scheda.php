<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/pianificazione-scheda.php
 *  Descrizione ..: Scheda di una voce di pianificazione: dati, «Apri in
 *                  mappa», materiale con «serve / già sul posto / da
 *                  portare»; azioni Registra come…, Modifica, Stampa scheda,
 *                  Annulla uscita / Riporta in programma, Elimina.
 *                  Precedente e successiva seguono l'elenco con i filtri
 *                  arrivati nell'indirizzo.
 *  Versione .....: 0.37.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.9.0  2026-12-16  D.Candela  Prima stesura.
 *  0.36.0 2026-12-28  D.Candela  «Partecipo», chi viene, inviti e calendario.
 *  0.37.0 2026-12-28  D.Candela  Scheda di sicurezza.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$f = Pianificazione::filtri($_GET);
$qf = http_build_query(array_filter($f, static fn($v): bool => $v !== '' && $v !== 'da_fare'));
$qui = 'index.php?p=pianificazione-scheda&id=' . rawurlencode($id) . ($qf !== '' ? '&' . $qf : '');
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $prima = Adesioni::foto($id);
        $inviti = static fn(bool $tutti = false): string => ' ' . Adesioni::avvisa($prima, Adesioni::foto($id), $tutti);
        switch ($_POST['azione'] ?? '') {
            case 'partecipo':
                $nuova = Adesioni::partecipa($id, $_POST['nota'] ?? '');
                Auth::messaggio('successo', $nuova ? trim('Ci sei: iscrizione registrata.' . $inviti()) : 'Nota salvata.');
                break;
            case 'non-vengo':
                Auth::messaggio('successo', Adesioni::rinuncia($id) ? trim('Non sei più tra i partecipanti.' . $inviti()) : 'Non eri tra i partecipanti.');
                break;
            case 'invita':
                if (!Permessi::isAdmin() && ($prima['v']['id_socio'] === null || (int) $prima['v']['id_socio'] !== Adesioni::io())) {
                    throw new AuthEccezione('L\'invito lo rimanda chi ha inserito l\'uscita, o un amministratore.');
                }
                Auth::messaggio('successo', trim($inviti(true)) ?: 'Nessun socio a cui mandarlo.');
                break;
            case 'annulla':
                Pianificazione::cambiaStato($id, 'annullata');
                Auth::messaggio('successo', trim('Uscita annullata: resta in elenco con lo stato «annullata».' . $inviti()));
                break;
            case 'riprogramma':
                Pianificazione::cambiaStato($id, 'programmata');
                Auth::messaggio('successo', trim('Voce riportata in programma.' . $inviti()));
                break;
            case 'elimina':
                Pianificazione::elimina($id);
                Auth::messaggio('successo', trim('Voce eliminata.' . $inviti()));
                header('Location: index.php?p=pianificazione' . ($qf !== '' ? '&' . $qf : ''));
                exit;
            default:
                throw new RegolaEccezione('Azione non riconosciuta.');
        }
        header('Location: ' . $qui);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$v = Pianificazione::scheda($id);
if ($v === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Voce non trovata: forse è stata registrata o eliminata. <a href="index.php?p=pianificazione" class="alert-link">Torna alla pianificazione</a></div>';
    return;
}
$materiale = Pianificazione::materiale($id);
$iscritti = Adesioni::elenco($id);
$chiusa = Adesioni::chiusa($v, count($iscritti));
$io = Adesioni::io();
$mia = array_values(array_filter($iscritti, static fn(array $i): bool => $io !== null && $i['id_socio'] === $io))[0] ?? null;
$note = array_filter($iscritti, static fn(array $i): bool => $i['nota'] !== null);
[$prima, $dopo] = Pianificazione::vicine($id, $f);
$mappa = Pianificazione::linkMappa($v['tipo_coordinate'], $v['coordinate']);
$e = [Viste::class, 'esc'];
$c = $e(rawurlencode($id));
$badgeStato = ['da_pianificare' => 'text-bg-warning', 'programmata' => 'text-bg-primary', 'annullata' => 'text-bg-secondary'];
$badgePriorita = ['alta' => 'text-bg-danger', 'media' => 'gic-badge-media', 'bassa' => 'text-bg-light border'];
$freccia = static function (?array $x, string $testo, bool $indietro) use ($e, $qf): string {
    if ($x === null) {
        return '<span class="btn btn-sm btn-outline-secondary disabled" aria-disabled="true">' . $testo . '</span>';
    }
    $url = 'index.php?p=pianificazione-scheda&id=' . rawurlencode($x['id_pianificazione']) . ($qf !== '' ? '&' . $qf : '');
    $data = ' <span class="small">· ' . $e(Pianificazione::periodo($x['data_inizio'], $x['data_fine'])) . '</span>';
    return '<a class="btn btn-sm btn-outline-secondary" data-gic="' . ($indietro ? 'precedente' : 'successiva') . '" href="' . $e($url) . '">'
        . ($indietro ? '<i class="bi bi-chevron-left" aria-hidden="true"></i> ' . $testo . $data : $testo . $data . ' <i class="bi bi-chevron-right" aria-hidden="true"></i>') . '</a>';
};
$riga = static fn(string $etichetta, string $html): string => $html === '' ? '' : '<dt class="col-sm-3">' . $etichetta . '</dt><dd class="col-sm-9">' . $html . '</dd>';
$testo = static fn(?string $s): string => $s === null || $s === '' ? '' : nl2br($e($s));
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=pianificazione<?= $qf !== '' ? '&amp;' . $e($qf) : '' ?>">Pianificazione</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
  <div>
    <h1 class="h3 mb-0"><?= $e($v['topos'] ?: ($v['descrizione'] ?: ($v['tipo'] ?: 'Voce'))) ?></h1>
    <p class="text-body-secondary mb-1"><?= $e(Pianificazione::periodo($v['data_inizio'], $v['data_fine'])) ?></p>
    <div class="d-flex flex-wrap gap-1">
      <span class="badge <?= $badgeStato[$v['stato']] ?>" data-gic="stato"><?= Pianificazione::STATI[$v['stato']] ?></span>
      <?php if (Pianificazione::scaduta($v)): ?><span class="badge text-bg-warning" data-gic="da-registrare">Data passata: da registrare o annullare</span><?php endif; ?>
      <?php if ($v['priorita'] !== null): ?><span class="badge <?= $badgePriorita[$v['priorita']] ?>">Priorità <?= mb_strtolower(Pianificazione::PRIORITA[$v['priorita']]) ?></span><?php endif; ?>
      <?php if ($v['tipo'] !== null): ?><span class="badge text-bg-light border"><?= $e($v['tipo']) ?></span><?php endif; ?>
    </div>
  </div>
  <div class="d-flex gap-2"><?= $freccia($prima, 'Precedente', true) ?><?= $freccia($dopo, 'Successiva', false) ?></div>
</div>

<div class="d-flex flex-wrap align-items-start gap-2 my-3">
  <a class="btn btn-primary btn-sm" href="index.php?p=pianificazione-registra&amp;id=<?= $c ?>"><i class="bi bi-clipboard-check" aria-hidden="true"></i> Registra come…</a>
  <a class="btn btn-outline-primary btn-sm" href="index.php?p=pianificazione-modulo&amp;id=<?= $c ?>"><i class="bi bi-pencil" aria-hidden="true"></i> Modifica</a>
  <a class="btn btn-outline-secondary btn-sm" href="index.php?p=pianificazione-stampa&amp;id=<?= $c ?>" target="_blank"><i class="bi bi-printer" aria-hidden="true"></i> Stampa scheda</a>
  <?php if (Sicurezza::puoVedere($id)): ?>
  <a class="btn btn-outline-danger btn-sm" href="index.php?p=pianificazione-sicurezza&amp;id=<?= $c ?>" target="_blank" data-gic="sicurezza"><i class="bi bi-shield-check" aria-hidden="true"></i> Scheda di sicurezza</a>
  <?php endif; ?>
  <form method="post" action="<?= $e($qui) ?>">
    <?= Auth::campoToken() ?>
    <?php if ($v['stato'] !== 'annullata'): ?>
    <button class="btn btn-outline-secondary btn-sm" type="submit" name="azione" value="annulla"><i class="bi bi-slash-circle" aria-hidden="true"></i> Annulla uscita</button>
    <?php else: ?>
    <button class="btn btn-outline-secondary btn-sm" type="submit" name="azione" value="riprogramma"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Riporta in programma</button>
    <?php endif; ?>
  </form>
  <details class="text-start">
    <summary class="btn btn-outline-danger btn-sm"><i class="bi bi-trash" aria-hidden="true"></i> Elimina</summary>
    <form method="post" action="<?= $e($qui) ?>" class="card card-body mt-2 shadow-sm position-absolute" style="max-width: 24rem; z-index: 5">
      <?= Auth::campoToken() ?>
      <input type="hidden" name="azione" value="elimina">
      <p class="small mb-2">«<?= $e($v['topos'] ?: ($v['descrizione'] ?: 'Senza titolo')) ?>» e il suo elenco di materiale saranno eliminati. Non si può annullare.</p>
      <button class="btn btn-danger btn-sm" type="submit">Elimina definitivamente</button>
    </form>
  </details>
</div>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<section class="card card-body mb-4" style="max-width: 56rem" data-gic="chi-viene">
  <h2 class="h5"><i class="bi bi-people me-1" aria-hidden="true"></i>Chi viene
    <span class="badge text-bg-light border" data-gic="conto"><?= count($iscritti) ?><?= $v['posti_max'] !== null ? ' su ' . (int) $v['posti_max'] : '' ?></span></h2>
  <p class="mb-2"><?= $iscritti === [] ? '<span class="text-body-secondary">Ancora nessuno.</span>' : '<span data-gic="partecipanti">' . Viste::elencoPartecipanti('pianificazione', $id) . '</span>' ?></p>
  <?php if ($note !== []): ?>
  <ul class="small mb-2" data-gic="note-iscritti"><?php foreach ($note as $n): ?><li><?= $e($n['nome']) ?>: <?= $e($n['nota']) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
  <?php if ($io === null): ?>
  <p class="small text-body-secondary mb-0">Il tuo accesso non è collegato a un socio, quindi non puoi iscriverti.</p>
  <?php elseif ($mia === null && $chiusa !== ''): ?>
  <p class="small text-body-secondary mb-0" data-gic="iscrizioni-chiuse"><?= $e($chiusa) ?></p>
  <?php elseif ($mia === null || Adesioni::attuale($v)): ?>
  <form method="post" action="<?= $e($qui) ?>" class="d-flex flex-wrap align-items-end gap-2">
    <?= Auth::campoToken() ?>
    <div class="flex-grow-1" style="min-width: 14rem"><label class="form-label small mb-1" for="nota">Una nota per gli altri <span class="text-body-secondary">(facoltativa)</span></label>
      <input class="form-control" id="nota" name="nota" maxlength="200" placeholder="Es. ho 3 posti in auto; mi serve l'imbrago" value="<?= $e($mia['nota'] ?? '') ?>"></div>
    <?php if ($mia === null): ?>
    <button class="btn btn-success" type="submit" name="azione" value="partecipo"><i class="bi bi-check-lg" aria-hidden="true"></i> Partecipo</button>
    <?php else: ?>
    <button class="btn btn-outline-primary" type="submit" name="azione" value="partecipo">Salva la nota</button>
    <button class="btn btn-outline-danger" type="submit" name="azione" value="non-vengo">Non vengo più</button>
    <?php endif; ?>
  </form>
  <?php if ($mia === null && $v['iscrizioni_entro'] !== null): ?><p class="small text-body-secondary mt-2 mb-0">Iscrizioni entro il <?= Viste::data($v['iscrizioni_entro']) ?>.</p><?php endif; ?>
  <?php endif; ?>
  <?php if ($mia !== null && Adesioni::attuale($v) && Sicurezza::mancaIlMio()): ?>
  <p class="small mt-2 mb-0" data-gic="manca-emergenza"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Per la scheda di sicurezza manca chi avvisare in caso di emergenza: <a href="index.php?p=socio&amp;id=<?= $io ?>">scrivilo nella tua scheda</a>, vale per tutte le uscite.</p>
  <?php endif; ?>
  <?php if (Adesioni::attuale($v)): ?>
  <div class="d-flex flex-wrap align-items-center gap-3 border-top mt-3 pt-2 small" data-gic="calendario">
    <a href="<?= $e(Calendario::linkGoogle($v)) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-calendar-plus" aria-hidden="true"></i> Aggiungi a Google Calendar</a>
    <a href="index.php?p=pianificazione-ics&amp;id=<?= $c ?>"><i class="bi bi-download" aria-hidden="true"></i> File per altri calendari</a>
    <?php if (Posta::attiva() && $iscritti !== [] && (Permessi::isAdmin() || ($io !== null && (int) $v['id_socio'] === $io))): ?>
    <form method="post" action="<?= $e($qui) ?>" class="ms-auto"><?= Auth::campoToken() ?>
      <button class="btn btn-link btn-sm p-0" type="submit" name="azione" value="invita">Rimanda l'invito a tutti</button></form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>

<dl class="row mb-4" style="max-width: 56rem">
  <?= $riga('Ritrovo', $e(trim(($v['ora_inizio'] !== null ? 'ore ' . substr($v['ora_inizio'], 0, 5) : '') . ($v['ora_inizio'] !== null && $v['ritrovo'] !== null ? ', ' : '') . $v['ritrovo']))) ?>
  <?= $riga('Rientro previsto', $v['ora_fine'] !== null ? 'ore ' . $e(substr($v['ora_fine'], 0, 5)) . ($v['data_fine'] !== null && $v['data_fine'] !== $v['data_inizio'] ? ' del ' . Viste::data($v['data_fine']) : '') : '') ?>
  <?= $riga('Chi aspetta notizie', $e($v['referente'])) ?>
  <?= $riga('Descrizione', $testo($v['descrizione'])) ?>
  <?= $riga('Organizzatore', $e($v['organizzatore'])) ?>
  <?= $riga('Progetto', $v['id_progetto'] !== null ? '<a href="index.php?p=progetto&amp;id=' . $e(rawurlencode($v['id_progetto'])) . '">' . $e($v['label_progetto']) . '</a>' : '') ?>
  <?= $riga('Perché è interessante', $testo($v['perche_interessante'])) ?>
  <?= $riga('Note pratiche', $testo($v['note'])) ?>
  <?= $riga('N. catasto', $e($v['numero_catasto'])) ?>
  <?= $riga('Coordinate', $v['coordinate'] === null ? '' : $e($v['coordinate']) . ($v['tipo_coordinate'] ? ' (' . $e($v['tipo_coordinate']) . ')' : '')
        . ($mappa !== null ? ' <a class="ms-2 fw-semibold" data-gic="mappa" href="' . $e($mappa) . '" target="_blank" rel="noopener noreferrer">Apri in mappa <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>' : '')) ?>
  <?= $riga('Allegati', $v['link_allegati'] !== null ? Viste::allegati($v['link_allegati']) : '') ?>
  <dt class="col-sm-3">Segnalata da</dt><dd class="col-sm-9"><?= $e($v['segnalata_da']) ?: '—' ?></dd>
  <dt class="col-sm-3">Inserita</dt><dd class="col-sm-9"><?= Viste::data($v['data_compilazione']) ?><?= $v['label_socio'] ? ' da ' . $e($v['label_socio']) : '' ?>
    <span class="text-body-secondary">· ultima modifica <?= $e(substr(Testo::dataOra($v['modificata_il']), 0, 10)) ?></span></dd>
</dl>

<section id="materiale" class="card card-body" style="max-width: 56rem">
  <h2 class="h5"><i class="bi bi-box-seam me-1" aria-hidden="true"></i>Materiale</h2>
  <?php if ($materiale === [] && $v['materiale_extra'] === null): ?><p class="text-body-secondary mb-0">Nessun materiale indicato.</p><?php endif; ?>
  <?php if ($materiale !== []): ?>
  <div class="table-responsive"><table class="table table-sm mb-1" data-gic="materiale">
    <thead><tr><th>Articolo</th><th class="text-end">Serve</th><th class="text-end">Già sul posto<?= $v['id_progetto'] === null ? '*' : '' ?></th><th class="text-end">Da portare</th><th class="text-end">Disponibili</th></tr></thead>
    <tbody>
    <?php foreach ($materiale as $m): ?>
      <tr data-articolo="<?= $e($m['codice_articolo']) ?>"<?= $m['da_portare'] > 0 ? ' class="table-warning"' : '' ?>>
        <td><a href="index.php?p=articolo&amp;codice=<?= $e(rawurlencode($m['codice_articolo'])) ?>"><?= $e(trim((string) $m['label_articolo']) ?: $m['codice_articolo']) ?></a></td>
        <td class="text-end"><?= (int) $m['necessario'] ?></td><td class="text-end"><?= (int) $m['in_loco'] ?></td>
        <td class="text-end fw-semibold"><?= (int) $m['da_portare'] ?></td>
        <td class="text-end<?= (int) $m['disponibilita'] < (int) $m['da_portare'] ? ' text-danger fw-semibold' : '' ?>"><?= (int) $m['disponibilita'] ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($v['id_progetto'] === null): ?><p class="small text-body-secondary mb-0">* Senza un progetto collegato non si sa cosa sia già sul posto: va tutto portato.</p><?php endif; ?>
  <?php endif; ?>
  <?php if ($v['materiale_extra'] !== null): ?><p class="mt-2 mb-0"><span class="text-body-secondary">Altro materiale: </span><?= nl2br($e($v['materiale_extra'])) ?></p><?php endif; ?>
</section>
