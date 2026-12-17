<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/tesseramenti-csv.php
 *  Descrizione ..: La lista dei tesseramenti per ente e anno, in CSV da
 *                  mandare all'ente (solo admin).
 *  Versione .....: 0.15.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.15.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$f = Tesseramenti::filtri($_GET);
$ente = array_values(array_filter(Tesseramenti::enti(), static fn($x) => (int) $x['id_ente'] === $f['ente']))[0] ?? null;
$righe = [];
foreach (Tesseramenti::lista($f) as $r) {
    $righe[] = [$r['codice_socio'], $r['cognome'], $r['nome'], $r['sesso'], Csv::data($r['data_di_nascita']), $r['luogo_nascita'], $r['provincia_nascita'],
        $r['codice_fiscale'], $r['indirizzo'], $r['cap'], $r['comune'], $r['provincia'], $r['email'], $r['numero_telefono'],
        $r['numero_tessera'] ?? $r['tessera_prima'], $r['categoria'] ?? $r['categoria_prima'], Csv::data($r['data_rinnovo']), Tesseramenti::FILTRI[$r['stato']] ?? $r['stato']];
}
Csv::invia('tesseramenti-' . strtolower((string) ($ente['sigla'] ?? 'ente')) . '-' . $f['anno'],
    ['Codice socio', 'Cognome', 'Nome', 'Sesso', 'Data di nascita', 'Luogo di nascita', 'Prov. nascita', 'Codice fiscale', 'Indirizzo', 'CAP', 'Comune', 'Prov.',
     'Email', 'Telefono', 'Numero tessera', 'Categoria', 'Data rinnovo', 'Stato'], $righe);
