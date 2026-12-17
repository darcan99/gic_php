<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Db.php
 *  Descrizione ..: Connessione al database e scorciatoie per le query.
 *
 *                  Tutte le query passano da qui con parametri legati: non
 *                  si concatena mai un valore dentro l'SQL.
 *  Versione .....: 0.9.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 *  0.9.0  2026-12-16  D.Candela  transazione() annidabile.
 * ============================================================================
 */

final class Db
{
    private static ?PDO $pdo = null;

    /** Apre una connessione con i parametri dati. La usano anche installazione e prove. */
    public static function connetti(string $host, int $porta, string $nome, string $utente, string $password): PDO
    {
        $dsn = 'mysql:host=' . $host . ';port=' . $porta . ';charset=utf8mb4'
             . ($nome !== '' ? ';dbname=' . $nome : '');
        $pdo = new PDO($dsn, $utente, $password, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Con la preparazione emulata gli interi tornerebbero stringhe e
            // un LIMIT legato andrebbe tra apici.
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        /*
         * Le date e ore si salvano in UTC (DEFAULT CURRENT_TIMESTAMP usa il
         * fuso della sessione): così un cambio di fuso del server non sposta
         * gli orari registrati. Lo schema imposta lo stesso fuso.
         */
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    }

    /** Connessione dell'applicativo, aperta alla prima richiesta. */
    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = self::connetti(
                Config::testo('db.host', 'localhost'),
                Config::intero('db.porta', 3306),
                Config::testo('db.nome'),
                Config::testo('db.utente'),
                Config::testo('db.password')
            );
        }
        return self::$pdo;
    }

    /** @param array<string|int,mixed> $parametri */
    public static function esegui(string $sql, array $parametri = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($parametri);
        return $st;
    }

    /**
     * @param array<string|int,mixed> $parametri
     * @return array<int,array<string,mixed>>
     */
    public static function righe(string $sql, array $parametri = []): array
    {
        return self::esegui($sql, $parametri)->fetchAll();
    }

    /**
     * @param array<string|int,mixed> $parametri
     * @return array<string,mixed>|null
     */
    public static function riga(string $sql, array $parametri = []): ?array
    {
        $r = self::esegui($sql, $parametri)->fetch();
        return $r === false ? null : $r;
    }

    /**
     * @param array<string|int,mixed> $parametri
     * @return mixed
     */
    public static function valore(string $sql, array $parametri = [])
    {
        $v = self::esegui($sql, $parametri)->fetchColumn();
        return $v === false ? null : $v;
    }

    /**
     * Esegue $lavoro dentro una transazione: COMMIT se finisce, ROLLBACK se
     * lancia. Le regole controllate "a fine transazione" (R-GIRO-1/2) vanno
     * chiamate dentro $lavoro, dopo le scritture.
     *
     * Annidabile: dentro una transazione già aperta $lavoro gira in quella,
     * e un errore risale fino a chi l'ha aperta, che annulla tutto. Serve a
     * operazioni fatte di altre operazioni (registrare una voce pianificata
     * crea un'attività, la trasforma e toglie la voce).
     *
     * @template T
     * @param callable():T $lavoro
     * @return T
     */
    public static function transazione(callable $lavoro)
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $lavoro();
        }
        $pdo->beginTransaction();
        try {
            $esito = $lavoro();
            $pdo->commit();
            return $esito;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Solo per le prove: dimentica la connessione. */
    public static function chiudi(): void
    {
        self::$pdo = null;
    }
}
