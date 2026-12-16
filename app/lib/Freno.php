<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Freno.php
 *  Descrizione ..: Freno ai tentativi di accesso falliti (tabella
 *                  tentativi_accesso). In Supabase lo faceva Supabase Auth.
 *
 *                  Due contatori: per email, contro chi prova molte password
 *                  su un'utenza, e per indirizzo IP, contro chi prova poche
 *                  password su molte utenze. Le chiavi sono impronte SHA-256:
 *                  la tabella non contiene né email né indirizzi in chiaro.
 *
 *                  Il blocco è sull'email e non sull'utenza, e scatta anche
 *                  per email inesistenti: se scattasse solo per quelle vere,
 *                  il messaggio di blocco direbbe quali email hanno
 *                  un'utenza.
 *  Versione .....: 0.2.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

final class Freno
{
    /** Tentativi falliti ammessi per email nella finestra. */
    public const MASSIMO_EMAIL = 5;

    /** Tentativi falliti ammessi per indirizzo IP nella finestra. */
    public const MASSIMO_IP = 30;

    /** Ampiezza della finestra, in minuti. */
    public const FINESTRA_MINUTI = 15;

    /**
     * Minuti che mancano allo sblocco, 0 se si può tentare.
     */
    public static function minutiDiBlocco(string $email, string $ip): int
    {
        $peggiore = 0;
        foreach ([[self::chiave('email', $email), self::MASSIMO_EMAIL], [self::chiave('ip', $ip), self::MASSIMO_IP]] as [$chiave, $massimo]) {
            $r = Db::riga(
                'SELECT COUNT(*) AS n, MIN(momento) AS primo FROM tentativi_accesso
                  WHERE chiave = ? AND momento > NOW() - INTERVAL ' . self::FINESTRA_MINUTI . ' MINUTE',
                [$chiave]
            );
            if ($r !== null && (int) $r['n'] >= $massimo) {
                // Si sblocca quando il più vecchio dei tentativi esce dalla finestra.
                $sblocco = strtotime($r['primo'] . ' UTC') + self::FINESTRA_MINUTI * 60;
                $peggiore = max($peggiore, (int) ceil(($sblocco - time()) / 60));
            }
        }
        return max(0, $peggiore);
    }

    /** Registra un tentativo fallito sui due contatori. */
    public static function registraFallimento(string $email, string $ip): void
    {
        $st = Db::pdo()->prepare('INSERT INTO tentativi_accesso (chiave) VALUES (?)');
        $st->execute([self::chiave('email', $email)]);
        $st->execute([self::chiave('ip', $ip)]);
        // Pulizia: oltre un giorno un tentativo non serve più a niente.
        Db::esegui('DELETE FROM tentativi_accesso WHERE momento < NOW() - INTERVAL 1 DAY');
    }

    /**
     * Azzera il contatore di un'email: dopo un accesso riuscito, o quando un
     * admin reimposta la password (altrimenti la password nuova resterebbe
     * inutilizzabile fino alla fine del blocco).
     */
    public static function azzera(string $email): void
    {
        Db::esegui('DELETE FROM tentativi_accesso WHERE chiave = ?', [self::chiave('email', $email)]);
    }

    private static function chiave(string $tipo, string $valore): string
    {
        return hash('sha256', $tipo . '|' . mb_strtolower(trim($valore), 'UTF-8'));
    }
}
