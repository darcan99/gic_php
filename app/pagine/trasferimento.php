<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/trasferimento.php
 *  Descrizione ..: Consegna di materiale, anche più articoli (?tipo=attivita|progetto
 *                  &dest=ID) o modifica ed eliminazione di uno esistente
 *                  (?tipo=…&id=…). Permesso «movimentazione».
 *
 *                  Come nell'originale, dopo la creazione si apre subito il
 *                  modulo della prima consegna.
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.26.0 2026-12-23  D.Candela  Consegna di più articoli insieme (R-MOV-4); ?trasf=ID aggiunge a un trasferimento.
 *  0.28.0 2026-12-23  D.Candela  La consegna parte dal materiale previsto dalla pianificazione.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigi('movimentazione');
$tipo = ($_GET['tipo'] ?? '') === 'progetto' ? 'progetto' : 'attivita';
$id = is_string($_GET['id'] ?? null) && $_GET['id'] !== '' ? $_GET['id'] : null;
// ?trasf=ID: altri articoli per un trasferimento che c'è già, senza richiedere il socio.
$aggiungi = $id === null && is_string($_GET['trasf'] ?? null) ? $_GET['trasf'] : null;
$t = $id !== null || $aggiungi !== null ? Movimentazione::trasferimento($tipo, (string) ($id ?? $aggiungi)) : null;
$dest = $t !== null ? (string) $t['id_padre'] : (is_string($_GET['dest'] ?? null) ? $_GET['dest'] : '');
$scheda = $tipo === 'attivita' ? Attivita::scheda($dest) : Progetti::scheda($dest);
if ((($id !== null || $aggiungi !== null) && $t === null) || $scheda === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Trasferimento o destinazione non trovati.</div>';
    return;
}
$ritorno = Viste::urlDestinazione($tipo, $dest);
if ($t !== null) {
    $socio = (string) $t['id_socio'];
    $magazziniere = (string) $t['id_magazziniere'];
} else {
    // Se finora ha prelevato un socio solo, o ha consegnato un magazziniere solo, si propongono loro.
    $finora = Movimentazione::trasferimenti($tipo, $dest);
    $unico = static function (string $campo) use ($finora): string {
        $v = array_values(array_unique(array_filter(array_column($finora, $campo))));
        return count($v) === 1 ? (string) $v[0] : '';
    };
    $socio = $unico('id_socio');
    $magazziniere = (string) (Movimentazione::mioMagazziniere() ?? $unico('id_magazziniere'));
}
// R-MOV-6: si parte da quello che la pianificazione diceva di portare.
$previsto = $id === null && $aggiungi === null ? Movimentazione::previsto($tipo, $dest) : [];
$pezzi = [];
$mancano = [];
foreach ($previsto as $p) {
    $disp = $p['rottamato'] ? 0 : max(0, (int) $p['disponibilita']);
    if ($disp > 0) {
        $pezzi[(string) $p['codice_articolo']] = (string) min($disp, (int) $p['quantita']);
    }
    if ($disp < (int) $p['quantita']) {
        $mancano[] = ($p['label_articolo'] ?: $p['codice_articolo']) . ": ne servono {$p['quantita']}, disponibili $disp";
    }
}
$data = date('Y-m-d');
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (($_POST['azione'] ?? '') === 'elimina' && $id !== null) {
            Movimentazione::eliminaTrasferimento($tipo, $id);
            Auth::messaggio('successo', 'Trasferimento eliminato.', 'materiale');
            header('Location: ' . $ritorno);
            exit;
        }
        if (($_POST['azione'] ?? '') === 'scarta-previsto') {
            Movimentazione::scartaPrevisto($tipo, $dest);
            Auth::messaggio('successo', 'Elenco del materiale previsto tolto.', 'materiale');
            header('Location: ' . $ritorno);
            exit;
        }
        if ($aggiungi === null) {
            $socio = is_string($_POST['id_socio'] ?? null) ? $_POST['id_socio'] : '';
            $magazziniere = is_string($_POST['id_magazziniere'] ?? null) ? $_POST['id_magazziniere'] : '';
        }
        if ($id === null) {
            $pezzi = Movimentazione::scelti(is_array($_POST['pezzi'] ?? null) ? $_POST['pezzi'] : []);
            $data = is_string($_POST['data'] ?? null) ? $_POST['data'] : '';
            if (($_POST['completo'] ?? '') !== '1') {
                // PHP taglia i moduli oltre max_input_vars senza dirlo: l'ultimo campo fa da testimone.
                throw new RegolaEccezione('Il modulo è arrivato incompleto: niente è stato registrato. Riprova con meno articoli.');
            }
            $n = Movimentazione::consegnaMolti($tipo, $dest, $aggiungi, (int) $socio, ctype_digit($magazziniere) ? (int) $magazziniere : null, $pezzi, $data);
            Auth::messaggio('successo', $n === 1 ? 'Consegna registrata.' : "Consegna registrata: $n articoli.", 'materiale');
            foreach (array_keys($pezzi) as $cod) {
                Magazzino::avvisaSeScaduto((string) $cod);
            }
            header('Location: ' . $ritorno);
            exit;
        }
        Movimentazione::salvaTrasferimento($tipo, $dest, $id, (int) $socio, ctype_digit($magazziniere) ? (int) $magazziniere : null);
        Auth::messaggio('successo', 'Trasferimento salvato.', 'materiale');
        header('Location: ' . $ritorno);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$soci = Partecipanti::sociDaProporre($socio !== '' ? [(int) $socio] : []);
$magazzinieri = Movimentazione::magazzinieriDaProporre($magazziniere !== '' ? (int) $magazziniere : null);
$e = [Viste::class, 'esc'];
$nomeDest = $tipo === 'attivita' ? $scheda['label_attivita'] : $scheda['descrizione_progetto'];
$azione = 'index.php?p=trasferimento&amp;tipo=' . $tipo . ($id !== null ? '&amp;id=' . $e(rawurlencode($id)) : ($aggiungi !== null ? '&amp;trasf=' . $e(rawurlencode($aggiungi)) : '&amp;dest=' . $e(rawurlencode($dest))));
// Gli articoli da consegnare: quelli disponibili, più quelli già scritti in un invio respinto.
$articoli = $id !== null ? [] : array_filter(Magazzino::articoli(['ordine' => 'label_articolo']),
    static fn(array $a): bool => !$a['rottamato'] && ((int) $a['disponibilita'] > 0 || isset($pezzi[$a['codice_articolo']])));
?>
<nav aria-label="Percorso" class="small mb-2"><a href="<?= $e($ritorno) ?>"><?= $e($nomeDest) ?></a></nav>
<h1 class="h3 mb-3"><?= $id === null ? 'Consegna materiale' : 'Modifica trasferimento' ?></h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<?php if ($previsto !== []): ?>
<div class="alert alert-info" style="max-width: 56rem" data-gic="previsto">I pezzi sono già compilati con il materiale previsto dalla pianificazione: correggili se serve.
  <?php if ($mancano !== []): ?><div class="mt-1"><strong>Non basta:</strong> <?= $e(implode('; ', $mancano)) ?>.</div><?php endif; ?></div>
<?php endif; ?>
<form method="post" action="<?= $azione ?>" class="card card-body mb-3" style="max-width: <?= $id === null ? '56rem' : '36rem' ?>"<?= $id === null ? ' data-gic="consegna-molti"' : '' ?>>
  <?= Auth::campoToken() ?>
  <?php if ($aggiungi !== null): ?>
  <p>Socio che preleva: <strong><?= $e($t['socio'] ?? '—') ?></strong></p>
  <?php else: ?>
  <label class="form-label" for="id_socio">Socio che preleva</label>
  <select class="form-select mb-3" id="id_socio" name="id_socio" required>
    <option value="">Scegli il socio…</option>
    <?php foreach ($soci as $s): ?>
    <option value="<?= $s['id_socio'] ?>"<?= (string) $s['id_socio'] === $socio ? ' selected' : '' ?>><?= $e($s['label_socio']) ?></option>
    <?php endforeach; ?>
  </select>
  <label class="form-label" for="id_magazziniere">Magazziniere</label>
  <select class="form-select mb-3" id="id_magazziniere" name="id_magazziniere">
    <option value="">—</option>
    <?php foreach ($magazzinieri as $m): ?>
    <option value="<?= $m['id_magazziniere'] ?>"<?= (string) $m['id_magazziniere'] === $magazziniere ? ' selected' : '' ?>><?= $e($m['label']) ?></option>
    <?php endforeach; ?>
  </select>
  <?php endif; ?>
  <?php if ($id === null): ?>
  <label class="form-label" for="data">Data</label>
  <input class="form-control mb-3" style="max-width: 12rem" type="date" id="data" name="data" required value="<?= $e($data) ?>">
  <?php if ($articoli === []): ?>
  <div class="alert alert-info">Nessun articolo disponibile in magazzino.</div>
  <?php else: ?>
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-2">
    <div><h2 class="h6 mb-0">Articoli</h2><span class="small text-body-secondary">Scrivi i pezzi accanto a quelli che consegni; gli altri lasciali vuoti.</span></div>
    <input class="form-control form-control-sm" style="max-width: 16rem" type="search" data-gic="cerca-articoli" placeholder="Cerca un articolo…" aria-label="Cerca un articolo" hidden>
  </div>
  <div class="table-responsive border rounded mb-3" style="max-height: 26rem; overflow-y: auto">
  <table class="table table-sm align-middle mb-0">
    <thead class="sticky-top bg-body"><tr><th>Articolo</th><th class="text-center">Disponibili</th><th style="width: 7rem">Pezzi</th></tr></thead>
    <tbody>
    <?php foreach ($articoli as $a): $cod = (string) $a['codice_articolo']; $disp = max(0, (int) $a['disponibilita']); ?>
      <tr data-articolo="<?= $e($cod) ?>">
        <td><?= $e($a['label_articolo']) ?><?= Magazzino::segnoScadenza($a) ?> <span class="small text-body-secondary font-monospace"><?= $e($cod) ?></span></td>
        <td class="text-center"><?= $disp ?></td>
        <td><input class="form-control form-control-sm" type="number" min="0" max="<?= $disp ?>" name="pezzi[<?= $e($cod) ?>]" aria-label="Pezzi di <?= $e($a['label_articolo']) ?>" value="<?= $e($pezzi[$cod] ?? '') ?>"></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
  <input type="hidden" name="completo" value="1">
  <script src="assets/js/consegna.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
  <?php endif; ?>
  <div class="d-flex align-items-center gap-2">
    <button class="btn btn-primary" type="submit"><?= $id === null ? 'Consegna' : 'Salva' ?></button>
    <a class="btn btn-link" href="<?= $e($ritorno) ?>">Annulla</a>
    <?php if ($id === null): ?><span class="small text-body-secondary ms-auto" data-gic="scelti" aria-live="polite"></span><?php endif; ?>
  </div>
</form>

<?php if ($id !== null): ?>
<details>
  <summary class="btn btn-outline-danger btn-sm">Elimina il trasferimento</summary>
  <form method="post" action="<?= $azione ?>" class="card card-body mt-2" style="max-width: 30rem">
    <?= Auth::campoToken() ?>
    <input type="hidden" name="azione" value="elimina">
    <p class="small mb-2">Si eliminano anche tutti i suoi movimenti. Non si può se, togliendoli, le riconsegne di altri trasferimenti superassero le consegne.</p>
    <button class="btn btn-danger btn-sm" type="submit">Elimina definitivamente</button>
  </form>
</details>
<?php endif; ?>
