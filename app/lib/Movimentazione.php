<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Movimentazione.php
 *  Descrizione ..: Materiale portato fuori dal magazzino per un'attività o
 *                  un progetto (la «destinazione»).
 *
 *                  Un TRASFERIMENTO è la coppia socio che preleva +
 *                  magazziniere; le sue RIGHE sono consegne (il materiale
 *                  esce) e riconsegne (rientra). «In giro» = consegnati −
 *                  riconsegnati, per destinazione e articolo.
 *
 *                  Regole, controllate qui e non solo nel modulo:
 *                  R-MOV-1  si consegna al massimo la disponibilità
 *                           dell'articolo, e non un articolo rottamato;
 *                  R-MOV-2  si riconsegna al massimo quanto quel socio ha
 *                           ancora in giro in quella destinazione;
 *                  R-GIRO-1/2  dopo ogni scrittura nessun articolo della
 *                           destinazione può restare con saldo negativo
 *                           (erano trigger differiti: qui verificaInGiro()
 *                           prima del COMMIT).
 *
 *                  Leggere è per tutti; scrivere richiede il permesso
 *                  «movimentazione» (policy 18–33).
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.25.0 2026-12-23  D.Candela  destinazioni() e consegna(): consegna diretta dalla scheda dell'articolo (R-MOV-3).
 *  0.26.0 2026-12-23  D.Candela  consegnaMolti(): più articoli in una volta allo stesso socio (R-MOV-4).
 *  0.27.0 2026-12-23  D.Candela  riconsegnaMolti(): tutto il materiale di un socio in una volta (R-MOV-5).
 *  0.28.0 2026-12-23  D.Candela  Materiale previsto dalla pianificazione (R-MOV-6).
 * ============================================================================
 */

final class Movimentazione
{
    /** Le due destinazioni: tabelle e colonne. */
    public const DEST = [
        'attivita' => ['trasf' => 'trasferimento_materiale_attivita', 'padre' => 'id_attivita', 'idTrasf' => 'id_trasferimento_materiale_attivita',
                       'dett' => 'dettaglio_trasferimento_attivita', 'idDett' => 'id_dettaglio_attivita', 'tabPadre' => 'attivita', 'nome' => 'attività',
                       'nel' => "nell'attività", 'in' => 'in questa attività', 'manca' => 'Attività non trovata.'],
        'progetto' => ['trasf' => 'trasferimento_materiale_progetto', 'padre' => 'id_progetto', 'idTrasf' => 'id_trasferimento_materiale_progetto',
                       'dett' => 'dettaglio_trasferimento_progetti', 'idDett' => 'id_dettaglio_progetto', 'tabPadre' => 'progetti', 'nome' => 'progetto',
                       'nel' => 'nel progetto', 'in' => 'in questo progetto', 'manca' => 'Progetto non trovato.'],
    ];

    /** Quante attività si propongono nella consegna diretta. */
    public const ATTIVITA_RECENTI = 100;

    // ---------------------------------------------------------------- lettura

    /**
     * I trasferimenti di una destinazione con le loro righe, dal più recente.
     *
     * @return list<array<string,mixed>> id, id_socio, socio, id_magazziniere, magazziniere, righe, consegnati, riconsegnati
     */
    public static function trasferimenti(string $tipo, string $idDest): array
    {
        Permessi::esigiAccesso();
        $c = self::cfg($tipo);
        $trasf = Db::righe(
            "SELECT t.{$c['idTrasf']} AS id, t.id_socio, s.label_socio AS socio, t.id_magazziniere, sm.label_socio AS magazziniere
               FROM {$c['trasf']} t
               LEFT JOIN soci s ON s.id_socio = t.id_socio
               LEFT JOIN magazzinieri m ON m.id_magazziniere = t.id_magazziniere
               LEFT JOIN soci sm ON sm.id_socio = m.id_socio
              WHERE t.{$c['padre']} = ?", [$idDest]);
        $righe = self::righe($tipo, $idDest);
        foreach ($trasf as &$t) {
            $t['righe'] = array_values(array_filter($righe, static fn(array $r): bool => $r['id_trasferimento'] === $t['id']));
            $t['consegnati'] = array_sum(array_map(static fn(array $r): int => (int) $r['pezzi_consegnati'], $t['righe']));
            $t['riconsegnati'] = array_sum(array_map(static fn(array $r): int => (int) $r['pezzi_restituiti'], $t['righe']));
            $date = array_filter(array_column($t['righe'], 'data'));
            $t['prima_data'] = $date === [] ? '' : min($date);
        }
        unset($t);
        usort($trasf, static fn(array $a, array $b): int => strcmp($b['prima_data'], $a['prima_data']) ?: strcmp($a['id'], $b['id']));
        return $trasf;
    }

    /** @return list<array<string,mixed>> tutte le righe della destinazione, dalla più recente */
    public static function righe(string $tipo, string $idDest): array
    {
        $c = self::cfg($tipo);
        return Db::righe(
            "SELECT d.{$c['idDett']} AS id, d.{$c['idTrasf']} AS id_trasferimento, d.data_trasferimento_materiale AS data,
                    d.ingresso_uscita, d.codice_articolo, COALESCE(d.pezzi_consegnati, 0) AS pezzi_consegnati,
                    COALESCE(d.pezzi_restituiti, 0) AS pezzi_restituiti, d.numero_per_in_giro, a.label_articolo
               FROM {$c['dett']} d
               JOIN {$c['trasf']} t ON t.{$c['idTrasf']} = d.{$c['idTrasf']}
               LEFT JOIN (" . Magazzino::sqlArticoli() . ") a ON a.codice_articolo = d.codice_articolo
              WHERE t.{$c['padre']} = ?
              ORDER BY d.data_trasferimento_materiale DESC, a.label_articolo", [$idDest]);
    }

    /**
     * Per articolo: consegnati, riconsegnati, ancora in giro.
     *
     * @return list<array<string,mixed>>
     */
    public static function riepilogo(string $tipo, string $idDest): array
    {
        $c = self::cfg($tipo);
        return Db::righe(
            "SELECT d.codice_articolo, a.label_articolo, SUM(COALESCE(d.pezzi_consegnati, 0)) AS consegnati,
                    SUM(COALESCE(d.pezzi_restituiti, 0)) AS riconsegnati, SUM(d.numero_per_in_giro) AS in_giro
               FROM {$c['dett']} d
               JOIN {$c['trasf']} t ON t.{$c['idTrasf']} = d.{$c['idTrasf']}
               LEFT JOIN (" . Magazzino::sqlArticoli() . ") a ON a.codice_articolo = d.codice_articolo
              WHERE t.{$c['padre']} = ? AND d.codice_articolo IS NOT NULL
              GROUP BY d.codice_articolo, a.label_articolo ORDER BY a.label_articolo, d.codice_articolo", [$idDest]);
    }

    /** @return array<string,mixed>|null id, id_padre, id_socio, socio, id_magazziniere */
    public static function trasferimento(string $tipo, string $idTrasf): ?array
    {
        Permessi::esigiAccesso();
        $c = self::cfg($tipo);
        return Db::riga("SELECT t.{$c['idTrasf']} AS id, t.{$c['padre']} AS id_padre, t.id_socio, s.label_socio AS socio, t.id_magazziniere
                           FROM {$c['trasf']} t LEFT JOIN soci s ON s.id_socio = t.id_socio WHERE t.{$c['idTrasf']} = ?", [$idTrasf]);
    }

    /** @return array<string,mixed>|null la riga con il suo trasferimento */
    public static function riga(string $tipo, string $idRiga): ?array
    {
        Permessi::esigiAccesso();
        $c = self::cfg($tipo);
        return Db::riga("SELECT d.{$c['idDett']} AS id, d.{$c['idTrasf']} AS id_trasferimento, t.{$c['padre']} AS id_padre, t.id_socio,
                                t.id_magazziniere, d.data_trasferimento_materiale AS data, d.ingresso_uscita, d.codice_articolo,
                                d.pezzi_consegnati, d.pezzi_restituiti, d.numero_per_in_giro
                           FROM {$c['dett']} d JOIN {$c['trasf']} t ON t.{$c['idTrasf']} = d.{$c['idTrasf']}
                          WHERE d.{$c['idDett']} = ?", [$idRiga]);
    }

    /**
     * Quanto un socio ha in giro in una destinazione, per articolo (somma su
     * tutti i suoi trasferimenti, anche con magazzinieri diversi).
     *
     * @return array<string,int> codice → pezzi, solo i positivi
     */
    public static function inGiroSocio(string $tipo, string $idDest, int $idSocio, ?string $escludiRiga = null): array
    {
        $c = self::cfg($tipo);
        $righe = Db::righe(
            "SELECT d.codice_articolo, SUM(d.numero_per_in_giro) AS g
               FROM {$c['dett']} d JOIN {$c['trasf']} t ON t.{$c['idTrasf']} = d.{$c['idTrasf']}
              WHERE t.{$c['padre']} = ? AND t.id_socio = ? AND d.{$c['idDett']} <> ? AND d.codice_articolo IS NOT NULL
              GROUP BY d.codice_articolo HAVING g > 0", [$idDest, $idSocio, $escludiRiga ?? '']);
        return array_map('intval', array_column($righe, 'g', 'codice_articolo'));
    }

    /** In giro di un articolo nell'intera destinazione. */
    public static function inGiroDestinazione(string $tipo, string $idDest, string $codice, ?string $escludiRiga = null): int
    {
        $c = self::cfg($tipo);
        return (int) Db::valore(
            "SELECT COALESCE(SUM(d.numero_per_in_giro), 0)
               FROM {$c['dett']} d JOIN {$c['trasf']} t ON t.{$c['idTrasf']} = d.{$c['idTrasf']}
              WHERE t.{$c['padre']} = ? AND d.codice_articolo = ? AND d.{$c['idDett']} <> ?", [$idDest, $codice, $escludiRiga ?? '']);
    }

    /** Magazzinieri attivi per la scelta, più quello già impostato. @return list<array{id_magazziniere:int,label:string}> */
    public static function magazzinieriDaProporre(?int $attuale = null): array
    {
        return array_map(static fn(array $r): array => ['id_magazziniere' => (int) $r['id_magazziniere'], 'label' => (string) $r['label']],
            Db::righe('SELECT m.id_magazziniere, s.label_socio AS label FROM magazzinieri m JOIN soci s ON s.id_socio = m.id_socio
                        WHERE m.attivo = 1 OR m.id_magazziniere = ? ORDER BY s.label_socio', [$attuale ?? 0]));
    }

    /** Il magazziniere dell'utente collegato, se è un magazziniere attivo. */
    public static function mioMagazziniere(): ?int
    {
        $socio = Auth::utente()['id_socio'] ?? null;
        $id = $socio === null ? null : Db::valore('SELECT id_magazziniere FROM magazzinieri WHERE id_socio = ? AND attivo = 1', [$socio]);
        return $id === null || $id === false ? null : (int) $id;
    }

    /**
     * Per la scheda dell'articolo: dove è in giro (destinazione e socio) e
     * tutti i suoi movimenti su attività e progetti.
     *
     * @return array{in_giro:list<array<string,mixed>>,movimenti:list<array<string,mixed>>}
     */
    public static function perArticolo(string $codice): array
    {
        Permessi::esigiAccesso();
        $unione = "SELECT 'attivita' AS tipo, t.id_attivita AS id_dest,
                          CONCAT_WS(' ', DATE_FORMAT(a.data_attivita, '%Y/%m/%d'), a.tipo_attivita, NULLIF(a.topos_attivita, '')) AS destinazione,
                          d.data_trasferimento_materiale AS data, d.ingresso_uscita, d.numero_per_in_giro, t.id_socio, t.id_magazziniere
                     FROM dettaglio_trasferimento_attivita d
                     JOIN trasferimento_materiale_attivita t USING (id_trasferimento_materiale_attivita)
                     JOIN attivita a ON a.id_attivita = t.id_attivita
                    WHERE d.codice_articolo = ?
                   UNION ALL
                   SELECT 'progetto', t.id_progetto,
                          CONCAT_WS(' ', DATE_FORMAT(p.data_inizio_progetto, '%Y/%m/%d'), p.tipo_progetto, NULLIF(p.topos_progetto, '')),
                          d.data_trasferimento_materiale, d.ingresso_uscita, d.numero_per_in_giro, t.id_socio, t.id_magazziniere
                     FROM dettaglio_trasferimento_progetti d
                     JOIN trasferimento_materiale_progetto t USING (id_trasferimento_materiale_progetto)
                     JOIN progetti p ON p.id_progetto = t.id_progetto
                    WHERE d.codice_articolo = ?";
        $inGiro = Db::righe("SELECT u.tipo, u.id_dest, u.destinazione, s.label_socio AS socio, SUM(u.numero_per_in_giro) AS pezzi
                               FROM ($unione) u LEFT JOIN soci s ON s.id_socio = u.id_socio
                              GROUP BY u.tipo, u.id_dest, u.destinazione, u.id_socio, s.label_socio HAVING pezzi > 0
                              ORDER BY u.destinazione DESC, s.label_socio", [$codice, $codice]);
        $movimenti = Db::righe("SELECT u.*, s.label_socio AS socio, sm.label_socio AS magazziniere
                                  FROM ($unione) u LEFT JOIN soci s ON s.id_socio = u.id_socio
                                  LEFT JOIN magazzinieri m ON m.id_magazziniere = u.id_magazziniere
                                  LEFT JOIN soci sm ON sm.id_socio = m.id_socio
                                 ORDER BY u.data DESC, u.destinazione", [$codice, $codice]);
        return ['in_giro' => $inGiro, 'movimenti' => $movimenti];
    }

    // -------------------------------------------------------------- scrittura

    /** Crea (idTrasf null) o modifica un trasferimento. Il socio che preleva è obbligatorio. */
    public static function salvaTrasferimento(string $tipo, string $idDest, ?string $idTrasf, int $idSocio, ?int $idMagazziniere): string
    {
        Permessi::esigi('movimentazione');
        $c = self::cfg($tipo);
        if ($idSocio <= 0 || Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [$idSocio]) === null) {
            throw new RegolaEccezione('Il socio che preleva è obbligatorio.');
        }
        if ($idMagazziniere !== null && Db::valore('SELECT 1 FROM magazzinieri WHERE id_magazziniere = ?', [$idMagazziniere]) === null) {
            throw new RegolaEccezione('Magazziniere non trovato.');
        }
        return Db::transazione(static function () use ($c, $tipo, $idDest, $idTrasf, $idSocio, $idMagazziniere): string {
            self::bloccaDestinazione($tipo, $idDest);
            if ($idTrasf === null) {
                $idTrasf = Testo::uuid();
                Db::esegui("INSERT INTO {$c['trasf']} ({$c['idTrasf']}, {$c['padre']}, id_socio, id_magazziniere) VALUES (?, ?, ?, ?)",
                    [$idTrasf, $idDest, $idSocio, $idMagazziniere]);
            } else {
                $padre = Db::valore("SELECT {$c['padre']} FROM {$c['trasf']} WHERE {$c['idTrasf']} = ?", [$idTrasf]);
                if ($padre !== $idDest) {
                    throw new RegolaEccezione('Trasferimento non trovato.');
                }
                Db::esegui("UPDATE {$c['trasf']} SET id_socio = ?, id_magazziniere = ? WHERE {$c['idTrasf']} = ?", [$idSocio, $idMagazziniere, $idTrasf]);
            }
            return $idTrasf;
        });
    }

    public static function eliminaTrasferimento(string $tipo, string $idTrasf): void
    {
        Permessi::esigi('movimentazione');
        $c = self::cfg($tipo);
        Db::transazione(static function () use ($c, $tipo, $idTrasf): void {
            $padre = Db::valore("SELECT {$c['padre']} FROM {$c['trasf']} WHERE {$c['idTrasf']} = ?", [$idTrasf]);
            if ($padre === null || $padre === false) {
                return;
            }
            self::bloccaDestinazione($tipo, (string) $padre);
            Db::esegui("DELETE FROM {$c['trasf']} WHERE {$c['idTrasf']} = ?", [$idTrasf]);
            self::verificaInGiro($tipo, (string) $padre,
                "Impossibile eliminare il trasferimento: l'articolo «%s» risulterebbe in giro %d pezzi {$c['nel']} (riconsegne già registrate). Elimina o modifica prima le riconsegne.");
        });
    }

    /**
     * Registra (idRiga null) o modifica una consegna nel trasferimento dato.
     * R-MOV-1: al massimo la disponibilità; in modifica i pezzi della riga
     * stessa tornano disponibili, e la quantità originale si può sempre
     * riconfermare.
     */
    public static function salvaConsegna(string $tipo, string $idTrasf, ?string $idRiga, string $codice, string $pezzi, string $data): void
    {
        Permessi::esigi('movimentazione');
        $c = self::cfg($tipo);
        [$n, $data] = self::validaRiga($pezzi, $data, $codice);
        Db::transazione(static function () use ($c, $tipo, $idTrasf, $idRiga, $codice, $n, $data): void {
            $padre = self::padreDi($tipo, $idTrasf);
            self::bloccaDestinazione($tipo, $padre);
            Db::valore('SELECT 1 FROM materiale WHERE codice_articolo = ? FOR UPDATE', [$codice]);
            $art = Magazzino::articolo($codice);
            if ($art === null) {
                throw new RegolaEccezione('Articolo non trovato.');
            }
            $orig = $idRiga === null ? null : self::riga($tipo, $idRiga);
            if ($idRiga !== null && ($orig === null || $orig['id_padre'] !== $padre || $orig['ingresso_uscita'] !== 'Consegna')) {
                throw new RegolaEccezione('Consegna non trovata in questa destinazione.');
            }
            $stesso = $orig !== null && $orig['codice_articolo'] === $codice;
            if ($art['rottamato'] && !$stesso) {
                throw new RegolaEccezione("L'articolo è rottamato: non si può consegnare.");
            }
            $max = max(0, (int) $art['disponibilita'] + ($stesso ? (int) $orig['numero_per_in_giro'] : 0), $stesso ? (int) $orig['pezzi_consegnati'] : 0);
            if ($n > $max) {
                throw new RegolaEccezione($max === 0
                    ? 'Nessun pezzo disponibile di questo articolo: non è possibile consegnarlo.'
                    : "Puoi consegnare al massimo $max pezzi (disponibilità dell'articolo).");
            }
            if ($idRiga === null) {
                Db::esegui("INSERT INTO {$c['dett']} ({$c['idDett']}, {$c['idTrasf']}, data_trasferimento_materiale, ingresso_uscita, codice_articolo,
                                                       pezzi_consegnati, pezzi_restituiti) VALUES (?, ?, ?, 'Consegna', ?, ?, 0)",
                    [Testo::uuid(), $idTrasf, $data, $codice, $n]);
            } else {
                Db::esegui("UPDATE {$c['dett']} SET data_trasferimento_materiale = ?, codice_articolo = ?, pezzi_consegnati = ? WHERE {$c['idDett']} = ?",
                    [$data, $codice, $n, $idRiga]);
            }
            self::verificaInGiro($tipo, $padre,
                'Non puoi modificare questa consegna: per «%s» risulterebbero riconsegnati %d pezzi più di quelli consegnati. Elimina o modifica prima le riconsegne.');
        });
    }

    /**
     * Dove si può consegnare partendo dall'articolo: i progetti aperti e le
     * attività più recenti (per le altre si passa dalla loro scheda).
     *
     * @return array{progetto:list<array{id:string,nome:string}>,attivita:list<array{id:string,nome:string}>}
     */
    public static function destinazioni(): array
    {
        Permessi::esigi('movimentazione');
        return [
            'progetto' => Db::righe("SELECT id_progetto AS id, COALESCE(NULLIF(TRIM(descrizione_progetto), ''),
                                             CONCAT_WS(' ', DATE_FORMAT(data_inizio_progetto, '%d/%m/%Y'), tipo_progetto, topos_progetto)) AS nome FROM progetti WHERE chiuso = 0
                                      ORDER BY data_inizio_progetto DESC, descrizione_progetto"),
            'attivita' => Db::righe("SELECT id_attivita AS id, CONCAT_WS(' ', DATE_FORMAT(data_attivita, '%d/%m/%Y'), tipo_attivita, NULLIF(topos_attivita, '')) AS nome
                                       FROM attivita ORDER BY data_attivita DESC, data_compilazione DESC, id_attivita LIMIT " . self::ATTIVITA_RECENTI),
        ];
    }

    /**
     * R-MOV-3: consegna in un passo solo. Va nel trasferimento di quel socio
     * con quel magazziniere, creato se non c'è; poi vale R-MOV-1. Se la
     * consegna è rifiutata non resta un trasferimento vuoto.
     */
    public static function consegna(string $tipo, string $idDest, int $idSocio, ?int $idMagazziniere, string $codice, string $pezzi, string $data): void
    {
        self::consegnaMolti($tipo, $idDest, null, $idSocio, $idMagazziniere, [$codice => $pezzi], $data);
    }

    /**
     * R-MOV-4: più articoli allo stesso socio in una volta, o tutti o
     * nessuno. Con $idTrasf vanno in quel trasferimento; senza, in quello di
     * quel socio con quel magazziniere, creato se non c'è.
     *
     * @param array<int|string,string> $pezzi codice articolo => pezzi (vuoto o 0: articolo non scelto)
     * @return int quanti articoli consegnati
     */
    public static function consegnaMolti(string $tipo, string $idDest, ?string $idTrasf, int $idSocio, ?int $idMagazziniere, array $pezzi, string $data): int
    {
        Permessi::esigi('movimentazione');
        $pezzi = self::almenoUno($pezzi);
        $c = self::cfg($tipo);
        Db::transazione(static function () use ($c, $tipo, $idDest, $idTrasf, $idSocio, $idMagazziniere, $pezzi, $data): void {
            self::bloccaDestinazione($tipo, $idDest);
            if ($idTrasf === null) {
                $trovato = Db::valore("SELECT {$c['idTrasf']} FROM {$c['trasf']} WHERE {$c['padre']} = ? AND id_socio = ? AND id_magazziniere <=> ? ORDER BY {$c['idTrasf']} LIMIT 1",
                    [$idDest, $idSocio, $idMagazziniere]);
                $idTrasf = is_string($trovato) ? $trovato : self::salvaTrasferimento($tipo, $idDest, null, $idSocio, $idMagazziniere);
            } elseif (self::padreDi($tipo, $idTrasf) !== $idDest) {
                throw new RegolaEccezione('Trasferimento non trovato.');
            }
            self::perOgni($pezzi, static fn(string $codice, string $n) => self::salvaConsegna($tipo, $idTrasf, null, $codice, $n, $data));
            // R-MOV-6: quello che è uscito non è più da portare.
            foreach ($pezzi as $codice => $n) {
                Db::esegui("DELETE FROM materiale_previsto WHERE {$c['padre']} = ? AND codice_articolo = ? AND quantita <= ?", [$idDest, (string) $codice, (int) $n]);
                Db::esegui("UPDATE materiale_previsto SET quantita = quantita - ? WHERE {$c['padre']} = ? AND codice_articolo = ?", [(int) $n, $idDest, (string) $codice]);
            }
        });
        return count($pezzi);
    }

    // --------------------------------------------- materiale previsto (R-MOV-6)

    /** Quello che la pianificazione diceva di portare e non è ancora uscito. @return list<array<string,mixed>> */
    public static function previsto(string $tipo, string $idDest): array
    {
        Permessi::esigiAccesso();
        $c = self::cfg($tipo);
        return Db::righe("SELECT p.codice_articolo, p.quantita, m.label_articolo, m.disponibilita, m.rottamato FROM materiale_previsto p
                             JOIN (" . Magazzino::sqlArticoli() . ") m ON m.codice_articolo = p.codice_articolo
                            WHERE p.{$c['padre']} = ? ORDER BY m.label_articolo, p.codice_articolo", [$idDest]);
    }

    /** Aggiunge del materiale previsto; se l'articolo c'è già, le quantità si sommano. @param array<string,int> $pezzi */
    public static function prevedi(string $tipo, string $idDest, array $pezzi): void
    {
        Permessi::esigiAccesso();
        $c = self::cfg($tipo);
        foreach ($pezzi as $codice => $n) {
            if ($n > 0) {
                Db::esegui("INSERT INTO materiale_previsto (id_riga, {$c['padre']}, codice_articolo, quantita) VALUES (?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE quantita = quantita + VALUES(quantita)", [Testo::uuid(), $idDest, (string) $codice, $n]);
            }
        }
    }

    /** «Non serve più». */
    public static function scartaPrevisto(string $tipo, string $idDest): void
    {
        Permessi::esigi('movimentazione');
        $c = self::cfg($tipo);
        Db::esegui("DELETE FROM materiale_previsto WHERE {$c['padre']} = ?", [$idDest]);
    }

    /**
     * R-MOV-5: un socio riconsegna più articoli in una volta, o tutti o
     * nessuno. $idTrasf è uno qualunque dei suoi trasferimenti nella
     * destinazione; per ogni articolo vale R-MOV-2.
     *
     * @param array<int|string,string> $pezzi codice articolo => pezzi (vuoto o 0: non riconsegnato)
     * @return int quanti articoli riconsegnati
     */
    public static function riconsegnaMolti(string $tipo, string $idTrasf, array $pezzi, string $data, ?int $magRiceve): int
    {
        Permessi::esigi('movimentazione');
        $pezzi = self::almenoUno($pezzi);
        Db::transazione(static function () use ($tipo, $idTrasf, $pezzi, $data, $magRiceve): void {
            self::perOgni($pezzi, static fn(string $codice, string $n) => self::salvaRiconsegna($tipo, $idTrasf, null, $codice, $n, $data, $magRiceve));
        });
        return count($pezzi);
    }

    /** @param array<int|string,mixed> $pezzi @return array<int|string,string> gli articoli scelti, in ordine di codice */
    private static function almenoUno(array $pezzi): array
    {
        $pezzi = self::scelti($pezzi);
        if ($pezzi === []) {
            throw new RegolaEccezione('Indica i pezzi di almeno un articolo.');
        }
        ksort($pezzi, SORT_STRING); // sempre lo stesso ordine di blocco: due registrazioni insieme non si incrociano
        return $pezzi;
    }

    /** Con più articoli l'errore dice quale non va. @param array<int|string,string> $pezzi */
    private static function perOgni(array $pezzi, callable $registra): void
    {
        foreach ($pezzi as $codice => $n) {
            try {
                $registra((string) $codice, $n);
            } catch (RegolaEccezione $e) {
                throw count($pezzi) === 1 ? $e : new RegolaEccezione((Magazzino::articolo((string) $codice)['label_articolo'] ?? $codice) . " ($codice): " . $e->getMessage());
            }
        }
    }

    /**
     * Gli articoli scelti in un modulo: si scartano le caselle vuote o a zero.
     *
     * @param array<int|string,mixed> $pezzi
     * @return array<int|string,string>
     */
    public static function scelti(array $pezzi): array
    {
        $pezzi = array_map(static fn(mixed $n): string => is_string($n) ? trim($n) : '', $pezzi);
        return array_filter($pezzi, static fn(string $n): bool => $n !== '' && preg_match('/^0+$/', $n) !== 1);
    }

    /**
     * Registra (idRiga null) o modifica una riconsegna del socio del
     * trasferimento dato. La riga va nel trasferimento di quel socio con il
     * magazziniere che riceve, creato se non c'è (come nell'originale).
     * R-MOV-2: al massimo quanto il socio ha in giro, e non oltre l'in giro
     * della destinazione.
     */
    public static function salvaRiconsegna(string $tipo, string $idTrasf, ?string $idRiga, string $codice, string $pezzi, string $data, ?int $magRiceve): void
    {
        Permessi::esigi('movimentazione');
        $c = self::cfg($tipo);
        [$n, $data] = self::validaRiga($pezzi, $data, $codice);
        Db::transazione(static function () use ($c, $tipo, $idTrasf, $idRiga, $codice, $n, $data, $magRiceve): void {
            $padre = self::padreDi($tipo, $idTrasf);
            self::bloccaDestinazione($tipo, $padre);
            $socio = (int) Db::valore("SELECT id_socio FROM {$c['trasf']} WHERE {$c['idTrasf']} = ?", [$idTrasf]);
            if ($idRiga !== null) {
                $orig = self::riga($tipo, $idRiga);
                if ($orig === null || $orig['id_padre'] !== $padre || $orig['ingresso_uscita'] !== 'Riconsegna' || (int) $orig['id_socio'] !== $socio) {
                    throw new RegolaEccezione('Riconsegna non trovata per questo socio.');
                }
            }
            if ($magRiceve !== null && Db::valore('SELECT 1 FROM magazzinieri WHERE id_magazziniere = ?', [$magRiceve]) === null) {
                throw new RegolaEccezione('Magazziniere non trovato.');
            }
            $max = min(self::inGiroDestinazione($tipo, $padre, $codice, $idRiga),
                       self::inGiroSocio($tipo, $padre, $socio, $idRiga)[$codice] ?? 0);
            if ($max <= 0) {
                throw new RegolaEccezione('Questo socio non ha pezzi di questo articolo da riconsegnare.');
            }
            if ($n > $max) {
                throw new RegolaEccezione("Puoi riconsegnare al massimo $max pezzi.");
            }
            $destinazione = Db::valore("SELECT {$c['idTrasf']} FROM {$c['trasf']} WHERE {$c['padre']} = ? AND id_socio = ? AND id_magazziniere <=> ?
                                         ORDER BY {$c['idTrasf']} = ? DESC LIMIT 1", [$padre, $socio, $magRiceve, $idTrasf]);
            if ($destinazione === null || $destinazione === false) {
                $destinazione = Testo::uuid();
                Db::esegui("INSERT INTO {$c['trasf']} ({$c['idTrasf']}, {$c['padre']}, id_socio, id_magazziniere) VALUES (?, ?, ?, ?)",
                    [$destinazione, $padre, $socio, $magRiceve]);
            }
            if ($idRiga === null) {
                Db::esegui("INSERT INTO {$c['dett']} ({$c['idDett']}, {$c['idTrasf']}, data_trasferimento_materiale, ingresso_uscita, codice_articolo,
                                                       pezzi_consegnati, pezzi_restituiti) VALUES (?, ?, ?, 'Riconsegna', ?, 0, ?)",
                    [Testo::uuid(), $destinazione, $data, $codice, $n]);
            } else {
                Db::esegui("UPDATE {$c['dett']} SET {$c['idTrasf']} = ?, data_trasferimento_materiale = ?, codice_articolo = ?, pezzi_restituiti = ?
                             WHERE {$c['idDett']} = ?", [$destinazione, $data, $codice, $n, $idRiga]);
            }
            self::verificaInGiro($tipo, $padre);
        });
    }

    public static function eliminaRiga(string $tipo, string $idRiga): void
    {
        Permessi::esigi('movimentazione');
        $c = self::cfg($tipo);
        Db::transazione(static function () use ($c, $tipo, $idRiga): void {
            $r = self::riga($tipo, $idRiga);
            if ($r === null) {
                throw new RegolaEccezione('Movimento non trovato (forse già eliminato). Ricarica la pagina.');
            }
            self::bloccaDestinazione($tipo, (string) $r['id_padre']);
            Db::esegui("DELETE FROM {$c['dett']} WHERE {$c['idDett']} = ?", [$idRiga]);
            self::verificaInGiro($tipo, (string) $r['id_padre'],
                'Non puoi eliminare questa consegna: per «%s» risultano già riconsegnati %d pezzi in più. Elimina o modifica prima le riconsegne.');
        });
    }

    /**
     * R-GIRO-1/2: nessun articolo della destinazione con saldo negativo. Va
     * chiamata dentro la transazione, dopo le scritture: se lancia, la
     * transazione si annulla.
     *
     * @param string|null $messaggio con %s = articolo e %d = pezzi
     */
    public static function verificaInGiro(string $tipo, string $idDest, ?string $messaggio = null): void
    {
        $c = self::cfg($tipo);
        $r = Db::riga(
            "SELECT d.codice_articolo, COALESCE(a.label_articolo, d.codice_articolo) AS label, SUM(d.numero_per_in_giro) AS totale
               FROM {$c['dett']} d JOIN {$c['trasf']} t ON t.{$c['idTrasf']} = d.{$c['idTrasf']}
               LEFT JOIN (" . Magazzino::sqlArticoli() . ") a ON a.codice_articolo = d.codice_articolo
              WHERE t.{$c['padre']} = ? GROUP BY d.codice_articolo, a.label_articolo HAVING totale < 0 LIMIT 1", [$idDest]);
        if ($r !== null) {
            throw new RegolaEccezione($messaggio !== null
                ? sprintf($messaggio, $r['label'], abs((int) $r['totale']))
                : "Operazione non consentita: {$c['in']} il materiale riconsegnato supererebbe quello consegnato (articolo {$r['label']}, saldo {$r['totale']}).");
        }
    }

    // ---------------------------------------------------------------- interni

    /** @return array<string,string> */
    private static function cfg(string $tipo): array
    {
        return self::DEST[$tipo] ?? throw new RegolaEccezione('Destinazione non riconosciuta.');
    }

    /** @return array{0:int,1:string} */
    private static function validaRiga(string $pezzi, string $data, string $codice): array
    {
        $data = (string) Campi::data($data, 'La data del trasferimento è obbligatoria.');
        if ($codice === '') {
            throw new RegolaEccezione('Seleziona un articolo.');
        }
        if (!preg_match('/^\d{1,6}$/', trim($pezzi)) || (int) $pezzi <= 0) {
            throw new RegolaEccezione('Il numero di pezzi deve essere un intero maggiore di 0.');
        }
        return [(int) $pezzi, $data];
    }

    private static function padreDi(string $tipo, string $idTrasf): string
    {
        $c = self::cfg($tipo);
        $padre = Db::valore("SELECT {$c['padre']} FROM {$c['trasf']} WHERE {$c['idTrasf']} = ?", [$idTrasf]);
        if ($padre === null || $padre === false) {
            throw new RegolaEccezione('Trasferimento non trovato.');
        }
        return (string) $padre;
    }

    /**
     * Blocca la scheda di destinazione per la durata della transazione: due
     * movimenti contemporanei sulla stessa attività o sullo stesso progetto
     * si mettono in fila e il controllo dei saldi vede i dati giusti.
     */
    private static function bloccaDestinazione(string $tipo, string $idDest): void
    {
        $c = self::cfg($tipo);
        if (Db::valore("SELECT 1 FROM {$c['tabPadre']} WHERE {$c['padre']} = ? FOR UPDATE", [$idDest]) === null) {
            throw new RegolaEccezione($c['manca']);
        }
    }
}
