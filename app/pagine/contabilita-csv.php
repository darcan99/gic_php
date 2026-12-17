<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/contabilita-csv.php
 *  Descrizione ..: La prima nota filtrata in CSV (separatore «;», importi
 *                  con la virgola, come li legge un foglio di calcolo
 *                  italiano).
 *  Versione .....: 0.10.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$righe = [];
foreach (Contabilita::movimenti(Contabilita::filtri($_GET)) as $m) {
    $righe[] = [
        Csv::data($m['data']), Contabilita::TIPI[$m['tipo']], $m['voce'] ?? '', Contabilita::nomeVoce($m['voce']),
        $m['descrizione'], $m['controparte'] ?? '', $m['label_socio'] ?? '',
        $m['nome_conto'], $m['nome_destinazione'] ?? '',
        $m['tipo'] === 'entrata' ? Contabilita::euro($m['importo']) : '',
        $m['tipo'] === 'uscita' ? Contabilita::euro($m['importo']) : '',
        $m['tipo'] === 'giroconto' ? Contabilita::euro($m['importo']) : '',
        $m['metodo'] !== null ? Contabilita::METODI[$m['metodo']] : '', $m['documento'] ?? '',
        $m['id_ricevuta'] !== null ? $m['ricevuta_numero'] . '/' . $m['ricevuta_anno'] : '', $m['note'] ?? '',
    ];
}
Csv::invia('prima_nota', ['Data', 'Tipo', 'Codice voce', 'Voce Modello D', 'Descrizione', 'Controparte', 'Socio', 'Conto', 'Conto di arrivo',
    'Entrata', 'Uscita', 'Giroconto', 'Mezzo di pagamento', 'Documento', 'Ricevuta', 'Note'], $righe);
