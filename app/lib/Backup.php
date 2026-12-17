<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Backup.php
 *  Descrizione ..: Copie di sicurezza dei dati (F-26, policy 47–48): il
 *                  contenuto di tutte le tabelle in un JSON, conservato nel
 *                  database (le ultime 10) e scaricabile come file.
 *
 *                  Il formato del file è quello dell'originale
 *                  («gestionale-speleo-backup»), così la stessa procedura
 *                  di importazione legge le copie di entrambi.
 *
 *                  Rispetto a crea_backup() restano fuori anche
 *                  tentativi_accesso (un registro tecnico, non un dato del
 *                  gruppo) e utenti.password_hash: una copia scaricata
 *                  finisce su un computer, e non deve portarsi dietro le
 *                  password, nemmeno cifrate.
 *  Versione .....: 0.21.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.5.0  2026-12-16  D.Candela  Prima stesura.
 *  0.14.0 2026-12-17  D.Candela  La password del server di posta non entra nella copia.
 *  0.21.0 2026-12-17  D.Candela  Le tabelle dello specchio su Drive non entrano nella copia: valgono solo per quell'account.
 * ============================================================================
 */

final class Backup
{
    public const CONSERVATE = 10;
    public const GIORNI_AVVISO = 30;
    private const ESCLUSE = ['backup_dati', 'tentativi_accesso', 'drive_impostazioni', 'drive_cartelle', 'drive_file', 'drive_coda'];
    private const COLONNE_ESCLUSE = ['utenti' => ['password_hash'], 'email_impostazioni' => ['smtp_password_cifrata']];

    /** @return list<array<string,mixed>> id, creato_il, versione_app, righe — dalla più recente */
    public static function elenco(): array
    {
        Permessi::esigiAdmin();
        return Db::righe('SELECT id, creato_il, versione_app, righe FROM backup_dati ORDER BY id DESC');
    }

    /** Giorni dall'ultima copia, o null se non ce n'è nessuna. */
    public static function giorniDallUltima(): ?int
    {
        $ultima = Db::valore('SELECT MAX(creato_il) FROM backup_dati');
        if ($ultima === null || $ultima === false) {
            return null;
        }
        // Il database lavora in UTC (Db::connetti).
        $quando = new DateTimeImmutable((string) $ultima, new DateTimeZone('UTC'));
        return (int) floor((time() - $quando->getTimestamp()) / 86400);
    }

    /** F-26: crea una copia e restituisce il suo id. Conserva le ultime 10. */
    public static function crea(): int
    {
        Permessi::esigiAdmin();
        $tabelle = [];
        $righe = 0;
        $nomi = Db::righe("SELECT table_name AS t FROM information_schema.tables
                           WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name");
        foreach (array_column($nomi, 't') as $t) {
            if (in_array($t, self::ESCLUSE, true) || !preg_match('/^[a-z_]+$/', $t)) {
                continue;
            }
            $dati = Db::righe("SELECT * FROM `$t`");
            foreach (self::COLONNE_ESCLUSE[$t] ?? [] as $col) {
                foreach ($dati as &$r) {
                    unset($r[$col]);
                }
                unset($r);
            }
            $tabelle[$t] = $dati;
            $righe += count($dati);
        }
        $json = json_encode($tabelle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return (int) Db::transazione(static function () use ($json, $righe): int {
            Db::esegui('INSERT INTO backup_dati (versione_app, righe, contenuto) VALUES (?, ?, ?)', [GIC_VERSIONE, $righe, $json]);
            $id = (int) Db::pdo()->lastInsertId();
            Db::esegui('DELETE FROM backup_dati WHERE id NOT IN (SELECT id FROM (SELECT id FROM backup_dati ORDER BY id DESC LIMIT '
                . self::CONSERVATE . ') AS ultime)');
            return $id;
        });
    }

    /**
     * Il file da scaricare: nome e contenuto, nel formato dell'originale.
     *
     * @return array{nome:string, json:string}|null
     */
    public static function file(int $id): ?array
    {
        Permessi::esigiAdmin();
        $r = Db::riga('SELECT creato_il, versione_app, contenuto FROM backup_dati WHERE id = ?', [$id]);
        if ($r === null) {
            return null;
        }
        $quando = new DateTimeImmutable((string) $r['creato_il'], new DateTimeZone('UTC'));
        $locale = $quando->setTimezone(new DateTimeZone(date_default_timezone_get()));
        $json = '{"formato":"gestionale-speleo-backup","versione_app":'
            . json_encode($r['versione_app'], JSON_UNESCAPED_UNICODE)
            . ',"creato_il":' . json_encode($quando->format(DATE_ATOM))
            . ',"tabelle":' . $r['contenuto'] . '}';
        return ['nome' => 'backup_' . self::sigla() . '_' . $locale->format('Y-m-d_Hi') . '.json', 'json' => $json];
    }

    public static function elimina(int $id): void
    {
        Permessi::esigiAdmin();
        Db::esegui('DELETE FROM backup_dati WHERE id = ?', [$id]);
    }

    /** Il nome del gruppo ridotto a lettere e trattini, per il nome del file. */
    private static function sigla(): string
    {
        $nome = (string) (Configurazione::gruppo()['nome_gruppo'] ?? '');
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome) : $nome;
        $sigla = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
        return $sigla !== '' ? $sigla : 'gestionale';
    }
}
