<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/articolo.php
 *  Descrizione ..: Scheda dell'articolo: dati, giacenza, in giro,
 *                  disponibilità e i suoi carichi e scarichi. Come
 *                  ArticoloDetail dell'originale.
 *
 *                  Dalla 0.6.0 anche la sezione «Attività e progetti»:
 *                  dove è in giro l'articolo e tutti i suoi movimenti su
 *                  attività e progetti (MaterialeArticoloTab).
 *  Versione .....: 0.25.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.6.0  2026-12-16  D.Candela  Sezione «Attività e progetti».
 *  0.11.0 2026-12-17  D.Candela  Per l'admin, le note spese con cui l'articolo è stato acquistato. Anno di acquisto e spesa d'acquisto. I carichi dei rimborsi rimandano alla nota.
 *  0.17.0 2026-12-17  D.Candela  Vita della tipologia, anno di scadenza e segno «scaduto/in scadenza»; motivo degli scarichi.
 *  0.19.0 2026-12-17  D.Candela  Riquadro «Documenti» collegati all'articolo (schede tecniche, DPI).
 *  0.23.0 2026-12-23  D.Candela  Pulsanti «Rottama» e «Rimetti in uso» (R-MAG-6).
 *  0.24.0 2026-12-23  D.Candela  Spesa d'acquisto e note spese anche al tesoriere, che la collega da qui (R-TES-4).
 *  0.25.0 2026-12-23  D.Candela  Pulsante «Consegna» (R-MOV-3).
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$codice = is_string($_GET['codice'] ?? null) ? $_GET['codice'] : '';
$qui = 'index.php?p=articolo&codice=' . rawurlencode($codice);
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = is_string($_POST['azione'] ?? null) ? $_POST['azione'] : '';
    try {
        if ($azione === 'elimina') {
            Magazzino::eliminaArticolo($codice);
            Auth::messaggio('successo', "Articolo $codice eliminato.");
            header('Location: index.php?p=magazzino');
            exit;
        }
        if ($azione === 'collega-spesa') {
            Magazzino::collegaSpesa($codice, is_string($_POST['id_movimento_acquisto'] ?? null) ? $_POST['id_movimento_acquisto'] : '');
            Auth::messaggio('successo', 'Spesa d\'acquisto aggiornata.');
            header('Location: ' . $qui);
            exit;
        }
        if ($azione === 'rottama') {
            $t = static fn(string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
            $n = Magazzino::rottama($codice, $t('data'), $t('motivo'), $t('nota'));
            Auth::messaggio('successo', 'Articolo rottamato.' . ($n > 0 ? " Scaricati i $n pezzi in giacenza." : ''));
            header('Location: ' . $qui);
            exit;
        }
        if ($azione === 'rimetti-in-uso') {
            Magazzino::rimettiInUso($codice);
            Auth::messaggio('successo', 'Articolo rimesso in uso. Se i pezzi ci sono ancora, registra un carico.');
            header('Location: ' . $qui);
            exit;
        }
        if ($azione === 'elimina-movimento') {
            Magazzino::eliminaMovimento(is_string($_POST['id'] ?? null) ? $_POST['id'] : '');
            Auth::messaggio('successo', 'Movimento eliminato.');
            header('Location: ' . $qui);
            exit;
        }
        throw new RegolaEccezione('Azione non riconosciuta.');
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$a = Magazzino::articolo($codice);
if ($a === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Articolo non trovato. <a href="index.php?p=magazzino" class="alert-link">Torna al magazzino</a></div>';
    return;
}
$movimenti = Magazzino::movimenti(['codice' => $codice]);
$giro = Movimentazione::perArticolo($codice);
$puoArticoli = Permessi::ha('articoli');
$puoMovimenti = Permessi::ha('carico_scarico');
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$c = rawurlencode($codice);
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=magazzino">Magazzino</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h3 mb-0"><?= $e($a['label_articolo']) ?></h1>
    <p class="font-monospace text-body-secondary mb-0"><?= $e($a['codice_articolo']) ?><?= $a['rottamato'] ? ' <span class="badge text-bg-secondary">Rottamato</span>' : '' ?><?= Magazzino::segnoScadenza($a) ?></p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if (Permessi::ha('movimentazione') && !$a['rottamato'] && $a['disponibilita'] > 0): ?>
    <a class="btn btn-success btn-sm" href="index.php?p=consegna-articolo&amp;articolo=<?= $e($c) ?>" data-gic="consegna"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Consegna</a>
    <?php endif; ?>
    <?php if ($puoMovimenti): ?>
    <a class="btn btn-primary btn-sm" href="index.php?p=movimento&amp;articolo=<?= $e($c) ?>"><i class="bi bi-box-arrow-in-down" aria-hidden="true"></i> Registra movimento</a>
    <?php endif; ?>
    <?php if ($puoArticoli): ?>
    <a class="btn btn-outline-primary btn-sm" href="index.php?p=articolo-modulo&amp;codice=<?= $e($c) ?>"><i class="bi bi-pencil" aria-hidden="true"></i> Modifica articolo</a>
    <?php if ($a['rottamato']): ?>
    <form method="post" action="<?= $e($qui) ?>" data-gic="rimetti-in-uso"><?= Auth::campoToken() ?>
      <button class="btn btn-outline-secondary btn-sm" type="submit" name="azione" value="rimetti-in-uso"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Rimetti in uso</button></form>
    <?php elseif ($a['giacenza'] <= 0 || $puoMovimenti): ?>
    <details class="text-start">
      <summary class="btn btn-outline-secondary btn-sm"><i class="bi bi-recycle" aria-hidden="true"></i> Rottama</summary>
      <form method="post" action="<?= $e($qui) ?>" class="card card-body mt-2 position-absolute end-0 me-3 shadow-sm" style="width: 22rem; max-width: 95vw; z-index: 5" data-gic="rottama">
        <?= Auth::campoToken() ?>
        <input type="hidden" name="azione" value="rottama">
        <?php if ($a['in_giro'] > 0): ?>
        <p class="small mb-0">Ci sono <strong><?= (int) $a['in_giro'] ?> pezzi in giro</strong>: registra prima la riconsegna, poi potrai rottamare l'articolo.</p>
        <?php else: ?>
        <p class="small mb-2">L'articolo resta nell'archivio con la sua storia, ma non si può più consegnare.
          <?php if ($a['giacenza'] > 0): ?>I <strong><?= (int) $a['giacenza'] ?> pezzi in giacenza</strong> si scaricano adesso.<?php endif; ?></p>
        <?php if ($a['giacenza'] > 0): ?>
        <label class="form-label small mb-1" for="rot_data">Data dello scarico</label>
        <input class="form-control form-control-sm mb-2" type="date" id="rot_data" name="data" required value="<?= date('Y-m-d') ?>">
        <label class="form-label small mb-1" for="rot_motivo">Motivo</label>
        <select class="form-select form-select-sm mb-2" id="rot_motivo" name="motivo" required><option value="">—</option>
          <?php foreach (Magazzino::MOTIVI as $k => $l): ?><option value="<?= $k ?>"><?= $e($l) ?></option><?php endforeach; ?></select>
        <label class="form-label small mb-1" for="rot_nota">Nota</label>
        <input class="form-control form-control-sm mb-2" id="rot_nota" name="nota" maxlength="255">
        <?php endif; ?>
        <button class="btn btn-warning btn-sm" type="submit">Rottama l'articolo</button>
        <?php endif; ?>
      </form>
    </details>
    <?php endif; ?>
    <details class="text-start">
      <summary class="btn btn-outline-danger btn-sm">Elimina articolo</summary>
      <form method="post" action="<?= $e($qui) ?>" class="card card-body mt-2 position-absolute end-0 me-3 shadow-sm" style="max-width: 22rem; z-index: 5">
        <?= Auth::campoToken() ?>
        <input type="hidden" name="azione" value="elimina">
        <p class="small mb-2">Eliminare l'articolo <strong><?= $e($codice) ?></strong>? Si può solo se non ha movimenti. Non si può annullare.</p>
        <button class="btn btn-danger btn-sm" type="submit">Elimina definitivamente</button>
      </form>
    </details>
    <?php endif; ?>
  </div>
</div>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-md-7">
    <dl class="row small mb-0">
      <dt class="col-5">Marca</dt><dd class="col-7"><?= $e($a['marca']) ?: '—' ?></dd>
      <dt class="col-5">Modello</dt><dd class="col-7"><?= $e($a['modello']) ?: '—' ?></dd>
      <dt class="col-5">Tipologia</dt><dd class="col-7"><?= $e($a['tipologia'] ?? $a['codice_tipologia']) ?: '—' ?></dd>
      <dt class="col-5">Anno di fabbricazione</dt><dd class="col-7"><?= $e($a['anno_fabbricazione']) ?: '—' ?></dd>
      <dt class="col-5">Anno di acquisto</dt><dd class="col-7" data-gic="anno-acquisto"><?= $e($a['anno_acquisto']) ?: '—' ?></dd>
      <dt class="col-5">Scadenza</dt><dd class="col-7" data-gic="scadenza"><?php if ($a['vita_anni'] === null): ?>nessun limite per la tipologia<?php elseif ($a['anno_scadenza'] === null): ?>vita di <?= (int) $a['vita_anni'] ?> anni, ma mancano gli anni di fabbricazione e di acquisto<?php else: ?>fine <?= (int) $a['anno_scadenza'] ?> <span class="text-body-secondary">(vita di <?= (int) $a['vita_anni'] ?> anni dal <?= (int) ($a['anno_scadenza'] - $a['vita_anni']) ?>)</span><?php endif; ?></dd>
      <?php if (Permessi::isContabile() && $a['id_movimento_acquisto'] !== null && ($spesa = Contabilita::movimento($a['id_movimento_acquisto'])) !== null): ?>
      <dt class="col-5">Spesa d'acquisto</dt><dd class="col-7" data-gic="spesa-acquisto"><a href="index.php?p=contabilita-movimento&amp;id=<?= $e(rawurlencode($spesa['id_movimento'])) ?>"><?= Viste::data($spesa['data']) ?> · € <?= Contabilita::euro($spesa['importo']) ?></a> · <?= $e($spesa['descrizione']) ?></dd>
      <?php endif; ?>
      <?php if (!$puoArticoli && Permessi::isContabile()): // chi modifica gli articoli la sceglie nel modulo ?>
      <dt class="col-5">Collega la spesa</dt><dd class="col-7"><form method="post" action="<?= $e($qui) ?>" class="d-flex gap-2" data-gic="collega-spesa"><?= Auth::campoToken() ?>
        <input type="hidden" name="azione" value="collega-spesa">
        <select class="form-select form-select-sm" name="id_movimento_acquisto" aria-label="Spesa d'acquisto"><option value="">— nessuna —</option>
          <?php foreach (Magazzino::speseSceglibili($a['id_movimento_acquisto']) as $s): ?><option value="<?= $e($s['id_movimento']) ?>"<?= $s['id_movimento'] === $a['id_movimento_acquisto'] ? ' selected' : '' ?>><?= Viste::data($s['data']) ?> · € <?= Contabilita::euro($s['importo']) ?> · <?= $e(mb_strimwidth((string) ($s['descrizione'] ?: $s['controparte']), 0, 60, '…')) ?></option><?php endforeach; ?></select>
        <button class="btn btn-sm btn-outline-primary" type="submit">Collega</button></form></dd>
      <?php endif; ?>
      <dt class="col-5">Note</dt><dd class="col-7"><?= nl2br($e($a['note'])) ?: '—' ?></dd>
    </dl>
  </div>
  <div class="col-md-5 d-flex flex-wrap gap-2 align-content-start" data-gic="indicatori">
    <span class="badge fs-6 <?= $a['giacenza'] > 0 ? 'text-bg-success' : 'text-bg-danger' ?>">Giacenza: <?= (int) $a['giacenza'] ?></span>
    <span class="badge fs-6 text-bg-light border">In giro: <?= (int) $a['in_giro'] ?></span>
    <span class="badge fs-6 <?= $a['disponibilita'] > 0 ? 'text-bg-success' : 'text-bg-danger' ?>">Disponibilità: <?= (int) $a['disponibilita'] ?></span>
  </div>
</div>

<?php $dcTipo = 'articolo'; $dcId = $codice; $dcPuoCaricare = Permessi::isAdmin(); require GIC_ROOT . '/app/view/documenti-collegati.php'; ?>

<section class="mb-4" data-gic="attivita-progetti">
<h2 class="h5">Attività e progetti</h2>
<?php if ($giro['movimenti'] === []): ?>
<p class="text-body-secondary small">L'articolo non è mai uscito per un'attività o un progetto.</p>
<?php else: ?>
<?php if ($giro['in_giro'] !== []): ?>
<h3 class="h6">In giro per destinazione</h3>
<ul class="small">
  <?php foreach ($giro['in_giro'] as $g): ?>
  <li><a href="<?= $e(Viste::urlDestinazione($g['tipo'], $g['id_dest'])) ?>"><?= $e($g['destinazione']) ?></a> · <?= $e($g['socio'] ?? '—') ?>: <strong><?= (int) $g['pezzi'] ?></strong></li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
<div class="table-responsive"><table class="table table-sm align-middle">
  <thead><tr><th>Data</th><th>Destinazione</th><th>Tipo</th><th class="text-center">Pezzi</th><th>Socio che preleva</th><th>Magazziniere</th></tr></thead>
  <tbody>
  <?php foreach ($giro['movimenti'] as $m): ?>
    <tr><td class="text-nowrap"><?= $e(Csv::data($m['data'])) ?></td>
      <td><a href="<?= $e(Viste::urlDestinazione($m['tipo'], $m['id_dest'])) ?>"><?= $e($m['destinazione']) ?></a> <span class="small text-body-secondary"><?= $m['tipo'] === 'attivita' ? 'attività' : 'progetto' ?></span></td>
      <td><?= $e($m['ingresso_uscita']) ?></td>
      <td class="text-center"><?= (int) $m['numero_per_in_giro'] > 0 ? '+' : '' ?><?= (int) $m['numero_per_in_giro'] ?></td>
      <td><?= $e($m['socio']) ?: '—' ?></td><td><?= $e($m['magazziniere']) ?: '—' ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
</section>

<h2 class="h5">Carichi e scarichi</h2>
<?php $daRimborsi = array_column(Db::righe('SELECT r.id_carico, r.id_nota FROM note_spese_righe r WHERE r.codice_articolo = ? AND r.id_carico IS NOT NULL', [$codice]), 'id_nota', 'id_carico'); ?>
<?php if ($movimenti === []): ?>
<p class="text-body-secondary small">Nessun movimento.</p>
<?php else: ?>
<div class="table-responsive"><table class="table table-sm align-middle">
  <thead><tr><th>Data</th><th>Tipo</th><th class="text-center">Pezzi</th><th>Motivo</th><?php if ($puoMovimenti): ?><th class="text-end">Azioni</th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($movimenti as $m): ?>
    <tr data-movimento="<?= $e($m['id']) ?>">
      <td><?= $e(Csv::data($m['data'])) ?></td>
      <td><?= $m['carico_scarico'] === 'Carico' ? '<span class="badge text-bg-success">Carico</span>' : '<span class="badge text-bg-warning">Scarico</span>' ?></td>
      <td class="text-center"><?= $m['carico_scarico'] === 'Carico' ? '+' : '−' ?><?= (int) $m['pezzi'] ?></td>
      <td class="small"><?php if ($m['carico_scarico'] === 'Scarico'): ?><?= $m['motivo_scarico'] !== null ? $e(Magazzino::MOTIVI[$m['motivo_scarico']]) : '<span class="text-body-secondary">non indicato</span>' ?><?= $m['nota_scarico'] !== null ? ' · ' . $e($m['nota_scarico']) : '' ?><?php endif; ?></td>
      <?php if ($puoMovimenti && isset($daRimborsi[$m['id']])): ?>
      <td class="text-end small" data-gic="da-rimborso"><a href="index.php?p=rimborso&amp;id=<?= $e(rawurlencode($daRimborsi[$m['id']])) ?>">da una nota spese</a></td>
      <?php elseif ($puoMovimenti): ?>
      <td class="text-end text-nowrap">
        <a class="btn btn-sm btn-link" href="index.php?p=movimento&amp;id=<?= $e($m['id']) ?>" title="Modifica"><i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Modifica</span></a>
        <details class="d-inline-block">
          <summary class="btn btn-sm btn-link text-danger" title="Elimina"><i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Elimina</span></summary>
          <form method="post" action="<?= $e($qui) ?>" class="d-inline">
            <?= Auth::campoToken() ?>
            <input type="hidden" name="azione" value="elimina-movimento"><input type="hidden" name="id" value="<?= $e($m['id']) ?>">
            <button class="btn btn-sm btn-danger" type="submit">Conferma eliminazione</button>
          </form>
        </details>
      </td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
<?php $acquisti = Permessi::isContabile() ? Rimborsi::perArticolo($codice) : []; if ($acquisti !== []): ?>
<h2 class="h5 mt-4">Acquistato con note spese</h2>
<ul class="list-group mb-3" data-gic="acquisti">
  <?php foreach ($acquisti as $q): ?>
  <li class="list-group-item d-flex justify-content-between gap-2"><span><a href="index.php?p=rimborso&amp;id=<?= $e(rawurlencode($q['id_nota'])) ?>"><?= $e($q['nome_socio']) ?></a>
    · <?= $e($q['descrizione']) ?> · <?= (int) $q['pezzi'] ?> pezzi<?= $q['rimborsata_il'] !== null ? ' · rimborsata il ' . Viste::data($q['rimborsata_il']) : ' · ' . Rimborsi::STATI[$q['stato']] ?></span>
    <span class="text-nowrap">€ <?= Contabilita::euro($q['importo']) ?></span></li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
