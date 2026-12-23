<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Config.php
 *  Descrizione ..: Legge config.php, che restituisce un array, e ne espone i
 *                  valori per chiave puntata ("db.host").
 *
 *                  Un array PHP e non XML o .env: è il solo formato che un
 *                  hosting non serve mai in chiaro (un .php si esegue), e non
 *                  richiede un lettore.
 *  Versione .....: 0.2.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

final class Config
{
    /** @var array<string,mixed>|null */
    private static ?array $valori = null;

    /** Carica il file se esiste; senza file l'applicativo non è installato. */
    public static function carica(string $percorso): void
    {
        self::$valori = null;
        if (!is_file($percorso)) {
            return;
        }
        $valori = require $percorso;
        if (!is_array($valori)) {
            throw new RuntimeException('config.php non restituisce un array di impostazioni.');
        }
        self::$valori = $valori;
    }

    /** True se la configurazione c'è, cioè se l'installazione è stata fatta. */
    public static function caricata(): bool
    {
        return self::$valori !== null;
    }

    /** @return mixed */
    public static function valore(string $chiave, $predefinito = null)
    {
        $corrente = self::$valori ?? [];
        foreach (explode('.', $chiave) as $parte) {
            if (!is_array($corrente) || !array_key_exists($parte, $corrente)) {
                return $predefinito;
            }
            $corrente = $corrente[$parte];
        }
        return $corrente;
    }

    public static function testo(string $chiave, string $predefinito = ''): string
    {
        $v = self::valore($chiave, $predefinito);
        return is_scalar($v) ? (string) $v : $predefinito;
    }

    public static function intero(string $chiave, int $predefinito = 0): int
    {
        $v = self::valore($chiave, $predefinito);
        return is_numeric($v) ? (int) $v : $predefinito;
    }

    public static function booleano(string $chiave, bool $predefinito = false): bool
    {
        return (bool) self::valore($chiave, $predefinito);
    }

    /**
     * Scrive un nuovo config.php. La usa solo l'installazione.
     *
     * Si scrive su un file temporaneo e poi si rinomina: un'installazione
     * interrotta a metà non deve lasciare un config.php troncato, che
     * farebbe credere l'applicativo installato.
     *
     * @param array<string,mixed> $valori
     */
    public static function scrivi(string $percorso, array $valori): void
    {
        $contenuto = "<?php\n"
            . "// Configurazione di GIC-PHP, scritta dall'installazione il "
            . date('Y-m-d H:i') . ".\n"
            . "// Contiene la password del database: non pubblicarla.\n"
            . 'return ' . var_export($valori, true) . ";\n";

        $temporaneo = $percorso . '.tmp';
        if (file_put_contents($temporaneo, $contenuto, LOCK_EX) === false) {
            throw new RuntimeException('Impossibile scrivere ' . basename($percorso)
                . ': la cartella dell\'applicativo deve essere scrivibile durante l\'installazione.');
        }
        @chmod($temporaneo, 0600);
        if (!rename($temporaneo, $percorso)) {
            @unlink($temporaneo);
            throw new RuntimeException('Impossibile creare ' . basename($percorso) . '.');
        }
    }
}
