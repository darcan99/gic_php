<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/comune.php
 *  Descrizione ..: Funzioni in comune alle prove via HTTP: conteggio degli
 *                  esiti, copia e cancellazione dell'istanza usa e getta.
 *  Versione .....: 0.3.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.3.0  2026-12-16  D.Candela  Estratte da prova-accesso.php.
 * ============================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

function verifica(bool $condizione, string $titolo, array &$esito, string $dettaglio = ''): void
{
    if ($condizione) {
        $esito['ok']++;
        echo "  ok    $titolo\n";
    } else {
        $esito['ko']++;
        echo "  FALLITA  $titolo" . ($dettaglio !== '' ? "\n          $dettaglio" : '') . "\n";
    }
}

/** Copia l'applicativo, senza .git e senza un eventuale config.php locale. */
function copia(string $da, string $a): void
{
    mkdir($a, 0777, true);
    foreach (scandir($da) as $voce) {
        if (in_array($voce, ['.', '..', '.git', 'config.php', 'dati'], true)) {
            continue;
        }
        is_dir("$da/$voce") ? copia("$da/$voce", "$a/$voce") : copy("$da/$voce", "$a/$voce");
    }
}

function elimina(string $percorso): void
{
    if (is_dir($percorso)) {
        foreach (scandir($percorso) as $voce) {
            if ($voce !== '.' && $voce !== '..') {
                elimina("$percorso/$voce");
            }
        }
        rmdir($percorso);
    } elseif (is_file($percorso)) {
        unlink($percorso);
    }
}
