<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Schema.php
 *  Descrizione ..: Installa gli script di database/ su un database vuoto e
 *                  aggiorna quelli già installati. La usa l'installazione dal
 *                  browser, per chi non ha accesso a phpMyAdmin o alla riga
 *                  di comando, e index.php a ogni richiesta (aggiorna()).
 *  Versione .....: 0.40.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0   2026-12-16  D.Candela  Prima stesura.
 *  0.10.0  2026-12-17  D.Candela  Script 002 della contabilità; aggiorna()
 *                                 per le installazioni esistenti.
 *  0.11.0 2026-12-17  D.Candela  Script 003 delle note spese.
 *  0.12.0 2026-12-17  D.Candela  Script 004 (solo colonne): segno «tabella.colonna».
 *  0.13.0 2026-12-17  D.Candela  Script 005 di organi e riunioni.
 *  0.14.0 2026-12-17  D.Candela  Script 006 delle email.
 *  0.15.0 2026-12-17  D.Candela  Script 007 dell'anagrafica e dei tesseramenti.
 *  0.17.0 2026-12-17  D.Candela  Aggiornamento 008: motivo degli scarichi e vita delle tipologie.
 *  0.19.0 2026-12-17  D.Candela  009_archivio.sql: 43 tabelle.
 *  0.20.0 2026-12-17  D.Candela  010_scuola.sql: 52 tabelle.
 *  0.21.0 2026-12-17  D.Candela  011_drive.sql: 56 tabelle.
 *  0.23.0 2026-12-23  D.Candela  012_relazioni.sql: chi può modificare le relazioni.
 *  0.24.0 2026-12-23  D.Candela  013_tesoriere.sql: ruoli che gestiscono la contabilità.
 *  0.28.0 2026-12-23  D.Candela  014_associazione.sql: tipologie di socio, affiliazioni, materiale previsto. 60 tabelle.
 *  0.35.0 2026-12-23  D.Candela  Un database troppo vecchio si rifiuta prima di creare tabelle.
 *  0.36.0 2026-12-28  D.Candela  015_adesioni.sql: iscrizioni alle uscite e inviti.
 *  0.37.0 2026-12-28  D.Candela  016_sicurezza.sql: scheda di sicurezza.
 *  0.38.0 2026-12-28  D.Candela  017_promemoria.sql: promemoria automatici.
 *  0.39.0 2026-12-28  D.Candela  018_certificato.sql.
 *  0.40.0 2026-12-28  D.Candela  019_date_socio.sql.
 * ============================================================================
 */

final class Schema
{
    /** Numero di tabelle che gli script creano: lo controlla l'installazione. */
    public const TABELLE = 60;

    /**
     * Gli aggiornamenti dopo il primo script: file → una tabella che lo
     * script crea, o «tabella.colonna» se aggiunge solo colonne. Se manca,
     * lo script non è ancora stato eseguito su questo database.
     */
    private const AGGIORNAMENTI = [
        '002_contabilita.sql' => 'ricevute',
        '003_rimborsi.sql'    => 'note_spese',
        '004_autocertificazioni.sql' => 'note_spese_righe.autocertificata',
        '005_organi.sql'      => 'cariche',
        '006_email.sql'       => 'email_invii',
        '007_anagrafica.sql'  => 'soci_riservati.foto_file',
        '008_magazzino.sql'   => 'carico_scarico_magazzino.nota_scarico',
        '009_archivio.sql'    => 'documenti',
        '010_scuola.sql'      => 'corsi_pagamenti',
        '011_drive.sql'       => 'drive_coda',
        '012_relazioni.sql'   => 'configurazione_gruppo.relazioni_solo_proprie',
        '013_tesoriere.sql'   => 'organi_ruoli.contabilita',
        '014_associazione.sql' => 'materiale_previsto',
        '015_adesioni.sql'    => 'pianificazione.invito_rev',
        '016_sicurezza.sql'   => 'pianificazione.allarme_ore',
        '017_promemoria.sql'  => 'email_impostazioni.pro_ultimo',
        '018_certificato.sql' => 'configurazione_gruppo.certificato_richiesto',
        '019_date_socio.sql'  => 'soci_periodi_attivita.data_fine',
    ];

    /** Quante tabelle ha già il database collegato. */
    public static function tabellePresenti(PDO $pdo): int
    {
        return (int) $pdo->query(
            "SELECT COUNT(*) FROM information_schema.tables
              WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'"
        )->fetchColumn();
    }

    /**
     * Esegue gli script. Rifiuta un database che contiene già tabelle: lo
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
        $versione = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        if (!self::versioneIdonea($versione)) {
            throw new RegolaEccezione('Il database è troppo vecchio (' . $versione . '): serve MySQL 8.0.16 o MariaDB 10.4, o più recenti. Di solito si sceglie dal pannello dell\'hosting.');
        }
        self::esegui($pdo, '001_installazione.sql');
        foreach (array_keys(self::AGGIORNAMENTI) as $file) {
            self::esegui($pdo, $file);
        }
        if (self::tabellePresenti($pdo) !== self::TABELLE) {
            throw new RuntimeException('Lo schema non si è installato per intero: '
                . self::tabellePresenti($pdo) . ' tabelle invece di ' . self::TABELLE . '.');
        }
    }

    /** MariaDB si annuncia come «10.4.32-MariaDB», a volte con «5.5.5-» davanti. */
    public static function versioneIdonea(string $versione): bool
    {
        if (preg_match('/(\d+\.\d+\.\d+)-mariadb/i', $versione, $m)) {
            return version_compare($m[1], '10.4', '>=');
        }
        return version_compare((string) preg_replace('/[^\d.].*$/', '', $versione), '8.0.16', '>=');
    }

    /**
     * Porta un database già installato all'ultima versione: esegue gli
     * script la cui tabella manca. Costa una query leggera per script, e
     * così chi aggiorna i file sull'hosting non deve fare altro.
     *
     * @return list<string> gli script eseguiti
     */
    public static function aggiorna(PDO $pdo): array
    {
        $eseguiti = [];
        foreach (self::AGGIORNAMENTI as $file => $segno) {
            [$tabella, $colonna] = array_pad(explode('.', $segno, 2), 2, '1');
            try {
                $pdo->query("SELECT " . ($colonna === '1' ? '1' : "`$colonna`") . " FROM `$tabella` LIMIT 0")->fetchAll();
                continue;
            } catch (PDOException $e) {
                // 42S02: manca la tabella; 42S22: manca la colonna.
                if (!in_array($e->getCode(), ['42S02', '42S22'], true)) {
                    throw $e;
                }
            }
            self::esegui($pdo, $file);
            $eseguiti[] = $file;
        }
        return $eseguiti;
    }

    private static function esegui(PDO $pdo, string $file): void
    {
        $sql = (string) file_get_contents(GIC_ROOT . '/database/' . $file);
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
    }
}
