<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/tesseramenti.php
 *  Descrizione ..: Tesseramenti a SSI, CAI e altri enti (solo admin): per
 *                  ente e anno chi ha rinnovato e chi no, rinnovo di più
 *                  soci insieme, CSV e stampa per l'ente, elenco degli
 *                  enti. Nessun movimento di denaro: le quote si
 *                  registrano, se si vuole, in Contabilità.
 *  Versione .....: 0.15.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.15.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$f = Tesseramenti::filtri($_GET);
$qui = 'index.php?p=tesseramenti&ente=' . $f['ente'] . '&anno=' . $f['anno'] . '&filtro=' . $f['filtro'];
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = is_string($_POST['azione'] ?? null) ? $_POST['azione'] : '';
    $testo = static fn(string $c): string => is_string($_POST[$c] ?? null) ? $_POST[$c] : '';
    try {
        switch ($azione) {
            case 'rinnova':
                $n = Tesseramenti::rinnovaInBlocco($f['ente'], $f['anno'], is_array($_POST['soci'] ?? null) ? $_POST['soci'] : [], $testo('data_rinnovo'));
                Auth::messaggio('successo', $n === 1 ? 'Registrato 1 rinnovo.' : "Registrati $n rinnovi.");
                break;
            case 'ente':
                $idEnte = ctype_digit($testo('id_ente')) ? (int) $testo('id_ente') : null;
                Tesseramenti::salvaEnte($idEnte, ['sigla' => $testo('sigla'), 'nome' => $testo('nome'), 'posizione' => $testo('posizione'), 'attivo' => $testo('attivo')]);
                Auth::messaggio('successo', 'Ente salvato.');
                header('Location: ' . $qui . '#enti');
                exit;
            case 'elimina-ente':
                Tesseramenti::eliminaEnte((int) $testo('id_ente'));
                Auth::messaggio('successo', 'Ente eliminato.');
                header('Location: index.php?p=tesseramenti#enti');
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

$enti = Tesseramenti::enti();
$ente = array_values(array_filter($enti, static fn($x) => (int) $x['id_ente'] === $f['ente']))[0] ?? null;
$tutti = $ente !== null ? Tesseramenti::lista(['filtro' => 'tutti'] + $f) : [];
$conta = array_count_values(array_column($tutti, 'stato'));
$lista = $f['filtro'] === 'tutti' ? $tutti : array_values(array_filter($tutti, static fn($r) => $r['stato'] === $f['filtro']));
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$query = 'ente=' . $f['ente'] . '&amp;anno=' . $f['anno'] . '&amp;filtro=' . $f['filtro'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
  <h1 class="h3 mb-0">Tesseramenti</h1>
  <?php if ($ente !== null): ?>
  <div class="d-flex gap-2">
    <a class="btn btn-sm btn-outline-secondary" href="index.php?p=tesseramenti-csv&amp;<?= $query ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> CSV</a>
    <a class="btn btn-sm btn-outline-secondary" href="index.php?p=tesseramenti-stampa&amp;<?= $query ?>" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> Stampa</a>
  </div>
  <?php endif; ?>
</div>
<p class="text-body-secondary small">Iscrizioni annuali dei soci agli enti (SSI, CAI o altri). Qui non si muove denaro: se il gruppo incassa le quote per l'ente, le registra in Contabilità.</p>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<?php if ($ente === null): ?>
<div class="alert alert-info">Nessun ente: aggiungine uno qui sotto.</div>
<?php else: ?>
<form method="get" action="index.php" class="row g-2 align-items-end mb-3">
  <input type="hidden" name="p" value="tesseramenti">
  <div class="col-auto"><label class="form-label small" for="ente">Ente</label>
    <select class="form-select form-select-sm" id="ente" name="ente">
    <?php foreach ($enti as $en): ?><option value="<?= (int) $en['id_ente'] ?>"<?= (int) $en['id_ente'] === $f['ente'] ? ' selected' : '' ?>><?= $e($en['sigla']) ?><?= $en['attivo'] ? '' : ' (non attivo)' ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-auto"><label class="form-label small" for="anno">Anno</label>
    <input class="form-control form-control-sm" style="width: 6rem" id="anno" name="anno" inputmode="numeric" value="<?= $f['anno'] ?>"></div>
  <div class="col-auto"><label class="form-label small" for="filtro">Mostra</label>
    <select class="form-select form-select-sm" id="filtro" name="filtro">
    <?php foreach (Tesseramenti::FILTRI as $k => $t): ?><option value="<?= $k ?>"<?= $k === $f['filtro'] ? ' selected' : '' ?>><?= $e($t) ?><?= $k !== 'tutti' ? ' (' . ($conta[$k] ?? 0) . ')' : '' ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-auto"><button class="btn btn-sm btn-secondary" type="submit">Mostra</button></div>
</form>

<p class="small mb-2" data-gic="conteggi"><strong><?= $e($ente['sigla']) ?> <?= $f['anno'] ?>:</strong>
  <?= $conta['rinnovati'] ?? 0 ?> rinnovati · <?= $conta['da_rinnovare'] ?? 0 ?> da rinnovare (iscritti nel <?= $f['anno'] - 1 ?>) · <?= $conta['altro'] ?? 0 ?> fermi da più anni · <?= $conta['mai'] ?? 0 ?> mai iscritti</p>

<?php if ($lista === []): ?>
<p class="text-body-secondary">Nessun socio in questa lista.</p>
<?php else: ?>
<form method="post" action="<?= $e($qui) ?>">
  <?= Auth::campoToken() ?>
  <input type="hidden" name="azione" value="rinnova">
  <div class="table-responsive"><table class="table table-sm align-middle" data-gic="lista-tesseramenti">
    <thead><tr><th><span class="visually-hidden">Scegli</span></th><th>N.</th><th>Socio</th><th>Codice fiscale</th><th>Tessera</th><th>Categoria</th><th>Stato</th></tr></thead>
    <tbody>
    <?php foreach ($lista as $r): $rinn = $r['stato'] === 'rinnovati'; ?>
      <tr<?= $r['attivo'] ? '' : ' class="text-body-secondary"' ?>>
        <td><?php if (!$rinn && $ente['attivo']): ?><input class="form-check-input" type="checkbox" name="soci[]" value="<?= (int) $r['id_socio'] ?>" aria-label="Rinnova <?= $e($r['label_socio']) ?>"><?php endif; ?></td>
        <td><?= $e($r['codice_socio']) ?></td>
        <td><a href="index.php?p=socio&amp;id=<?= (int) $r['id_socio'] ?>#iscrizioni"><?= $e($r['label_socio']) ?></a><?= $r['attivo'] ? '' : ' <span class="badge text-bg-secondary">non attivo</span>' ?></td>
        <td class="font-monospace small"><?= $e($r['codice_fiscale']) ?: '<span class="text-warning-emphasis">manca</span>' ?></td>
        <td><?= $e($r['numero_tessera'] ?? $r['tessera_prima']) ?></td>
        <td><?= $e($r['categoria'] ?? $r['categoria_prima']) ?></td>
        <td><?= match ($r['stato']) {
            'rinnovati' => '<span class="badge text-bg-success">rinnovato' . ($r['data_rinnovo'] !== null ? ' il ' . $e(Csv::data($r['data_rinnovo'])) : '') . '</span>',
            'da_rinnovare' => '<span class="badge text-bg-warning">da rinnovare</span>',
            'altro' => '<span class="badge text-bg-light border">ultimo: ' . (int) $r['ultimo_anno'] . '</span>',
            default => '<span class="badge text-bg-light border">mai iscritto</span>',
        } ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($ente['attivo'] && array_filter($lista, static fn($r) => $r['stato'] !== 'rinnovati') !== []): ?>
  <div class="d-flex flex-wrap gap-2 align-items-end">
    <div><label class="form-label small" for="data_rinnovo">Data di rinnovo</label>
      <input class="form-control form-control-sm" type="date" id="data_rinnovo" name="data_rinnovo" value="<?= min(date('Y-m-d'), $f['anno'] . '-12-31') ?>"></div>
    <button class="btn btn-sm btn-primary" type="submit">Registra il rinnovo <?= $e($ente['sigla']) ?> <?= $f['anno'] ?> dei soci spuntati</button>
  </div>
  <p class="form-text">Numero di tessera e categoria si copiano dall'ultima iscrizione del socio a questo ente; si correggono nella scheda del socio.</p>
  <?php endif; ?>
</form>
<?php endif; ?>
<?php endif; ?>

<section class="mt-5" id="enti" data-gic="enti">
  <h2 class="h5">Enti</h2>
  <div class="table-responsive"><table class="table table-sm align-middle" style="max-width: 48rem">
    <thead><tr><th>Sigla</th><th>Nome</th><th>Iscrizioni</th><th>Stato</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($enti as $en): ?>
      <tr><td><?= $e($en['sigla']) ?></td><td><?= $e($en['nome']) ?></td><td><?= (int) $en['n_iscrizioni'] ?></td>
          <td><?= $en['attivo'] ? 'attivo' : '<span class="text-body-secondary">non attivo</span>' ?></td>
          <td class="text-end"><details>
            <summary class="btn btn-sm btn-link py-0" title="Modifica"><i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Modifica <?= $e($en['sigla']) ?></span></summary>
            <form method="post" action="<?= $e($qui) ?>" class="row g-1 mt-1 text-start">
              <?= Auth::campoToken() ?>
              <input type="hidden" name="azione" value="ente"><input type="hidden" name="id_ente" value="<?= (int) $en['id_ente'] ?>">
              <div class="col-4"><input class="form-control form-control-sm" name="sigla" maxlength="20" required aria-label="Sigla" value="<?= $e($en['sigla']) ?>"></div>
              <div class="col-8"><input class="form-control form-control-sm" name="nome" maxlength="150" required aria-label="Nome" value="<?= $e($en['nome']) ?>"></div>
              <div class="col-4"><input class="form-control form-control-sm" name="posizione" inputmode="numeric" aria-label="Posizione" value="<?= (int) $en['posizione'] ?>"></div>
              <div class="col-8"><div class="form-check"><input class="form-check-input" type="checkbox" id="att-<?= (int) $en['id_ente'] ?>" name="attivo" value="1"<?= $en['attivo'] ? ' checked' : '' ?>>
                <label class="form-check-label small" for="att-<?= (int) $en['id_ente'] ?>">Attivo (prende iscrizioni nuove)</label></div></div>
              <div class="col-12"><button class="btn btn-sm btn-primary" type="submit">Salva</button></div>
            </form>
            <?php if ((int) $en['n_iscrizioni'] === 0): ?>
            <form method="post" action="<?= $e($qui) ?>" class="mt-1">
              <?= Auth::campoToken() ?>
              <input type="hidden" name="azione" value="elimina-ente"><input type="hidden" name="id_ente" value="<?= (int) $en['id_ente'] ?>">
              <button class="btn btn-sm btn-outline-danger" type="submit">Elimina</button>
            </form>
            <?php endif; ?>
          </details></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <details>
    <summary class="btn btn-sm btn-outline-primary"><i class="bi bi-plus" aria-hidden="true"></i> Aggiungi un ente</summary>
    <form method="post" action="<?= $e($qui) ?>" class="row g-2 mt-1" style="max-width: 40rem">
      <?= Auth::campoToken() ?>
      <input type="hidden" name="azione" value="ente">
      <div class="col-sm-3"><label class="form-label small" for="n-sigla">Sigla</label><input class="form-control form-control-sm" id="n-sigla" name="sigla" maxlength="20" required placeholder="FSE"></div>
      <div class="col-sm-7"><label class="form-label small" for="n-nome">Nome</label><input class="form-control form-control-sm" id="n-nome" name="nome" maxlength="150" required></div>
      <div class="col-sm-2"><label class="form-label small" for="n-pos">Posizione</label><input class="form-control form-control-sm" id="n-pos" name="posizione" inputmode="numeric" value="<?= count($enti) + 1 ?>"></div>
      <div class="col-12"><button class="btn btn-sm btn-primary" type="submit">Aggiungi</button></div>
    </form>
  </details>
</section>
