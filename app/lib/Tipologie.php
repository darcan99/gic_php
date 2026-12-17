<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Tipologie.php
 *  Descrizione ..: Tipologie degli articoli (corde, moschettoni…), policy
 *                  14–17 e regola R-MAG-3.
 *
 *                  Il codice della tipologia (6 lettere) è l'inizio del
 *                  codice di ogni suo articolo: per questo non si cambia
 *                  quando ci sono articoli, mentre il nome sì.
 *  Versione .....: 0.17.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.17.0 2026-12-17  D.Candela  Vita in anni della tipologia (R-MAG-5).
 * ============================================================================
 */

final class Tipologie
{
    /** @return array<int,array<string,mixed>> con il numero di articoli di ciascuna */
    public static function elenco(): array
    {
        Permessi::esigiAccesso();
        return Db::righe(
            'SELECT t.codice_tipologia, t.tipologia, t.vita_anni, COUNT(m.codice_articolo) AS n_articoli
               FROM tipologia_materiale t
               LEFT JOIN materiale m ON m.codice_tipologia = t.codice_tipologia
              GROUP BY t.codice_tipologia, t.tipologia, t.vita_anni
              ORDER BY t.tipologia'
        );
    }

    /**
     * Crea (originale null) o modifica una tipologia.
     *
     * @throws RegolaEccezione
     */
    public static function salva(?string $originale, string $codice, string $nome, string $vita = ''): void
    {
        Permessi::esigi('tipi_articolo');
        $codice = strtoupper(trim($codice));
        $nome = trim($nome);
        if (!preg_match('/^[A-Z]{6}$/', $codice)) {
            throw new RegolaEccezione('Il codice deve essere di esattamente 6 lettere, senza cifre né simboli.');
        }
        if ($nome === '') {
            throw new RegolaEccezione('Il nome del tipo è obbligatorio.');
        }
        if (mb_strlen($nome) > 100) {
            throw new RegolaEccezione('Il nome del tipo non può superare i 100 caratteri.');
        }
        $vita = trim($vita);
        if ($vita !== '' && (!ctype_digit($vita) || (int) $vita < 1 || (int) $vita > 50)) {
            throw new RegolaEccezione('La vita è un numero di anni da 1 a 50 (vuoto = nessun limite).');
        }
        $vita = $vita === '' ? null : (int) $vita;
        try {
            if ($originale === null) {
                Db::esegui('INSERT INTO tipologia_materiale (codice_tipologia, tipologia, vita_anni) VALUES (?, ?, ?)', [$codice, $nome, $vita]);
                return;
            }
            Db::transazione(static function () use ($originale, $codice, $nome, $vita): void {
                $prima = Db::riga('SELECT tipologia FROM tipologia_materiale WHERE codice_tipologia = ? FOR UPDATE', [$originale]);
                if ($prima === null) {
                    throw new RegolaEccezione('Tipologia non trovata.');
                }
                // R-MAG-3, modifica: la chiave esterna propagherebbe il nuovo
                // codice agli articoli, ma i loro codici lo contengono già.
                $n = (int) Db::valore('SELECT COUNT(*) FROM materiale WHERE codice_tipologia = ?', [$originale]);
                if ($codice !== $originale && $n > 0) {
                    throw new RegolaEccezione("Il codice del tipo \"{$prima['tipologia']}\" non si può cambiare: esistono $n articoli di questo tipo (puoi cambiare il nome).");
                }
                Db::esegui('UPDATE tipologia_materiale SET codice_tipologia = ?, tipologia = ?, vita_anni = ? WHERE codice_tipologia = ?',
                    [$codice, $nome, $vita, $originale]);
            });
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new RegolaEccezione('Esiste già un tipo con questo codice.');
            }
            throw $e;
        }
    }

    /** @throws RegolaEccezione R-MAG-3, eliminazione */
    public static function elimina(string $codice): void
    {
        Permessi::esigi('tipi_articolo');
        $t = Db::riga('SELECT tipologia FROM tipologia_materiale WHERE codice_tipologia = ?', [$codice]);
        if ($t === null) {
            throw new RegolaEccezione('Tipologia non trovata.');
        }
        $n = (int) Db::valore('SELECT COUNT(*) FROM materiale WHERE codice_tipologia = ?', [$codice]);
        if ($n > 0) {
            throw new RegolaEccezione("Impossibile eliminare il tipo \"{$t['tipologia']}\": esistono $n articoli di questo tipo.");
        }
        Db::esegui('DELETE FROM tipologia_materiale WHERE codice_tipologia = ?', [$codice]);
    }
}
