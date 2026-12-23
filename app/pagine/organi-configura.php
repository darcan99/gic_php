<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/organi-configura.php
 *  Descrizione ..: Per gli admin: gli organi sociali e i loro ruoli come li
 *                  prevede lo statuto, e le regole delle riunioni (numero
 *                  legale, deleghe, diritto di voto).
 *  Versione .....: 0.24.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.13.0 2026-12-17  D.Candela  Prima stesura.
 *  0.24.0 2026-12-23  D.Candela  Spunta «Contabilità» sui ruoli (R-TES-1).
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigiAdmin();
$e = [Viste::class, 'esc'];
$errore = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idOrgano = ctype_digit((string) ($_POST['id_organo'] ?? '')) ? (int) $_POST['id_organo'] : null;
    $idRuolo = ctype_digit((string) ($_POST['id_ruolo'] ?? '')) ? (int) $_POST['id_ruolo'] : null;
    try {
        switch ($_POST['azione'] ?? '') {
            case 'regole':
                Organi::salvaImpostazioni($_POST);
                Auth::messaggio('successo', 'Regole delle riunioni salvate.');
                break;
            case 'organo':
                Organi::salvaOrgano($idOrgano, $_POST);
                Auth::messaggio('successo', 'Organo salvato.');
                break;
            case 'elimina-organo':
                Organi::eliminaOrgano((int) $idOrgano);
                Auth::messaggio('successo', 'Organo eliminato.');
                break;
            case 'ruolo':
                Organi::salvaRuolo($idRuolo, $_POST);
                Auth::messaggio('successo', 'Ruolo salvato.');
                break;
            case 'elimina-ruolo':
                Organi::eliminaRuolo((int) $idRuolo);
                Auth::messaggio('successo', 'Ruolo eliminato.');
                break;
            default:
                throw new RegolaEccezione('Azione non riconosciuta.');
        }
        header('Location: index.php?p=organi-configura');
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}
$imp = Organi::impostazioni();
$organi = Organi::organi();
$tok = Auth::campoToken();
$scelta = static function (string $nome, string $etichetta) use ($imp, $e): string {
    $h = '<div class="col-sm-6 col-lg-4"><label class="form-label small" for="' . $nome . '">' . $etichetta . '</label><select class="form-select" id="' . $nome . '" name="' . $nome . '">';
    foreach (Organi::QUORUM as $k => $t) {
        $h .= '<option value="' . $k . '"' . ($imp[$nome] === $k ? ' selected' : '') . '>' . $e($t) . '</option>';
    }
    return $h . '</select></div>';
};
?>
<nav class="small mb-2"><a href="index.php?p=organi">Organi sociali</a></nav>
<h1 class="h3 mb-3">Organi, ruoli e regole</h1>
<p class="text-secondary small">Adatta organi e ruoli allo statuto dell'associazione. Un organo o un ruolo con cariche o riunioni non si elimina: un organo che non c'è più si disattiva, e resta nello storico. Chi ha in corso una carica con la spunta <strong>Contabilità</strong> registra movimenti, ricevute e rimborsi senza essere amministratore; finita la carica, il permesso cade da sé.</p>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>

<section class="card card-body mb-4" data-gic="regole">
  <h2 class="h5">Regole delle riunioni</h2>
  <p class="small text-body-secondary">Numero legale: quanti aventi diritto, presenti o rappresentati per delega, servono perché la riunione sia valida. I valori iniziali seguono l'art. 21 del codice civile (metà in prima convocazione, qualunque numero in seconda, tre quarti per le modifiche dello statuto); se lo statuto dice altro, vale lo statuto.</p>
  <form method="post" action="index.php?p=organi-configura"><?= $tok ?>
    <div class="row g-3">
      <?= $scelta('quorum_ordinaria_prima', 'Assemblea ordinaria, prima convocazione') ?>
      <?= $scelta('quorum_ordinaria_seconda', 'Assemblea ordinaria, seconda convocazione') ?>
      <?= $scelta('quorum_straordinaria_prima', 'Assemblea straordinaria, prima convocazione') ?>
      <?= $scelta('quorum_straordinaria_seconda', 'Assemblea straordinaria, seconda convocazione') ?>
      <?= $scelta('quorum_organi', 'Riunioni degli organi (sui componenti in carica)') ?>
      <div class="col-sm-6 col-lg-4"><label class="form-label small" for="deleghe_massime">Deleghe al massimo per socio</label>
        <input class="form-control" type="number" min="0" max="20" id="deleghe_massime" name="deleghe_massime" value="<?= (int) $imp['deleghe_massime'] ?>">
        <div class="form-text">Il CTS (art. 24) ne ammette fino a 3 sotto i 500 associati.</div></div>
    </div>
    <div class="form-check mt-3"><input class="form-check-input" type="checkbox" id="voto_solo_quota" name="voto_solo_quota" value="1"<?= $imp['voto_solo_quota'] ? ' checked' : '' ?>>
      <label class="form-check-label" for="voto_solo_quota">In assemblea votano solo i soci attivi con la ricevuta della quota dell'anno</label></div>
    <button class="btn btn-primary mt-3" type="submit" name="azione" value="regole">Salva le regole</button>
  </form>
</section>

<?php foreach ($organi as $o): $idO = (int) $o['id_organo']; ?>
<section class="card mb-3" data-organo="<?= $idO ?>">
  <div class="card-header">
    <form method="post" action="index.php?p=organi-configura" class="row g-2 align-items-center"><?= $tok ?>
      <input type="hidden" name="id_organo" value="<?= $idO ?>">
      <div class="col-md-5"><input class="form-control fw-semibold" name="nome" maxlength="100" value="<?= $e($o['nome']) ?>" aria-label="Nome dell'organo"></div>
      <div class="col-4 col-md-2"><input class="form-control" type="number" name="posizione" value="<?= (int) $o['posizione'] ?>" aria-label="Ordine" title="Ordine"></div>
      <div class="col-8 col-md-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="attivo<?= $idO ?>" name="attivo" value="1"<?= $o['attivo'] ? ' checked' : '' ?>><label class="form-check-label" for="attivo<?= $idO ?>">Attivo</label></div></div>
      <div class="col-md-3 d-flex gap-2"><button class="btn btn-sm btn-outline-primary" type="submit" name="azione" value="organo">Salva</button>
        <button class="btn btn-sm btn-outline-danger" type="submit" name="azione" value="elimina-organo">Elimina</button></div>
    </form>
  </div>
  <ul class="list-group list-group-flush">
    <?php foreach ($o['ruoli'] as $r): ?>
    <li class="list-group-item">
      <form method="post" action="index.php?p=organi-configura" class="row g-2 align-items-center"><?= $tok ?>
        <input type="hidden" name="id_ruolo" value="<?= (int) $r['id_ruolo'] ?>">
        <div class="col-md-5"><input class="form-control form-control-sm" name="nome" maxlength="100" value="<?= $e($r['nome']) ?>" aria-label="Nome del ruolo"></div>
        <div class="col-4 col-md-2"><input class="form-control form-control-sm" type="number" name="posizione" value="<?= (int) $r['posizione'] ?>" aria-label="Ordine"></div>
        <div class="col-8 col-md-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="unico<?= (int) $r['id_ruolo'] ?>" name="unico" value="1"<?= $r['unico'] ? ' checked' : '' ?>>
          <label class="form-check-label small" for="unico<?= (int) $r['id_ruolo'] ?>">Una persona</label></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" id="conti<?= (int) $r['id_ruolo'] ?>" name="contabilita" value="1"<?= $r['contabilita'] ? ' checked' : '' ?>>
          <label class="form-check-label small" for="conti<?= (int) $r['id_ruolo'] ?>">Contabilità</label></div></div>
        <div class="col-md-3 d-flex gap-2 align-items-center"><button class="btn btn-sm btn-outline-primary" type="submit" name="azione" value="ruolo">Salva</button>
          <?php if ((int) $r['n_cariche'] === 0): ?><button class="btn btn-sm btn-outline-danger" type="submit" name="azione" value="elimina-ruolo">Elimina</button><?php else: ?><span class="small text-body-secondary"><?= (int) $r['n_cariche'] ?> cariche</span><?php endif; ?></div>
      </form>
    </li>
    <?php endforeach; ?>
    <li class="list-group-item bg-body-tertiary">
      <form method="post" action="index.php?p=organi-configura" class="row g-2 align-items-center"><?= $tok ?>
        <input type="hidden" name="id_organo" value="<?= $idO ?>">
        <div class="col-md-5"><input class="form-control form-control-sm" name="nome" maxlength="100" placeholder="Nuovo ruolo" aria-label="Nuovo ruolo"></div>
        <div class="col-4 col-md-2"><input class="form-control form-control-sm" type="number" name="posizione" value="<?= count($o['ruoli']) + 1 ?>" aria-label="Ordine"></div>
        <div class="col-8 col-md-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="unico-nuovo<?= $idO ?>" name="unico" value="1"><label class="form-check-label small" for="unico-nuovo<?= $idO ?>">Una persona</label></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" id="conti-nuovo<?= $idO ?>" name="contabilita" value="1"><label class="form-check-label small" for="conti-nuovo<?= $idO ?>">Contabilità</label></div></div>
        <div class="col-md-3"><button class="btn btn-sm btn-outline-secondary" type="submit" name="azione" value="ruolo"><i class="bi bi-plus-lg" aria-hidden="true"></i> Aggiungi</button></div>
      </form>
    </li>
  </ul>
</section>
<?php endforeach; ?>

<section class="card card-body">
  <h2 class="h6">Nuovo organo</h2>
  <form method="post" action="index.php?p=organi-configura" class="row g-2"><?= $tok ?>
    <div class="col-md-6"><input class="form-control" name="nome" maxlength="100" placeholder="Es. Revisore dei conti" aria-label="Nome del nuovo organo"></div>
    <div class="col-4 col-md-2"><input class="form-control" type="number" name="posizione" value="<?= count($organi) + 1 ?>" aria-label="Ordine"></div>
    <div class="col-md-3"><button class="btn btn-outline-primary" type="submit" name="azione" value="organo"><i class="bi bi-plus-lg" aria-hidden="true"></i> Aggiungi</button></div>
  </form>
</section>
