<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/affiliazione.php
 *  Descrizione ..: Affiliazione dell'associazione a un ente (SSI, federazioni…):
 *                  dati, pagamento dell'anno con l'uscita in prima nota,
 *                  anni già pagati (R-AFF-1…3).
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.28.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigiContabile();
$id = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : null;
$a = $id !== null ? Associazione::affiliazione($id) : null;
if ($id !== null && $a === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Affiliazione non trovata. <a href="index.php?p=associazione" class="alert-link">Torna ai dati associativi</a></div>';
    return;
}
$errore = '';
$v = array_map('strval', $a !== null ? array_diff_key($a, ['pagamenti' => 1]) : ['sigla' => '', 'nome' => '', 'stato' => 'attiva', 'codice' => '', 'dal_anno' => '', 'costo' => '', 'note' => '']);
if ($v['costo'] !== '') {
    $v['costo'] = Contabilita::euro($v['costo']);
}
// Si propone il primo anno non ancora pagato fra questo e il prossimo.
$anno = (int) date('Y');
$pagati = $a !== null ? array_map('intval', array_column($a['pagamenti'], 'anno')) : [];
$paga = ['anno' => (string) (in_array($anno, $pagati, true) ? $anno + 1 : $anno), 'importo' => $v['costo'], 'data' => date('Y-m-d'), 'id_conto' => '', 'metodo' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post = array_filter($_POST, 'is_string');
    $azione = $post['azione'] ?? '';
    try {
        if ($azione === 'paga' && $id !== null) {
            Associazione::paga($id, $post);
            Auth::messaggio('successo', "Pagamento {$a['sigla']} {$post['anno']} registrato, con l'uscita nella prima nota.", 'affiliazioni');
        } elseif ($azione === 'elimina' && $id !== null) {
            Associazione::eliminaAffiliazione($id);
            Auth::messaggio('successo', 'Affiliazione eliminata.', 'affiliazioni');
        } else {
            Associazione::salvaAffiliazione($id, $post);
            Auth::messaggio('successo', 'Affiliazione salvata.', 'affiliazioni');
        }
        header('Location: index.php?p=associazione#affiliazioni');
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        if ($azione === 'paga') {
            $paga = array_intersect_key($post, $paga) + $paga;
        } elseif ($azione !== 'elimina') {
            $v = array_intersect_key($post, $v) + $v;
        }
    }
}
$e = [Viste::class, 'esc'];
$sel = static fn($x, $y): string => (string) $x === (string) $y ? ' selected' : '';
$url = 'index.php?p=affiliazione' . ($id !== null ? '&amp;id=' . $id : '');
?>
<nav class="small mb-2"><a href="index.php?p=associazione#affiliazioni">Dati associativi</a></nav>
<h1 class="h3 mb-3"><?= $a === null ? 'Nuova affiliazione' : 'Affiliazione ' . $e($a['sigla']) ?></h1>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>

<?php if ($a !== null && $a['stato'] !== 'cessata'): ?>
<form method="post" action="<?= $url ?>" class="card card-body mb-4" style="max-width: 52rem" id="paga" data-gic="paga">
  <?= Auth::campoToken() ?>
  <h2 class="h5">Registra il pagamento</h2>
  <div class="row g-2 align-items-end">
    <div class="col-6 col-sm-2"><label class="form-label small" for="anno">Anno</label><input class="form-control" id="anno" name="anno" inputmode="numeric" maxlength="4" required value="<?= $e($paga['anno']) ?>"></div>
    <div class="col-6 col-sm-2"><label class="form-label small" for="importo">Importo (€)</label><input class="form-control text-end" id="importo" name="importo" inputmode="decimal" required value="<?= $e($paga['importo']) ?>"></div>
    <div class="col-6 col-sm-3"><label class="form-label small" for="data">Pagata il</label><input class="form-control" type="date" id="data" name="data" required value="<?= $e($paga['data']) ?>"></div>
    <div class="col-6 col-sm-2"><label class="form-label small" for="id_conto">Da</label><select class="form-select" id="id_conto" name="id_conto"><?php foreach (Contabilita::conti(true) as $c): ?><option value="<?= (int) $c['id_conto'] ?>"<?= $sel($c['id_conto'], $paga['id_conto']) ?>><?= $e($c['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="col-sm-3"><label class="form-label small" for="metodo">Con</label><select class="form-select" id="metodo" name="metodo" required><option value="">Scegli…</option><?php foreach (Contabilita::METODI as $k => $t): ?><option value="<?= $k ?>"<?= $sel($k, $paga['metodo']) ?>><?= $t ?></option><?php endforeach; ?></select></div>
  </div>
  <p class="small text-body-secondary mt-2">L'uscita entra da sola nella prima nota.<?= $a['stato'] === 'in_corso' ? ' L\'affiliazione diventa attiva.' : '' ?></p>
  <button class="btn btn-primary align-self-start" type="submit" name="azione" value="paga">Registra il pagamento</button>
</form>
<?php endif; ?>

<form method="post" action="<?= $url ?>" class="card card-body mb-4" style="max-width: 52rem">
  <?= Auth::campoToken() ?>
  <?php if ($a !== null): ?><h2 class="h5">Dati</h2><?php endif; ?>
  <div class="row g-3">
    <div class="col-sm-3"><label class="form-label" for="sigla">Sigla</label><input class="form-control" id="sigla" name="sigla" maxlength="20" required placeholder="Es. SSI" value="<?= $e($v['sigla']) ?>"></div>
    <div class="col-sm-9"><label class="form-label" for="nome">Ente</label><input class="form-control" id="nome" name="nome" maxlength="150" required placeholder="Es. Società Speleologica Italiana" value="<?= $e($v['nome']) ?>"></div>
    <div class="col-sm-3"><label class="form-label" for="stato">Stato</label><select class="form-select" id="stato" name="stato"><?php foreach (Associazione::STATI as $k => $t): ?><option value="<?= $k ?>"<?= $sel($k, $v['stato']) ?>><?= $t ?></option><?php endforeach; ?></select></div>
    <div class="col-sm-3"><label class="form-label" for="costo">Costo annuale (€)</label><input class="form-control text-end" id="costo" name="costo" inputmode="decimal" value="<?= $e($v['costo']) ?>"></div>
    <div class="col-sm-3"><label class="form-label" for="codice">Numero</label><input class="form-control" id="codice" name="codice" maxlength="50" value="<?= $e($v['codice']) ?>"></div>
    <div class="col-sm-3"><label class="form-label" for="dal_anno">Dal</label><input class="form-control" id="dal_anno" name="dal_anno" inputmode="numeric" maxlength="4" placeholder="Anno" value="<?= $e($v['dal_anno']) ?>"></div>
    <div class="col-12"><label class="form-label" for="note">Note</label><textarea class="form-control" id="note" name="note" rows="2"><?= $e($v['note']) ?></textarea></div>
  </div>
  <div class="d-flex gap-2 mt-3"><button class="btn <?= $a === null ? 'btn-primary' : 'btn-outline-primary' ?>" type="submit" name="azione" value="salva">Salva</button><a class="btn btn-link" href="index.php?p=associazione#affiliazioni">Annulla</a></div>
</form>

<?php if ($a !== null && $a['pagamenti'] !== []): ?>
<h2 class="h5">Anni pagati</h2>
<ul data-gic="pagamenti"><?php foreach ($a['pagamenti'] as $p): ?><li><strong><?= (int) $p['anno'] ?></strong>: € <?= Contabilita::euro($p['importo']) ?>, <a href="index.php?p=contabilita-movimento&amp;id=<?= $e(rawurlencode($p['id_movimento'])) ?>">uscita del <?= Viste::data($p['data']) ?></a></li><?php endforeach; ?></ul>
<p class="small text-body-secondary">Per annullare un pagamento elimina la sua uscita: l'anno torna da pagare.</p>
<?php elseif ($a !== null): ?>
<form method="post" action="<?= $url ?>"><?= Auth::campoToken() ?><button class="btn btn-sm btn-outline-danger" type="submit" name="azione" value="elimina"><i class="bi bi-trash" aria-hidden="true"></i> Elimina</button></form>
<?php endif; ?>
