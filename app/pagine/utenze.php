<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/utenze.php
 *  Descrizione ..: Gestione delle utenze, solo admin: crea, reimposta la
 *                  password, revoca, e collega il proprio account a un socio.
 *
 *                  Nell'originale stava dentro la scheda del socio. Qui ha
 *                  una pagina sua, tutta in un colpo d'occhio; la scheda del
 *                  socio rimanda qui con un'ancora (#socio-ID).
 *
 *                  La password temporanea si mostra nella risposta al POST
 *                  e non passa da un messaggio in sessione: così non resta
 *                  scritta nei file di sessione del server.
 *  Versione .....: 0.3.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 *  0.3.0  2026-12-16  D.Candela  Ancora #socio-ID per arrivarci dalla scheda del socio.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$errore = '';
$temporanea = null;   // ['socio' => ..., 'email' => ..., 'password' => ...]

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = is_string($_POST['azione'] ?? null) ? $_POST['azione'] : '';
    $idSocio = (int) ($_POST['id_socio'] ?? 0);
    try {
        switch ($azione) {
            case 'crea':
                $email = is_string($_POST['email'] ?? null) ? $_POST['email'] : '';
                $ruolo = is_string($_POST['ruolo'] ?? null) ? $_POST['ruolo'] : '';
                $temporanea = ['id_socio' => $idSocio, 'email' => trim($email),
                               'password' => Utenti::crea($idSocio, $email, $ruolo)];
                break;
            case 'reimposta':
                $temporanea = ['id_socio' => $idSocio, 'email' => null,
                               'password' => Utenti::reimpostaPassword($idSocio)];
                break;
            case 'revoca':
                Utenti::revoca($idSocio);
                Auth::messaggio('successo', 'Utenza revocata.');
                header('Location: index.php?p=utenze');
                exit;
            case 'collega':
                Utenti::collegaMioAccount($idSocio);
                Auth::messaggio('successo', 'Il tuo account ora è collegato al socio scelto.');
                header('Location: index.php?p=utenze');
                exit;
            default:
                throw new RegolaEccezione('Azione non riconosciuta.');
        }
    } catch (RegolaEccezione $e) {
        $errore = $e->getMessage();
    }
}

$soci = Utenti::elenco();
$senzaSocio = Utenti::senzaSocio();
$io = Auth::utente();
$nomi = array_column($soci, 'label_socio', 'id_socio');
?>
<h1 class="h3 mb-3">Utenze</h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert"><?= Testo::esc($errore) ?></div>
<?php endif; ?>

<?php if ($temporanea !== null): ?>
<div class="alert alert-success" data-gic="password-temporanea">
  <p class="mb-1">Password temporanea per <strong><?= Testo::esc($nomi[$temporanea['id_socio']] ?? '') ?></strong>:</p>
  <p class="gic-password-temporanea mb-1"><?= Testo::esc($temporanea['password']) ?></p>
  <p class="mb-0 small">Comunicala al socio adesso: non verrà più mostrata. Al primo accesso dovrà sceglierne una sua.</p>
</div>
<?php endif; ?>

<?php if ($io['id_socio'] === null && $soci !== []): ?>
<form method="post" action="index.php?p=utenze" class="card card-body mb-4">
  <?= Auth::campoToken() ?>
  <input type="hidden" name="azione" value="collega">
  <label class="form-label" for="collega-socio">Il tuo account non è collegato a nessun socio. Quale socio sei?</label>
  <div class="d-flex gap-2">
    <select class="form-select" id="collega-socio" name="id_socio" required>
      <option value="">Scegli…</option>
      <?php foreach ($soci as $s): if ($s['id_utente'] !== null) { continue; } ?>
      <option value="<?= (int) $s['id_socio'] ?>"><?= Testo::esc($s['label_socio']) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-primary" type="submit">Collega</button>
  </div>
</form>
<?php endif; ?>

<?php if ($soci === []): ?>
<div class="alert alert-info">Non ci sono ancora soci. Un'utenza si crea sempre a partire da un socio.</div>
<?php else: ?>
<div class="table-responsive">
<table class="table align-middle">
  <thead><tr><th>Socio</th><th>Utenza</th><th>Ultimo accesso</th><th class="text-end">Azioni</th></tr></thead>
  <tbody>
  <?php foreach ($soci as $s): $id = (int) $s['id_socio']; ?>
    <tr id="socio-<?= $id ?>" data-socio="<?= $id ?>">
      <td><?= Testo::esc($s['label_socio']) ?><?= $s['attivo'] ? '' : ' <span class="badge text-bg-secondary">non attivo</span>' ?></td>
      <?php if ($s['id_utente'] === null): ?>
      <td class="text-body-secondary">nessuna</td>
      <td></td>
      <td class="text-end">
        <details class="d-inline-block text-start">
          <summary class="btn btn-sm btn-outline-primary">Crea utenza</summary>
          <form method="post" action="index.php?p=utenze" class="card card-body mt-2" style="min-width: 18rem">
            <?= Auth::campoToken() ?>
            <input type="hidden" name="azione" value="crea">
            <input type="hidden" name="id_socio" value="<?= $id ?>">
            <label class="form-label small" for="email-<?= $id ?>">Email</label>
            <input class="form-control form-control-sm mb-2" type="email" id="email-<?= $id ?>" name="email" required
                   value="<?= Testo::esc((string) $s['email_socio']) ?>">
            <label class="form-label small" for="ruolo-<?= $id ?>">Ruolo</label>
            <select class="form-select form-select-sm mb-2" id="ruolo-<?= $id ?>" name="ruolo">
              <?php foreach (Utenti::RUOLI as $valore => $etichetta): ?>
              <option value="<?= $valore ?>"><?= $etichetta ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-primary" type="submit">Crea e mostra la password</button>
          </form>
        </details>
      </td>
      <?php else: ?>
      <td>
        <?= Testo::esc($s['email']) ?>
        <span class="badge <?= $s['ruolo'] === 'admin' ? 'text-bg-primary' : 'text-bg-light' ?>"><?= Testo::esc(Utenti::RUOLI[$s['ruolo']]) ?></span>
        <?= $s['deve_cambiare_password'] ? '<span class="badge text-bg-warning">password temporanea</span>' : '' ?>
        <?= $s['id_utente'] === $io['id_utente'] ? '<span class="badge text-bg-info">sei tu</span>' : '' ?>
      </td>
      <td class="small"><?= Testo::esc(Testo::dataOra($s['ultimo_accesso_il'])) ?: '<span class="text-body-secondary">mai</span>' ?></td>
      <td class="text-end">
        <form method="post" action="index.php?p=utenze" class="d-inline">
          <?= Auth::campoToken() ?>
          <input type="hidden" name="azione" value="reimposta">
          <input type="hidden" name="id_socio" value="<?= $id ?>">
          <button class="btn btn-sm btn-outline-secondary" type="submit">Reimposta password</button>
        </form>
        <?php if ($s['id_utente'] !== $io['id_utente']): ?>
        <details class="d-inline-block text-start">
          <summary class="btn btn-sm btn-outline-danger">Revoca</summary>
          <form method="post" action="index.php?p=utenze" class="card card-body mt-2">
            <?= Auth::campoToken() ?>
            <input type="hidden" name="azione" value="revoca">
            <input type="hidden" name="id_socio" value="<?= $id ?>">
            <p class="small mb-2">L'utenza viene eliminata; il socio resta.</p>
            <button class="btn btn-sm btn-danger" type="submit">Revoca l'utenza</button>
          </form>
        </details>
        <?php endif; ?>
      </td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>

<?php if ($senzaSocio !== []): ?>
<h2 class="h5 mt-4">Utenze non collegate a un socio</h2>
<ul class="list-group" style="max-width: 36rem">
  <?php foreach ($senzaSocio as $u): ?>
  <li class="list-group-item d-flex justify-content-between">
    <span><?= Testo::esc($u['email']) ?> <span class="badge text-bg-light"><?= Testo::esc(Utenti::RUOLI[$u['ruolo']]) ?></span>
      <?= $u['id_utente'] === $io['id_utente'] ? '<span class="badge text-bg-info">sei tu</span>' : '' ?></span>
    <span class="small"><?= Testo::esc(Testo::dataOra($u['ultimo_accesso_il'])) ?></span>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
