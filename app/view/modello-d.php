<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/view/modello-d.php
 *  Descrizione ..: Le tabelle del Modello D (rendiconto per cassa), comuni
 *                  alla pagina e alla stampa. Vuole $md (Contabilita::
 *                  modelloD) e $collegamenti (true nella pagina: ogni voce
 *                  apre la prima nota filtrata).
 *  Versione .....: 0.10.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$r = Contabilita::righeModelloD($md);
$anno = (int) $md['anno'];
$tabella = static function (string $titolo, array $righe, string $dato) use ($anno, $collegamenti): string {
    $h = '<table class="modello-d table table-sm mb-3" data-gic="' . $dato . '"><thead><tr><th>' . Testo::esc($titolo) . '</th>'
       . '<th class="text-end num">' . $anno . '</th><th class="text-end num">' . ($anno - 1) . '</th></tr></thead><tbody>';
    foreach ($righe as $x) {
        [$livello, $testo, $valori] = $x;
        $classe = ['sez' => 'sezione', 'tot' => 'totale', 'av' => 'avanzo', 'voce' => 'voce'][$livello];
        $nome = Testo::esc($testo);
        if ($livello === 'voce' && isset($x[3]) && $collegamenti && $valori[0] != 0) {
            $nome = '<a href="index.php?p=contabilita&amp;anno=' . $anno . '&amp;voce=' . $x[3] . '">' . $nome . '</a>';
        }
        $h .= '<tr class="' . $classe . '"' . (isset($x[3]) ? ' data-voce="' . $x[3] . '"' : '') . '><td>' . $nome . '</td>';
        foreach ([0, 1] as $i) {
            $h .= '<td class="text-end num text-nowrap">' . ($valori === null ? '' : ($livello === 'av' && $valori[$i] < 0 ? '<span class="text-danger">' : '<span>')
                . Contabilita::euro($valori[$i]) . '</span>') . '</td>';
        }
        $h .= '</tr>';
    }
    return $h . '</tbody></table>';
};
?>
<div class="row g-4 colonne-d">
  <div class="col-lg-6"><?= $tabella('USCITE', $r['uscite'], 'uscite') ?></div>
  <div class="col-lg-6"><?= $tabella('ENTRATE', $r['entrate'], 'entrate') ?></div>
  <div class="col-lg-6"><?= $tabella('USCITE', $r['usciteI'], 'uscite-investimenti') ?></div>
  <div class="col-lg-6"><?= $tabella('ENTRATE', $r['entrateI'], 'entrate-investimenti') ?></div>
</div>
<?= $tabella('', $r['finale'], 'riepilogo') ?>
<?php foreach ([0, 1] as $i): if ($md['quadra'][$i] !== null): ?>
<p class="small text-warning-emphasis" data-gic="quadratura">Nel <?= $anno - $i ?> la variazione di cassa e banca differisce dall'avanzo complessivo di
  € <?= Contabilita::euro($md['quadra'][$i]) ?>: di solito è il saldo iniziale di un conto aperto in quell'anno, che non è un'entrata.</p>
<?php endif; endforeach; ?>
<p class="small text-body-secondary">Schema del Modello D, DM 5 marzo 2020 (GU n. 102 del 18-4-2020). I costi e proventi figurativi, facoltativi, non sono compresi.</p>
