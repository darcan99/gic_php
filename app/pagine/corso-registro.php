<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/corso-registro.php
 *  Descrizione ..: Il registro del corso da stampare: allievi per righe,
 *                  lezioni per colonne, con le presenze segnate, la
 *                  frequenza e i requisiti; in fondo istruttori per lezione.
 *                  Lo vedono direttore e istruttori.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Modello comune delle stampe.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$corso = Scuola::corso(is_string($_GET['id'] ?? null) ? $_GET['id'] : '');
if ($corso === null || !Scuola::puoSeguire($corso)) {
    throw new AuthEccezione('Il registro lo vedono direttore e istruttori del corso.');
}
$lezioni = Scuola::lezioni($corso['id_corso']);
$iscritti = Scuola::iscritti($corso);
$presenze = [];
foreach (Db::righe('SELECT p.id_lezione, p.id_iscritto FROM corsi_presenze p JOIN corsi_lezioni l ON l.id_lezione = p.id_lezione WHERE l.id_corso = ?', [$corso['id_corso']]) as $p) {
    $presenze[$p['id_iscritto']][$p['id_lezione']] = true;
}
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$sigla = ['teoria' => 'T', 'palestra' => 'P', 'grotta' => 'G', 'altro' => 'A'];
Stampa::apri('Registro del corso', ['largo' => true, 'sotto' => [$corso['titolo'], 'dal ' . Csv::data($corso['data_inizio']) . ($corso['data_fine'] !== null ? ' al ' . Csv::data($corso['data_fine']) : '')
    . ' · direttore: ' . ($corso['direttore'] ?? '—') . ' · frequenza minima ' . (int) $corso['presenze_minime'] . '%'],
    'torna' => 'index.php?p=corso&id=' . rawurlencode($corso['id_corso']), 'indietro' => 'Torna al corso']);
?>
<table class="registro" data-gic="registro">
  <thead><tr><th>Allievo</th>
    <?php foreach ($lezioni as $n => $l): ?><th class="num" title="<?= $e($l['titolo']) ?>"><?= $n + 1 ?><br><?= $sigla[$l['tipo']] ?><br><?= $e(date('d/m', strtotime((string) $l['data']))) ?></th><?php endforeach; ?>
    <th class="num">%</th><th>Requisiti mancanti</th><th>Esito</th></tr></thead>
  <tbody>
  <?php foreach ($iscritti as $i): ?>
    <tr<?= $i['ritirato_il'] !== null ? ' class="annullata"' : '' ?>><td><?= $e($i['nome']) ?></td>
      <?php foreach ($lezioni as $l): ?><td class="num"><?= !$l['presenze_segnate'] ? '' : (isset($presenze[$i['id_iscritto']][$l['id_lezione']]) ? '●' : '<span class="text-danger">A</span>') ?></td><?php endforeach; ?>
      <td class="num"><?= $i['frequenza'] ?? '' ?></td><td><?= $e(implode(', ', $i['mancanti'])) ?></td><td><?= $i['esito'] !== null ? $e(Scuola::ESITI[$i['esito']]) : '' ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="piccolo">● presente · A assente · T teoria · P palestra · G grotta</p>
<h2>Lezioni e uscite</h2>
<?php
echo Stampa::tabella(['N.' => 'stretta', 'Data' => 'stretta', 'Tipo' => 'stretta', 'Argomento o meta' => '', 'Istruttori presenti' => ''],
    array_map(static fn(array $l, int $n): array => [$n + 1, Csv::data($l['data']), Scuola::TIPI_LEZIONE[$l['tipo']], $l['titolo'] . ($l['luogo'] !== null ? ' — ' . $l['luogo'] : ''), $l['istruttori']], $lezioni, array_keys($lezioni)),
    ['vuoto' => 'Nessuna lezione in calendario.']);
echo Stampa::firme(['Il Direttore del corso' => $corso['direttore']]);
Stampa::chiudi();
