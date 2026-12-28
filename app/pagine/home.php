<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/home.php
 *  Descrizione ..: Pagina iniziale. Per ora dice chi sei e cosa puoi fare
 *                  nel magazzino (F-04): è anche il modo di controllare a
 *                  colpo d'occhio che i permessi siano quelli attesi.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 *  0.3.0  2026-12-16  D.Candela  I soci non sono più «in arrivo».
 *  0.4.0  2026-12-16  D.Candela  Il magazzino non è più «in arrivo».
 *  0.6.0  2026-12-16  D.Candela  Attività e progetti non sono più «in arrivo».
 *  0.9.0  2026-12-16  D.Candela  Tolto l'avviso «la pianificazione arriverà».
 *  0.20.0 2026-12-17  D.Candela  Avviso agli admin per le qualifiche degli istruttori scadute o in scadenza.
 *  0.24.0 2026-12-23  D.Candela  Si vede se l'utente gestisce la contabilità.
 *  0.29.0 2026-12-23  D.Candela  Cose da fare, appuntamenti, situazione in breve, la mia situazione, materiale, ultime attività, azioni rapide.
 *  0.39.0 2026-12-28  D.Candela  Certificato medico della scheda; «manca» se è richiesto.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$utente = Auth::utente();
$admin = Permessi::isAdmin();
$contabile = Permessi::isContabile();
$anno = (int) date('Y');
$e = [Viste::class, 'esc'];
$azioni = array_filter([
    ['attivita-modulo', 'Nuova attività', 'bi-signpost-2'],
    ['pianificazione-modulo', 'Pianifica un\'uscita', 'bi-clipboard-plus'],
    $contabile ? ['quote', 'Incassa quote', 'bi-people'] : null,
    $contabile ? ['contabilita-movimento&tipo=uscita', 'Registra una spesa', 'bi-dash-circle'] : null,
    Permessi::ha('movimentazione') ? ['magazzino', 'Consegna materiale', 'bi-box-arrow-right'] : null,
    Rimborsi::accessibile() ? ['rimborso-modulo', $contabile ? 'Nota spese' : 'Chiedi un rimborso', 'bi-receipt-cutoff'] : null,
    $admin ? ['socio-modulo', 'Nuovo socio', 'bi-person-plus'] : null,
]);
$daFare = Home::daFare();
$appuntamenti = Home::appuntamenti();
$mia = Home::mia();
$materiale = Home::mioMateriale();
$ultime = Home::ultime();
?>
<?php // Il nome e non un saluto: «Benvenuto» darebbe a tutti lo stesso genere. ?>
<h1 class="h3 mb-1"><?= Testo::esc($utente['label_socio'] ?? $utente['email']) ?></h1>
<p class="text-body-secondary">
  <?= $admin ? 'Amministratore' : 'Utente' ?>
  <?= Permessi::isMagazziniere() ? '· magazziniere' : '' ?>
  <?= Permessi::haCaricaContabile() ? '· gestisce la contabilità' : '' ?>
  · <?= Testo::esc($utente['email']) ?>
</p>

<?php if ($admin && $utente['id_socio'] === null): ?>
<div class="alert alert-warning">
  Il tuo account non è collegato a nessun socio: le schede che compili non avranno un compilatore.
  <a href="index.php?p=utenze" class="alert-link">Collegalo dalla pagina Utenze</a>.
</div>
<?php endif; ?>
<nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Azioni rapide" data-gic="azioni">
  <?php foreach (array_values($azioni) as $i => [$p, $testo, $icona]): ?>
  <a class="btn btn-sm <?= $i === 0 ? 'btn-primary' : 'btn-outline-primary' ?>" href="index.php?p=<?= $e($p) ?>"><i class="bi <?= $icona ?>" aria-hidden="true"></i> <?= $e($testo) ?></a>
  <?php endforeach; ?>
</nav>

<div class="row g-3 mb-4">
  <?php if ($daFare !== [] || $contabile): ?>
  <div class="col-lg-6"><section class="card h-100" data-gic="da-fare">
    <h2 class="card-header h6 mb-0">Cose da fare</h2>
    <?php if ($daFare === []): ?><div class="card-body text-body-secondary">Niente in sospeso.</div><?php else: ?>
    <div class="list-group list-group-flush">
      <?php foreach ($daFare as $c): ?>
      <a class="list-group-item list-group-item-action d-flex justify-content-between gap-2" data-gic="<?= $e($c['chiave']) ?>" href="<?= $e($c['url']) ?>">
        <span><i class="bi <?= $c['icona'] ?> me-2" aria-hidden="true"></i><?= $e($c['testo']) ?></span><i class="bi bi-chevron-right text-body-secondary" aria-hidden="true"></i></a>
      <?php endforeach; ?>
    </div><?php endif; ?>
  </section></div>
  <?php endif; ?>

  <?php if ($mia !== null): $q = $mia['quota']; ?>
  <div class="col-lg-6"><section class="card h-100" data-gic="mia">
    <h2 class="card-header h6 mb-0">La mia situazione</h2>
    <ul class="list-group list-group-flush">
      <?php if ($q !== null): ?>
      <li class="list-group-item" data-gic="mia-quota" data-stato="<?= $q['stato'] ?>">
        <div class="d-flex justify-content-between gap-2"><span>Quota <?= $anno ?></span>
        <?php if ($q['stato'] === 'pagata'): ?><span><span class="badge text-bg-success">Pagata</span> <?php foreach ($q['ricevute'] as $r): ?><a class="small" href="index.php?p=ricevuta&amp;id=<?= $e(rawurlencode($r['id_ricevuta'])) ?>">ricevuta n. <?= (int) $r['numero'] ?></a> <?php endforeach; ?></span>
        <?php elseif ($q['stato'] === 'senza_ricevuta'): ?><span class="badge text-bg-success align-self-center">Pagata, ricevuta da emettere</span>
        <?php elseif ($q['stato'] === 'non_dovuta'): ?><span class="badge text-bg-light border align-self-center">Non dovuta</span>
        <?php else: ?><span class="badge text-bg-warning align-self-center">Da pagare<?= $q['quota'] !== null ? ': € ' . Contabilita::euro($q['quota']) : '' ?></span><?php endif; ?></div>
        <?php if ($q['stato'] === 'da_pagare' && ($iban = (string) Associazione::dati()['iban']) !== ''): ?><div class="small text-body-secondary">IBAN <span class="font-monospace"><?= $e(trim(chunk_split($iban, 4, ' '))) ?></span></div><?php endif; ?>
      </li>
      <?php endif; ?>
      <?php foreach ($mia['tessere'] as $t): ?>
      <li class="list-group-item d-flex justify-content-between gap-2"><span>Tessera <?= $e($t['sigla']) ?><?= $t['numero_tessera'] !== null ? ' <span class="small text-body-secondary">n. ' . $e($t['numero_tessera']) . '</span>' : '' ?></span>
        <?= (int) $t['anno'] >= $anno ? '<span class="badge text-bg-success align-self-center">' . (int) $t['anno'] . '</span>' : '<span class="badge text-bg-warning align-self-center">ferma al ' . (int) $t['anno'] . '</span>' ?></li>
      <?php endforeach; ?>
      <?php if ($mia['certificato'] !== null || !empty(Configurazione::gruppo()['certificato_richiesto'])): $cm = $mia['certificato']; ?>
      <li class="list-group-item d-flex justify-content-between gap-2" data-gic="mia-certificato"><span>Certificato medico</span>
        <span class="badge <?= $cm === null || $cm < date('Y-m-d') ? 'text-bg-danger' : 'text-bg-success' ?> align-self-center"><?= $cm === null ? 'da portare' : ($cm < date('Y-m-d') ? 'scaduto il ' : 'fino al ') . Viste::data($cm) ?></span></li>
      <?php endif; ?>
      <?php foreach ($mia['rimborsi'] as $n): ?>
      <li class="list-group-item d-flex justify-content-between gap-2"><a href="index.php?p=rimborso&amp;id=<?= $e(rawurlencode($n['id_nota'])) ?>">Rimborso del <?= Viste::data($n['data']) ?>, € <?= Contabilita::euro($n['totale']) ?></a>
        <span class="badge text-bg-light border align-self-center"><?= $n['stato'] === 'approvata' ? 'approvato, da pagare' : 'in attesa di approvazione' ?></span></li>
      <?php endforeach; ?>
    </ul>
    <div class="card-body py-2"><a class="small" href="index.php?p=socio&amp;id=<?= (int) $utente['id_socio'] ?>">La mia scheda</a></div>
  </section></div>
  <?php endif; ?>

  <div class="col-lg-6"><section class="card h-100" data-gic="appuntamenti">
    <h2 class="card-header h6 mb-0">Prossimi appuntamenti</h2>
    <?php if ($appuntamenti === []): ?><div class="card-body text-body-secondary">Nessun appuntamento in programma.</div><?php else: ?>
    <div class="list-group list-group-flush">
      <?php foreach ($appuntamenti as $a): ?>
      <a class="list-group-item list-group-item-action" href="<?= $e($a['url']) ?>"><span class="small text-body-secondary"><?= Pianificazione::dataBreve($a['data']) ?><?= $a['ora'] !== '' ? ' ore ' . $e($a['ora']) : '' ?></span>
        <span class="d-block"><i class="bi <?= $a['icona'] ?> me-1" aria-hidden="true"></i><?= Viste::tronca($a['testo'], 80) ?> <span class="small text-body-secondary"><?= Viste::tronca($a['dettaglio'], 60) ?></span></span></a>
      <?php endforeach; ?>
    </div><?php endif; ?>
  </section></div>

  <?php if ($materiale !== []): ?>
  <div class="col-lg-6"><section class="card h-100" data-gic="mio-materiale">
    <h2 class="card-header h6 mb-0">Materiale che ho, da riconsegnare</h2>
    <ul class="list-group list-group-flush">
      <?php foreach ($materiale as $m): ?>
      <li class="list-group-item d-flex justify-content-between gap-2"><span><?= (int) $m['pezzi'] ?> × <?= $e(trim((string) $m['label_articolo']) ?: $m['codice_articolo']) ?></span>
        <a class="small text-end" href="<?= $e(Viste::urlDestinazione($m['tipo'], (string) $m['id_dest'])) ?>"><?= Viste::tronca($m['destinazione']) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </section></div>
  <?php endif; ?>

  <?php if ($contabile): $b = Home::inBreve(); ?>
  <div class="col-lg-6"><section class="card h-100" data-gic="in-breve">
    <h2 class="card-header h6 mb-0">Situazione in breve</h2>
    <ul class="list-group list-group-flush">
      <?php foreach ($b['conti'] as $c): ?><li class="list-group-item d-flex justify-content-between"><a href="index.php?p=contabilita"><?= $e($c['nome']) ?></a><strong>€ <?= Contabilita::euro($c['saldo']) ?></strong></li><?php endforeach; ?>
      <li class="list-group-item d-flex justify-content-between"><?= Soci::paginaVisibile() ? '<a href="index.php?p=soci">Soci attivi</a>' : '<span>Soci attivi</span>' ?><strong><?= $b['soci'] ?></strong></li>
      <li class="list-group-item d-flex justify-content-between"><a href="index.php?p=quote">Quote <?= $anno ?> pagate</a><strong><?= $b['quote_pagate'] ?> su <?= $b['quote_dovute'] ?></strong></li>
      <li class="list-group-item d-flex justify-content-between"><a href="index.php?p=magazzino">Pezzi di materiale in giro</a><strong><?= $b['in_giro'] ?></strong></li>
      <?php if ($b['scaduti'] > 0): ?><li class="list-group-item d-flex justify-content-between"><a href="index.php?p=magazzino">Articoli scaduti ancora in magazzino</a><strong class="text-danger"><?= $b['scaduti'] ?></strong></li><?php endif; ?>
    </ul>
  </section></div>
  <?php endif; ?>

  <div class="col-lg-6"><section class="card h-100" data-gic="ultime">
    <h2 class="card-header h6 mb-0">Ultime attività</h2>
    <?php if ($ultime === []): ?><div class="card-body text-body-secondary">Ancora nessuna attività.</div><?php else: ?>
    <div class="list-group list-group-flush">
      <?php foreach ($ultime as $u): ?>
      <a class="list-group-item list-group-item-action d-flex justify-content-between gap-2" href="index.php?p=<?= $u['pagina'] ?>&amp;id=<?= $e(rawurlencode($u['id'])) ?>"><span><?= Viste::tronca($u['luogo'] ?: ($u['tipo'] ?: 'Attività'), 60) ?>
        <?php if ($u['luogo'] && $u['tipo']): ?><span class="small text-body-secondary"><?= $e($u['tipo']) ?></span><?php endif; ?></span><span class="small text-body-secondary text-nowrap"><?= Viste::data($u['data']) ?></span></a>
      <?php endforeach; ?>
    </div><?php endif; ?>
  </section></div>
</div>
<details style="max-width: 36rem"><summary class="small text-body-secondary mb-2">Cosa puoi fare nel magazzino</summary>
<div class="card">

  <ul class="list-group list-group-flush" data-gic="permessi">
    <?php foreach (Permessi::correnti() as $chiave => $si): ?>
    <li class="list-group-item d-flex justify-content-between" data-permesso="<?= Testo::esc($chiave) ?>" data-valore="<?= $si ? 'si' : 'no' ?>">
      <span><?= Testo::esc(Permessi::CHIAVI[$chiave]) ?></span>
      <?= $si
          ? '<span class="text-success"><i class="bi bi-check-circle" aria-hidden="true"></i> sì</span>'
          : '<span class="text-body-secondary"><i class="bi bi-dash-circle" aria-hidden="true"></i> no</span>' ?>
    </li>
    <?php endforeach; ?>
  </ul>
</div>
</details>
