<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Schema.php
 *  Descrizione ..: Installa database/001_installazione.sql su un database
 *                  vuoto. La usa l'installazione dal browser, per chi non ha
 *                  accesso a phpMyAdmin o alla riga di comando.
 *  Versione .....: 0.2.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

final class Schema
{
    /** Numero di tabelle che lo schema crea: lo controlla l'installazione. */
    public const TABELLE = 23;

    /** Quante tabelle ha già il database collegato. */
    public static function tabellePresenti(PDO $pdo): int
    {
        return (int) $pdo->query(
            "SELECT COUNT(*) FROM information_schema.tables
              WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'"
        )->fetchColumn();
    }

    /**
     * Esegue lo script. Rifiuta un database che contiene già tabelle: lo
     * script non è fatto per sovrapporsi a niente, e su un database
     * condiviso con un altro programma farebbe danni.
     *
     * @throws RegolaEccezione
     */
    public static function installa(PDO $pdo): void
    {
        if (self::tabellePresenti($pdo) > 0) {
            throw new RegolaEccezione('Il database scelto non è vuoto. Usa un database nuovo, dedicato a GIC-PHP.');
        }
        $sql = (string) file_get_contents(GIC_ROOT . '/database/001_installazione.sql');
        // Via i commenti di riga, poi si divide su ";" a fine riga (LF o CRLF).
        $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (preg_split('/;\s*\R/', $sql) ?: [] as $istruzione) {
            $istruzione = trim($istruzione);
            if ($istruzione !== '') {
                // query() e fetchAll(): l'ultima istruzione è un SELECT di
                // verifica, e un risultato non letto blocca la successiva.
                $pdo->query($istruzione)->fetchAll();
            }
        }
        if (self::tabellePresenti($pdo) !== self::TABELLE) {
            throw new RuntimeException('Lo schema non si è installato per intero: '
                . self::tabellePresenti($pdo) . ' tabelle invece di ' . self::TABELLE . '.');
        }
    }
}
