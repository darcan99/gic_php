<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/view/campi-riservati.php
 *  Descrizione ..: I campi dei dati riservati del socio (contatti, nascita,
 *                  codice fiscale, residenza), uguali nel modulo dell'admin
 *                  e in «Modifica i miei dati». Si include con
 *                  $valori (campo => testo) e $prefisso (per gli id).
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.15.0 2026-12-17  D.Candela  Prima stesura.
 *  0.37.0 2026-12-28  D.Candela  Contatto di emergenza.
 *  0.39.0 2026-12-28  D.Candela  Scadenza del certificato medico, per gli admin.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

/** @var array<string,string> $valori */
/** @var string $prefisso */
$cvValore = static fn(string $c): string => Testo::esc((string) ($valori[$c] ?? ''));
$cvId = static fn(string $c): string => $prefisso . '-' . $c;
?>
<div class="row g-3">
  <div class="col-sm-6"><label class="form-label" for="<?= $cvId('email') ?>">Email</label>
    <input class="form-control" type="email" id="<?= $cvId('email') ?>" name="email" value="<?= $cvValore('email') ?>"></div>
  <div class="col-sm-6"><label class="form-label" for="<?= $cvId('tel') ?>">Numero di telefono</label>
    <input class="form-control" type="tel" id="<?= $cvId('tel') ?>" name="numero_telefono" maxlength="40" value="<?= $cvValore('numero_telefono') ?>"></div>
  <div class="col-sm-6"><label class="form-label" for="<?= $cvId('emn') ?>">In caso di emergenza avvisare</label>
    <input class="form-control" id="<?= $cvId('emn') ?>" name="emergenza_nome" maxlength="120" placeholder="Es. Maria, madre" value="<?= $cvValore('emergenza_nome') ?>"></div>
  <div class="col-sm-6"><label class="form-label" for="<?= $cvId('emt') ?>">Telefono per l'emergenza</label>
    <input class="form-control" type="tel" id="<?= $cvId('emt') ?>" name="emergenza_telefono" maxlength="40" value="<?= $cvValore('emergenza_telefono') ?>"></div>
  <div class="form-text mt-1">Il contatto di emergenza e il telefono vanno sulla scheda di sicurezza delle uscite: li vede anche chi partecipa alla stessa uscita. Avvisa la persona che indichi.</div>
  <div class="col-sm-7"><label class="form-label" for="<?= $cvId('cf') ?>">Codice fiscale</label>
    <input class="form-control text-uppercase font-monospace" id="<?= $cvId('cf') ?>" name="codice_fiscale" maxlength="16" autocomplete="off" value="<?= $cvValore('codice_fiscale') ?>">
    <div class="form-text">Data di nascita e sesso, se mancano, si prendono dal codice.</div></div>
  <div class="col-sm-5"><label class="form-label" for="<?= $cvId('sesso') ?>">Sesso</label>
    <select class="form-select" id="<?= $cvId('sesso') ?>" name="sesso"><option value="">—</option>
      <option value="F"<?= ($valori['sesso'] ?? '') === 'F' ? ' selected' : '' ?>>F</option><option value="M"<?= ($valori['sesso'] ?? '') === 'M' ? ' selected' : '' ?>>M</option></select></div>
  <div class="col-sm-4"><label class="form-label" for="<?= $cvId('nascita') ?>">Data di nascita</label>
    <input class="form-control" type="date" id="<?= $cvId('nascita') ?>" name="data_di_nascita" value="<?= $cvValore('data_di_nascita') ?>"></div>
  <div class="col-8 col-sm-6"><label class="form-label" for="<?= $cvId('luogo') ?>">Luogo di nascita</label>
    <input class="form-control" id="<?= $cvId('luogo') ?>" name="luogo_nascita" maxlength="100" value="<?= $cvValore('luogo_nascita') ?>"></div>
  <div class="col-4 col-sm-2"><label class="form-label" for="<?= $cvId('provn') ?>">Prov.</label>
    <input class="form-control text-uppercase" id="<?= $cvId('provn') ?>" name="provincia_nascita" maxlength="2" placeholder="RM" value="<?= $cvValore('provincia_nascita') ?>"></div>
  <div class="col-12"><label class="form-label" for="<?= $cvId('ind') ?>">Indirizzo di residenza</label>
    <input class="form-control" id="<?= $cvId('ind') ?>" name="indirizzo" maxlength="200" placeholder="Via, numero civico" value="<?= $cvValore('indirizzo') ?>"></div>
  <div class="col-4 col-sm-3"><label class="form-label" for="<?= $cvId('cap') ?>">CAP</label>
    <input class="form-control" id="<?= $cvId('cap') ?>" name="cap" maxlength="10" inputmode="numeric" value="<?= $cvValore('cap') ?>"></div>
  <div class="col-8 col-sm-7"><label class="form-label" for="<?= $cvId('comune') ?>">Comune</label>
    <input class="form-control" id="<?= $cvId('comune') ?>" name="comune" maxlength="100" value="<?= $cvValore('comune') ?>"></div>
  <div class="col-4 col-sm-2"><label class="form-label" for="<?= $cvId('prov') ?>">Prov.</label>
    <input class="form-control text-uppercase" id="<?= $cvId('prov') ?>" name="provincia" maxlength="2" placeholder="EE estero" value="<?= $cvValore('provincia') ?>"></div>
  <?php if (Permessi::isAdmin()): ?>
  <div class="col-sm-6"><label class="form-label" for="<?= $cvId('cert') ?>">Certificato medico valido fino al</label>
    <input class="form-control" type="date" id="<?= $cvId('cert') ?>" name="certificato_scadenza" value="<?= $cvValore('certificato_scadenza') ?>"></div>
  <div class="col-sm-6 form-text align-self-end">Facoltativo: scrivi la scadenza quando il socio lo porta. Vale anche per i corsi. Il documento va nell'archivio, collegato al socio.</div>
  <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="<?= $cvId('forza') ?>" name="forza_cf" value="1"<?= !empty($valori['forza_cf']) ? ' checked' : '' ?>>
    <label class="form-check-label small" for="<?= $cvId('forza') ?>">Accetta comunque il codice fiscale se non torna con nome, cognome, data di nascita o sesso, o se è provvisorio (11 cifre)</label></div></div>
  <?php endif; ?>
</div>
