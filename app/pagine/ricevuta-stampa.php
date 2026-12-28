<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/ricevuta-stampa.php
 *  Descrizione ..: La ricevuta da stampare o salvare in PDF, con i dati
 *                  dell'ente e il bollo fissati all'emissione (R-RIC-5).
 *                  Una ricevuta annullata si stampa con la scritta
 *                  «ANNULLATA».
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Modello comune delle stampe.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$r = Ricevute::scheda(is_string($_GET['id'] ?? null) ? $_GET['id'] : '');
if ($r === null) {
    http_response_code(404);
    echo 'Ricevuta non trovata.';
    return;
}
$ente = $r['ente'];
$numero = (int) $r['numero'] . '/' . (int) $r['anno'];
Stampa::apri("Ricevuta n. $numero", ['sotto' => ['del ' . Viste::data($r['data'])], 'ente' => $ente, 'data' => false, 'classe' => 'ricevuta' . ($r['annullata'] ? ' annullata' : ''),
    'torna' => 'index.php?p=ricevuta&id=' . rawurlencode($r['id_ricevuta']), 'indietro' => 'Torna alla ricevuta']);
?>
<?php if ($r['annullata']): ?><p class="timbro" data-gic="annullata">ANNULLATA — <?= $e($r['motivo_annullamento']) ?></p><?php endif; ?>
<p class="corpo">Si dichiara di aver ricevuto da <b><?= $e($r['intestatario']) ?></b><?= $r['codice_fiscale'] !== null ? ', codice fiscale ' . $e($r['codice_fiscale']) : '' ?><?= $r['indirizzo'] !== null ? ', ' . $e($r['indirizzo']) : '' ?>,
  la somma di <b>€ <?= Contabilita::euro($r['importo']) ?></b> (euro <?= $e(Ricevute::inLettere($r['importo'])) ?>)
  a titolo di <b><?= $e(mb_strtolower(Ricevute::TIPI[$r['tipo']], 'UTF-8')) ?></b>: <?= $e($r['causale']) ?>.</p>
<p>Pagamento: <?= $e(mb_strtolower(Contabilita::METODI[$r['metodo']], 'UTF-8')) ?>.</p>
<?php if (!empty($ente['testo_liberalita'])): ?><p class="corpo"><?= $e($ente['testo_liberalita']) ?></p><?php endif; ?>
<?php if ($r['testo_bollo'] !== null): ?><p class="bollo<?= $r['bollo'] === 'marca' ? ' marca' : '' ?>" data-gic="bollo"><?= $e($r['testo_bollo']) ?></p><?php endif; ?>
<?php
echo Stampa::firme([($ente['firmatario'] ?? '') !== '' ? $ente['firmatario'] : 'Per l\'associazione' => '']);
Stampa::chiudi();
