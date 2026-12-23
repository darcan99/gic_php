<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/articolo-modulo.php
 *  Descrizione ..: Nuovo articolo o modifica (permesso «articoli»).
 *
 *                  I campi propri di una tipologia (lunghezza, ancoraggio,
 *                  moschettone) si mostrano solo per quella: lo fa
 *                  assets/js/articolo.js, che propone anche il codice
 *                  automatico mentre si scrive. Senza JavaScript il modulo
 *                  funziona lo stesso: si vedono tutti i campi, e un codice
 *                  lasciato vuoto lo calcola il server con la stessa regola.
 *  Versione .....: 0.31.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.11.0 2026-12-17  D.Candela  Anno di acquisto; per l'admin, la spesa d'acquisto.
 *  0.24.0 2026-12-23  D.Candela  Spesa d'acquisto anche al tesoriere.
 *  0.31.0 2026-12-23  D.Candela  Pezzi e data del primo carico nello stesso modulo.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigi('articoli');
$codice = is_string($_GET['codice'] ?? null) && $_GET['codice'] !== '' ? $_GET['codice'] : null;
$campi = ['codice_tipologia' => '', 'marca' => '', 'modello' => '', 'anno_fabbricazione' => '', 'anno_acquisto' => '', 'id_movimento_acquisto' => '', 'lunghezza_corda' => '',
          'tipo_ancoraggio' => '', 'forma_moschettone' => '', 'sicura_moschettone' => '', 'note' => '', 'codice_articolo' => ''];
// I pezzi che entrano subito in magazzino: solo per un articolo nuovo, e per chi registra i carichi.
$conPezzi = $codice === null && Permessi::ha('carico_scarico');
if ($conPezzi) {
    $campi += ['pezzi' => '', 'data_carico' => date('Y-m-d')];
}
$errore = '';

if ($codice !== null) {
    $a = Magazzino::articolo($codice);
    if ($a === null) {
        http_response_code(404);
        echo '<div class="alert alert-warning">Articolo non trovato. <a href="index.php?p=magazzino" class="alert-link">Torna al magazzino</a></div>';
        return;
    }
    foreach ($campi as $k => $v) {
        $campi[$k] = $a[$k] === null ? '' : (string) $a[$k];
    }
    // DECIMAL(8,2) torna «60.00»: nel modulo serve l'intero.
    if ($campi['lunghezza_corda'] !== '') {
        $campi['lunghezza_corda'] = (string) (int) $campi['lunghezza_corda'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($campi) as $k) {
        if ($k !== 'codice_articolo' || $codice === null) {
            $campi[$k] = is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
        }
    }
    try {
        if ($codice === null) {
            ['codice' => $nuovo, 'pezzi' => $n] = Magazzino::creaConPezzi($campi);
            Auth::messaggio('successo', "Articolo $nuovo creato" . ($n > 0 ? ', con ' . ($n === 1 ? '1 pezzo' : "$n pezzi") . ' in magazzino.' : '.'));
        } else {
            Magazzino::modificaArticolo($codice, $campi);
            $nuovo = $codice;
            Auth::messaggio('successo', 'Articolo salvato.');
        }
        header('Location: index.php?p=articolo&codice=' . rawurlencode($nuovo));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$tipologie = Tipologie::elenco();
$marche = Magazzino::marche();
$v = static fn(string $k): string => Testo::esc($campi[$k]);
$azione = 'index.php?p=articolo-modulo' . ($codice !== null ? '&codice=' . rawurlencode($codice) : '');
?>
<script src="assets/js/articolo.js?v=<?= Testo::esc(GIC_VERSIONE) ?>" defer></script>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=magazzino">Magazzino</a>
  <?php if ($codice !== null): ?> › <a href="index.php?p=articolo&amp;codice=<?= Testo::esc(rawurlencode($codice)) ?>"><?= Testo::esc($codice) ?></a><?php endif; ?></nav>
<h1 class="h3 mb-3"><?= $codice === null ? 'Nuovo articolo' : 'Modifica articolo' ?></h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert"><?= Testo::esc($errore) ?></div>
<?php endif; ?>

<form method="post" action="<?= Testo::esc($azione) ?>" class="card card-body" style="max-width: 40rem" data-gic="modulo-articolo">
  <?= Auth::campoToken() ?>
  <div class="row g-3">
    <div class="col-12"><label class="form-label" for="tipologia">Tipologia <span class="text-danger">*</span></label>
      <select class="form-select" id="tipologia" name="codice_tipologia" required>
        <option value="">Seleziona tipologia…</option>
        <?php foreach ($tipologie as $t): ?>
        <option value="<?= Testo::esc($t['codice_tipologia']) ?>"<?= $t['codice_tipologia'] === $campi['codice_tipologia'] ? ' selected' : '' ?>><?= Testo::esc($t['tipologia']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="col-sm-6"><label class="form-label" for="marca">Marca</label>
      <input class="form-control" id="marca" name="marca" list="marche" maxlength="100" placeholder="Es. Petzl" value="<?= $v('marca') ?>">
      <datalist id="marche"><?php foreach ($marche as $m): ?><option value="<?= Testo::esc($m) ?>"><?php endforeach; ?></datalist></div>
    <div class="col-sm-6"><label class="form-label" for="modello">Modello</label>
      <input class="form-control" id="modello" name="modello" maxlength="100" placeholder="Es. Grigri" value="<?= $v('modello') ?>"></div>
    <div class="col-sm-6"><label class="form-label" for="anno">Anno di fabbricazione <span class="text-danger">*</span></label>
      <input class="form-control" id="anno" name="anno_fabbricazione" inputmode="numeric" required placeholder="Es. 2024" value="<?= $v('anno_fabbricazione') ?>"></div>
    <div class="col-sm-6"><label class="form-label" for="anno_acquisto">Anno di acquisto</label>
      <input class="form-control" id="anno_acquisto" name="anno_acquisto" inputmode="numeric" placeholder="Es. 2025" value="<?= $v('anno_acquisto') ?>">
      <div class="form-text">Per le verifiche periodiche: si compila da sé quando l'articolo arriva da un rimborso spese.</div></div>
    <?php if (Permessi::isContabile()): ?>
    <div class="col-sm-6"><label class="form-label" for="spesa">Spesa d'acquisto</label>
      <select class="form-select" id="spesa" name="id_movimento_acquisto"><option value="">— nessuna —</option>
        <?php foreach (Magazzino::speseSceglibili($campi['id_movimento_acquisto'] ?: null) as $s): ?><option value="<?= Testo::esc($s['id_movimento']) ?>"<?= $s['id_movimento'] === $campi['id_movimento_acquisto'] ? ' selected' : '' ?>><?= Viste::data($s['data']) ?> · € <?= Contabilita::euro($s['importo']) ?> · <?= Testo::esc(mb_strimwidth((string) ($s['descrizione'] ?: $s['controparte']), 0, 60, '…')) ?></option><?php endforeach; ?>
      </select><div class="form-text">L'uscita della prima nota che l'ha pagato, se c'è.</div></div>
    <?php endif; ?>

    <div class="col-sm-6" data-gruppo="CRD CDN FTT">
      <label class="form-label" for="lunghezza">Lunghezza <span class="text-danger">*</span> <span class="small text-body-secondary">(corde, cordini, fettucce)</span></label>
      <input class="form-control" id="lunghezza" name="lunghezza_corda" inputmode="numeric" placeholder="Es. 60" value="<?= $v('lunghezza_corda') ?>"></div>

    <div class="col-sm-6" data-gruppo="NCR">
      <label class="form-label" for="ancoraggio">Tipo di ancoraggio <span class="text-danger">*</span> <span class="small text-body-secondary">(ancoraggi)</span></label>
      <select class="form-select" id="ancoraggio" name="tipo_ancoraggio"><option value="">—</option>
        <?php foreach (Magazzino::ANCORAGGI as $x): ?><option<?= $x === $campi['tipo_ancoraggio'] ? ' selected' : '' ?>><?= $x ?></option><?php endforeach; ?>
      </select></div>

    <div class="col-12" data-gruppo="MSC">
      <div class="row g-3">
        <div class="col-sm-6"><label class="form-label" for="forma">Forma del moschettone <span class="text-danger">*</span></label>
          <select class="form-select" id="forma" name="forma_moschettone"><option value="">—</option>
            <?php foreach (Magazzino::FORME as $x): ?><option<?= strcasecmp($x, $campi['forma_moschettone']) === 0 ? ' selected' : '' ?>><?= $x ?></option><?php endforeach; ?>
          </select></div>
        <div class="col-sm-6"><span class="form-label d-block">Moschettone con sicura <span class="text-danger">*</span></span>
          <div class="btn-group" role="group" aria-label="Sicura">
            <input type="radio" class="btn-check" name="sicura_moschettone" id="sicura-si" value="1"<?= $campi['sicura_moschettone'] === '1' ? ' checked' : '' ?>>
            <label class="btn btn-outline-secondary" for="sicura-si">Sì</label>
            <input type="radio" class="btn-check" name="sicura_moschettone" id="sicura-no" value="0"<?= $campi['sicura_moschettone'] === '0' ? ' checked' : '' ?>>
            <label class="btn btn-outline-secondary" for="sicura-no">No</label>
          </div></div>
      </div>
    </div>

    <?php if ($conPezzi): ?>
    <div class="col-sm-6"><label class="form-label" for="pezzi">Pezzi da caricare in magazzino</label>
      <input class="form-control" id="pezzi" name="pezzi" inputmode="numeric" placeholder="Es. 10" value="<?= $v('pezzi') ?>">
      <div class="form-text">Vuoto se li carichi dopo, o se arrivano da un rimborso spese: in quel caso si caricano da soli.</div></div>
    <div class="col-sm-6"><label class="form-label" for="data_carico">Data del carico</label>
      <input class="form-control" type="date" id="data_carico" name="data_carico" value="<?= $v('data_carico') ?>"></div>
    <?php endif; ?>

    <div class="col-12"><label class="form-label" for="note">Note</label>
      <textarea class="form-control" id="note" name="note" rows="2" placeholder="Note aggiuntive…"><?= $v('note') ?></textarea></div>

    <div class="col-12"><label class="form-label" for="codice">Codice articolo</label>
      <?php if ($codice === null): ?>
      <input class="form-control font-monospace" id="codice" name="codice_articolo" maxlength="50" placeholder="Generato automaticamente" value="<?= $v('codice_articolo') ?>">
      <div class="form-text">Lascialo vuoto per il codice automatico: tipologia + dettaglio + anno (per esempio una corda statica da 60 del 2024 → CRDSTT0602024).</div>
      <?php else: ?>
      <input class="form-control font-monospace" id="codice" value="<?= $v('codice_articolo') ?>" disabled>
      <div class="form-text">Il codice non si cambia: è il riferimento di tutti i movimenti.</div>
      <?php endif; ?>
    </div>
  </div>
  <div class="d-flex gap-2 mt-4">
    <button class="btn btn-primary" type="submit"><?= $codice === null ? 'Crea articolo' : 'Salva modifiche' ?></button>
    <a class="btn btn-link" href="<?= $codice === null ? 'index.php?p=magazzino' : 'index.php?p=articolo&amp;codice=' . Testo::esc(rawurlencode($codice)) ?>">Annulla</a>
  </div>
</form>
