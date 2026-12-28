<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/associazione.php
 *  Descrizione ..: Dati associativi: anagrafica dell'associazione, affiliazioni
 *                  ad altri enti, tipologie di socio con la quota. La leggono
 *                  tutti i soci; la modifica chi gestisce la contabilità.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.28.0 2026-12-23  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$puo = Permessi::isContabile();
$errore = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $t = static fn(string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
    $idT = (int) $t('id_tipologia') ?: null;
    try {
        switch ($t('azione')) {
            case 'tipologia':
                Associazione::salvaTipologia($idT, $t('nome'), $t('quota'));
                Auth::messaggio('successo', 'Tipologia di socio salvata.', 'tipologie');
                break;
            case 'elimina-tipologia':
                Associazione::eliminaTipologia((int) $idT);
                Auth::messaggio('successo', 'Tipologia di socio eliminata.', 'tipologie');
                break;
            default:
                throw new RegolaEccezione('Azione non riconosciuta.');
        }
        header('Location: index.php?p=associazione#tipologie');
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}
$anno = (int) date('Y');
$d = Associazione::dati();
$gruppo = Configurazione::gruppo();
$affiliazioni = Associazione::affiliazioni($anno);
$tipologie = Associazione::tipologie();
$e = [Viste::class, 'esc'];
$mail = static fn(string $m): string => $m === '' ? '' : '<a href="mailto:' . Viste::esc($m) . '">' . Viste::esc($m) . '</a>';
$righe = array_filter([
    'Codice fiscale'      => $e($d['codice_fiscale']),
    'Partita IVA'         => $e($d['partita_iva']),
    'Sede'                => $e($d['sede']),
    'Iscrizione al RUNTS' => $e($d['iscrizione_runts']),
    'Costituita il'       => $d['data_costituzione'] !== null ? Viste::data($d['data_costituzione']) : '',
    'Email'               => $mail((string) $d['email']),
    'PEC'                 => $mail((string) $d['pec']),
    'Telefono'            => $e($d['telefono']),
    'Sito'                => $d['sito'] !== '' ? '<a href="' . $e($d['sito']) . '" rel="noopener noreferrer" target="_blank">' . $e($d['sito']) . '</a>' : '',
    'IBAN'                => $d['iban'] !== '' ? '<span class="font-monospace">' . $e(trim(chunk_split((string) $d['iban'], 4, ' '))) . '</span>' : '',
]);
$badge = ['pagata' => ['text-bg-success', 'Pagata'], 'da_pagare' => ['text-bg-warning', 'Da pagare'], 'gratuita' => ['text-bg-light border', 'Senza costo'], 'no' => ['text-bg-light border', '—']];
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <h1 class="h3 mb-0">Dati associativi</h1>
  <?= Stampa::pulsante('associazione-stampa') ?>
</div>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>

<section class="card mb-4" style="max-width: 60rem" data-gic="dati">
  <div class="card-header d-flex justify-content-between align-items-center"><h2 class="h5 mb-0"><?= $e($d['denominazione'] ?: ($gruppo['nome_gruppo'] ?? '')) ?></h2>
    <?php if ($puo): ?><a class="btn btn-sm btn-outline-primary" href="index.php?p=associazione-modulo"><i class="bi bi-pencil" aria-hidden="true"></i> Modifica</a><?php endif; ?></div>
  <div class="card-body">
    <?php if ($righe === []): ?><p class="text-body-secondary mb-0">Ancora nessun dato<?= $puo ? ': usa «Modifica»' : '' ?>.</p><?php else: ?>
    <dl class="row mb-0"><?php foreach ($righe as $k => $html): ?><dt class="col-sm-3"><?= $k ?></dt><dd class="col-sm-9"><?= $html ?></dd><?php endforeach; ?></dl><?php endif; ?>
  </div>
</section>

<section class="card mb-4" style="max-width: 60rem" id="affiliazioni" data-gic="affiliazioni">
  <div class="card-header d-flex justify-content-between align-items-center"><h2 class="h5 mb-0">Affiliazioni</h2>
    <?php if ($puo): ?><a class="btn btn-sm btn-primary" href="index.php?p=affiliazione"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuova affiliazione</a><?php endif; ?></div>
  <div class="card-body">
    <?= Viste::messaggi('affiliazioni') ?>
    <p class="small text-body-secondary">Gli enti a cui è iscritta l'associazione. Le tessere dei singoli soci sono <?= Permessi::isAdmin() ? 'in <a href="index.php?p=tesseramenti">Tesseramenti</a>' : 'nelle loro schede' ?>.</p>
    <?php if ($affiliazioni === []): ?><p class="mb-0">Nessuna affiliazione.</p><?php else: ?>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th>Ente</th><th>Stato</th><th>Numero</th><th class="text-end">Costo annuale</th><th>Quota <?= $anno ?></th><?php if ($puo): ?><th></th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($affiliazioni as $a): $u = 'index.php?p=affiliazione&amp;id=' . (int) $a['id_affiliazione']; ?>
        <tr data-affiliazione="<?= $e($a['sigla']) ?>" data-situazione="<?= $a['situazione'] ?>">
          <td><?php if ($puo): ?><a class="fw-semibold" href="<?= $u ?>"><?= $e($a['sigla']) ?></a><?php else: ?><strong><?= $e($a['sigla']) ?></strong><?php endif; ?>
            <span class="d-block small text-body-secondary"><?= $e($a['nome']) ?></span></td>
          <td><?= Associazione::STATI[$a['stato']] ?><?= $a['dal_anno'] !== null ? ' <span class="small text-body-secondary">dal ' . (int) $a['dal_anno'] . '</span>' : '' ?></td>
          <td><?= $e($a['codice']) ?: '—' ?></td>
          <td class="text-end"><?= $a['costo'] !== null ? '€ ' . Contabilita::euro($a['costo']) : '—' ?></td>
          <td><span class="badge <?= $badge[$a['situazione']][0] ?>"><?= $badge[$a['situazione']][1] ?></span><?= $a['situazione'] === 'pagata' ? ' <span class="small">il ' . Viste::data($a['pagato_il']) . '</span>' : '' ?></td>
          <?php if ($puo): ?><td class="text-end"><?php if ($a['situazione'] === 'da_pagare' || $a['stato'] === 'in_corso'): ?><a class="btn btn-sm btn-outline-primary" href="<?= $u ?>#paga">Registra il pagamento</a><?php endif; ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div><?php endif; ?>
  </div>
</section>

<section class="card mb-4" style="max-width: 60rem" id="tipologie" data-gic="tipologie">
  <div class="card-header d-flex justify-content-between align-items-center"><h2 class="h5 mb-0">Tipologie di socio e quote annuali</h2>
    <?php if ($puo): ?><a class="btn btn-sm btn-outline-primary" href="index.php?p=quote">Quote <?= $anno ?></a><?php endif; ?></div>
  <div class="card-body">
    <?= Viste::messaggi('tipologie') ?>
    <?php if (!$puo): ?>
    <ul class="mb-0"><?php foreach ($tipologie as $t): ?><li><?= $e($t['nome']) ?>: <?= $t['quota'] === null ? 'quota da stabilire' : ((float) $t['quota'] === 0.0 ? 'quota non dovuta' : '€ ' . Contabilita::euro($t['quota'])) ?></li><?php endforeach; ?></ul>
    <?php else: ?>
    <p class="small text-body-secondary">Scrivi 0 se la quota non è dovuta. Un importo nuovo vale per le quote ancora da pagare: le ricevute già emesse non cambiano. La tipologia di ogni socio si sceglie nella sua scheda.</p>
    <?php foreach ([...$tipologie, ['id_tipologia' => '', 'nome' => '', 'quota' => null, 'soci' => 0, 'soci_attivi' => 0]] as $t): $nuova = $t['id_tipologia'] === ''; $k = $nuova ? 'n' : (int) $t['id_tipologia']; ?>
    <form method="post" action="index.php?p=associazione" class="row g-2 align-items-center mb-2" data-tipologia="<?= $k ?>">
      <?= Auth::campoToken() ?><input type="hidden" name="id_tipologia" value="<?= $e($t['id_tipologia']) ?>">
      <div class="col-sm-4"><input class="form-control form-control-sm" name="nome" maxlength="60" required aria-label="Nome della tipologia" placeholder="Nuova tipologia" value="<?= $e($t['nome']) ?>"></div>
      <div class="col-6 col-sm-3"><div class="input-group input-group-sm"><span class="input-group-text">€</span><input class="form-control text-end" name="quota" inputmode="decimal" aria-label="Quota annuale" placeholder="da stabilire" value="<?= $t['quota'] !== null ? Contabilita::euro($t['quota']) : '' ?>"></div></div>
      <div class="col-6 col-sm-5 d-flex align-items-center gap-2"><button class="btn btn-sm btn-outline-primary" type="submit" name="azione" value="tipologia"><?= $nuova ? 'Aggiungi' : 'Salva' ?></button>
        <?php if (!$nuova && (int) $t['soci'] === 0): ?><button class="btn btn-sm btn-link text-danger" type="submit" name="azione" value="elimina-tipologia" formnovalidate>Elimina</button><?php endif; ?>
        <?php if (!$nuova && (int) $t['soci'] > 0): ?><span class="small text-body-secondary"><?= (int) $t['soci_attivi'] ?> <?= (int) $t['soci_attivi'] === 1 ? 'socio attivo' : 'soci attivi' ?></span><?php endif; ?></div>
    </form>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
</section>
