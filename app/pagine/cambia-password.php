<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/cambia-password.php
 *  Descrizione ..: Cambio della propria password. Obbligatorio dopo una
 *                  password temporanea: finché non lo si fa, ogni altra
 *                  pagina rimanda qui (vedi index.php).
 *  Versione .....: 0.2.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$obbligatorio = Auth::utente()['deve_cambiare_password'];
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $campo = static fn(string $n): string => is_string($_POST[$n] ?? null) ? $_POST[$n] : '';
    try {
        Auth::cambiaPassword($campo('attuale'), $campo('nuova'), $campo('conferma'));
        Auth::messaggio('successo', 'Password cambiata.');
        header('Location: index.php');
        exit;
    } catch (RegolaEccezione $e) {
        $errore = $e->getMessage();
    }
}
?>
<div class="gic-accesso mx-auto">
  <h1 class="h4 mb-3">Cambia password</h1>
  <?php if ($obbligatorio): ?>
  <div class="alert alert-info">Stai usando una password temporanea. Scegline una tua per continuare.</div>
  <?php endif; ?>
  <?php if ($errore !== ''): ?>
  <div class="alert alert-danger" role="alert"><?= Testo::esc($errore) ?></div>
  <?php endif; ?>
  <form method="post" action="index.php?p=cambia-password" class="card card-body">
    <?= Auth::campoToken() ?>
    <?php if (!$obbligatorio): ?>
    <div class="mb-3">
      <label class="form-label" for="attuale">Password attuale</label>
      <input class="form-control" type="password" id="attuale" name="attuale" required autocomplete="current-password">
    </div>
    <?php endif; ?>
    <div class="mb-3">
      <label class="form-label" for="nuova">Nuova password</label>
      <input class="form-control" type="password" id="nuova" name="nuova" required
             minlength="<?= Password::MINIMO ?>" autocomplete="new-password" aria-describedby="nuova-aiuto">
      <div id="nuova-aiuto" class="form-text">Almeno <?= Password::MINIMO ?> caratteri.</div>
    </div>
    <div class="mb-3">
      <label class="form-label" for="conferma">Ripeti la nuova password</label>
      <input class="form-control" type="password" id="conferma" name="conferma" required autocomplete="new-password">
    </div>
    <button class="btn btn-primary" type="submit">Salva la password</button>
  </form>
  <?php if ($obbligatorio): ?>
  <form method="post" action="index.php?p=esci" class="mt-3">
    <?= Auth::campoToken() ?>
    <button class="btn btn-link p-0" type="submit">Esci senza cambiarla</button>
  </form>
  <?php endif; ?>
</div>
