<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/magazzinieri.php
 *  Descrizione ..: Elenco dei magazzinieri, leggibile a tutti. L'admin ne
 *                  aggiunge, li segna non attivi, li riattiva o li elimina.
 *
 *                  Un magazziniere si sceglie fra i soci attivi che non lo
 *                  sono già (nemmeno da non attivi: quelli si riattivano).
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$errore = '';
$proponiNonAttivo = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = is_string($_POST['azione'] ?? null) ? $_POST['azione'] : '';
    $id = (int) ($_POST['id'] ?? 0);
    try {
        switch ($azione) {
            case 'crea':
                Magazzinieri::crea((int) ($_POST['id_socio'] ?? 0));
                Auth::messaggio('successo', 'Magazziniere aggiunto.');
                break;
            case 'disattiva':
                Magazzinieri::impostaAttivo($id, false);
                Auth::messaggio('successo', 'Magazziniere segnato come non attivo.');
                break;
            case 'riattiva':
                Magazzinieri::impostaAttivo($id, true);
                Auth::messaggio('successo', 'Magazziniere riattivato.');
                break;
            case 'elimina':
                Magazzinieri::elimina($id);
                Auth::messaggio('successo', 'Magazziniere eliminato.');
                break;
            default:
                throw new RegolaEccezione('Azione non riconosciuta.');
        }
        header('Location: index.php?p=magazzinieri');
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $proponiNonAttivo = $azione === 'elimina' && str_contains($errore, 'non attivo') ? $id : null;
    }
}

$filtri = [
    'testo' => is_string($_GET['testo'] ?? null) ? trim($_GET['testo']) : '',
    'stato' => is_string($_GET['stato'] ?? null) && isset(Magazzinieri::STATI[$_GET['stato']]) ? $_GET['stato'] : 'attivi',
];
$elenco = Magazzinieri::elenco($filtri);
$admin = Permessi::isAdmin();
$disponibili = $admin ? Magazzinieri::sociDisponibili() : [];
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$azioneForm = static fn(string $azione, int $id, string $etichetta, string $classe): string =>
    '<form method="post" action="index.php?p=magazzinieri" class="d-inline">' . Auth::campoToken()
    . '<input type="hidden" name="azione" value="' . $azione . '"><input type="hidden" name="id" value="' . $id . '">'
    . '<button class="btn btn-sm ' . $classe . '" type="submit">' . $etichetta . '</button></form>';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <h1 class="h3 mb-0">Magazzinieri</h1>
  <?php if ($admin): ?>
  <details>
    <summary class="btn btn-primary"><i class="bi bi-person-plus" aria-hidden="true"></i> Nuovo magazziniere</summary>
    <form method="post" action="index.php?p=magazzinieri" class="card card-body mt-2" style="min-width: 20rem">
      <?= Auth::campoToken() ?>
      <input type="hidden" name="azione" value="crea">
      <?php if ($disponibili === []): ?>
      <p class="small mb-0">Nessun socio attivo disponibile: sono già tutti magazzinieri, o non ci sono soci attivi.</p>
      <?php else: ?>
      <label class="form-label small" for="socio">Socio</label>
      <select class="form-select form-select-sm mb-2" id="socio" name="id_socio" required>
        <option value="">Seleziona un socio…</option>
        <?php foreach ($disponibili as $s): ?><option value="<?= (int) $s['id_socio'] ?>"><?= $e($s['label_socio']) ?></option><?php endforeach; ?>
      </select>
      <button class="btn btn-sm btn-primary" type="submit">Aggiungi</button>
      <?php endif; ?>
    </form>
  </details>
  <?php endif; ?>
</div>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?>
  <?php if ($proponiNonAttivo !== null): ?><div class="mt-2"><?= $azioneForm('disattiva', $proponiNonAttivo, 'Segna come non attivo', 'btn-outline-dark') ?></div><?php endif; ?>
</div>
<?php endif; ?>

<form method="get" action="index.php" class="row g-2 align-items-end mb-2" role="search">
  <input type="hidden" name="p" value="magazzinieri">
  <div class="col-md-6"><label class="form-label small" for="testo">Cerca</label>
    <input class="form-control" type="search" id="testo" name="testo" value="<?= $e($filtri['testo']) ?>" placeholder="Nome o cognome"></div>
  <div class="col-md-4">
    <span class="form-label small d-block">Stato</span>
    <div class="btn-group w-100" role="group" aria-label="Stato">
      <?php foreach (Magazzinieri::STATI as $k => $l): ?>
      <input type="radio" class="btn-check" name="stato" id="stato-<?= $k ?>" value="<?= $k ?>"<?= $filtri['stato'] === $k ? ' checked' : '' ?>>
      <label class="btn btn-outline-secondary btn-sm" for="stato-<?= $k ?>"><?= $l ?></label>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="col-md-2 d-flex gap-2"><button class="btn btn-secondary flex-grow-1" type="submit">Filtra</button><?= Stampa::pulsante('elenco-stampa', ['cosa' => 'magazzinieri'] + $filtri, 'Stampa', 'btn btn-outline-secondary text-nowrap') ?></div>
</form>

<?php if ($elenco === []): ?>
<div class="alert alert-light border">Nessun magazziniere trovato<?= $filtri['testo'] !== '' || $filtri['stato'] !== 'attivi' ? ' con i filtri attivi' : '' ?>.</div>
<?php else: ?>
<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Magazziniere</th><th>Attivo</th><?php if ($admin): ?><th class="text-end">Azioni</th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($elenco as $m): $id = (int) $m['id_magazziniere']; ?>
    <tr data-magazziniere="<?= $id ?>">
      <td><a href="index.php?p=socio&amp;id=<?= (int) $m['id_socio'] ?>"><?= $e($m['label_magazziniere']) ?></a>
        <?= $m['socio_attivo'] ? '' : ' <span class="badge text-bg-secondary">socio non attivo</span>' ?></td>
      <td><?= $m['attivo'] ? '<span class="badge text-bg-success">Sì</span>' : '<span class="badge text-bg-secondary">No</span>' ?></td>
      <?php if ($admin): ?>
      <td class="text-end text-nowrap">
        <?= $m['attivo'] ? $azioneForm('disattiva', $id, 'Segna non attivo', 'btn-outline-secondary')
                         : $azioneForm('riattiva', $id, 'Riattiva', 'btn-outline-success') ?>
        <details class="d-inline-block">
          <summary class="btn btn-sm btn-outline-danger">Elimina</summary>
          <div class="mt-2"><?= $azioneForm('elimina', $id, 'Conferma eliminazione', 'btn-danger') ?></div>
        </details>
      </td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
