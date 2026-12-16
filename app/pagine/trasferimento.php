<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/trasferimento.php
 *  Descrizione ..: Nuovo trasferimento di materiale (?tipo=attivita|progetto
 *                  &dest=ID) o modifica ed eliminazione di uno esistente
 *                  (?tipo=…&id=…). Permesso «movimentazione».
 *
 *                  Come nell'originale, dopo la creazione si apre subito il
 *                  modulo della prima consegna.
 *  Versione .....: 0.6.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigi('movimentazione');
$tipo = ($_GET['tipo'] ?? '') === 'progetto' ? 'progetto' : 'attivita';
$id = is_string($_GET['id'] ?? null) && $_GET['id'] !== '' ? $_GET['id'] : null;
$t = $id !== null ? Movimentazione::trasferimento($tipo, $id) : null;
$dest = $t !== null ? (string) $t['id_padre'] : (is_string($_GET['dest'] ?? null) ? $_GET['dest'] : '');
$scheda = $tipo === 'attivita' ? Attivita::scheda($dest) : Progetti::scheda($dest);
if (($id !== null && $t === null) || $scheda === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Trasferimento o destinazione non trovati.</div>';
    return;
}
$ritorno = Viste::urlDestinazione($tipo, $dest);
$socio = $t !== null ? (string) $t['id_socio'] : '';
$magazziniere = $t !== null ? (string) $t['id_magazziniere'] : (string) (Movimentazione::mioMagazziniere() ?? '');
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (($_POST['azione'] ?? '') === 'elimina' && $id !== null) {
            Movimentazione::eliminaTrasferimento($tipo, $id);
            Auth::messaggio('successo', 'Trasferimento eliminato.');
            header('Location: ' . $ritorno);
            exit;
        }
        $socio = is_string($_POST['id_socio'] ?? null) ? $_POST['id_socio'] : '';
        $magazziniere = is_string($_POST['id_magazziniere'] ?? null) ? $_POST['id_magazziniere'] : '';
        $nuovo = Movimentazione::salvaTrasferimento($tipo, $dest, $id, (int) $socio, ctype_digit($magazziniere) ? (int) $magazziniere : null);
        Auth::messaggio('successo', $id === null ? 'Trasferimento creato: registra il materiale consegnato.' : 'Trasferimento salvato.');
        header('Location: ' . ($id === null ? 'index.php?p=riga-materiale&tipo=' . $tipo . '&trasf=' . rawurlencode($nuovo) : $ritorno));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$soci = Partecipanti::sociDaProporre($socio !== '' ? [(int) $socio] : []);
$magazzinieri = Movimentazione::magazzinieriDaProporre($magazziniere !== '' ? (int) $magazziniere : null);
$e = [Viste::class, 'esc'];
$nomeDest = $tipo === 'attivita' ? $scheda['label_attivita'] : $scheda['descrizione_progetto'];
$azione = 'index.php?p=trasferimento&amp;tipo=' . $tipo . ($id !== null ? '&amp;id=' . $e(rawurlencode($id)) : '&amp;dest=' . $e(rawurlencode($dest)));
?>
<nav aria-label="Percorso" class="small mb-2"><a href="<?= $e($ritorno) ?>"><?= $e($nomeDest) ?></a></nav>
<h1 class="h3 mb-3"><?= $id === null ? 'Nuovo trasferimento di materiale' : 'Modifica trasferimento' ?></h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<form method="post" action="<?= $azione ?>" class="card card-body mb-3" style="max-width: 36rem">
  <?= Auth::campoToken() ?>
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
  <div class="d-flex gap-2">
    <button class="btn btn-primary" type="submit"><?= $id === null ? 'Crea e registra il materiale' : 'Salva' ?></button>
    <a class="btn btn-link" href="<?= $e($ritorno) ?>">Annulla</a>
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
