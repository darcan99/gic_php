<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/riga-materiale.php
 *  Descrizione ..: Una riga di movimentazione: consegna o riconsegna.
 *                  ?tipo=…&trasf=ID nuova consegna; con &riconsegna=1
 *                  (e &articolo=CODICE) nuova riconsegna; ?tipo=…&id=ID
 *                  modifica o elimina una riga. Permesso «movimentazione».
 *
 *                  Per la consegna si propongono gli articoli non rottamati
 *                  con la loro disponibilità; per la riconsegna solo quelli
 *                  che il socio ha ancora in giro (R-MOV-1/2, controllate
 *                  comunque nel server).
 *  Versione .....: 0.25.1
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.25.1 2026-12-23  D.Candela  Gli articoli scaduti si riconoscono nell'elenco, e dopo la consegna un avviso.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigi('movimentazione');
$tipo = ($_GET['tipo'] ?? '') === 'progetto' ? 'progetto' : 'attivita';
$idRiga = is_string($_GET['id'] ?? null) && $_GET['id'] !== '' ? $_GET['id'] : null;
$riga = $idRiga !== null ? Movimentazione::riga($tipo, $idRiga) : null;
$idTrasf = $riga !== null ? (string) $riga['id_trasferimento'] : (is_string($_GET['trasf'] ?? null) ? $_GET['trasf'] : '');
$t = Movimentazione::trasferimento($tipo, $idTrasf);
if (($idRiga !== null && $riga === null) || $t === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Movimento o trasferimento non trovati (forse già eliminati).</div>';
    return;
}
$dest = (string) $t['id_padre'];
$ritorno = Viste::urlDestinazione($tipo, $dest);
$riconsegna = $riga !== null ? $riga['ingresso_uscita'] === 'Riconsegna' : ($_GET['riconsegna'] ?? '') === '1';
$v = [
    'codice_articolo' => $riga !== null ? (string) $riga['codice_articolo'] : (is_string($_GET['articolo'] ?? null) ? $_GET['articolo'] : ''),
    'pezzi'           => $riga !== null ? (string) ($riconsegna ? $riga['pezzi_restituiti'] : $riga['pezzi_consegnati']) : '',
    'data'            => $riga !== null ? (string) $riga['data'] : date('Y-m-d'),
    'id_magazziniere' => (string) ($riconsegna ? ($t['id_magazziniere'] ?? Movimentazione::mioMagazziniere() ?? '') : ''),
];
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (($_POST['azione'] ?? '') === 'elimina' && $idRiga !== null) {
            Movimentazione::eliminaRiga($tipo, $idRiga);
            Auth::messaggio('successo', 'Movimento eliminato.');
        } else {
            foreach (array_keys($v) as $k) {
                $v[$k] = is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
            }
            if ($riconsegna) {
                Movimentazione::salvaRiconsegna($tipo, $idTrasf, $idRiga, $v['codice_articolo'], $v['pezzi'], $v['data'],
                    ctype_digit($v['id_magazziniere']) ? (int) $v['id_magazziniere'] : null);
            } else {
                Movimentazione::salvaConsegna($tipo, $idTrasf, $idRiga, $v['codice_articolo'], $v['pezzi'], $v['data']);
            }
            Auth::messaggio('successo', ($riconsegna ? 'Riconsegna' : 'Consegna') . ($idRiga === null ? ' registrata.' : ' salvata.'));
            if (!$riconsegna && ($riga === null || $riga['codice_articolo'] !== $v['codice_articolo'])) {
                $art = Magazzino::articolo($v['codice_articolo']);
                if (($art['stato_scadenza'] ?? null) === 'scaduto') {
                    Auth::messaggio('avviso', "Attenzione: «{$art['label_articolo']}» è scaduto (fine {$art['anno_scadenza']}). Va usato solo dove non serve alla sicurezza delle persone.");
                    $ritorno = strstr($ritorno, '#', true) ?: $ritorno; // dall'alto: scorrendo a «Materiale» l'avviso non si vedrebbe
                }
            }
        }
        header('Location: ' . $ritorno);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

if ($riconsegna) {
    $giro = Movimentazione::inGiroSocio($tipo, $dest, (int) $t['id_socio'], $idRiga);
    $articoli = [];
    foreach ($giro as $cod => $n) {
        $a = Magazzino::articolo((string) $cod);
        $articoli[] = ['codice_articolo' => (string) $cod, 'label' => ($a['label_articolo'] ?? $cod) . ' · ' . $cod . " (in giro: $n)"];
    }
} else {
    $articoli = [];
    foreach (Magazzino::articoli(['ordine' => 'label_articolo']) as $a) {
        $stesso = $riga !== null && $a['codice_articolo'] === $riga['codice_articolo'];
        if ($a['rottamato'] && !$stesso) {
            continue;
        }
        $disp = (int) $a['disponibilita'] + ($stesso ? (int) $riga['numero_per_in_giro'] : 0);
        $articoli[] = ['codice_articolo' => $a['codice_articolo'], 'label' => $a['label_articolo'] . ' · ' . $a['codice_articolo'] . " (disponibili: $disp)"
            . (($a['stato_scadenza'] ?? null) === 'scaduto' ? ' · SCADUTO (fine ' . (int) $a['anno_scadenza'] . ')' : '')];
    }
}
$e = [Viste::class, 'esc'];
$azione = 'index.php?p=riga-materiale&amp;tipo=' . $tipo . ($idRiga !== null ? '&amp;id=' . $e(rawurlencode($idRiga))
    : '&amp;trasf=' . $e(rawurlencode($idTrasf)) . ($riconsegna ? '&amp;riconsegna=1' : ''));
?>
<nav aria-label="Percorso" class="small mb-2"><a href="<?= $e($ritorno) ?>">Torna al materiale</a></nav>
<h1 class="h3 mb-1"><?= ($idRiga === null ? 'Registra ' : 'Modifica ') . ($riconsegna ? 'riconsegna' : 'consegna') ?></h1>
<p class="text-body-secondary mb-3">Socio che preleva: <strong><?= $e($t['socio'] ?? '—') ?></strong></p>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<?php if ($articoli === []): ?>
<div class="alert alert-info"><?= $riconsegna ? 'Questo socio non ha materiale in giro da riconsegnare.' : 'Non ci sono articoli da consegnare.' ?>
  <a class="alert-link" href="<?= $e($ritorno) ?>">Torna indietro</a></div>
<?php else: ?>
<form method="post" action="<?= $azione ?>" class="card card-body mb-3" style="max-width: 40rem">
  <?= Auth::campoToken() ?>
  <label class="form-label" for="codice_articolo">Articolo</label>
  <select class="form-select mb-3" id="codice_articolo" name="codice_articolo" required>
    <option value="">Seleziona un articolo…</option>
    <?php foreach ($articoli as $a): ?>
    <option value="<?= $e($a['codice_articolo']) ?>"<?= $a['codice_articolo'] === $v['codice_articolo'] ? ' selected' : '' ?>><?= $e($a['label']) ?></option>
    <?php endforeach; ?>
  </select>
  <div class="row g-3 mb-3">
    <div class="col-6"><label class="form-label" for="pezzi">Pezzi</label>
      <input class="form-control" id="pezzi" name="pezzi" inputmode="numeric" required value="<?= $e($v['pezzi']) ?>"></div>
    <div class="col-6"><label class="form-label" for="data">Data</label>
      <input class="form-control" type="date" id="data" name="data" required value="<?= $e($v['data']) ?>"></div>
  </div>
  <?php if ($riconsegna): ?>
  <label class="form-label" for="id_magazziniere">Magazziniere che riceve</label>
  <select class="form-select mb-3" id="id_magazziniere" name="id_magazziniere">
    <option value="">—</option>
    <?php foreach (Movimentazione::magazzinieriDaProporre(ctype_digit($v['id_magazziniere']) ? (int) $v['id_magazziniere'] : null) as $m): ?>
    <option value="<?= $m['id_magazziniere'] ?>"<?= (string) $m['id_magazziniere'] === $v['id_magazziniere'] ? ' selected' : '' ?>><?= $e($m['label']) ?></option>
    <?php endforeach; ?>
  </select>
  <?php endif; ?>
  <div class="d-flex gap-2">
    <button class="btn btn-primary" type="submit">Salva</button>
    <a class="btn btn-link" href="<?= $e($ritorno) ?>">Annulla</a>
  </div>
</form>
<?php endif; ?>

<?php if ($idRiga !== null): ?>
<form method="post" action="<?= $azione ?>">
  <?= Auth::campoToken() ?>
  <input type="hidden" name="azione" value="elimina">
  <button class="btn btn-outline-danger btn-sm" type="submit">Elimina questo movimento</button>
</form>
<?php endif; ?>
