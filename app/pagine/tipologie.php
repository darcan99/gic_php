<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/tipologie.php
 *  Descrizione ..: Tipologie degli articoli: elenco con il numero di
 *                  articoli, nuova, modifica, eliminazione.
 *
 *                  Nell'originale il pannello era solo per gli admin anche
 *                  se il permesso «tipi_articolo» era dato ad altri, che
 *                  così non avevano dove usarlo. Qui la pagina si apre a chi
 *                  ha il permesso (vedi docs/ANALISI.md §10).
 *  Versione .....: 0.17.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.17.0 2026-12-17  D.Candela  Vita in anni della tipologia, per la scadenza degli articoli.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigi('tipi_articolo');
$errore = '';
$aperto = null;   // il modulo da riaprire dopo un errore: '' = nuovo, codice = modifica
$valori = ['codice' => '', 'nome' => '', 'vita' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = is_string($_POST['azione'] ?? null) ? $_POST['azione'] : '';
    $originale = is_string($_POST['originale'] ?? null) && $_POST['originale'] !== '' ? $_POST['originale'] : null;
    $valori = ['codice' => is_string($_POST['codice'] ?? null) ? $_POST['codice'] : '',
               'nome' => is_string($_POST['nome'] ?? null) ? $_POST['nome'] : '',
               'vita' => is_string($_POST['vita_anni'] ?? null) ? $_POST['vita_anni'] : ''];
    try {
        if ($azione === 'salva') {
            Tipologie::salva($originale, $valori['codice'], $valori['nome'], $valori['vita']);
            Auth::messaggio('successo', 'Tipologia salvata.');
        } elseif ($azione === 'elimina') {
            Tipologie::elimina((string) $originale);
            Auth::messaggio('successo', 'Tipologia eliminata.');
        } else {
            throw new RegolaEccezione('Azione non riconosciuta.');
        }
        header('Location: index.php?p=tipologie');
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $aperto = $azione === 'salva' ? ($originale ?? '') : null;
    }
}

$righe = Tipologie::elenco();
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$modulo = static function (?array $r) use ($e, $aperto, $valori): string {
    $orig = $r['codice_tipologia'] ?? '';
    $riapri = $aperto === $orig;
    $codice = $riapri ? $valori['codice'] : $orig;
    $nome = $riapri ? $valori['nome'] : ($r['tipologia'] ?? '');
    $vita = $riapri ? $valori['vita'] : (string) ($r['vita_anni'] ?? '');
    $inUso = $r !== null && $r['n_articoli'] > 0;
    $id = $r === null ? 'nuova' : 'm-' . $orig;
    return '<form method="post" action="index.php?p=tipologie" class="card card-body mt-2 text-start" style="min-width: 18rem">'
        . Auth::campoToken()
        . '<input type="hidden" name="azione" value="salva"><input type="hidden" name="originale" value="' . $e($orig) . '">'
        . '<label class="form-label small" for="' . $id . '-codice">Codice (6 lettere)</label>'
        . '<input class="form-control form-control-sm font-monospace text-uppercase mb-1" id="' . $id . '-codice" name="codice" maxlength="6" required placeholder="Es. CORDAA" value="' . $e($codice) . '"'
        . ($inUso ? ' readonly' : '') . '>'
        . ($inUso ? '<div class="form-text mb-2">Il codice non si cambia: esistono articoli di questo tipo. Il nome sì, e vale subito per tutti.</div>' : '<div class="mb-2"></div>')
        . '<label class="form-label small" for="' . $id . '-nome">Nome</label>'
        . '<input class="form-control form-control-sm mb-2" id="' . $id . '-nome" name="nome" maxlength="100" required placeholder="Es. Corde" value="' . $e($nome) . '">'
        . '<label class="form-label small" for="' . $id . '-vita">Vita in anni</label>'
        . '<input class="form-control form-control-sm" id="' . $id . '-vita" name="vita_anni" inputmode="numeric" maxlength="2" placeholder="vuoto = nessun limite" value="' . $e($vita) . '">'
        . '<div class="form-text mb-2">Dall\'anno di fabbricazione (o di acquisto). Vale quella indicata dal fabbricante: per esempio 10 per corde e imbraghi tessili.</div>'
        . '<button class="btn btn-sm btn-primary" type="submit">Salva</button></form>';
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <h1 class="h3 mb-0">Tipologie articoli</h1>
  <details<?= $aperto === '' ? ' open' : '' ?>>
    <summary class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuovo tipo</summary>
    <?= $modulo(null) ?>
  </details>
</div>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Codice</th><th>Tipologia</th><th class="text-center">Vita</th><th class="text-center">Articoli</th><th class="text-end">Azioni</th></tr></thead>
  <tbody>
  <?php foreach ($righe as $r): ?>
    <tr data-tipologia="<?= $e($r['codice_tipologia']) ?>">
      <td class="font-monospace"><?= $e($r['codice_tipologia']) ?></td>
      <td><?= $e($r['tipologia']) ?></td>
      <td class="text-center"><?= $r['vita_anni'] !== null ? (int) $r['vita_anni'] . ' anni' : '<span class="text-body-secondary">—</span>' ?></td>
      <td class="text-center"><?= (int) $r['n_articoli'] ?></td>
      <td class="text-end text-nowrap">
        <details class="d-inline-block"<?= $aperto === $r['codice_tipologia'] ? ' open' : '' ?>>
          <summary class="btn btn-sm btn-outline-primary">Modifica</summary>
          <?= $modulo($r) ?>
        </details>
        <?php if ((int) $r['n_articoli'] === 0): ?>
        <details class="d-inline-block">
          <summary class="btn btn-sm btn-outline-danger">Elimina</summary>
          <form method="post" action="index.php?p=tipologie" class="mt-2">
            <?= Auth::campoToken() ?>
            <input type="hidden" name="azione" value="elimina"><input type="hidden" name="originale" value="<?= $e($r['codice_tipologia']) ?>">
            <button class="btn btn-sm btn-danger" type="submit">Conferma eliminazione</button>
          </form>
        </details>
        <?php else: ?>
        <button class="btn btn-sm btn-outline-secondary" type="button" disabled title="Non eliminabile: esistono articoli di questo tipo">Elimina</button>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
