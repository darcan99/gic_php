<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Attivita.php
 *  Descrizione ..: Attività singole (non legate a un progetto): elenco,
 *                  scheda, salvataggio, eliminazione, trasformazione in
 *                  uscita di progetto (R-TRAS-1).
 *
 *                  Policy 1: leggere e scrivere è per ogni utente collegato,
 *                  come nell'originale. R-COMP-1: il compilatore è il socio
 *                  di chi crea la scheda e non cambia più.
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.23.0 2026-12-23  D.Candela  Modifica, eliminazione e trasformazione solo a chi ha compilato l'attività e agli admin (R-REL-1).
 *  0.28.0 2026-12-23  D.Candela  Trasformandola in uscita, il materiale previsto passa al progetto.
 * ============================================================================
 */

final class Attivita
{
    public const TIPI = [
        'Accompagnamento', 'Battuta di zona', 'Esplorazione/scavo', 'Fotografia', 'Gita Sezionale',
        'Palestra', 'Ricerca scientifica', 'Rilievo', 'Uscita ricreativa',
    ];

    /** attivita_v dell'originale, più i nomi dei partecipanti. */
    private const SQL = "SELECT a.*, s.label_socio,
                CONCAT_WS(' ', DATE_FORMAT(a.data_attivita, '%Y/%m/%d'), a.tipo_attivita, NULLIF(a.topos_attivita, '')) AS label_attivita
           FROM attivita a LEFT JOIN soci s ON s.id_socio = a.id_socio";

    /**
     * @param array{testo?:string,anno?:string,tipo?:string} $filtri
     * @return list<array<string,mixed>> dalla più recente
     */
    public static function elenco(array $filtri = []): array
    {
        Permessi::esigiAccesso();
        $dove = [];
        $par = [];
        if (preg_match('/^\d{4}$/', $filtri['anno'] ?? '')) {
            $dove[] = 'YEAR(x.data_attivita) = ?';
            $par[] = (int) $filtri['anno'];
        }
        if (($filtri['tipo'] ?? '') !== '') {
            $dove[] = 'x.tipo_attivita = ?';
            $par[] = $filtri['tipo'];
        }
        $testo = trim($filtri['testo'] ?? '');
        if ($testo !== '') {
            $like = '%' . addcslashes($testo, '%_\\') . '%';
            $dove[] = "CONCAT_WS(' ', x.label_attivita, x.tipo_attivita, x.topos_attivita, x.descrizione_attivita,
                                 x.label_socio, x.organizzatore, x.note) LIKE ?";
            $par[] = $like;
        }
        return Db::righe(
            'SELECT x.*, ' . Partecipanti::sqlNomi('attivita', 'x.id_attivita') . ' AS partecipanti
               FROM (' . self::SQL . ') x'
            . ($dove !== [] ? ' WHERE ' . implode(' AND ', $dove) : '')
            . ' ORDER BY x.data_attivita DESC, x.data_compilazione DESC, x.id_attivita',
            $par
        );
    }

    /** @return list<int> */
    public static function anni(): array
    {
        return array_map('intval', array_column(Db::righe(
            'SELECT DISTINCT YEAR(data_attivita) AS a FROM attivita WHERE data_attivita IS NOT NULL ORDER BY a DESC'), 'a'));
    }

    /** @return array<string,mixed>|null */
    public static function scheda(string $id): ?array
    {
        Permessi::esigiAccesso();
        return Db::riga('SELECT * FROM (' . self::SQL . ') x WHERE x.id_attivita = ?', [$id]);
    }

    /**
     * Precedente e successiva in ordine cronologico, come le frecce del
     * dettaglio nell'originale.
     *
     * @return array{0:?array<string,mixed>,1:?array<string,mixed>}
     */
    public static function vicine(string $id): array
    {
        $tutte = Db::righe('SELECT id_attivita, data_attivita FROM attivita
                             ORDER BY data_attivita IS NULL, data_attivita, data_compilazione, id_attivita');
        $i = array_search($id, array_column($tutte, 'id_attivita'), true);
        if ($i === false) {
            return [null, null];
        }
        return [$tutte[$i - 1] ?? null, $tutte[$i + 1] ?? null];
    }

    /** Righe di movimento del materiale dell'attività (per i messaggi di conferma). */
    public static function contaMovimenti(string $id): int
    {
        return (int) Db::valore('SELECT COUNT(*) FROM dettaglio_trasferimento_attivita d
                                   JOIN trasferimento_materiale_attivita t USING (id_trasferimento_materiale_attivita)
                                  WHERE t.id_attivita = ?', [$id]);
    }

    /**
     * Crea (id null) o modifica un'attività con i suoi partecipanti.
     *
     * @param array<string,mixed> $d
     * @param array{soci:list<int>,ospiti:list<string>} $partecipanti
     */
    public static function salva(?string $id, array $d, array $partecipanti): string
    {
        Permessi::esigiAccesso();
        $v = [
            'data_attivita'        => Campi::data($d['data_attivita'] ?? '', "La data dell'attività è obbligatoria."),
            'tipo_attivita'        => Campi::testo($d['tipo_attivita'] ?? '', 100, 'Tipo di attività'),
            'topos_attivita'       => Campi::testo($d['topos_attivita'] ?? '', 255, 'Luogo'),
            'descrizione_attivita' => Campi::testo($d['descrizione_attivita'] ?? '', 65000, 'Descrizione'),
            'organizzatore'        => Campi::testo($d['organizzatore'] ?? '', 255, 'Organizzatore'),
            'note'                 => Campi::testo($d['note'] ?? '', 65000, 'Note'),
            'link_allegati'        => Campi::link($d['link_allegati'] ?? ''),
        ];
        return Db::transazione(static function () use ($id, $v, $partecipanti): string {
            if ($id === null) {
                $id = Testo::uuid();
                Db::esegui('INSERT INTO attivita (id_attivita, data_compilazione, id_socio, data_attivita, tipo_attivita, topos_attivita,
                                                  descrizione_attivita, organizzatore, note, link_allegati)
                            VALUES (?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?)', [$id, Campi::compilatore(), ...array_values($v)]);
            } else {
                $a = Db::riga('SELECT id_socio FROM attivita WHERE id_attivita = ? FOR UPDATE', [$id]);
                if ($a === null) {
                    throw new RegolaEccezione('Attività non trovata: forse è stata eliminata o trasformata.');
                }
                Permessi::esigiModificaRelazione($a['id_socio']);
                $insieme = implode(', ', array_map(static fn(string $c): string => "$c = ?", array_keys($v)));
                Db::esegui("UPDATE attivita SET $insieme WHERE id_attivita = ?", [...array_values($v), $id]);
            }
            Partecipanti::salva('attivita', $id, $partecipanti);
            return $id;
        });
    }

    /** Elimina l'attività; i trasferimenti di materiale vanno con lei (come nell'originale). */
    public static function elimina(string $id): void
    {
        Permessi::esigiAccesso();
        $a = Db::riga('SELECT id_socio FROM attivita WHERE id_attivita = ?', [$id]);
        if ($a === null) {
            return;
        }
        Permessi::esigiModificaRelazione($a['id_socio']);
        Db::esegui('DELETE FROM attivita WHERE id_attivita = ?', [$id]);
    }

    /**
     * R-TRAS-1: l'attività diventa un'uscita di progetto, su un progetto
     * esistente (i partecipanti si aggiungono a quelli del progetto) o su uno
     * nuovo. L'uscita prende tutti i campi e il compilatore dell'attività; i
     * trasferimenti di materiale passano al progetto; l'attività si elimina.
     *
     * @param bool $appenaCreata true solo dalla pianificazione, che trasforma
     *        l'attività creata un attimo prima: anche chi non ha un socio
     *        collegato (nessun compilatore) deve poterla registrare così
     * @return string l'id del progetto
     */
    public static function trasformaInUscita(string $id, ?string $idProgetto, string $titolo, string $tipo, bool $appenaCreata = false): string
    {
        Permessi::esigiAccesso();
        return Db::transazione(static function () use ($id, $idProgetto, $titolo, $tipo, $appenaCreata): string {
            $a = Db::riga('SELECT * FROM attivita WHERE id_attivita = ? FOR UPDATE', [$id]);
            if ($a === null) {
                throw new RegolaEccezione('Attività non trovata (forse già trasformata o eliminata).');
            }
            if (!$appenaCreata) {
                Permessi::esigiModificaRelazione($a['id_socio']);
            }
            $partecipanti = Partecipanti::leggi('attivita', $id);
            if ($idProgetto === null) {
                $titolo = trim($titolo);
                if ($titolo === '') {
                    throw new RegolaEccezione('Il titolo del nuovo progetto è obbligatorio.');
                }
                $idProgetto = Testo::uuid();
                Db::esegui('INSERT INTO progetti (id_progetto, data_compilazione, tipo_progetto, topos_progetto, descrizione_progetto,
                                                  id_socio, organizzatore, data_inizio_progetto, chiuso)
                            VALUES (?, CURDATE(), ?, ?, ?, ?, ?, ?, 0)',
                    [$idProgetto, Campi::testo($tipo, 100, 'Tipo di progetto'), $a['topos_attivita'], mb_substr($titolo, 0, 65000),
                     $a['id_socio'], $a['organizzatore'], $a['data_attivita']]);
            } elseif (Db::valore('SELECT 1 FROM progetti WHERE id_progetto = ? FOR UPDATE', [$idProgetto]) === null) {
                throw new RegolaEccezione('Progetto non trovato.');
            }
            Partecipanti::aggiungi('progetto', $idProgetto, $partecipanti);

            $idUscita = Testo::uuid();
            Db::esegui('INSERT INTO uscite_di_progetto (id_uscita, data_compilazione, progetto_padre, data_uscita, tipo_uscita, topos_uscita,
                                                        descrizione_uscita, id_socio, organizzatore, note, link_allegati)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$idUscita, $a['data_compilazione'], $idProgetto, $a['data_attivita'], $a['tipo_attivita'], $a['topos_attivita'],
                 $a['descrizione_attivita'], $a['id_socio'], $a['organizzatore'], $a['note'], $a['link_allegati']]);
            Partecipanti::aggiungi('uscita', $idUscita, $partecipanti);

            foreach (Db::righe('SELECT * FROM trasferimento_materiale_attivita WHERE id_attivita = ?', [$id]) as $t) {
                $nuovo = Testo::uuid();
                Db::esegui('INSERT INTO trasferimento_materiale_progetto (id_trasferimento_materiale_progetto, id_progetto, id_magazziniere, id_socio)
                            VALUES (?, ?, ?, ?)', [$nuovo, $idProgetto, $t['id_magazziniere'], $t['id_socio']]);
                foreach (Db::righe('SELECT * FROM dettaglio_trasferimento_attivita WHERE id_trasferimento_materiale_attivita = ?',
                                   [$t['id_trasferimento_materiale_attivita']]) as $r) {
                    Db::esegui('INSERT INTO dettaglio_trasferimento_progetti (id_dettaglio_progetto, id_trasferimento_materiale_progetto,
                                    data_trasferimento_materiale, ingresso_uscita, codice_articolo, pezzi_consegnati, pezzi_restituiti)
                                VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [Testo::uuid(), $nuovo, $r['data_trasferimento_materiale'], $r['ingresso_uscita'], $r['codice_articolo'],
                         $r['pezzi_consegnati'], $r['pezzi_restituiti']]);
                }
            }
            Movimentazione::prevedi('progetto', $idProgetto, array_map('intval', array_column(
                Db::righe('SELECT codice_articolo, quantita FROM materiale_previsto WHERE id_attivita = ?', [$id]), 'quantita', 'codice_articolo')));
            Db::esegui('DELETE FROM attivita WHERE id_attivita = ?', [$id]);
            Movimentazione::verificaInGiro('progetto', $idProgetto);
            return $idProgetto;
        });
    }
}
