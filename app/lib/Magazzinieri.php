<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Magazzinieri.php
 *  Descrizione ..: Magazzinieri: chi fra i soci gestisce il materiale.
 *                  Policy 34–35 (tutti leggono, scrive l'admin), regola
 *                  R-MAG-1 e la vista magazzinieri_v dell'originale.
 *
 *                  Un magazziniere non si elimina se compare in qualche
 *                  trasferimento di materiale: si segna non attivo, così
 *                  lo storico resta leggibile.
 *  Versione .....: 0.4.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

final class Magazzinieri
{
    public const STATI = ['attivi' => 'Attivi', 'non-attivi' => 'Non attivi', 'tutti' => 'Tutti'];

    /**
     * @param array{testo?:string,stato?:string} $filtri
     * @return array<int,array<string,mixed>>
     */
    public static function elenco(array $filtri = []): array
    {
        Permessi::esigiAccesso();
        $dove = [];
        $par = [];
        $stato = $filtri['stato'] ?? 'attivi';
        if ($stato === 'attivi') {
            $dove[] = 'm.attivo = 1';
        } elseif ($stato === 'non-attivi') {
            $dove[] = 'm.attivo = 0';
        }
        $testo = trim((string) ($filtri['testo'] ?? ''));
        if ($testo !== '') {
            $like = '%' . addcslashes($testo, '%_\\') . '%';
            $dove[] = '(s.label_socio LIKE ? OR s.nome LIKE ? OR s.cognome LIKE ?)';
            array_push($par, $like, $like, $like);
        }
        return Db::righe(
            'SELECT m.id_magazziniere, m.id_socio, m.attivo, s.label_socio AS label_magazziniere, s.attivo AS socio_attivo
               FROM magazzinieri m JOIN soci s ON s.id_socio = m.id_socio'
            . ($dove !== [] ? ' WHERE ' . implode(' AND ', $dove) : '')
            . ' ORDER BY s.label_socio',
            $par
        );
    }

    /** @return array<int,array<string,mixed>> soci attivi che non sono già magazzinieri, nemmeno non attivi */
    public static function sociDisponibili(): array
    {
        Permessi::esigiAdmin();
        return Db::righe(
            'SELECT s.id_socio, s.label_socio FROM soci s
              WHERE s.attivo = 1 AND NOT EXISTS (SELECT 1 FROM magazzinieri m WHERE m.id_socio = s.id_socio)
              ORDER BY s.label_socio'
        );
    }

    /** @throws RegolaEccezione */
    public static function crea(int $idSocio): void
    {
        Permessi::esigiAdmin();
        if ($idSocio <= 0) {
            throw new RegolaEccezione('Seleziona un socio.');
        }
        self::esigiSocioAttivo($idSocio);
        try {
            Db::esegui('INSERT INTO magazzinieri (id_socio, attivo) VALUES (?, 1)', [$idSocio]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new RegolaEccezione('Questo socio è già un magazziniere: riattivalo dall\'elenco.');
            }
            throw $e;
        }
        Permessi::dimentica();
    }

    /** @throws RegolaEccezione */
    public static function impostaAttivo(int $idMagazziniere, bool $attivo): void
    {
        Permessi::esigiAdmin();
        $idSocio = Db::valore('SELECT id_socio FROM magazzinieri WHERE id_magazziniere = ?', [$idMagazziniere]);
        if ($idSocio === null) {
            throw new RegolaEccezione('Magazziniere non trovato.');
        }
        if ($attivo) {
            self::esigiSocioAttivo((int) $idSocio);
        }
        Db::esegui('UPDATE magazzinieri SET attivo = ? WHERE id_magazziniere = ?', [(int) $attivo, $idMagazziniere]);
        Permessi::dimentica();
    }

    /** @throws RegolaEccezione */
    public static function elimina(int $idMagazziniere): void
    {
        Permessi::esigiAdmin();
        try {
            $n = Db::esegui('DELETE FROM magazzinieri WHERE id_magazziniere = ?', [$idMagazziniere])->rowCount();
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1451) {
                throw new RegolaEccezione('Il magazziniere è collegato ad attività o trasferimenti: segnalo come non attivo invece di eliminarlo.');
            }
            throw $e;
        }
        if ($n === 0) {
            throw new RegolaEccezione('Magazziniere non trovato.');
        }
        Permessi::dimentica();
    }

    /** R-MAG-1: un magazziniere attivo dev'essere un socio attivo. */
    private static function esigiSocioAttivo(int $idSocio): void
    {
        $attivo = Db::valore('SELECT attivo FROM soci WHERE id_socio = ?', [$idSocio]);
        if ($attivo === null) {
            throw new RegolaEccezione('Socio non trovato.');
        }
        if ((int) $attivo !== 1) {
            throw new RegolaEccezione('Il socio non è attivo: riattivalo prima nella pagina Soci.');
        }
    }
}
