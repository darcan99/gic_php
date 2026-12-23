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
 *  Versione .....: 0.24.0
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
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$utente = Auth::utente();
$admin = Permessi::isAdmin();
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
<?php if ($admin && ($daRinnovare = Scuola::qualificheDaRinnovare()) > 0): ?>
<div class="alert alert-warning" data-gic="avviso-qualifiche">
  <?= $daRinnovare ?> qualifiche di istruttori sono scadute o scadono entro <?= Scuola::GIORNI_AVVISO_QUALIFICA ?> giorni.
  <a href="index.php?p=istruttori" class="alert-link">Vedi il registro</a>.
</div>
<?php endif; ?>

<div class="card" style="max-width: 36rem">
  <div class="card-header">Cosa puoi fare nel magazzino</div>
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
