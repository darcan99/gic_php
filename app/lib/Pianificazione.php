<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Pianificazione.php
 *  Descrizione ..: Pianificazione delle uscite e grotte da esplorare
 *                  (Pianificazione.tsx dell'originale, viste pianificazione_v
 *                  e pianificazione_materiale_v, trigger R-PIAN-1).
 *
 *                  Una voce ha uno stato: «da pianificare» (senza data),
 *                  «programmata» (con data), «annullata». Può avere un
 *                  progetto collegato, i partecipanti previsti e un elenco di
 *                  materiale da magazzino, che è solo un promemoria: non
 *                  prenota niente. Quando l'uscita è fatta la si «registra»:
 *                  diventa un'attività o un'uscita di progetto e la voce si
 *                  toglie, tutto in una transazione.
 *
 *                  Come per attività e progetti (punto aperto 1 di
 *                  docs/ANALISI.md §7), chiunque sia collegato può
 *                  modificare ed eliminare ogni voce.
 *  Versione .....: 0.37.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.9.0  2026-12-16  D.Candela  Prima stesura.
 *  0.23.0 2026-12-23  D.Candela  La trasformazione di una voce appena registrata non passa da R-REL-1.
 *  0.28.0 2026-12-23  D.Candela  «Registra come…» conserva l'elenco del materiale (R-MOV-6).
 *  0.36.0 2026-12-28  D.Candela  Orari, ritrovo, posti e chiusura delle iscrizioni.
 *  0.37.0 2026-12-28  D.Candela  Chi aspetta notizie e ore di margine prima dell'allarme.
 * ============================================================================
 */

final class Pianificazione
{
    public const TIPI = [
        'Accompagnamento', 'Battuta di zona', 'Corso', 'Escursione in grotta', 'Esplorazione/scavo', 'Fotografia',
        'Gita Sezionale', 'Palestra', 'Ricerca scientifica', 'Rilievo', 'Speleo-gita/postcorso', 'Stage', 'Uscita ricreativa',
    ];

    public const TIPI_COORDINATE = [
        'Gradi decimali (WGS84)', 'UTM WGS84 fuso 32T', 'UTM WGS84 fuso 33T', 'Gradi e minuti (WGS84)', 'Gauss-Boaga fuso Ovest', 'Altro',
    ];

    public const STATI = ['da_pianificare' => 'Da pianificare', 'programmata' => 'Programmata', 'annullata' => 'Annullata'];

    public const PRIORITA = ['alta' => 'Alta', 'media' => 'Media', 'bassa' => 'Bassa'];

    /** Filtri dello stato nell'elenco: i tre stati più tre raggruppamenti. */
    public const FILTRI_STATO = [
        'da_fare'        => 'Da fare (programmate e da pianificare)',
        'da_registrare'  => 'Da registrare (data passata)',
        'tutti'          => 'Tutti gli stati',
        'da_pianificare' => 'Da pianificare',
        'programmata'    => 'Programmata',
        'annullata'      => 'Annullata',
    ];

    /** Le colonne che il modulo scrive. */
    public const CAMPI = [
        'data_inizio', 'data_fine', 'tipo', 'topos', 'descrizione', 'organizzatore', 'note', 'stato', 'priorita', 'numero_catasto',
        'tipo_coordinate', 'coordinate', 'perche_interessante', 'segnalata_da', 'link_allegati', 'id_progetto', 'materiale_extra',
        'ora_inizio', 'ora_fine', 'ritrovo', 'posti_max', 'iscrizioni_entro',
        'referente', 'allarme_ore',
    ];

    private const GIORNI = ['dom', 'lun', 'mar', 'mer', 'gio', 'ven', 'sab'];

    /** pianificazione_v dell'originale, più i nomi dei partecipanti previsti. */
    private static function sql(): string
    {
        return 'SELECT pi.*, s.label_socio, pr.descrizione_progetto AS label_progetto,
                       (SELECT COUNT(*) FROM pianificazione_materiale pm WHERE pm.id_pianificazione = pi.id_pianificazione) AS n_articoli, '
            . Partecipanti::sqlNomi('pianificazione', 'pi.id_pianificazione') . ' AS nomi_partecipanti
                  FROM pianificazione pi
                  LEFT JOIN soci s ON s.id_socio = pi.id_socio
                  LEFT JOIN progetti pr ON pr.id_progetto = pi.id_progetto';
    }

    /** @return array{testo:string,stato:string,tipo:string,priorita:string} */
    public static function filtri(array $get): array
    {
        $s = static fn(string $k): string => is_string($get[$k] ?? null) ? trim($get[$k]) : '';
        return [
            'testo'    => mb_substr($s('testo'), 0, 100),
            'stato'    => isset(self::FILTRI_STATO[$s('stato')]) ? $s('stato') : 'da_fare',
            'tipo'     => $s('tipo'),
            'priorita' => isset(self::PRIORITA[$s('priorita')]) ? $s('priorita') : '',
        ];
    }

    /**
     * Elenco filtrato, nell'ordine dell'originale: prima le voci con la data
     * ancora da venire (dalla più vicina), poi quelle senza data (per
     * priorità e luogo), in fondo quelle passate (dalla più recente).
     *
     * @param array{testo:string,stato:string,tipo:string,priorita:string} $f
     * @return list<array<string,mixed>>
     */
    public static function elenco(array $f): array
    {
        Permessi::esigiAccesso();
        $dove = [];
        $par = [];
        switch ($f['stato']) {
            case 'da_fare':
                $dove[] = "x.stato IN ('programmata', 'da_pianificare')";
                break;
            case 'da_registrare':
                $dove[] = "x.stato = 'programmata' AND x.data_inizio IS NOT NULL AND COALESCE(x.data_fine, x.data_inizio) < CURDATE()";
                break;
            case 'tutti':
                break;
            default:
                $dove[] = 'x.stato = ?';
                $par[] = $f['stato'];
        }
        if ($f['tipo'] !== '') {
            $dove[] = 'x.tipo = ?';
            $par[] = $f['tipo'];
        }
        if ($f['priorita'] !== '') {
            $dove[] = 'x.priorita = ?';
            $par[] = $f['priorita'];
        }
        if ($f['testo'] !== '') {
            $like = '%' . addcslashes($f['testo'], '%_\\') . '%';
            $colonne = ['tipo', 'topos', 'descrizione', 'organizzatore', 'note', 'perche_interessante', 'numero_catasto',
                        'label_progetto', 'segnalata_da', 'materiale_extra', 'nomi_partecipanti'];
            $dove[] = '(' . implode(' OR ', array_map(static fn(string $c): string => "x.$c LIKE ?", $colonne)) . ')';
            array_push($par, ...array_fill(0, count($colonne), $like));
        }
        $where = $dove === [] ? '' : 'WHERE ' . implode(' AND ', $dove);
        return Db::righe(
            'SELECT x.*,
                    CASE WHEN x.data_inizio IS NULL THEN 1 WHEN COALESCE(x.data_fine, x.data_inizio) >= CURDATE() THEN 0 ELSE 2 END AS gruppo
               FROM (' . self::sql() . ") x $where
              ORDER BY gruppo,
                       CASE WHEN x.data_inizio IS NOT NULL AND COALESCE(x.data_fine, x.data_inizio) >= CURDATE() THEN x.data_inizio END,
                       CASE WHEN x.data_inizio IS NOT NULL AND COALESCE(x.data_fine, x.data_inizio) < CURDATE() THEN x.data_inizio END DESC,
                       FIELD(x.priorita, 'alta', 'media', 'bassa') = 0, FIELD(x.priorita, 'alta', 'media', 'bassa'), x.topos, x.id_pianificazione",
            $par
        );
    }

    /** @return array<string,mixed>|null */
    public static function scheda(string $id): ?array
    {
        Permessi::esigiAccesso();
        return Db::riga('SELECT * FROM (' . self::sql() . ') x WHERE x.id_pianificazione = ?', [$id]);
    }

    /**
     * Precedente e successiva nell'ordine dell'elenco con gli stessi filtri,
     * come le frecce dell'originale.
     *
     * @return array{0:?array,1:?array}
     */
    public static function vicine(string $id, array $f): array
    {
        $elenco = self::elenco($f);
        $i = array_search($id, array_column($elenco, 'id_pianificazione'), true);
        if ($i === false) {
            return [null, null];
        }
        return [$elenco[$i - 1] ?? null, $elenco[$i + 1] ?? null];
    }

    /**
     * pianificazione_materiale_v: per ogni articolo quanti ne servono, quanti
     * sono già sul posto (in giro nel progetto collegato), quanti portare.
     *
     * @return list<array<string,mixed>>
     */
    public static function materiale(string $id): array
    {
        Permessi::esigiAccesso();
        return Db::righe(
            'SELECT pm.id_riga, pm.codice_articolo, m.label_articolo, m.disponibilita, pm.quantita AS necessario,
                    COALESCE(l.in_loco, 0) AS in_loco, GREATEST(pm.quantita - COALESCE(l.in_loco, 0), 0) AS da_portare
               FROM pianificazione_materiale pm
               JOIN pianificazione p ON p.id_pianificazione = pm.id_pianificazione
               JOIN (' . Magazzino::sqlArticoli() . ') m ON m.codice_articolo = pm.codice_articolo
               LEFT JOIN (SELECT t.id_progetto, d.codice_articolo, SUM(d.numero_per_in_giro) AS in_loco
                            FROM dettaglio_trasferimento_progetti d
                            JOIN trasferimento_materiale_progetto t ON t.id_trasferimento_materiale_progetto = d.id_trasferimento_materiale_progetto
                           GROUP BY t.id_progetto, d.codice_articolo) l
                      ON l.id_progetto = p.id_progetto AND l.codice_articolo = pm.codice_articolo
              WHERE pm.id_pianificazione = ?
              ORDER BY m.label_articolo, pm.codice_articolo', [$id]);
    }

    /** Pezzi già sul posto per articolo, nel progetto dato. @return array<string,int> */
    public static function inLoco(?string $idProgetto): array
    {
        if ($idProgetto === null || $idProgetto === '') {
            return [];
        }
        $r = Db::righe('SELECT d.codice_articolo, SUM(d.numero_per_in_giro) AS n
                          FROM dettaglio_trasferimento_progetti d
                          JOIN trasferimento_materiale_progetto t ON t.id_trasferimento_materiale_progetto = d.id_trasferimento_materiale_progetto
                         WHERE t.id_progetto = ? GROUP BY d.codice_articolo', [$idProgetto]);
        return array_map('intval', array_column($r, 'n', 'codice_articolo'));
    }

    /** Articoli che si possono aggiungere (non rottamati, più quelli già scelti). @return list<array<string,mixed>> */
    public static function articoliSceglibili(array $giaScelti = []): array
    {
        $segnaposto = $giaScelti === [] ? "''" : implode(',', array_fill(0, count($giaScelti), '?'));
        return Db::righe('SELECT codice_articolo, label_articolo, disponibilita, rottamato FROM (' . Magazzino::sqlArticoli() . ") a
                           WHERE rottamato = 0 OR codice_articolo IN ($segnaposto) ORDER BY label_articolo, codice_articolo", array_values($giaScelti));
    }

    /** Progetti per il campo «Progetto collegato»: gli aperti, più quello già scelto. @return list<array<string,mixed>> */
    public static function progettiSceglibili(?string $attuale): array
    {
        return Db::righe('SELECT id_progetto, descrizione_progetto, chiuso FROM progetti
                           WHERE chiuso = 0 OR id_progetto = ? ORDER BY data_inizio_progetto DESC, descrizione_progetto', [$attuale ?? '']);
    }

    /**
     * Crea (id null) o modifica una voce con partecipanti e materiale.
     * R-PIAN-1: senza data è «da pianificare», con la data «programmata»
     * (un'annullata resta annullata). R-COMP-1: il compilatore è chi crea.
     *
     * @param array<string,mixed> $d
     * @param array{soci:list<int>,ospiti:list<string>} $partecipanti
     * @param list<array{codice_articolo:string,quantita:mixed}> $righe
     */
    public static function salva(?string $id, array $d, array $partecipanti, array $righe): string
    {
        Permessi::esigiAccesso();
        $v = self::valida($d);
        $mat = self::validaRighe($righe);
        return Db::transazione(static function () use ($id, $v, $partecipanti, $mat): string {
            if ($v['id_progetto'] !== null && Db::valore('SELECT 1 FROM progetti WHERE id_progetto = ?', [$v['id_progetto']]) === null) {
                throw new RegolaEccezione('Il progetto collegato non esiste più.');
            }
            if ($id === null) {
                $id = Testo::uuid();
                Db::esegui('INSERT INTO pianificazione (id_pianificazione, data_compilazione, id_socio, ' . implode(', ', array_keys($v)) . ', creata_il, modificata_il)
                            VALUES (?, CURDATE(), ?, ' . implode(', ', array_fill(0, count($v), '?')) . ', UTC_TIMESTAMP(), UTC_TIMESTAMP())',
                    [$id, Campi::compilatore(), ...array_values($v)]);
            } else {
                if (Db::valore('SELECT 1 FROM pianificazione WHERE id_pianificazione = ? FOR UPDATE', [$id]) === null) {
                    throw new RegolaEccezione('Voce non trovata: forse è stata registrata o eliminata.');
                }
                $insieme = implode(', ', array_map(static fn(string $c): string => "$c = ?", array_keys($v)));
                Db::esegui("UPDATE pianificazione SET $insieme, modificata_il = UTC_TIMESTAMP() WHERE id_pianificazione = ?", [...array_values($v), $id]);
            }
            Partecipanti::salva('pianificazione', $id, $partecipanti);
            // Le righe di materiale si riscrivono tutte, come nell'originale.
            Db::esegui('DELETE FROM pianificazione_materiale WHERE id_pianificazione = ?', [$id]);
            foreach ($mat as $codice => $quantita) {
                Db::esegui('INSERT INTO pianificazione_materiale (id_riga, id_pianificazione, codice_articolo, quantita) VALUES (?, ?, ?, ?)',
                    [Testo::uuid(), $id, $codice, $quantita]);
            }
            return $id;
        });
    }

    /** @return array<string,?string> */
    private static function valida(array $d): array
    {
        $t = static fn(string $k, int $max, string $nome): ?string => Campi::testo($d[$k] ?? '', $max, $nome);
        $inizio = Campi::data($d['data_inizio'] ?? '', 'Data di inizio non valida.', false);
        $fine = Campi::data($d['data_fine'] ?? '', 'Data di fine non valida.', false);
        if ($fine !== null && $inizio === null) {
            throw new RegolaEccezione('Per indicare la data di fine serve anche la data di inizio.');
        }
        if ($fine !== null && $fine < $inizio) {
            throw new RegolaEccezione('La data di fine non può essere precedente a quella di inizio.');
        }
        $v = [
            'data_inizio' => $inizio, 'data_fine' => $fine,
            'tipo' => $t('tipo', 100, 'Tipo'), 'topos' => $t('topos', 255, 'Luogo'), 'descrizione' => $t('descrizione', 65000, 'Descrizione'),
            'organizzatore' => $t('organizzatore', 255, 'Organizzatore'), 'note' => $t('note', 65000, 'Note pratiche'),
            'stato' => (string) ($d['stato'] ?? ''), 'priorita' => (string) ($d['priorita'] ?? ''),
            'numero_catasto' => $t('numero_catasto', 50, 'Numero di catasto'), 'tipo_coordinate' => $t('tipo_coordinate', 50, 'Tipo di coordinate'),
            'coordinate' => $t('coordinate', 255, 'Coordinate'), 'perche_interessante' => $t('perche_interessante', 65000, 'Perché è interessante'),
            'segnalata_da' => $t('segnalata_da', 255, 'Segnalata da'), 'link_allegati' => Campi::link($d['link_allegati'] ?? ''),
            'id_progetto' => $t('id_progetto', 36, 'Progetto'), 'materiale_extra' => $t('materiale_extra', 65000, 'Materiale non a magazzino'),
        ];
        $ora = static function (string $k, string $nome) use ($d): ?string {
            $o = trim((string) ($d[$k] ?? ''));
            if ($o !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:\d\d)?$/', $o)) {
                throw new RegolaEccezione("$nome va scritta come 08:30.");
            }
            return $o === '' ? null : substr($o, 0, 5) . ':00';
        };
        $v += ['ora_inizio' => $ora('ora_inizio', 'L\'ora del ritrovo'), 'ora_fine' => $ora('ora_fine', 'L\'ora del rientro'), 'ritrovo' => $t('ritrovo', 255, 'Ritrovo')];
        if ($v['ora_inizio'] !== null && $v['ora_fine'] !== null && ($fine === null || $fine === $inizio) && $v['ora_fine'] <= $v['ora_inizio']) {
            throw new RegolaEccezione('Il rientro previsto viene prima del ritrovo. Se rientrate dopo mezzanotte, metti come data di fine il giorno dopo.');
        }
        $posti = trim((string) ($d['posti_max'] ?? ''));
        if ($posti !== '' && (!ctype_digit($posti) || (int) $posti < 1 || (int) $posti > 1000)) {
            throw new RegolaEccezione('I posti sono un numero intero da 1 in su; vuoto = senza limite.');
        }
        $v['posti_max'] = $posti === '' ? null : (int) $posti;
        $v['referente'] = $t('referente', 255, 'Chi aspetta notizie');
        $margine = trim((string) ($d['allarme_ore'] ?? ''));
        if ($margine !== '' && (!ctype_digit($margine) || (int) $margine < 1 || (int) $margine > 72)) {
            throw new RegolaEccezione('Le ore di margine prima dell\'allarme vanno da 1 a 72.');
        }
        if ($margine !== '' && ($v['ora_fine'] === null || $inizio === null)) {
            throw new RegolaEccezione('Per sapere quando dare l\'allarme servono la data e l\'ora del rientro previsto.');
        }
        $v['allarme_ore'] = $margine === '' ? null : (int) $margine;
        $v['iscrizioni_entro'] = Campi::data($d['iscrizioni_entro'] ?? '', 'Data di chiusura delle iscrizioni non valida.', false);
        if ($v['iscrizioni_entro'] !== null && $inizio !== null && $v['iscrizioni_entro'] > $inizio) {
            throw new RegolaEccezione('Le iscrizioni si chiudono al più tardi il giorno dell\'uscita.');
        }
        if ($v['topos'] === null && $v['descrizione'] === null) {
            throw new RegolaEccezione('Indica almeno il luogo o la descrizione.');
        }
        if (!isset(self::STATI[$v['stato']])) {
            $v['stato'] = $inizio === null ? 'da_pianificare' : 'programmata';
        }
        $v['stato'] = self::statoCoerente($v['stato'], $inizio);
        if ($v['priorita'] === '') {
            $v['priorita'] = null;
        } elseif (!isset(self::PRIORITA[$v['priorita']])) {
            throw new RegolaEccezione('Priorità non valida.');
        }
        // Il tipo di coordinate conta solo se ci sono le coordinate.
        if ($v['coordinate'] === null) {
            $v['tipo_coordinate'] = null;
        }
        return $v;
    }

    /** R-PIAN-1. */
    public static function statoCoerente(string $stato, ?string $dataInizio): string
    {
        if ($dataInizio === null && $stato === 'programmata') {
            return 'da_pianificare';
        }
        if ($dataInizio !== null && $stato === 'da_pianificare') {
            return 'programmata';
        }
        return $stato;
    }

    /** @return array<string,int> codice → quantità */
    private static function validaRighe(array $righe): array
    {
        $mat = [];
        foreach ($righe as $r) {
            $codice = trim((string) ($r['codice_articolo'] ?? ''));
            $q = trim((string) ($r['quantita'] ?? ''));
            if ($codice === '') {
                continue;
            }
            if (!ctype_digit($q) || (int) $q < 1 || (int) $q > 100000) {
                throw new RegolaEccezione("Quantità non valida per l'articolo $codice: serve un numero intero da 1 in su.");
            }
            if (isset($mat[$codice])) {
                throw new RegolaEccezione("L'articolo $codice è indicato due volte: tienine una riga sola.");
            }
            if (Db::valore('SELECT 1 FROM materiale WHERE codice_articolo = ?', [$codice]) === null) {
                throw new RegolaEccezione("Articolo $codice inesistente.");
            }
            $mat[$codice] = (int) $q;
        }
        return $mat;
    }

    /** «Annulla uscita» e «Riporta in programma» (R-PIAN-1 sistema lo stato se manca la data). */
    public static function cambiaStato(string $id, string $stato): void
    {
        Permessi::esigiAccesso();
        if (!isset(self::STATI[$stato])) {
            throw new RegolaEccezione('Stato non valido.');
        }
        $inizio = Db::valore('SELECT data_inizio FROM pianificazione WHERE id_pianificazione = ?', [$id]);
        if (Db::valore('SELECT 1 FROM pianificazione WHERE id_pianificazione = ?', [$id]) === null) {
            throw new RegolaEccezione('Voce non trovata.');
        }
        Db::esegui('UPDATE pianificazione SET stato = ?, modificata_il = UTC_TIMESTAMP() WHERE id_pianificazione = ?',
            [self::statoCoerente($stato, $inizio === null ? null : (string) $inizio), $id]);
    }

    /** Elimina la voce; partecipanti e materiale vanno con lei. */
    public static function elimina(string $id): void
    {
        Permessi::esigiAccesso();
        Db::transazione(static function () use ($id): void {
            Db::esegui('DELETE FROM partecipanti WHERE id_pianificazione = ?', [$id]);
            Db::esegui('DELETE FROM pianificazione WHERE id_pianificazione = ?', [$id]);
        });
    }

    /**
     * «Registra come…»: la voce diventa
     *  - un'attività ($dest 'attivita');
     *  - un'uscita del progetto collegato ('uscita'): i partecipanti entrano
     *    nel progetto (R-USC-1);
     *  - un'uscita di un progetto nuovo o esistente ('trasforma'): si crea
     *    l'attività e la si trasforma (R-TRAS-1).
     * Poi la voce si toglie. Tutto in una transazione: se qualcosa va storto
     * la voce resta pianificata.
     *
     * @param array<string,mixed> $d campi della scheda da creare (data, tipo, topos, descrizione, organizzatore, note, link_allegati)
     * @param array{soci:list<int>,ospiti:list<string>} $partecipanti
     * @param array{modo:string,titolo:string,tipo:string,progetto:string} $trasf
     * @return array{url:string,messaggio:string}
     */
    public static function registra(string $id, string $dest, array $d, array $partecipanti, array $trasf): array
    {
        Permessi::esigiAccesso();
        return Db::transazione(static function () use ($id, $dest, $d, $partecipanti, $trasf): array {
            $p = Db::riga('SELECT * FROM pianificazione WHERE id_pianificazione = ? FOR UPDATE', [$id]);
            if ($p === null) {
                throw new RegolaEccezione('Voce non trovata: forse è già stata registrata.');
            }
            $previsto = array_map('intval', array_column(Db::righe('SELECT codice_articolo, quantita FROM pianificazione_materiale WHERE id_pianificazione = ?', [$id]), 'quantita', 'codice_articolo'));
            $campi = static fn(string $s): array => [
                "data_$s" => $d['data'] ?? '', "tipo_$s" => $d['tipo'] ?? '', "topos_$s" => $d['topos'] ?? '',
                "descrizione_$s" => $d['descrizione'] ?? '', 'organizzatore' => $d['organizzatore'] ?? '',
                'note' => $d['note'] ?? '', 'link_allegati' => $d['link_allegati'] ?? '',
            ];
            if (($d['data'] ?? '') === '') {
                throw new RegolaEccezione('La data è obbligatoria.');
            }
            if ($dest === 'uscita') {
                if ($p['id_progetto'] === null) {
                    throw new RegolaEccezione('La voce non ha un progetto collegato: scegli «Uscita di progetto (scegli o crea il progetto)».');
                }
                $esito = Progetti::salvaUscita($p['id_progetto'], null, $campi('uscita'), $partecipanti);
                $url = 'index.php?p=progetto&id=' . rawurlencode($p['id_progetto']) . '&scheda=materiale';
                $msg = 'Registrata come uscita del progetto.' . ($esito['aggiunti'] !== [] ? ' Aggiunti ai partecipanti del progetto: ' . implode('; ', $esito['aggiunti']) . '.' : '');
            } elseif ($dest === 'trasforma') {
                $esistente = ($trasf['modo'] ?? '') === 'esistente';
                if ($esistente && trim($trasf['progetto'] ?? '') === '') {
                    throw new RegolaEccezione('Scegli il progetto.');
                }
                if (!$esistente && trim($trasf['titolo'] ?? '') === '') {
                    throw new RegolaEccezione('Il titolo del nuovo progetto è obbligatorio.');
                }
                $idAttivita = Attivita::salva(null, $campi('attivita'), $partecipanti);
                $idProgetto = Attivita::trasformaInUscita($idAttivita, $esistente ? $trasf['progetto'] : null, $trasf['titolo'] ?? '', $trasf['tipo'] ?? '', true);
                $url = 'index.php?p=progetto&id=' . rawurlencode($idProgetto) . '&scheda=uscite';
                $msg = 'Registrata come uscita di progetto.';
            } elseif ($dest === 'attivita') {
                $idAttivita = Attivita::salva(null, $campi('attivita'), $partecipanti);
                $url = 'index.php?p=attivita-scheda&id=' . rawurlencode($idAttivita);
                $msg = 'Registrata come attività.';
            } else {
                throw new RegolaEccezione('Scegli come registrarla.');
            }
            // R-MOV-6: l'elenco del materiale passa alla scheda creata, meno quello che nel progetto c'è già.
            if ($dest === 'attivita') {
                Movimentazione::prevedi('attivita', $idAttivita, $previsto);
            } else {
                $idProgetto = $dest === 'uscita' ? (string) $p['id_progetto'] : $idProgetto;
                $inLoco = self::inLoco($idProgetto);
                foreach ($previsto as $codice => $n) {
                    $previsto[$codice] = $n - ($inLoco[$codice] ?? 0);
                }
                Movimentazione::prevedi('progetto', $idProgetto, $previsto);
            }
            Db::esegui('DELETE FROM partecipanti WHERE id_pianificazione = ?', [$id]);
            Db::esegui('DELETE FROM pianificazione WHERE id_pianificazione = ?', [$id]);
            return ['url' => $url, 'messaggio' => $msg . ' La voce è stata tolta dalla pianificazione.'];
        });
    }

    /**
     * Le voci del programma di un periodo (il «PDF programma»): quelle che
     * toccano il periodo, più a scelta quelle senza data e le annullate.
     *
     * @return list<array<string,mixed>>
     */
    public static function programma(string $da, string $a, bool $senzaData, bool $annullate): array
    {
        Permessi::esigiAccesso();
        $righe = Db::righe('SELECT * FROM (' . self::sql() . ') x
                             WHERE (x.data_inizio IS NULL AND ? AND x.stato <> \'annullata\')
                                OR (x.data_inizio IS NOT NULL AND COALESCE(x.data_fine, x.data_inizio) >= ? AND x.data_inizio <= ?
                                    AND (? OR x.stato <> \'annullata\'))
                             ORDER BY x.data_inizio IS NULL, x.data_inizio, x.topos', [(int) $senzaData, $da, $a, (int) $annullate]);
        return $righe;
    }

    // ------------------------------------------------------------ formati

    /** «ven 28/11/2026». */
    public static function dataBreve(?string $d, bool $conAnno = true): string
    {
        if ($d === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $d, $m)) {
            return '';
        }
        $g = self::GIORNI[(int) date('w', (int) mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]))];
        return "$g $m[3]/$m[2]" . ($conAnno ? "/$m[1]" : '');
    }

    /** «ven 28/11/2026», «sab 28/11 – dom 29/11/2026» oppure «Da definire». */
    public static function periodo(?string $inizio, ?string $fine): string
    {
        if ($inizio === null || $inizio === '') {
            return 'Da definire';
        }
        if ($fine === null || $fine === '' || $fine === $inizio) {
            return self::dataBreve($inizio);
        }
        return self::dataBreve($inizio, false) . ' – ' . self::dataBreve($fine);
    }

    /** Programmata con la data passata: va registrata o annullata. */
    public static function scaduta(array $v): bool
    {
        return $v['stato'] === 'programmata' && $v['data_inizio'] !== null && ($v['data_fine'] ?? $v['data_inizio']) < date('Y-m-d');
    }

    /**
     * «Apri in mappa»: solo per gradi decimali e UTM (fuso nel nome del
     * tipo); per gli altri formati nessun link, come nell'originale.
     */
    public static function linkMappa(?string $tipo, ?string $coord): ?string
    {
        if ($tipo === null || $coord === null || !preg_match_all('/-?\d+(?:[.,]\d+)?/', $coord, $m) || count($m[0]) < 2) {
            return null;
        }
        $n = array_map(static fn(string $x): float => (float) str_replace(',', '.', $x), $m[0]);
        if (str_starts_with($tipo, 'Gradi decimali')) {
            [$lat, $lon] = $n;
        } elseif (str_starts_with($tipo, 'UTM') && preg_match('/fuso\s+(\d+)/i', $tipo, $z) && (int) $z[1] > 0) {
            [$lat, $lon] = self::utmInGradi($n[0], $n[1], (int) $z[1]);
        } else {
            return null;
        }
        if (!is_finite($lat) || !is_finite($lon) || abs($lat) > 90 || abs($lon) > 180) {
            return null;
        }
        return sprintf('https://www.google.com/maps?q=%.6F,%.6F', $lat, $lon);
    }

    /** UTM WGS84, emisfero nord → gradi decimali (stessa formula dell'originale). @return array{0:float,1:float} */
    public static function utmInGradi(float $E, float $N, int $zona): array
    {
        $a = 6378137.0;
        $f = 1 / 298.257223563;
        $k0 = 0.9996;
        $e2 = $f * (2 - $f);
        $ep2 = $e2 / (1 - $e2);
        $x = $E - 500000;
        $M = $N / $k0;
        $mu = $M / ($a * (1 - $e2 / 4 - 3 * $e2 ** 2 / 64 - 5 * $e2 ** 3 / 256));
        $e1 = (1 - sqrt(1 - $e2)) / (1 + sqrt(1 - $e2));
        $phi1 = $mu + (3 * $e1 / 2 - 27 * $e1 ** 3 / 32) * sin(2 * $mu) + (21 * $e1 ** 2 / 16 - 55 * $e1 ** 4 / 32) * sin(4 * $mu)
              + (151 * $e1 ** 3 / 96) * sin(6 * $mu) + (1097 * $e1 ** 4 / 512) * sin(8 * $mu);
        $s = sin($phi1);
        $c = cos($phi1);
        $t = tan($phi1);
        $N1 = $a / sqrt(1 - $e2 * $s * $s);
        $T1 = $t * $t;
        $C1 = $ep2 * $c * $c;
        $R1 = $a * (1 - $e2) / (1 - $e2 * $s * $s) ** 1.5;
        $D = $x / ($N1 * $k0);
        $lat = $phi1 - ($N1 * $t / $R1) * ($D * $D / 2 - (5 + 3 * $T1 + 10 * $C1 - 4 * $C1 * $C1 - 9 * $ep2) * $D ** 4 / 24
              + (61 + 90 * $T1 + 298 * $C1 + 45 * $T1 * $T1 - 252 * $ep2 - 3 * $C1 * $C1) * $D ** 6 / 720);
        $lon0 = deg2rad(($zona - 1) * 6 - 180 + 3);
        $lon = $lon0 + ($D - (1 + 2 * $T1 + $C1) * $D ** 3 / 6 + (5 - 2 * $C1 + 28 * $T1 - 3 * $C1 * $C1 + 8 * $ep2 + 24 * $T1 * $T1) * $D ** 5 / 120) / $c;
        return [rad2deg($lat), rad2deg($lon)];
    }
}
