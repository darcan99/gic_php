<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/rimborso-stampa.php
 *  Descrizione ..: La nota spese da stampare: il socio la firma e la
 *                  consegna con gli scontrini, come giustificativo del
 *                  rimborso.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.11.0 2026-12-17  D.Candela  Prima stesura.
 *  0.12.0 2026-12-17  D.Candela  Dichiarazione sostitutiva per le spese autocertificate.
 *  0.39.0 2026-12-28  D.Candela  Modello comune delle stampe.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$n = Rimborsi::scheda(is_string($_GET['id'] ?? null) ? $_GET['id'] : '');
if ($n === null || !Rimborsi::puoVedere($n)) {
    http_response_code(404);
    echo 'Nota spese non trovata.';
    return;
}
$imp = Ricevute::impostazioni();
Stampa::apri('Nota spese — richiesta di rimborso', ['sotto' => ['del ' . Viste::data($n['data']) . ' · stato: ' . mb_strtolower(Rimborsi::STATI[$n['stato']], 'UTF-8')],
    'torna' => 'index.php?p=rimborso&id=' . rawurlencode($n['id_nota']), 'indietro' => 'Torna alla nota']);
?>
<p class="corpo">Il/la sottoscritto/a <b><?= $e($n['nome_socio']) ?></b>, socio/a dell'associazione, chiede il rimborso delle spese sostenute per conto dell'associazione<?= $n['descrizione'] !== null ? ' (' . $e($n['descrizione']) . ')' : '' ?>,
  documentate dagli scontrini e dalle fatture allegati.</p>
<?php
echo Stampa::tabella(['Data' => 'stretta', 'Descrizione' => '', 'Documento' => '', 'Importo (€)' => 'num'], array_map(static fn(array $r): array => [Viste::data($r['data_spesa']),
    $r['descrizione'] . ($r['codice_articolo'] !== null ? ' — in magazzino: ' . $r['codice_articolo'] . ' × ' . (int) $r['pezzi'] : ''),
    $r['autocertificata'] ? 'Autocertificata*' : $r['documento'], Contabilita::euro($r['importo'])], $n['righe']), ['gic' => 'spese', 'totale' => ['', 'Totale', '', Contabilita::euro($n['totale'])]]);
$autocertificate = array_values(array_filter($n['righe'], static fn(array $r): bool => (bool) $r['autocertificata']));
if ($autocertificate !== []): $ac = Rimborsi::autocert(); ?>
<div class="riquadro" data-gic="dichiarazione"><p><b>* Dichiarazione sostitutiva di certificazione</b> (art. 46 DPR 445/2000; art. 17, comma 4, D.Lgs. 117/2017)</p>
<p class="corpo">Il/la sottoscritto/a <b><?= $e($n['nome_socio']) ?></b>, consapevole delle sanzioni penali previste dall'art. 76 del DPR 445/2000 per le dichiarazioni mendaci,
  dichiara di aver sostenuto personalmente, per le attività di volontariato svolte per l'associazione, le spese contrassegnate con l'asterisco, 
  per complessivi € <?= Contabilita::euro(array_sum(array_map(static fn(array $r): float => (float) $r['importo'], $autocertificate))) ?>, nelle tipologie ammesse<?= $ac['delibera'] !== '' ? ' dalla ' . $e($ac['delibera']) : '' ?>:</p>
<ul><?php foreach ($autocertificate as $r): ?><li><?= Viste::data($r['data_spesa']) ?> — <?= $e($r['tipologia']) ?>: <?= $e($r['descrizione']) ?>, € <?= Contabilita::euro($r['importo']) ?></li><?php endforeach; ?></ul>
<p>Dichiara inoltre che le stesse spese non gli/le sono state rimborsate da altri.</p></div>
<?php endif; ?>
<?php if ($n['stato'] === 'rimborsata'): ?>
<p>Rimborsato il <?= Viste::data($n['rimborsata_il']) ?>, <?= $e(mb_strtolower(Contabilita::METODI[$n['metodo']] ?? '', 'UTF-8')) ?>.</p>
<?php endif;
echo Stampa::firme(['Il socio' => $n['nome_socio'], 'Visto, si rimborsi' => $imp['firmatario'] ?? ''], true);
Stampa::chiudi();
