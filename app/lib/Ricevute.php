<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Ricevute.php
 *  Descrizione ..: Ricevute per quote associative, erogazioni liberali e
 *                  corsi o altre attività. Modulo nuovo, non c'è
 *                  nell'originale. Solo per gli amministratori.
 *
 *                  Regole:
 *                    R-RIC-1  numero progressivo per anno solare, un'unica
 *                             serie, senza buchi: si assegna all'emissione
 *                             e non cambia più;
 *                    R-RIC-2  la numerazione segue le date: una ricevuta non
 *                             può avere data anteriore all'ultima dello
 *                             stesso anno, né data futura;
 *                    R-RIC-3  una ricevuta non si cancella né si modifica:
 *                             si annulla con un motivo, e il numero resta;
 *                    R-RIC-4  ogni ricevuta è legata a un'entrata della
 *                             prima nota; un'entrata ha al più una ricevuta
 *                             valida;
 *                    R-RIC-5  il bollo e i dati dell'ente si fissano
 *                             all'emissione, secondo la Configurazione di
 *                             quel momento.
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 *  0.16.0 2026-12-17  D.Candela  Chi non è admin vede solo le ricevute intestate a sé (elenco, scheda, stampa).
 *  0.24.0 2026-12-23  D.Candela  Ricevute e loro impostazioni anche al tesoriere (R-TES-1).
 *  0.28.0 2026-12-23  D.Candela  Anno della quota (R-QUO-2); codice fiscale e indirizzo dalla scheda del socio; i dati dell'ente si salvano in Associazione.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

final class Ricevute
{
    public const TIPI = [
        'quota'      => 'Quota associativa',
        'liberalita' => 'Erogazione liberale',
        'corso'      => 'Corso o altra attività',
    ];

    public const BOLLO = [
        'esente'   => 'Esente',
        'marca'    => 'Marca da bollo',
        'virtuale' => 'Bollo virtuale',
        'nessuno'  => 'Non dovuto',
    ];

    // ------------------------------------------------------ impostazioni

    /** @return array<string,mixed> */
    public static function impostazioni(): array
    {
        return Db::riga('SELECT * FROM contabilita_impostazioni WHERE id = 1') ?? [];
    }

    /**
     * Salva la firma e il regime del bollo. I dati dell'associazione stanno
     * in un posto solo: Associazione::salvaDati().
     *
     * @param array<string,mixed> $d
     * @throws RegolaEccezione
     */
    public static function salvaImpostazioni(array $d): void
    {
        Permessi::esigiContabile();
        $regime = (string) ($d['regime_bollo'] ?? '');
        if (!in_array($regime, ['esente', 'dovuto'], true)) {
            throw new RegolaEccezione('Scegli il regime del bollo.');
        }
        $dicitura = Campi::testo($d['dicitura_esenzione'] ?? '', 255, 'Dicitura di esenzione') ?? '';
        if ($regime === 'esente' && $dicitura === '') {
            throw new RegolaEccezione('Con l\'esenzione serve la dicitura da stampare sulle ricevute.');
        }
        Db::esegui('UPDATE contabilita_impostazioni SET firmatario = ?,
                        regime_bollo = ?, dicitura_esenzione = ?, soglia_bollo = ?, importo_bollo = ?, bollo_virtuale = ?, testo_liberalita = ? WHERE id = 1', [
            Campi::testo($d['firmatario'] ?? '', 150, 'Firma') ?? '',
            $regime,
            $dicitura,
            Contabilita::importo($d['soglia_bollo'] ?? '', 'Soglia del bollo', true),
            Contabilita::importo($d['importo_bollo'] ?? '', 'Importo del bollo', true),
            Campi::testo($d['bollo_virtuale'] ?? '', 255, 'Estremi del bollo virtuale') ?? '',
            Campi::testo($d['testo_liberalita'] ?? '', 2000, 'Testo per le erogazioni liberali'),
        ]);
    }

    /**
     * Il bollo che toccherebbe a una ricevuta di questo importo, con il
     * testo da stampare (R-RIC-5).
     *
     * @return array{0:string,1:?string}
     */
    public static function bollo(string $importo, ?array $imp = null): array
    {
        $imp ??= self::impostazioni();
        if (($imp['regime_bollo'] ?? 'dovuto') === 'esente') {
            return ['esente', (string) $imp['dicitura_esenzione']];
        }
        if ((int) round((float) $importo * 100) <= (int) round((float) $imp['soglia_bollo'] * 100)) {
            return ['nessuno', null];
        }
        $euro = Contabilita::euro($imp['importo_bollo']);
        if (trim((string) $imp['bollo_virtuale']) !== '') {
            return ['virtuale', "Imposta di bollo di € $euro assolta in modo virtuale – " . trim((string) $imp['bollo_virtuale'])];
        }
        return ['marca', "Marca da bollo da € $euro applicata sull'originale."];
    }

    // ----------------------------------------------------------- elenco

    /** @return array{anno:int,tipo:string,stato:string,testo:string} */
    public static function filtri(array $get): array
    {
        $anno = (int) ($get['anno'] ?? 0);
        $tipo = (string) ($get['tipo'] ?? '');
        $stato = (string) ($get['stato'] ?? '');
        return [
            'anno'  => $anno >= 1900 && $anno <= 2999 ? $anno : (int) date('Y'),
            'tipo'  => isset(self::TIPI[$tipo]) ? $tipo : '',
            'stato' => in_array($stato, ['valide', 'annullate'], true) ? $stato : '',
            'testo' => trim((string) ($get['testo'] ?? '')),
        ];
    }

    /** @return list<array<string,mixed>> */
    public static function elenco(array $f): array
    {
        $dove = ['r.anno = ?'];
        $par = [$f['anno']];
        if (!Permessi::isContabile()) {
            // I soci vedono solo le ricevute intestate a sé.
            $dove[] = 'r.id_socio = ?';
            $par[] = self::mioSocio();
        }
        if ($f['tipo'] !== '') {
            $dove[] = 'r.tipo = ?';
            $par[] = $f['tipo'];
        }
        if ($f['stato'] !== '') {
            $dove[] = 'r.annullata = ' . ($f['stato'] === 'annullate' ? '1' : '0');
        }
        if ($f['testo'] !== '') {
            $dove[] = "CONCAT_WS(' ', r.intestatario, r.codice_fiscale, r.causale, r.numero) LIKE ?";
            $par[] = '%' . $f['testo'] . '%';
        }
        return Db::righe('SELECT r.* FROM ricevute r WHERE ' . implode(' AND ', $dove) . ' ORDER BY r.anno DESC, r.numero DESC', $par);
    }

    /** @return array<string,mixed>|null */
    public static function scheda(string $id): ?array
    {
        $r = Db::riga('SELECT r.*, m.voce, m.id_conto, c.nome AS nome_conto FROM ricevute r
                         LEFT JOIN contabilita_movimenti m ON m.id_movimento = r.id_movimento
                         LEFT JOIN contabilita_conti c ON c.id_conto = m.id_conto WHERE r.id_ricevuta = ?', [$id]);
        if ($r !== null && !Permessi::isContabile() && (int) $r['id_socio'] !== self::mioSocio()) {
            return null;
        }
        if ($r !== null) {
            $r['ente'] = json_decode((string) $r['dati_ente'], true) ?: [];
        }
        return $r;
    }

    /** Il socio collegato all'utenza; -1 se non c'è (così non combacia con nessuna ricevuta). */
    private static function mioSocio(): int
    {
        $io = Auth::utente();
        return $io !== null && $io['id_socio'] !== null ? (int) $io['id_socio'] : -1;
    }

    /** Il prossimo numero dell'anno, per mostrarlo nel modulo. */
    public static function prossimoNumero(int $anno): int
    {
        return (int) Db::valore('SELECT COALESCE(MAX(numero), 0) + 1 FROM ricevute WHERE anno = ?', [$anno]);
    }

    /** La voce del Modello D che si propone per un tipo di ricevuta. */
    public static function voceDiSerie(string $tipo, bool $socio): string
    {
        return match ($tipo) {
            'quota'      => 'E-A1',
            'liberalita' => 'E-A4',
            default      => $socio ? 'E-A3' : 'E-A7',
        };
    }

    // -------------------------------------------------------- emissione

    /**
     * Emette una ricevuta. Senza $idMovimento crea anche l'entrata nella
     * prima nota; con $idMovimento la ricevuta prende data, importo e conto
     * di quell'entrata. Tutto in una transazione.
     *
     * @param array<string,mixed> $d
     * @throws RegolaEccezione
     */
    public static function emetti(array $d, ?string $idMovimento = null): string
    {
        Permessi::esigiContabile();
        $tipo = (string) ($d['tipo'] ?? '');
        if (!isset(self::TIPI[$tipo])) {
            throw new RegolaEccezione('Scegli il tipo di ricevuta.');
        }
        $socio = (int) ($d['id_socio'] ?? 0);
        $socio = $socio > 0 ? $socio : null;
        $nomeSocio = $socio === null ? null : Db::valore("SELECT TRIM(CONCAT(COALESCE(nome, ''), ' ', COALESCE(cognome, ''))) FROM soci WHERE id_socio = ?", [$socio]);
        if ($socio !== null && $nomeSocio === null) {
            throw new RegolaEccezione('Socio non trovato.');
        }
        // Scelto il socio, il nome si può lasciare vuoto: si prende dalla sua scheda.
        $intestatario = Campi::testo($d['intestatario'] ?? '', 200, 'Ricevuta da') ?? ($nomeSocio !== '' ? $nomeSocio : null)
            ?? throw new RegolaEccezione('Scrivi da chi è stata ricevuta la somma.');
        $cf = self::codiceFiscale($d['codice_fiscale'] ?? '', 'di chi versa');
        $indirizzo = Campi::testo($d['indirizzo'] ?? '', 255, 'Indirizzo');
        if ($socio !== null && $intestatario === $nomeSocio) {
            // Paga il socio stesso: codice fiscale e indirizzo lasciati vuoti si prendono dalla sua scheda.
            $r = Db::riga("SELECT codice_fiscale, NULLIF(CONCAT_WS(', ', indirizzo, NULLIF(CONCAT_WS(' ', cap, comune, CONCAT('(', provincia, ')')), '')), '') AS indirizzo
                            FROM soci_riservati WHERE id_socio = ?", [$socio]);
            $cf ??= $r['codice_fiscale'] ?? null;
            $indirizzo ??= isset($r['indirizzo']) ? mb_substr($r['indirizzo'], 0, 255) : null;
        }
        $causale = Campi::testo($d['causale'] ?? '', 255, 'Causale') ?? throw new RegolaEccezione('La causale è obbligatoria.');
        if ($tipo === 'quota' && $socio === null) {
            throw new RegolaEccezione('Una quota associativa la versa un socio: sceglilo dall\'elenco.');
        }

        return (string) Db::transazione(static function () use ($d, $idMovimento, $tipo, $intestatario, $cf, $indirizzo, $causale, $socio): string {
            if ($idMovimento === null) {
                $metodo = (string) ($d['metodo'] ?? '');
                $idMovimento = Contabilita::salvaMovimento(null, [
                    'tipo' => 'entrata', 'data' => $d['data'] ?? '', 'importo' => $d['importo'] ?? '',
                    'voce' => ($d['voce'] ?? '') !== '' ? $d['voce'] : self::voceDiSerie($tipo, $socio !== null),
                    'id_conto' => $d['id_conto'] ?? 0, 'descrizione' => $causale, 'controparte' => $intestatario,
                    'id_socio' => $socio, 'metodo' => $metodo,
                ]);
            } else {
                $m = Db::riga('SELECT * FROM contabilita_movimenti WHERE id_movimento = ? FOR UPDATE', [$idMovimento])
                    ?? throw new RegolaEccezione('Movimento non trovato.');
                if ($m['tipo'] !== 'entrata') {
                    throw new RegolaEccezione('Una ricevuta si emette solo per un\'entrata.');
                }
                if (Db::valore('SELECT 1 FROM ricevute WHERE id_movimento = ? AND annullata = 0', [$idMovimento])) {
                    throw new RegolaEccezione('Questa entrata ha già una ricevuta valida.');
                }
                $metodo = (string) ($m['metodo'] ?? ($d['metodo'] ?? ''));
                if ($m['metodo'] === null && $metodo !== '') {
                    Db::esegui('UPDATE contabilita_movimenti SET metodo = ? WHERE id_movimento = ?', [$metodo, $idMovimento]);
                }
            }
            if (!isset(Contabilita::METODI[$metodo])) {
                throw new RegolaEccezione('Indica come è stata pagata la somma.');
            }
            $m = Db::riga('SELECT data, importo FROM contabilita_movimenti WHERE id_movimento = ?', [$idMovimento]);
            $data = (string) $m['data'];
            if ($data > date('Y-m-d')) {
                throw new RegolaEccezione('Una ricevuta attesta una somma già ricevuta: la data non può essere futura.');
            }
            $anno = (int) substr($data, 0, 4);
            // R-QUO-2: l'anno della quota, se non è indicato, è quello del pagamento.
            $annoQuota = $tipo === 'quota' ? Quote::anno($d['anno_quota'] ?? '', $anno) : null;
            // R-RIC-1/2: si blocca l'ultima ricevuta dell'anno; la chiave
            // unica (anno, numero) ferma comunque due emissioni simultanee.
            $ultima = Db::riga('SELECT numero, data FROM ricevute WHERE anno = ? ORDER BY numero DESC LIMIT 1 FOR UPDATE', [$anno]);
            if ($ultima !== null && $data < $ultima['data']) {
                throw new RegolaEccezione("La ricevuta n. {$ultima['numero']}/$anno è del " . Viste::data($ultima['data'])
                    . ': la numerazione segue le date, quindi una nuova ricevuta non può avere una data precedente.');
            }
            $numero = ($ultima['numero'] ?? 0) + 1;
            $imp = self::impostazioni();
            [$bollo, $testoBollo] = self::bollo((string) $m['importo'], $imp);
            $ente = [
                'denominazione'    => $imp['denominazione'] !== '' ? $imp['denominazione'] : (string) (Configurazione::gruppo()['nome_gruppo'] ?? ''),
                'codice_fiscale'   => $imp['codice_fiscale'],
                'sede'             => $imp['sede'],
                'iscrizione_runts' => $imp['iscrizione_runts'],
                'firmatario'       => $imp['firmatario'],
                'testo_liberalita' => $tipo === 'liberalita' ? $imp['testo_liberalita'] : null,
            ];
            $id = Testo::uuid();
            Db::esegui('INSERT INTO ricevute (id_ricevuta, anno, numero, data, tipo, anno_quota, id_movimento, id_socio, intestatario, codice_fiscale, indirizzo,
                            importo, causale, metodo, bollo, testo_bollo, dati_ente, creata_il)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
                [$id, $anno, $numero, $data, $tipo, $annoQuota, $idMovimento, $socio, $intestatario, $cf, $indirizzo, $m['importo'], $causale, $metodo,
                 $bollo, $testoBollo, json_encode($ente, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            return $id;
        });
    }

    /** R-RIC-3. @throws RegolaEccezione */
    public static function annulla(string $id, mixed $motivo): void
    {
        Permessi::esigiContabile();
        $motivo = Campi::testo($motivo, 255, 'Motivo') ?? throw new RegolaEccezione('Scrivi il motivo dell\'annullamento: resta sulla ricevuta.');
        $r = Db::riga('SELECT annullata FROM ricevute WHERE id_ricevuta = ?', [$id]) ?? throw new RegolaEccezione('Ricevuta non trovata.');
        if ((int) $r['annullata'] === 1) {
            throw new RegolaEccezione('La ricevuta è già annullata.');
        }
        Db::esegui('UPDATE ricevute SET annullata = 1, annullata_il = UTC_TIMESTAMP(), motivo_annullamento = ? WHERE id_ricevuta = ?', [$motivo, $id]);
    }

    // ----------------------------------------------------------- supporto

    /**
     * Codice fiscale facoltativo: 16 caratteri (persona) o 11 cifre (ente).
     * Si controlla la forma, non il carattere di controllo: un codice
     * «omocodico» è valido ma ha lettere al posto delle cifre.
     */
    public static function codiceFiscale(mixed $valore, string $di): ?string
    {
        $v = strtoupper(str_replace(' ', '', trim((string) $valore)));
        if ($v === '') {
            return null;
        }
        if (!preg_match('/^([A-Z0-9]{16}|\d{11})$/', $v)) {
            throw new RegolaEccezione("Il codice fiscale $di non è valido: 16 caratteri per una persona, 11 cifre per un ente.");
        }
        return $v;
    }

    /** 1234.5 → «milleduecentotrentaquattro/50», come si scrive sulle ricevute. */
    public static function inLettere(string|float $importo): string
    {
        $centesimi = (int) round((float) $importo * 100);
        // L'accento cade solo su un «tre» finale: ventitré, centotré, ma ventitremila.
        $lettere = (string) preg_replace('/(?<=.)tre$/u', 'tré', self::numeroInLettere(intdiv($centesimi, 100)));
        return $lettere . '/' . str_pad((string) ($centesimi % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function numeroInLettere(int $n): string
    {
        $unita = ['zero', 'uno', 'due', 'tre', 'quattro', 'cinque', 'sei', 'sette', 'otto', 'nove', 'dieci', 'undici', 'dodici',
                  'tredici', 'quattordici', 'quindici', 'sedici', 'diciassette', 'diciotto', 'diciannove'];
        $decine = ['', '', 'venti', 'trenta', 'quaranta', 'cinquanta', 'sessanta', 'settanta', 'ottanta', 'novanta'];
        if ($n < 20) {
            return $unita[$n];
        }
        if ($n < 100) {
            $d = $decine[intdiv($n, 10)];
            $u = $n % 10;
            if ($u === 1 || $u === 8) {
                $d = substr($d, 0, -1); // ventuno, ventotto
            }
            return $d . ($u === 0 ? '' : $unita[$u]);
        }
        if ($n < 1000) {
            $c = intdiv($n, 100);
            $resto = $n % 100;
            $cento = ($c === 1 ? '' : $unita[$c]) . 'cento';
            if ($resto >= 80 && $resto < 90) {
                $cento = substr($cento, 0, -1); // centottanta
            }
            return $cento . ($resto === 0 ? '' : self::numeroInLettere($resto));
        }
        if ($n < 1000000) {
            $m = intdiv($n, 1000);
            $resto = $n % 1000;
            return ($m === 1 ? 'mille' : self::numeroInLettere($m) . 'mila') . ($resto === 0 ? '' : self::numeroInLettere($resto));
        }
        $mi = intdiv($n, 1000000);
        $resto = $n % 1000000;
        return ($mi === 1 ? 'unmilione' : self::numeroInLettere($mi) . 'milioni') . ($resto === 0 ? '' : self::numeroInLettere($resto));
    }
}
