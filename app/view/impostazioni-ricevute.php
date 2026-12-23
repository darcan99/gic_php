<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/view/impostazioni-ricevute.php
 *  Descrizione ..: Il modulo con i dati dell'associazione e il regime del
 *                  bollo per le ricevute. Lo usano Configurazione (admin) e
 *                  Contabilità → Impostazioni (anche il tesoriere).
 *                  Vuole $ci (valori), $e (escape), $ciAzione (pagina).
 *  Versione .....: 0.24.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.24.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;
?>
  <form method="post" action="index.php?p=<?= $ciAzione ?>" data-gic="contabilita">
    <?= Auth::campoToken() ?>
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label" for="denominazione">Denominazione</label>
        <input class="form-control" id="denominazione" name="denominazione" maxlength="200" value="<?= $e($ci['denominazione']) ?>" placeholder="<?= $e($gruppo['nome_gruppo'] ?? '') ?>">
        <div class="form-text">Vuota: si usa il nome del gruppo.</div></div>
      <div class="col-md-3"><label class="form-label" for="cf_ente">Codice fiscale</label>
        <input class="form-control text-uppercase" id="cf_ente" name="codice_fiscale" maxlength="16" value="<?= $e($ci['codice_fiscale']) ?>"></div>
      <div class="col-md-3"><label class="form-label" for="firmatario">Firma sulle ricevute</label>
        <input class="form-control" id="firmatario" name="firmatario" maxlength="150" value="<?= $e($ci['firmatario']) ?>"></div>
      <div class="col-md-6"><label class="form-label" for="sede">Sede</label>
        <input class="form-control" id="sede" name="sede" maxlength="255" value="<?= $e($ci['sede']) ?>"></div>
      <div class="col-md-6"><label class="form-label" for="iscrizione_runts">Iscrizione al RUNTS</label>
        <input class="form-control" id="iscrizione_runts" name="iscrizione_runts" maxlength="100" value="<?= $e($ci['iscrizione_runts']) ?>" placeholder="Es. Iscritta al RUNTS, rep. n. …"></div>
    </div>
    <fieldset class="mt-3"><legend class="form-label fs-6">Imposta di bollo sulle ricevute</legend>
      <div class="form-check"><input class="form-check-input" type="radio" name="regime_bollo" id="bollo-esente" value="esente"<?= $ci['regime_bollo'] === 'esente' ? ' checked' : '' ?>>
        <label class="form-check-label" for="bollo-esente">APS iscritta al RUNTS: esente (art. 82, comma 5, D.Lgs. 117/2017)</label></div>
      <div class="form-check"><input class="form-check-input" type="radio" name="regime_bollo" id="bollo-dovuto" value="dovuto"<?= $ci['regime_bollo'] === 'dovuto' ? ' checked' : '' ?>>
        <label class="form-check-label" for="bollo-dovuto">Bollo dovuto sopra la soglia</label></div>
    </fieldset>
    <div class="row g-3 mt-0">
      <div class="col-12"><label class="form-label" for="dicitura_esenzione">Dicitura dell'esenzione</label>
        <input class="form-control" id="dicitura_esenzione" name="dicitura_esenzione" maxlength="255" value="<?= $e($ci['dicitura_esenzione']) ?>"></div>
      <div class="col-md-3"><label class="form-label" for="soglia_bollo">Soglia (€)</label>
        <input class="form-control text-end" id="soglia_bollo" name="soglia_bollo" inputmode="decimal" value="<?= $e(is_string($ci['soglia_bollo']) && str_contains($ci['soglia_bollo'], ',') ? $ci['soglia_bollo'] : Contabilita::euro($ci['soglia_bollo'])) ?>">
        <div class="form-text">Il bollo è dovuto sopra questo importo.</div></div>
      <div class="col-md-3"><label class="form-label" for="importo_bollo">Bollo (€)</label>
        <input class="form-control text-end" id="importo_bollo" name="importo_bollo" inputmode="decimal" value="<?= $e(is_string($ci['importo_bollo']) && str_contains($ci['importo_bollo'], ',') ? $ci['importo_bollo'] : Contabilita::euro($ci['importo_bollo'])) ?>"></div>
      <div class="col-md-6"><label class="form-label" for="bollo_virtuale">Bollo virtuale: estremi dell'autorizzazione</label>
        <input class="form-control" id="bollo_virtuale" name="bollo_virtuale" maxlength="255" value="<?= $e($ci['bollo_virtuale']) ?>">
        <div class="form-text">Vuoto: sulla ricevuta si indica la marca da applicare.</div></div>
      <div class="col-12"><label class="form-label" for="testo_liberalita">Testo per le erogazioni liberali</label>
        <textarea class="form-control" id="testo_liberalita" name="testo_liberalita" rows="2"><?= $e($ci['testo_liberalita']) ?></textarea>
        <div class="form-text">Si stampa sulle ricevute delle erogazioni liberali. Fallo verificare da chi segue i conti dell'associazione.</div></div>
    </div>
    <button class="btn btn-primary mt-3" type="submit" name="azione" value="contabilita">Salva</button>
  </form>
