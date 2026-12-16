<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/materiale-csv.php
 *  Descrizione ..: Esporta i movimenti di materiale di un'attività o di un
 *                  progetto, con le colonne dell'originale.
 *  Versione .....: 0.6.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$tipo = ($_GET['tipo'] ?? '') === 'progetto' ? 'progetto' : 'attivita';
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$righe = [];
foreach (Movimentazione::trasferimenti($tipo, $id) as $t) {
    foreach ($t['righe'] as $r) {
        $righe[] = [Csv::data($r['data']), $r['ingresso_uscita'], $r['label_articolo'], $r['codice_articolo'], (int) $r['numero_per_in_giro'],
                    (int) $r['pezzi_consegnati'], (int) $r['pezzi_restituiti'], $t['socio'], $t['magazziniere']];
    }
}
usort($righe, static fn(array $a, array $b): int => strcmp(implode('', array_reverse(explode('/', $b[0]))), implode('', array_reverse(explode('/', $a[0])))));
Csv::invia('materiale_' . $tipo, ['Data', 'Tipo', 'Articolo', 'Codice', 'Pezzi', 'Nr pezzi consegnati', 'Nr pezzi riconsegnati', 'Socio che preleva', 'Magazziniere'], $righe);
