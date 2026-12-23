<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/rimborso-modulo.php
 *  Descrizione ..: Nuova nota spese o correzione. Le spese si scrivono in
 *                  righe: quelle già inserite (con «togli») e tre vuote;
 *                  «Salva e aggiungi altre spese» ne dà altre. La voce del
 *                  rendiconto la sceglie solo l'admin.
 *  Versione .....: 0.24.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.11.0 2026-12-17  D.Candela  Prima stesura.
 *  0.12.0 2026-12-17  D.Candela  Spese senza scontrino: tipologia autocertificata.
 *  0.24.0 2026-12-23  D.Candela  Pulsanti di gestione anche al tesoriere (R-TES-1).
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$e = [Viste::class, 'esc'];
if (!Rimborsi::accessibile()) {
    throw new AuthEccezione('Le note spese le usa chi ha un socio collegato all\'utenza.');
}
$contabile = Permessi::isContabile();
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : null;
$nota = $id !== null ? Rimborsi::scheda($id) : null;
if ($id !== null && ($nota === null || !Rimborsi::puoVedere($nota))) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Nota spese non trovata. <a href="index.php?p=rimborsi" class="alert-link">Torna ai rimborsi</a></div>';
    return;
}
if ($nota !== null && !Rimborsi::puoModificare($nota)) {
    header('Location: index.php?p=rimborso&id=' . rawurlencode($id));
    exit;
}
$errore = '';
$v = ['id_socio' => (string) ($nota['id_socio'] ?? ($contabile ? '' : Rimborsi::mioSocio())), 'data' => $nota['data'] ?? date('Y-m-d'), 'descrizione' => $nota['descrizione'] ?? ''];
$campiRiga = ['data_spesa', 'descrizione', 'importo', 'documento', 'tipologia', 'voce', 'codice_articolo', 'pezzi'];
$autocert = Rimborsi::autocert();
$conAutocert = Rimborsi::autocertAmmesse($autocert);
$righe = array_map(static fn(array $r): array => ['data_spesa' => $r['data_spesa'], 'descrizione' => $r['descrizione'], 'importo' => Contabilita::euro($r['importo']),
    'documento' => (string) $r['documento'], 'tipologia' => (string) $r['tipologia'], 'voce' => $r['voce'], 'codice_articolo' => (string) $r['codice_articolo'], 'pezzi' => (string) $r['pezzi']], $nota['righe'] ?? []);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postate = array_values(array_filter((array) ($_POST['righe'] ?? []), 'is_array'));
    try {
        $nuova = Rimborsi::salva($id, $_POST, $postate);
        Auth::messaggio('successo', $id !== null ? 'Nota spese salvata.' : ($contabile ? 'Nota spese inserita: è già approvata, resta da rimborsare.' : 'Nota spese presentata: il tesoriere o un amministratore la approverà.'));
        header('Location: ' . (($_POST['dopo'] ?? '') === 'altro' ? 'index.php?p=rimborso-modulo&id=' . rawurlencode($nuova) . '#spese' : 'index.php?p=rimborso&id=' . rawurlencode($nuova)));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $v = array_merge($v, array_intersect_key(array_map(static fn($x) => is_string($x) ? $x : '', $_POST), $v));
        // Si ripresentano le righe scritte (senza quelle tolte o vuote), per non farle riscrivere.
        $righe = [];
        foreach ($postate as $r) {
            $r = array_map(static fn($x) => is_string($x) ? $x : '', $r + array_fill_keys($campiRiga, ''));
            if (empty($r['togli']) && trim($r['descrizione'] . $r['importo'] . $r['documento'] . $r['codice_articolo']) !== '') {
                $righe[] = array_intersect_key($r, array_flip($campiRiga));
            }
        }
    }
}

$soci = $contabile ? Db::righe('SELECT id_socio, label_socio, attivo FROM soci ORDER BY attivo DESC, label_socio') : [];
$articoli = Pianificazione::articoliSceglibili(array_values(array_filter(array_column($righe, 'codice_articolo'))));
$opzioniArticoli = static function (string $scelto) use ($articoli, $e): string {
    $h = '<option value="">— no —</option>';
    foreach ($articoli as $a) {
        $h .= '<option value="' . $e($a['codice_articolo']) . '"' . ($a['codice_articolo'] === $scelto ? ' selected' : '') . '>'
            . $e(trim((string) $a['label_articolo']) ?: $a['codice_articolo']) . ' · ' . $e($a['codice_articolo']) . '</option>';
    }
    return $h;
};
$opzioniVoci = static function (string $scelta) use ($e): string {
    $h = '';
    foreach (Contabilita::vociPerSezione('uscita') as $gruppo => $voci) {
        $h .= '<optgroup label="' . $e($gruppo) . '">';
        foreach ($voci as $k => $t) {
            $h .= '<option value="' . $k . '"' . ($k === $scelta ? ' selected' : '') . '>' . $e(Contabilita::nomeVoce($k)) . '</option>';
        }
        $h .= '</optgroup>';
    }
    return $h;
};
$tutte = [...$righe, ...array_fill(0, Rimborsi::RIGHE_VUOTE, ['data_spesa' => date('Y-m-d'), 'descrizione' => '', 'importo' => '', 'documento' => '', 'tipologia' => '', 'voce' => 'U-A1', 'codice_articolo' => '', 'pezzi' => ''])];
$azione = 'index.php?p=rimborso-modulo' . ($id !== null ? '&amp;id=' . $e(rawurlencode($id)) : '');
?>
<nav class="small mb-2"><a href="index.php?p=rimborsi">Rimborsi spese</a></nav>
<h1 class="h3 mb-3"><?= $id === null ? 'Nuova nota spese' : 'Modifica nota spese' ?></h1>
<?php if ($nota !== null && $nota['stato'] === 'respinta'): ?><div class="alert alert-warning">Respinta: <?= $e($nota['motivo_respinta']) ?><?= $contabile ? '' : '. Correggila e salvala per ripresentarla.' ?></div><?php endif; ?>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>

<form method="post" action="<?= $azione ?>" class="card card-body">
  <?= Auth::campoToken() ?>
  <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true" name="dopo" value="scheda">Salva</button>
  <div class="row g-3 mb-3">
    <?php if ($contabile): ?>
    <div class="col-md-4"><label class="form-label" for="id_socio">Socio che ha anticipato</label>
      <select class="form-select" id="id_socio" name="id_socio" required><option value="">Scegli…</option>
        <?php foreach ($soci as $s): ?><option value="<?= (int) $s['id_socio'] ?>"<?= (string) $s['id_socio'] === (string) $v['id_socio'] ? ' selected' : '' ?>><?= $e($s['label_socio']) ?><?= $s['attivo'] ? '' : ' (non attivo)' ?></option><?php endforeach; ?>
      </select></div>
    <?php endif; ?>
    <div class="col-md-3"><label class="form-label" for="data">Data della nota</label>
      <input class="form-control" type="date" id="data" name="data" required value="<?= $e($v['data']) ?>"></div>
    <div class="col-md-5"><label class="form-label" for="descrizione">Per che cosa</label>
      <input class="form-control" id="descrizione" name="descrizione" maxlength="255" value="<?= $e($v['descrizione']) ?>" placeholder="Es. Materiale per il corso di primo livello"></div>
  </div>

  <fieldset id="spese">
    <legend class="form-label fs-6">Spese</legend>
    <p class="form-text mt-0">Una riga per scontrino o fattura. Se la spesa è materiale che entra in magazzino, scegli l'articolo e i pezzi: al rimborso si registra il carico.
      Se l'articolo non esiste ancora, va creato prima nel Magazzino.</p>
    <?php if ($conAutocert): ?>
    <div class="alert alert-light border small py-2" data-gic="autocert-info"><i class="bi bi-pen" aria-hidden="true"></i> <b>Senza scontrino?</b> Per le tipologie ammesse dalla delibera
      (<?= $e($autocert['delibera']) ?>) puoi autocertificare la spesa: scegli la tipologia sotto lo scontrino. Limiti: € <?= Contabilita::euro($autocert['giorno']) ?> al giorno e € <?= Contabilita::euro($autocert['mese']) ?> al mese.
      Nella stampa della nota firmerai la dichiarazione.</div>
    <?php endif; ?>
    <div class="table-responsive">
    <table class="table table-sm align-middle mb-2" data-gic="righe-spese">
      <thead><tr><th style="width: 9rem">Data</th><th>Descrizione</th><th style="width: 7rem">Importo (€)</th><th style="width: 8rem">Scontrino</th>
        <?= $contabile ? '<th>Voce</th>' : '' ?><th>Articolo di magazzino</th><th style="width: 5rem">Pezzi</th><th class="text-center">Togli</th></tr></thead>
      <tbody>
      <?php foreach ($tutte as $i => $r): $esistente = $i < count($righe); ?>
        <tr<?= $esistente ? ' data-riga="' . $i . '"' : '' ?>>
          <td><input class="form-control form-control-sm" type="date" name="righe[<?= $i ?>][data_spesa]" value="<?= $e($r['data_spesa']) ?>" max="<?= date('Y-m-d') ?>" aria-label="Data della spesa"></td>
          <td><input class="form-control form-control-sm" name="righe[<?= $i ?>][descrizione]" maxlength="255" value="<?= $e($r['descrizione']) ?>" aria-label="Descrizione"></td>
          <td><input class="form-control form-control-sm text-end" name="righe[<?= $i ?>][importo]" inputmode="decimal" value="<?= $e($r['importo']) ?>" aria-label="Importo"></td>
          <td><input class="form-control form-control-sm" name="righe[<?= $i ?>][documento]" maxlength="100" value="<?= $e($r['documento']) ?>" aria-label="Scontrino o fattura">
            <?php if ($conAutocert || $r['tipologia'] !== ''): ?><select class="form-select form-select-sm mt-1" name="righe[<?= $i ?>][tipologia]" aria-label="Senza scontrino: tipologia autocertificata"><option value="">con scontrino</option>
              <?php foreach (array_unique([...$autocert['tipologie'], ...($r['tipologia'] !== '' ? [$r['tipologia']] : [])]) as $t): ?><option value="<?= $e($t) ?>"<?= $t === $r['tipologia'] ? ' selected' : '' ?>>senza: <?= $e($t) ?></option><?php endforeach; ?></select><?php endif; ?></td>
          <?php if ($contabile): ?><td><select class="form-select form-select-sm" name="righe[<?= $i ?>][voce]" aria-label="Voce del rendiconto"><?= $opzioniVoci($r['voce'] ?: 'U-A1') ?></select></td><?php endif; ?>
          <td><select class="form-select form-select-sm" name="righe[<?= $i ?>][codice_articolo]" aria-label="Articolo di magazzino"><?= $opzioniArticoli($r['codice_articolo']) ?></select></td>
          <td><input class="form-control form-control-sm" type="number" min="1" step="1" name="righe[<?= $i ?>][pezzi]" value="<?= $e($r['pezzi']) ?>" aria-label="Pezzi"></td>
          <td class="text-center"><?php if ($esistente): ?><input class="form-check-input" type="checkbox" name="righe[<?= $i ?>][togli]" value="1" aria-label="Togli la spesa"><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <button class="btn btn-outline-secondary btn-sm" type="submit" name="dopo" value="altro"><i class="bi bi-plus-lg" aria-hidden="true"></i> Salva e aggiungi altre spese</button>
  </fieldset>
  <div class="d-flex gap-2 mt-3">
    <button class="btn btn-primary" type="submit" name="dopo" value="scheda"><?= $id === null && !$contabile ? 'Presenta la nota' : 'Salva' ?></button>
    <a class="btn btn-link" href="<?= $id !== null ? 'index.php?p=rimborso&amp;id=' . $e(rawurlencode($id)) : 'index.php?p=rimborsi' ?>">Annulla</a>
  </div>
</form>
