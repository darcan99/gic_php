<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Configurazione.php
 *  Descrizione ..: Impostazioni del gruppo (nome, colori, interruttori).
 *                  Per ora solo la lettura, che serve al layout; la pagina
 *                  Configurazione arriverà con il suo modulo.
 *  Versione .....: 0.2.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura: solo gruppo().
 * ============================================================================
 */

final class Configurazione
{
    /** @var array<string,mixed>|null */
    private static ?array $gruppo = null;

    /**
     * Policy 43: leggibile anche senza accesso, perché la pagina di login
     * mostra nome e colori del gruppo. Non contiene niente di riservato.
     *
     * @return array<string,mixed>
     */
    public static function gruppo(): array
    {
        if (self::$gruppo === null) {
            self::$gruppo = Db::riga('SELECT * FROM configurazione_gruppo WHERE id = 1') ?? [];
        }
        return self::$gruppo;
    }
}
