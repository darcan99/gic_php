<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/login.php
 *  Descrizione ..: Accesso con email e password.
 *  Versione .....: 0.2.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$email = '';
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = is_string($_POST['email'] ?? null) ? $_POST['email'] : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $esito = Auth::login($email, $password);
    if ($esito['ok']) {
        header('Location: index.php');
        exit;
    }
    $errore = $esito['messaggio'];
}
?>
<div class="gic-accesso mx-auto">
  <h1 class="h4 mb-3">Accesso</h1>
  <?php if ($errore !== ''): ?>
  <div class="alert alert-danger" role="alert"><?= Testo::esc($errore) ?></div>
  <?php endif; ?>
  <form method="post" action="index.php?p=login" class="card card-body">
    <?= Auth::campoToken() ?>
    <div class="mb-3">
      <label class="form-label" for="email">Email</label>
      <input class="form-control" type="email" id="email" name="email" required autofocus
             autocomplete="username" value="<?= Testo::esc($email) ?>">
    </div>
    <div class="mb-3">
      <label class="form-label" for="password">Password</label>
      <input class="form-control" type="password" id="password" name="password" required autocomplete="current-password">
    </div>
    <button class="btn btn-primary" type="submit">Entra</button>
  </form>
  <p class="small text-body-secondary mt-3">Le utenze le crea un amministratore del gruppo.
    Se hai dimenticato la password, chiedi a un amministratore di reimpostarla.</p>
</div>
