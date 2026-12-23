<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Rimborsi.php
 *  Descrizione ..: Note spese dei soci e loro rimborso. Modulo nuovo, non
 *                  c'è nell'originale.
 *
 *                  Regole:
 *                    R-RIMB-1  una nota ha almeno una spesa; ogni spesa ha
 *                              data (non futura), descrizione e importo;
 *                    R-RIMB-2  il socio inserisce solo note sue, che restano
 *                              «presentate» finché un admin non le approva;
 *                              le corregge (o le elimina) finché sono
 *                              presentate o respinte, e correggere una
 *                              respinta la ripresenta;
 *                    R-RIMB-3  una nota inserita da un admin è già approvata;
 *                    R-RIMB-4  si respinge solo con un motivo;
 *                    R-RIMB-5  si rimborsa solo una nota approvata: in una
 *                              transazione nascono un'uscita della prima
 *                              nota per ogni voce del Modello D e un carico
 *                              di magazzino per ogni spesa che è materiale;
 *                    R-RIMB-6  una nota rimborsata non si modifica né si
 *                              elimina; le sue uscite e i suoi carichi non si
 *                              toccano dalla prima nota o dal magazzino: si
 *                              annulla il rimborso dalla nota.
 *                    R-RIMB-7  una spesa senza scontrino si rimborsa su
 *                              autocertificazione (art. 17, c. 4, D.Lgs.
 *                              117/2017) solo se la Configurazione la ammette,
 *                              con una delibera e le tipologie ammesse; per
 *                              ogni socio, le spese autocertificate non
 *                              superano i limiti al giorno e al mese (al più
 *                              10 e 150 €), contando le note non respinte; si
 *                              ricontrolla all'approvazione e al rimborso.
 *                  Il rimborso dà all'articolo l'anno e la spesa d'acquisto,
 *                  se non li ha già.
 *  Versione .....: 0.30.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.11.0 2026-12-17  D.Candela  Prima stesura.
 *  0.12.0 2026-12-17  D.Candela  Spese autocertificate dai volontari (R-RIMB-7).
 *  0.24.0 2026-12-23  D.Candela  Il tesoriere ha sulle note spese gli stessi poteri dell'admin, anche sulle proprie (R-TES-2).
 *  0.30.0 2026-12-23  D.Candela  approvaERimborsa(); approvazione con la nota bloccata.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

final class Rimborsi
{
    public const STATI = [
        'presentata' => 'Da approvare',
        'approvata'  => 'Da rimborsare',
        'respinta'   => 'Respinta',
        'rimborsata' => 'Rimborsata',
    ];

    /** Limiti di legge delle spese autocertificate (art. 17, c. 4, CTS): la delibera può solo abbassarli. */
    public const MAX_GIORNO = '10.00';
    public const MAX_MESE = '150.00';

    /** Righe vuote in fondo al modulo, come per il materiale della pianificazione. */
    public const RIGHE_VUOTE = 3;

    /** Il socio collegato all'utenza, o null. */
    public static function mioSocio(): ?int
    {
        $s = Auth::utente()['id_socio'] ?? null;
        return $s === null ? null : (int) $s;
    }

    /** La pagina serve a chi è admin o ha un socio collegato. */
    public static function accessibile(): bool
    {
        return Permessi::isContabile() || self::mioSocio() !== null;
    }

    public static function puoVedere(array $n): bool
    {
        return Permessi::isContabile() || ($n['id_socio'] !== null && (int) $n['id_socio'] === self::mioSocio());
    }

    /** R-RIMB-2/6. */
    public static function puoModificare(array $n): bool
    {
        if ($n['stato'] === 'rimborsata') {
            return false;
        }
        return Permessi::isContabile() || (self::puoVedere($n) && in_array($n['stato'], ['presentata', 'respinta'], true));
    }

    // ---------------------------------------------------- autocertificazioni

    /** @return array{attive:bool,delibera:string,tipologie:list<string>,giorno:string,mese:string} */
    public static function autocert(): array
    {
        $i = Db::riga('SELECT autocert_attive, autocert_delibera, autocert_tipologie, autocert_limite_giorno, autocert_limite_mese FROM contabilita_impostazioni WHERE id = 1') ?? [];
        $tip = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', (string) ($i['autocert_tipologie'] ?? ''))), static fn($t): bool => $t !== '')));
        return ['attive' => (bool) ($i['autocert_attive'] ?? false), 'delibera' => (string) ($i['autocert_delibera'] ?? ''), 'tipologie' => $tip,
                'giorno' => (string) ($i['autocert_limite_giorno'] ?? self::MAX_GIORNO), 'mese' => (string) ($i['autocert_limite_mese'] ?? self::MAX_MESE)];
    }

    /** Si possono presentare spese autocertificate: attive, con delibera e tipologie. */
    public static function autocertAmmesse(?array $a = null): bool
    {
        $a ??= self::autocert();
        return $a['attive'] && $a['delibera'] !== '' && $a['tipologie'] !== [];
    }

    /** Dalla Configurazione. @throws RegolaEccezione */
    public static function salvaAutocert(array $d): void
    {
        Permessi::esigiAdmin();
        $attive = !empty($d['autocert_attive']);
        $delibera = Campi::testo($d['autocert_delibera'] ?? '', 255, 'Delibera') ?? '';
        $tipologie = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', is_string($d['autocert_tipologie'] ?? null) ? $d['autocert_tipologie'] : '')), static fn($t): bool => $t !== '')));
        foreach ($tipologie as $t) {
            if (mb_strlen($t) > 150) {
                throw new RegolaEccezione('Ogni tipologia sta in 150 caratteri: «' . mb_substr($t, 0, 40) . '…» è troppo lunga.');
            }
        }
        if ($attive && ($delibera === '' || $tipologie === [])) {
            throw new RegolaEccezione('Per ammettere le autocertificazioni servono gli estremi della delibera e almeno una tipologia di spesa: la legge le lega a una delibera dell\'organo sociale.');
        }
        $giorno = Contabilita::importo($d['autocert_limite_giorno'] ?? '', 'Limite al giorno');
        $mese = Contabilita::importo($d['autocert_limite_mese'] ?? '', 'Limite al mese');
        if (self::centesimi($giorno) > self::centesimi(self::MAX_GIORNO) || self::centesimi($mese) > self::centesimi(self::MAX_MESE)) {
            throw new RegolaEccezione('I limiti non possono superare quelli di legge: € 10,00 al giorno e € 150,00 al mese.');
        }
        Db::esegui('UPDATE contabilita_impostazioni SET autocert_attive = ?, autocert_delibera = ?, autocert_tipologie = ?, autocert_limite_giorno = ?, autocert_limite_mese = ? WHERE id = 1',
            [$attive ? 1 : 0, $delibera, implode("\n", $tipologie), $giorno, $mese]);
    }

    private static function centesimi(mixed $importo): int
    {
        return (int) round((float) $importo * 100);
    }

    /**
     * R-RIMB-7: nei giorni e nei mesi delle spese autocertificate $nuove,
     * queste più quelle del socio nelle altre note non respinte (tranne
     * $esclusa) restano nei limiti. Solo quei giorni e mesi: se i limiti
     * scendono, le note già chiuse non bloccano le nuove.
     *
     * @param list<array<string,mixed>> $nuove con data_spesa, importo, autocertificata
     * @throws RegolaEccezione
     */
    private static function controllaLimiti(int $socio, ?string $esclusa, array $nuove): void
    {
        $nuove = array_values(array_filter($nuove, static fn(array $s): bool => !empty($s['autocertificata'])));
        if ($nuove === []) {
            return;
        }
        $righe = [...Db::righe("SELECT r.data_spesa, r.importo FROM note_spese_righe r JOIN note_spese n ON n.id_nota = r.id_nota
                             WHERE n.id_socio = ? AND n.stato <> 'respinta' AND r.autocertificata = 1 AND n.id_nota <> ?", [$socio, $esclusa ?? '']), ...$nuove];
        $giorniNuovi = array_flip(array_column($nuove, 'data_spesa'));
        $mesiNuovi = array_flip(array_map(static fn(array $s): string => substr((string) $s['data_spesa'], 0, 7), $nuove));
        $a = self::autocert();
        $giorni = $mesi = [];
        foreach ($righe as $r) {
            $giorni[$r['data_spesa']] = ($giorni[$r['data_spesa']] ?? 0) + self::centesimi($r['importo']);
            $mese = substr((string) $r['data_spesa'], 0, 7);
            $mesi[$mese] = ($mesi[$mese] ?? 0) + self::centesimi($r['importo']);
        }
        ksort($giorni);
        ksort($mesi);
        foreach (array_intersect_key($giorni, $giorniNuovi) as $g => $c) {
            if ($c > self::centesimi($a['giorno'])) {
                throw new RegolaEccezione('Spese senza scontrino del ' . Viste::data($g) . ': € ' . Contabilita::euro($c / 100) . ' in tutto, oltre il limite di € '
                    . Contabilita::euro($a['giorno']) . ' al giorno (art. 17, comma 4, D.Lgs. 117/2017).');
            }
        }
        foreach (array_intersect_key($mesi, $mesiNuovi) as $m => $c) {
            if ($c > self::centesimi($a['mese'])) {
                throw new RegolaEccezione('Spese senza scontrino di ' . substr($m, 5, 2) . '/' . substr($m, 0, 4) . ': € ' . Contabilita::euro($c / 100)
                    . ' in tutto, oltre il limite di € ' . Contabilita::euro($a['mese']) . ' al mese (art. 17, comma 4, D.Lgs. 117/2017).');
            }
        }
    }

    // ----------------------------------------------------------- lettura

    /** @return array{stato:string,socio:int,anno:int} */
    public static function filtri(array $get): array
    {
        $stato = (string) ($get['stato'] ?? '');
        $anno = (int) ($get['anno'] ?? 0);
        return [
            'stato' => isset(self::STATI[$stato]) ? $stato : '',
            'socio' => Permessi::isContabile() ? max(0, (int) ($get['socio'] ?? 0)) : 0,
            'anno'  => $anno >= 1900 && $anno <= 2999 ? $anno : 0,
        ];
    }

    private static function sqlNote(): string
    {
        return 'SELECT n.*, (SELECT SUM(r.importo) FROM note_spese_righe r WHERE r.id_nota = n.id_nota) AS totale,
                       (SELECT COUNT(*) FROM note_spese_righe r WHERE r.id_nota = n.id_nota) AS n_spese,
                       ui.email AS email_inserita, ua.email AS email_approvata, c.nome AS nome_conto
                  FROM note_spese n
                  LEFT JOIN utenti ui ON ui.id_utente = n.inserita_da
                  LEFT JOIN utenti ua ON ua.id_utente = n.approvata_da
                  LEFT JOIN contabilita_conti c ON c.id_conto = n.id_conto';
    }

    /**
     * Le note visibili: tutte per l'admin, le proprie per il socio. Prima
     * quelle da fare (da approvare, da rimborsare), poi le altre per data.
     *
     * @return list<array<string,mixed>>
     */
    public static function elenco(array $f): array
    {
        $dove = ['1 = 1'];
        $par = [];
        if (!Permessi::isContabile()) {
            $dove[] = 'n.id_socio = ?';
            $par[] = self::mioSocio() ?? -1;
        } elseif ($f['socio'] > 0) {
            $dove[] = 'n.id_socio = ?';
            $par[] = $f['socio'];
        }
        if ($f['stato'] !== '') {
            $dove[] = 'n.stato = ?';
            $par[] = $f['stato'];
        }
        if ($f['anno'] > 0) {
            $dove[] = 'YEAR(n.data) = ?';
            $par[] = $f['anno'];
        }
        return Db::righe(self::sqlNote() . ' WHERE ' . implode(' AND ', $dove)
            . " ORDER BY FIELD(n.stato, 'presentata', 'approvata', 'respinta', 'rimborsata'), n.data DESC, n.creata_il DESC", $par);
    }

    /** @return array<string,mixed>|null con «righe» */
    public static function scheda(string $id): ?array
    {
        $n = Db::riga(self::sqlNote() . ' WHERE n.id_nota = ?', [$id]);
        if ($n === null) {
            return null;
        }
        $n['righe'] = Db::righe(
            "SELECT r.*, TRIM(CONCAT_WS(' ', m.marca, m.modello)) AS nome_articolo
               FROM note_spese_righe r LEFT JOIN materiale m ON m.codice_articolo = r.codice_articolo
              WHERE r.id_nota = ? ORDER BY r.posizione",
            [$id]
        );
        return $n;
    }

    /** Per l'admin: quanto si deve a ogni socio. @return list<array<string,mixed>> */
    public static function debitiPerSocio(): array
    {
        return Db::righe(
            "SELECT n.id_socio, n.nome_socio,
                    SUM(CASE WHEN n.stato = 'approvata' THEN r.importo ELSE 0 END) AS da_rimborsare,
                    SUM(CASE WHEN n.stato = 'presentata' THEN r.importo ELSE 0 END) AS da_approvare
               FROM note_spese n JOIN note_spese_righe r ON r.id_nota = n.id_nota
              WHERE n.stato IN ('approvata', 'presentata')
              GROUP BY n.id_socio, n.nome_socio ORDER BY n.nome_socio"
        );
    }

    /** La nota che ha prodotto un'uscita o un carico, per i collegamenti. @return array<string,mixed>|null */
    public static function notaDi(string $colonna, string $id): ?array
    {
        if (!in_array($colonna, ['id_movimento', 'id_carico'], true)) {
            throw new InvalidArgumentException($colonna);
        }
        return Db::riga("SELECT n.id_nota, n.nome_socio, n.data, n.stato FROM note_spese_righe r JOIN note_spese n ON n.id_nota = r.id_nota
                          WHERE r.$colonna = ? LIMIT 1", [$id]);
    }

    /** Le spese da cui è nato un articolo, per la sua scheda. @return list<array<string,mixed>> */
    public static function perArticolo(string $codice): array
    {
        return Db::righe("SELECT r.importo, r.pezzi, r.descrizione, n.id_nota, n.nome_socio, n.rimborsata_il, n.stato
                            FROM note_spese_righe r JOIN note_spese n ON n.id_nota = r.id_nota
                           WHERE r.codice_articolo = ? ORDER BY n.data DESC", [$codice]);
    }

    // ---------------------------------------------------------- scrittura

    /**
     * Crea o corregge una nota con le sue spese.
     *
     * @param array<string,mixed> $d
     * @param array<int,mixed> $righe righe[i][data_spesa|descrizione|importo|documento|voce|codice_articolo|pezzi|togli]
     * @throws RegolaEccezione
     */
    public static function salva(?string $id, array $d, array $righe): string
    {
        if (!self::accessibile()) {
            throw new AuthEccezione('Le note spese le usa chi ha un socio collegato all\'utenza.');
        }
        $contabile = Permessi::isContabile();
        $vecchia = $id === null ? null : (Db::riga('SELECT * FROM note_spese WHERE id_nota = ?', [$id]) ?? throw new RegolaEccezione('Nota spese non trovata.'));
        if ($vecchia !== null && !self::puoModificare($vecchia)) {
            throw new RegolaEccezione($vecchia['stato'] === 'rimborsata'
                ? 'La nota è già stata rimborsata: non si modifica più. Se serve, annulla prima il rimborso.'
                : 'Questa nota non la puoi modificare.');
        }
        $socio = $contabile ? (int) ($d['id_socio'] ?? 0) : (int) self::mioSocio();
        $nome = Db::valore('SELECT label_socio FROM soci WHERE id_socio = ?', [$socio]);
        if ($nome === null) {
            throw new RegolaEccezione('Scegli il socio che ha anticipato le spese.');
        }
        $data = Campi::data($d['data'] ?? '', 'La data della nota non è valida.');
        $descrizione = Campi::testo($d['descrizione'] ?? '', 255, 'Descrizione');
        $spese = self::validaRighe($righe, $contabile, $id);
        self::controllaLimiti($socio, $id, $spese);

        return (string) Db::transazione(static function () use ($id, $vecchia, $contabile, $socio, $nome, $data, $descrizione, $spese): string {
            $utente = Auth::utente()['id_utente'];
            if ($vecchia === null) {
                $id = Testo::uuid();
                // R-RIMB-2/3
                $stato = $contabile ? 'approvata' : 'presentata';
                Db::esegui('INSERT INTO note_spese (id_nota, id_socio, nome_socio, data, descrizione, stato, inserita_da, approvata_da, approvata_il, creata_il, modificata_il)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ' . ($contabile ? 'UTC_TIMESTAMP()' : 'NULL') . ', UTC_TIMESTAMP(), UTC_TIMESTAMP())',
                    [$id, $socio, $nome, $data, $descrizione, $stato, $utente, $contabile ? $utente : null]);
            } else {
                // Il socio che corregge una respinta la ripresenta.
                $stato = !$contabile && $vecchia['stato'] === 'respinta' ? 'presentata' : $vecchia['stato'];
                Db::esegui('UPDATE note_spese SET id_socio = ?, nome_socio = ?, data = ?, descrizione = ?, stato = ?,
                                   motivo_respinta = IF(? = \'presentata\', NULL, motivo_respinta), modificata_il = UTC_TIMESTAMP() WHERE id_nota = ?',
                    [$socio, $nome, $data, $descrizione, $stato, $stato, $id]);
                Db::esegui('DELETE FROM note_spese_righe WHERE id_nota = ?', [$id]);
            }
            foreach ($spese as $i => $s) {
                Db::esegui('INSERT INTO note_spese_righe (id_riga, id_nota, posizione, data_spesa, descrizione, importo, documento, autocertificata, tipologia, voce, codice_articolo, pezzi)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [Testo::uuid(), $id, $i, $s['data_spesa'], $s['descrizione'], $s['importo'], $s['documento'], $s['autocertificata'] ? 1 : 0, $s['tipologia'], $s['voce'], $s['codice_articolo'], $s['pezzi']]);
            }
            return $id;
        });
    }

    /**
     * R-RIMB-1. Una riga tutta vuota si salta; «togli» la toglie.
     *
     * @return list<array<string,mixed>>
     * @throws RegolaEccezione
     */
    private static function validaRighe(array $righe, bool $contabile, ?string $idNota): array
    {
        // Il socio non sceglie la voce del Modello D: resta quella che c'era.
        $vociPrima = $idNota === null ? [] : array_column(Db::righe('SELECT posizione, voce FROM note_spese_righe WHERE id_nota = ?', [$idNota]), 'voce', 'posizione');
        $autocert = self::autocert();
        $esito = [];
        $n = 0;
        foreach ($righe as $r) {
            if (!is_array($r) || !empty($r['togli'])) {
                continue;
            }
            $campi = array_map(static fn($v): string => trim(is_string($v) ? $v : ''), $r);
            $piene = array_filter(array_intersect_key($campi, array_flip(['descrizione', 'importo', 'documento', 'codice_articolo'])), static fn($v): bool => $v !== '');
            if ($piene === []) {
                continue;
            }
            $n++;
            $etichetta = "Spesa $n";
            $data = Campi::data($campi['data_spesa'] ?? '', "$etichetta: la data non è valida.");
            if ($data > date('Y-m-d')) {
                throw new RegolaEccezione("$etichetta: la data non può essere futura.");
            }
            $descr = Campi::testo($campi['descrizione'] ?? '', 255, 'Descrizione') ?? throw new RegolaEccezione("$etichetta: scrivi cosa è stato comprato.");
            $importo = Contabilita::importo($campi['importo'] ?? '', "$etichetta: importo");
            $voce = $contabile ? ($campi['voce'] ?? '') : ($vociPrima[$n - 1] ?? 'U-A1');
            $voce = $voce === '' ? 'U-A1' : $voce;
            if (!isset(Contabilita::VOCI[$voce]) || Contabilita::VOCI[$voce][0] !== 'uscita') {
                throw new RegolaEccezione("$etichetta: voce del rendiconto non valida.");
            }
            $articolo = ($campi['codice_articolo'] ?? '') !== '' ? $campi['codice_articolo'] : null;
            $pezzi = null;
            if ($articolo !== null) {
                if (!Db::valore('SELECT 1 FROM materiale WHERE codice_articolo = ? AND rottamato = 0', [$articolo])) {
                    throw new RegolaEccezione("$etichetta: articolo di magazzino non trovato.");
                }
                $p = $campi['pezzi'] ?? '';
                if (!ctype_digit($p) || (int) $p < 1 || (int) $p > 1000000) {
                    throw new RegolaEccezione("$etichetta: indica quanti pezzi entrano in magazzino.");
                }
                $pezzi = (int) $p;
            }
            // R-RIMB-7: la tipologia dice che la spesa è senza scontrino.
            $tipologia = ($campi['tipologia'] ?? '') !== '' ? $campi['tipologia'] : null;
            if ($tipologia !== null) {
                if (!self::autocertAmmesse($autocert)) {
                    throw new RegolaEccezione("$etichetta: le spese senza scontrino non sono ammesse (manca la delibera in Configurazione).");
                }
                if (!in_array($tipologia, $autocert['tipologie'], true)) {
                    throw new RegolaEccezione("$etichetta: la tipologia scelta non è tra quelle ammesse dalla delibera.");
                }
                if ($articolo !== null) {
                    throw new RegolaEccezione("$etichetta: il materiale per il magazzino va rimborsato con lo scontrino, non con l'autocertificazione.");
                }
            }
            $esito[] = ['data_spesa' => $data, 'descrizione' => $descr, 'importo' => $importo,
                        'documento' => $tipologia !== null ? null : Campi::testo($campi['documento'] ?? '', 100, 'Scontrino'), 'voce' => $voce,
                        'codice_articolo' => $articolo, 'pezzi' => $pezzi, 'autocertificata' => $tipologia !== null, 'tipologia' => $tipologia];
        }
        if ($esito === []) {
            throw new RegolaEccezione('Inserisci almeno una spesa, con il suo importo.');
        }
        return $esito;
    }

    /** R-RIMB-3: l'admin approva una nota presentata. */
    public static function approva(string $id): void
    {
        Permessi::esigiContabile();
        Db::transazione(static function () use ($id): void {
            // Bloccata: due invii insieme non devono riportare indietro una nota già rimborsata.
            $n = Db::riga('SELECT stato, id_socio FROM note_spese WHERE id_nota = ? FOR UPDATE', [$id]) ?? throw new RegolaEccezione('Nota spese non trovata.');
            if ($n['stato'] !== 'presentata') {
                throw new RegolaEccezione('Si approva solo una nota da approvare.');
            }
            if ($n['id_socio'] !== null) {
                self::controllaLimiti((int) $n['id_socio'], $id, Db::righe('SELECT data_spesa, importo, autocertificata FROM note_spese_righe WHERE id_nota = ?', [$id]));
            }
            Db::esegui('UPDATE note_spese SET stato = \'approvata\', approvata_da = ?, approvata_il = UTC_TIMESTAMP(), motivo_respinta = NULL,
                            modificata_il = UTC_TIMESTAMP() WHERE id_nota = ?', [Auth::utente()['id_utente'], $id]);
        });
    }

    /**
     * R-RIMB-8: approva e rimborsa insieme. Se il rimborso non si può
     * registrare, la nota resta da approvare.
     *
     * @throws RegolaEccezione
     */
    public static function approvaERimborsa(string $id, array $d): void
    {
        Db::transazione(static function () use ($id, $d): void {
            self::approva($id);
            self::rimborsa($id, $d);
        });
    }

    /** R-RIMB-4. */
    public static function respingi(string $id, mixed $motivo): void
    {
        Permessi::esigiContabile();
        $motivo = Campi::testo($motivo, 255, 'Motivo') ?? throw new RegolaEccezione('Scrivi il motivo: il socio lo vede e può correggere la nota.');
        $n = Db::riga('SELECT stato FROM note_spese WHERE id_nota = ?', [$id]) ?? throw new RegolaEccezione('Nota spese non trovata.');
        if (!in_array($n['stato'], ['presentata', 'approvata'], true)) {
            throw new RegolaEccezione('Questa nota non si può respingere.');
        }
        Db::esegui('UPDATE note_spese SET stato = \'respinta\', motivo_respinta = ?, approvata_da = NULL, approvata_il = NULL,
                        modificata_il = UTC_TIMESTAMP() WHERE id_nota = ?', [$motivo, $id]);
    }

    /**
     * R-RIMB-5: il rimborso. Un'uscita per voce, un carico per spesa di
     * materiale, la nota «rimborsata». Tutto o niente.
     *
     * @throws RegolaEccezione
     */
    public static function rimborsa(string $id, array $d): void
    {
        Permessi::esigiContabile();
        $data = Campi::data($d['data'] ?? '', 'La data del rimborso non è valida.');
        if ($data > date('Y-m-d')) {
            throw new RegolaEccezione('Il rimborso si registra quando lo si paga: la data non può essere futura.');
        }
        $conto = (int) ($d['id_conto'] ?? 0);
        $metodo = (string) ($d['metodo'] ?? '');
        if (!isset(Contabilita::METODI[$metodo])) {
            throw new RegolaEccezione('Indica come è stato pagato il rimborso.');
        }
        Db::transazione(static function () use ($id, $data, $conto, $metodo): void {
            $n = Db::riga('SELECT * FROM note_spese WHERE id_nota = ? FOR UPDATE', [$id]) ?? throw new RegolaEccezione('Nota spese non trovata.');
            if ($n['stato'] !== 'approvata') {
                throw new RegolaEccezione('Si rimborsa solo una nota approvata.');
            }
            if ($n['id_socio'] !== null) {
                self::controllaLimiti((int) $n['id_socio'], $id, Db::righe('SELECT data_spesa, importo, autocertificata FROM note_spese_righe WHERE id_nota = ?', [$id]));
            }
            $righe = Db::righe('SELECT * FROM note_spese_righe WHERE id_nota = ? ORDER BY posizione', [$id]);
            $ultima = max(array_column($righe, 'data_spesa'));
            if ($data < $ultima) {
                throw new RegolaEccezione('Il rimborso non può essere precedente alla spesa del ' . Viste::data($ultima) . '.');
            }
            $perVoce = [];
            foreach ($righe as $r) {
                $perVoce[$r['voce']][] = $r;
            }
            foreach ($perVoce as $voce => $gruppo) {
                $centesimi = array_sum(array_map(static fn($r): int => (int) round((float) $r['importo'] * 100), $gruppo));
                $idMov = Contabilita::salvaMovimento(null, [
                    'tipo' => 'uscita', 'data' => $data, 'voce' => $voce, 'importo' => number_format($centesimi / 100, 2, '.', ''),
                    'id_conto' => $conto, 'metodo' => $metodo, 'id_socio' => $n['id_socio'], 'controparte' => $n['nome_socio'],
                    'descrizione' => mb_substr('Rimborso spese: ' . implode(', ', array_column($gruppo, 'descrizione')), 0, 255),
                    'documento' => 'Nota spese del ' . Viste::data($n['data']),
                ]);
                Db::esegui('UPDATE note_spese_righe SET id_movimento = ? WHERE id_riga IN (' . implode(',', array_fill(0, count($gruppo), '?')) . ')',
                    [$idMov, ...array_column($gruppo, 'id_riga')]);
            }
            foreach ($righe as $r) {
                if ($r['codice_articolo'] === null) {
                    continue;
                }
                if (!Db::valore('SELECT 1 FROM materiale WHERE codice_articolo = ? FOR UPDATE', [$r['codice_articolo']])) {
                    throw new RegolaEccezione('L\'articolo ' . $r['codice_articolo'] . ' non c\'è più in magazzino: correggi la nota.');
                }
                $idCarico = Testo::uuid();
                Db::esegui("INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, carico_scarico, codice_articolo, pezzi_nuovi, data_carico)
                            VALUES (?, 'Carico', ?, ?, ?)", [$idCarico, $r['codice_articolo'], $r['pezzi'], $data]);
                Db::esegui('UPDATE note_spese_righe SET id_carico = ? WHERE id_riga = ?', [$idCarico, $r['id_riga']]);
                // L'articolo prende anno e spesa d'acquisto, se non li aveva.
                Db::esegui('UPDATE materiale SET anno_acquisto = COALESCE(anno_acquisto, GREATEST(YEAR(?), COALESCE(anno_fabbricazione, 0))),
                                   id_movimento_acquisto = COALESCE(id_movimento_acquisto, (SELECT id_movimento FROM note_spese_righe WHERE id_riga = ?))
                             WHERE codice_articolo = ?', [$r['data_spesa'], $r['id_riga'], $r['codice_articolo']]);
            }
            Db::esegui('UPDATE note_spese SET stato = \'rimborsata\', rimborsata_il = ?, id_conto = ?, metodo = ?, modificata_il = UTC_TIMESTAMP() WHERE id_nota = ?',
                [$data, $conto, $metodo, $id]);
        });
    }

    /**
     * Torna indietro da un rimborso registrato per errore: via uscite e
     * carichi, la nota torna «da rimborsare». Si ferma se la cassa andrebbe
     * sotto zero o se il materiale caricato è già stato scaricato.
     *
     * @throws RegolaEccezione
     */
    public static function annullaRimborso(string $id): void
    {
        Permessi::esigiContabile();
        Db::transazione(static function () use ($id): void {
            $n = Db::riga('SELECT * FROM note_spese WHERE id_nota = ? FOR UPDATE', [$id]) ?? throw new RegolaEccezione('Nota spese non trovata.');
            if ($n['stato'] !== 'rimborsata') {
                throw new RegolaEccezione('La nota non è rimborsata.');
            }
            $righe = Db::righe('SELECT * FROM note_spese_righe WHERE id_nota = ?', [$id]);
            foreach ($righe as $r) {
                if ($r['id_carico'] === null) {
                    continue;
                }
                $resto = (int) Db::valore('SELECT COALESCE(SUM(numero_per_giacenza), 0) FROM carico_scarico_magazzino
                                            WHERE codice_articolo = ? AND id_carico_scarico_materiale <> ?', [$r['codice_articolo'], $r['id_carico']]);
                if ($resto < 0) {
                    throw new RegolaEccezione("Dell'articolo {$r['codice_articolo']} sono già stati scaricati dei pezzi: togliendo il carico la giacenza andrebbe sotto zero.");
                }
                Db::esegui('DELETE FROM carico_scarico_magazzino WHERE id_carico_scarico_materiale = ?', [$r['id_carico']]);
            }
            $movimenti = array_values(array_unique(array_filter(array_column($righe, 'id_movimento'))));
            foreach ($movimenti as $m) {
                Db::esegui('DELETE FROM contabilita_movimenti WHERE id_movimento = ?', [$m]);
            }
            Db::esegui('UPDATE note_spese_righe SET id_movimento = NULL, id_carico = NULL WHERE id_nota = ?', [$id]);
            if ($n['id_conto'] !== null) {
                Contabilita::verificaCassa((int) $n['id_conto']);
            }
            Db::esegui('UPDATE note_spese SET stato = \'approvata\', rimborsata_il = NULL, id_conto = NULL, metodo = NULL, modificata_il = UTC_TIMESTAMP() WHERE id_nota = ?', [$id]);
        });
    }

    /** R-RIMB-2/6. */
    public static function elimina(string $id): void
    {
        $n = Db::riga('SELECT * FROM note_spese WHERE id_nota = ?', [$id]) ?? throw new RegolaEccezione('Nota spese non trovata.');
        if (!self::puoModificare($n)) {
            throw new RegolaEccezione($n['stato'] === 'rimborsata' ? 'Una nota rimborsata non si elimina: annulla prima il rimborso.' : 'Questa nota non la puoi eliminare.');
        }
        Db::esegui('DELETE FROM note_spese WHERE id_nota = ?', [$id]);
    }
}
