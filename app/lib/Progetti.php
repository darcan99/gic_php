<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Progetti.php
 *  Descrizione ..: Progetti e loro uscite.
 *
 *                  Policy 4–5: leggere e scrivere è per ogni utente
 *                  collegato. R-COMP-1 come per le attività.
 *
 *                  R-USC-1 (era nella pagina React, qui nel server): chi
 *                  partecipa a un'uscita entra nei partecipanti del
 *                  progetto. R-USC-2: chi viene tolto da un'uscita (o
 *                  perde l'uscita eliminata) e non compare in nessun'altra
 *                  uscita del progetto si PROPONE per la rimozione dal
 *                  progetto; la decisione resta a chi usa la pagina.
 *  Versione .....: 0.23.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.23.0 2026-12-23  D.Candela  Progetti e uscite li modifica chi li ha compilati, e le uscite anche chi ha compilato il progetto (R-REL-1).
 * ============================================================================
 */

final class Progetti
{
    public const TIPI = [
        'Battuta di zona', 'Corso', 'Esplorazione/scavo', 'Fotografia', 'Palestra',
        'Ricerca scientifica', 'Rilievo', 'Speleo-gita/postcorso', 'Stage',
    ];
    public const TIPI_USCITA = [
        'Battuta di zona', 'Escursione in grotta', 'Esplorazione/scavo', 'Fotografia',
        'Palestra', 'Ricerca scientifica', 'Rilievo',
    ];
    public const STATI = ['aperti' => 'Aperti', 'chiusi' => 'Chiusi', 'tutti' => 'Tutti'];

    /** progetti_v dell'originale. */
    private const SQL = "SELECT p.*, s.label_socio,
                CONCAT_WS(' ', DATE_FORMAT(p.data_inizio_progetto, '%Y/%m/%d'), p.tipo_progetto, NULLIF(p.topos_progetto, '')) AS label_progetto
           FROM progetti p LEFT JOIN soci s ON s.id_socio = p.id_socio";

    // ---------------------------------------------------------------- progetti

    /**
     * @param array{testo?:string,anno?:string,tipo?:string,stato?:string} $filtri
     * @return list<array<string,mixed>>
     */
    public static function elenco(array $filtri = []): array
    {
        Permessi::esigiAccesso();
        $dove = [];
        $par = [];
        $stato = $filtri['stato'] ?? 'aperti';
        if ($stato === 'aperti' || $stato === 'chiusi') {
            $dove[] = 'x.chiuso = ' . ($stato === 'chiusi' ? 1 : 0);
        }
        if (preg_match('/^\d{4}$/', $filtri['anno'] ?? '')) {
            $dove[] = 'x.anno_progetto = ?';
            $par[] = (int) $filtri['anno'];
        }
        if (($filtri['tipo'] ?? '') !== '') {
            $dove[] = 'x.tipo_progetto = ?';
            $par[] = $filtri['tipo'];
        }
        $testo = trim($filtri['testo'] ?? '');
        if ($testo !== '') {
            $dove[] = "CONCAT_WS(' ', x.label_progetto, x.descrizione_progetto, x.tipo_progetto, x.topos_progetto, x.label_socio, x.organizzatore) LIKE ?";
            $par[] = '%' . addcslashes($testo, '%_\\') . '%';
        }
        return Db::righe(
            'SELECT x.*, ' . Partecipanti::sqlNomi('progetto', 'x.id_progetto') . ' AS partecipanti
               FROM (' . self::SQL . ') x'
            . ($dove !== [] ? ' WHERE ' . implode(' AND ', $dove) : '')
            . ' ORDER BY x.data_inizio_progetto DESC, x.id_progetto',
            $par
        );
    }

    /** @return list<int> */
    public static function anni(): array
    {
        return array_map('intval', array_column(Db::righe(
            'SELECT DISTINCT anno_progetto AS a FROM progetti WHERE anno_progetto IS NOT NULL ORDER BY a DESC'), 'a'));
    }

    /** Per la scelta del progetto nella trasformazione di un'attività. @return list<array<string,mixed>> */
    public static function perScelta(): array
    {
        return Db::righe('SELECT id_progetto, descrizione_progetto, anno_progetto, chiuso FROM progetti
                           ORDER BY chiuso, data_inizio_progetto DESC');
    }

    /** @return array<string,mixed>|null */
    public static function scheda(string $id): ?array
    {
        Permessi::esigiAccesso();
        return Db::riga('SELECT * FROM (' . self::SQL . ') x WHERE x.id_progetto = ?', [$id]);
    }

    /**
     * @param array<string,mixed> $d
     * @param array{soci:list<int>,ospiti:list<string>} $partecipanti
     */
    public static function salva(?string $id, array $d, array $partecipanti): string
    {
        Permessi::esigiAccesso();
        $titolo = Campi::testo($d['descrizione_progetto'] ?? '', 65000, 'Titolo');
        if ($titolo === null) {
            throw new RegolaEccezione('Il titolo del progetto è obbligatorio.');
        }
        $inizio = Campi::data($d['data_inizio_progetto'] ?? '', 'La data di inizio è obbligatoria.');
        $fine = Campi::data($d['data_fine_progetto'] ?? '', 'La data di fine non è una data valida.', false);
        if ($fine !== null && $fine < $inizio) {
            throw new RegolaEccezione('La data di fine non può essere anteriore alla data di inizio.');
        }
        $v = [
            'descrizione_progetto' => $titolo,
            'tipo_progetto'        => Campi::testo($d['tipo_progetto'] ?? '', 100, 'Tipo di progetto'),
            'topos_progetto'       => Campi::testo($d['topos_progetto'] ?? '', 255, 'Luogo'),
            'organizzatore'        => Campi::testo($d['organizzatore'] ?? '', 255, 'Referente'),
            'data_inizio_progetto' => $inizio,
            'data_fine_progetto'   => $fine,
            'chiuso'               => ($d['chiuso'] ?? '') === '1' ? 1 : 0,
            'note'                 => Campi::testo($d['note'] ?? '', 65000, 'Note'),
        ];
        return Db::transazione(static function () use ($id, $v, $partecipanti): string {
            if ($id === null) {
                $id = Testo::uuid();
                Db::esegui('INSERT INTO progetti (id_progetto, data_compilazione, id_socio, descrizione_progetto, tipo_progetto, topos_progetto,
                                                  organizzatore, data_inizio_progetto, data_fine_progetto, chiuso, note)
                            VALUES (?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$id, Campi::compilatore(), ...array_values($v)]);
            } else {
                self::esigiModifica($id);
                $insieme = implode(', ', array_map(static fn(string $c): string => "$c = ?", array_keys($v)));
                Db::esegui("UPDATE progetti SET $insieme WHERE id_progetto = ?", [...array_values($v), $id]);
            }
            Partecipanti::salva('progetto', $id, $partecipanti);
            return $id;
        });
    }

    /**
     * Un progetto con uscite o trasferimenti non si elimina (lo impediscono
     * le chiavi esterne, come nell'originale): si propone di chiuderlo.
     */
    public static function elimina(string $id): void
    {
        Permessi::esigiAccesso();
        self::esigiModifica($id);
        $uscite = (int) Db::valore('SELECT COUNT(*) FROM uscite_di_progetto WHERE progetto_padre = ?', [$id]);
        $trasf = (int) Db::valore('SELECT COUNT(*) FROM trasferimento_materiale_progetto WHERE id_progetto = ?', [$id]);
        if ($uscite + $trasf > 0) {
            throw new RegolaEccezione('Il progetto ha ' . ($uscite > 0 ? "$uscite uscite" : '') . ($uscite > 0 && $trasf > 0 ? ' e ' : '')
                . ($trasf > 0 ? "$trasf trasferimenti di materiale" : '')
                . ' collegati: eliminali prima, oppure segna il progetto come chiuso.');
        }
        Db::esegui('DELETE FROM progetti WHERE id_progetto = ?', [$id]);
    }

    public static function segnaChiuso(string $id): void
    {
        Permessi::esigiAccesso();
        self::esigiModifica($id);
        Db::esegui('UPDATE progetti SET chiuso = 1 WHERE id_progetto = ?', [$id]);
    }

    /** @throws RegolaEccezione|AuthEccezione il progetto non c'è, o non è di chi è collegato (R-REL-1) */
    private static function esigiModifica(string $id): void
    {
        $p = Db::riga('SELECT id_socio FROM progetti WHERE id_progetto = ?', [$id]);
        if ($p === null) {
            throw new RegolaEccezione('Progetto non trovato: forse è stato eliminato.');
        }
        Permessi::esigiModificaRelazione($p['id_socio']);
    }

    // ------------------------------------------------------------------ uscite

    /** @return list<array<string,mixed>> dalla più recente */
    public static function uscite(string $idProgetto): array
    {
        Permessi::esigiAccesso();
        return Db::righe(
            'SELECT u.*, s.label_socio, ' . Partecipanti::sqlNomi('uscita', 'u.id_uscita') . ' AS partecipanti
               FROM uscite_di_progetto u LEFT JOIN soci s ON s.id_socio = u.id_socio
              WHERE u.progetto_padre = ? ORDER BY u.data_uscita DESC, u.data_compilazione DESC, u.id_uscita',
            [$idProgetto]
        );
    }

    /** @return array<string,mixed>|null */
    public static function uscita(string $id): ?array
    {
        Permessi::esigiAccesso();
        return Db::riga('SELECT u.*, s.label_socio FROM uscite_di_progetto u LEFT JOIN soci s ON s.id_socio = u.id_socio
                          WHERE u.id_uscita = ?', [$id]);
    }

    /** Precedente e successiva nello stesso progetto. @return array{0:?array,1:?array} */
    public static function usciteVicine(string $idUscita, string $idProgetto): array
    {
        $tutte = Db::righe('SELECT id_uscita, data_uscita FROM uscite_di_progetto WHERE progetto_padre = ?
                             ORDER BY data_uscita IS NULL, data_uscita, data_compilazione, id_uscita', [$idProgetto]);
        $i = array_search($idUscita, array_column($tutte, 'id_uscita'), true);
        return $i === false ? [null, null] : [$tutte[$i - 1] ?? null, $tutte[$i + 1] ?? null];
    }

    /**
     * Registra (id null) o modifica un'uscita, poi R-USC-1 e R-USC-2.
     *
     * @param array<string,mixed> $d
     * @param array{soci:list<int>,ospiti:list<string>} $partecipanti
     * @return array{id:string,aggiunti:list<string>,proposte:list<array{chiave:string,nome:string}>}
     */
    public static function salvaUscita(string $idProgetto, ?string $id, array $d, array $partecipanti): array
    {
        Permessi::esigiAccesso();
        $v = [
            'data_uscita'        => Campi::data($d['data_uscita'] ?? '', "La data dell'uscita è obbligatoria."),
            'tipo_uscita'        => Campi::testo($d['tipo_uscita'] ?? '', 100, 'Tipo di uscita'),
            'topos_uscita'       => Campi::testo($d['topos_uscita'] ?? '', 255, 'Luogo'),
            'descrizione_uscita' => Campi::testo($d['descrizione_uscita'] ?? '', 65000, 'Descrizione'),
            'organizzatore'      => Campi::testo($d['organizzatore'] ?? '', 255, 'Organizzatore'),
            'note'               => Campi::testo($d['note'] ?? '', 65000, 'Note'),
            'link_allegati'      => Campi::link($d['link_allegati'] ?? ''),
        ];
        return Db::transazione(static function () use ($idProgetto, $id, $v, $partecipanti): array {
            $progetto = Db::riga('SELECT id_socio FROM progetti WHERE id_progetto = ? FOR UPDATE', [$idProgetto]);
            if ($progetto === null) {
                throw new RegolaEccezione('Progetto non trovato.');
            }
            $prima = [];
            if ($id === null) {
                $id = Testo::uuid();
                Db::esegui('INSERT INTO uscite_di_progetto (id_uscita, data_compilazione, id_socio, progetto_padre, data_uscita, tipo_uscita,
                                                            topos_uscita, descrizione_uscita, organizzatore, note, link_allegati)
                            VALUES (?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$id, Campi::compilatore(), $idProgetto, ...array_values($v)]);
            } else {
                $u = Db::riga('SELECT id_socio FROM uscite_di_progetto WHERE id_uscita = ? AND progetto_padre = ?', [$id, $idProgetto]);
                if ($u === null) {
                    throw new RegolaEccezione('Uscita non trovata in questo progetto.');
                }
                Permessi::esigiModificaRelazione($u['id_socio'], $progetto['id_socio']);
                $prima = Partecipanti::leggi('uscita', $id);
                $insieme = implode(', ', array_map(static fn(string $c): string => "$c = ?", array_keys($v)));
                Db::esegui("UPDATE uscite_di_progetto SET $insieme WHERE id_uscita = ?", [...array_values($v), $id]);
            }
            Partecipanti::salva('uscita', $id, $partecipanti);
            $dopo = Partecipanti::leggi('uscita', $id);
            $aggiunti = Partecipanti::aggiungi('progetto', $idProgetto, $dopo);
            $tolti = array_values(array_filter($prima, static fn(array $p): bool => !in_array($p['chiave'], array_column($dopo, 'chiave'), true)));
            return ['id' => $id, 'aggiunti' => $aggiunti, 'proposte' => self::proposteRimozione($idProgetto, $tolti, $id)];
        });
    }

    /**
     * Elimina un'uscita; i suoi partecipanti che non sono in altre uscite si
     * propongono per la rimozione dal progetto (R-USC-2).
     *
     * @return list<array{chiave:string,nome:string}>
     */
    public static function eliminaUscita(string $id): array
    {
        Permessi::esigiAccesso();
        return Db::transazione(static function () use ($id): array {
            $u = Db::riga('SELECT u.id_socio, u.progetto_padre, p.id_socio AS id_socio_progetto
                             FROM uscite_di_progetto u LEFT JOIN progetti p ON p.id_progetto = u.progetto_padre
                            WHERE u.id_uscita = ? FOR UPDATE', [$id]);
            if ($u === null) {
                return [];
            }
            Permessi::esigiModificaRelazione($u['id_socio'], $u['id_socio_progetto']);
            $partecipanti = Partecipanti::leggi('uscita', $id);
            Db::esegui('DELETE FROM uscite_di_progetto WHERE id_uscita = ?', [$id]);
            return $u['progetto_padre'] === null ? [] : self::proposteRimozione((string) $u['progetto_padre'], $partecipanti, $id);
        });
    }

    /**
     * Conferma della proposta R-USC-2: toglie dal progetto i partecipanti
     * scelti. Può farlo anche chi ha modificato solo la propria uscita in un
     * progetto altrui, ma non oltre le persone che gli erano state proposte.
     *
     * @param list<string> $proposte le chiavi proposte da salvaUscita() o eliminaUscita()
     */
    public static function togliPartecipanti(string $idProgetto, array $chiavi, array $proposte): void
    {
        Permessi::esigiAccesso();
        $chiavi = array_values(array_filter($chiavi, static fn($c): bool => is_string($c) && in_array($c, $proposte, true)));
        Db::transazione(static fn() => Partecipanti::togli('progetto', $idProgetto, $chiavi));
    }

    /** Uscite con un link ad allegati, dalla più vecchia. @return list<array<string,mixed>> */
    public static function albumUscite(string $idProgetto): array
    {
        return Db::righe("SELECT id_uscita, data_uscita, topos_uscita, link_allegati FROM uscite_di_progetto
                           WHERE progetto_padre = ? AND link_allegati IS NOT NULL AND link_allegati <> ''
                           ORDER BY data_uscita", [$idProgetto]);
    }

    /**
     * Tra i partecipanti tolti, quelli che sono nel progetto e in nessun'altra
     * uscita del progetto.
     *
     * @param list<array{chiave:string,nome:string}> $tolti
     * @return list<array{chiave:string,nome:string}>
     */
    private static function proposteRimozione(string $idProgetto, array $tolti, string $escludiUscita): array
    {
        if ($tolti === []) {
            return [];
        }
        $delProgetto = array_column(Partecipanti::leggi('progetto', $idProgetto), 'chiave');
        $altre = [];
        foreach (Db::righe('SELECT id_uscita FROM uscite_di_progetto WHERE progetto_padre = ? AND id_uscita <> ?', [$idProgetto, $escludiUscita]) as $u) {
            array_push($altre, ...array_column(Partecipanti::leggi('uscita', $u['id_uscita']), 'chiave'));
        }
        $proposte = [];
        foreach ($tolti as $p) {
            if (in_array($p['chiave'], $delProgetto, true) && !in_array($p['chiave'], $altre, true)) {
                $proposte[$p['chiave']] = ['chiave' => $p['chiave'], 'nome' => $p['nome']];
            }
        }
        return array_values($proposte);
    }
}
