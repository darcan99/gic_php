<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Contabilita.php
 *  Descrizione ..: Contabilità per cassa dell'APS: conti, prima nota e
 *                  rendiconto secondo il Modello D del DM 5 marzo 2020
 *                  (GU n. 102 del 18-4-2020). Modulo nuovo, non c'è
 *                  nell'originale. Solo per gli amministratori.
 *
 *                  Regole:
 *                    R-CONT-1  la voce di un movimento è del suo tipo
 *                              (entrata/uscita); il giroconto non ha voce;
 *                    R-CONT-2  niente movimenti prima della data del saldo
 *                              iniziale del conto;
 *                    R-CONT-3  una cassa non va mai sotto zero;
 *                    R-CONT-4  un movimento con una ricevuta valida non si
 *                              elimina e non cambia data, importo, tipo;
 *                    R-CONT-5  un conto con movimenti non si elimina;
 *                    R-RIMB-6  l'uscita di un rimborso non si elimina e non
 *                              cambia data, importo, tipo (vedi Rimborsi).
 *  Versione .....: 0.24.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 *  0.11.0 2026-12-17  D.Candela  Le uscite dei rimborsi si cambiano solo dalla nota spese.
 *  0.24.0 2026-12-23  D.Candela  Conti e movimenti anche al tesoriere (R-TES-1).
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

final class Contabilita
{
    public const TIPI = ['entrata' => 'Entrata', 'uscita' => 'Uscita', 'giroconto' => 'Giroconto'];
    public const METODI = ['contanti' => 'Contanti', 'bonifico' => 'Bonifico', 'carta' => 'Carta o bancomat', 'assegno' => 'Assegno', 'altro' => 'Altro'];
    public const TIPI_CONTO = ['cassa' => 'Cassa', 'banca' => 'Banca o posta'];

    /**
     * Le sezioni del Modello D: lettera → [titolo uscite, titolo entrate,
     * riga dell'avanzo/disavanzo o null]. «I» è il riquadro degli
     * investimenti e disinvestimenti.
     */
    public const SEZIONI = [
        'A' => ['A) Uscite da attività di interesse generale', 'A) Entrate da attività di interesse generale', 'Avanzo/disavanzo attività di interesse generale'],
        'B' => ['B) Uscite da attività diverse', 'B) Entrate da attività diverse', 'Avanzo/disavanzo attività diverse'],
        'C' => ['C) Uscite da attività di raccolta fondi', 'C) Entrate da attività di raccolta fondi', 'Avanzo/disavanzo attività di raccolta fondi'],
        'D' => ['D) Uscite da attività finanziarie e patrimoniali', 'D) Entrate da attività finanziarie e patrimoniali', 'Avanzo/disavanzo attività finanziarie e patrimoniali'],
        'E' => ['E) Uscite di supporto generale', 'E) Entrate di supporto generale', null],
        'I' => ['Uscite da investimenti in immobilizzazioni o da deflussi di capitale di terzi',
                'Entrate da disinvestimenti in immobilizzazioni o da flussi di capitale di terzi',
                'Avanzo/disavanzo da entrate e uscite per investimenti e disinvestimenti patrimoniali e finanziamenti'],
    ];

    /**
     * Le voci del Modello D, con il testo del decreto. Codice → [tipo,
     * sezione, testo]. Le due «Imposte» hanno sezione «IMP» (gestione) e
     * «IMPI» (riquadro investimenti), come nello schema.
     */
    public const VOCI = [
        'U-A1' => ['uscita', 'A', '1) Materie prime, sussidiarie, di consumo e di merci'],
        'U-A2' => ['uscita', 'A', '2) Servizi'],
        'U-A3' => ['uscita', 'A', '3) Godimento beni di terzi'],
        'U-A4' => ['uscita', 'A', '4) Personale'],
        'U-A5' => ['uscita', 'A', '5) Uscite diverse di gestione'],
        'U-B1' => ['uscita', 'B', '1) Materie prime, sussidiarie, di consumo e di merci'],
        'U-B2' => ['uscita', 'B', '2) Servizi'],
        'U-B3' => ['uscita', 'B', '3) Godimento beni di terzi'],
        'U-B4' => ['uscita', 'B', '4) Personale'],
        'U-B5' => ['uscita', 'B', '5) Uscite diverse di gestione'],
        'U-C1' => ['uscita', 'C', '1) Uscite per raccolte fondi abituali'],
        'U-C2' => ['uscita', 'C', '2) Uscite per raccolte fondi occasionali'],
        'U-C3' => ['uscita', 'C', '3) Altre uscite'],
        'U-D1' => ['uscita', 'D', '1) Su rapporti bancari'],
        'U-D2' => ['uscita', 'D', '2) Su investimenti finanziari'],
        'U-D3' => ['uscita', 'D', '3) Su patrimonio edilizio'],
        'U-D4' => ['uscita', 'D', '4) Su altri beni patrimoniali'],
        'U-D5' => ['uscita', 'D', '5) Altre uscite'],
        'U-E1' => ['uscita', 'E', '1) Materie prime, sussidiarie, di consumo e di merci'],
        'U-E2' => ['uscita', 'E', '2) Servizi'],
        'U-E3' => ['uscita', 'E', '3) Godimento beni di terzi'],
        'U-E4' => ['uscita', 'E', '4) Personale'],
        'U-E5' => ['uscita', 'E', '5) Altre uscite'],
        'U-IMP' => ['uscita', 'IMP', 'Imposte'],
        'U-I1' => ['uscita', 'I', '1) Investimenti in immobilizzazioni inerenti alle attività di interesse generale'],
        'U-I2' => ['uscita', 'I', '2) Investimenti in immobilizzazioni inerenti alle attività diverse'],
        'U-I3' => ['uscita', 'I', '3) Investimenti in attività finanziarie e patrimoniali'],
        'U-I4' => ['uscita', 'I', '4) Rimborso di finanziamenti per quota capitale e di prestiti'],
        'U-IMPI' => ['uscita', 'IMPI', 'Imposte (riquadro investimenti)'],
        'E-A1' => ['entrata', 'A', '1) Entrate da quote associative e apporti dei fondatori'],
        'E-A2' => ['entrata', 'A', '2) Entrate dagli associati per attività mutuali'],
        'E-A3' => ['entrata', 'A', '3) Entrate per prestazioni e cessioni ad associati e fondatori'],
        'E-A4' => ['entrata', 'A', '4) Erogazioni liberali'],
        'E-A5' => ['entrata', 'A', '5) Entrate del 5 per mille'],
        'E-A6' => ['entrata', 'A', '6) Contributi da soggetti privati'],
        'E-A7' => ['entrata', 'A', '7) Entrate per prestazioni e cessioni a terzi'],
        'E-A8' => ['entrata', 'A', '8) Contributi da enti pubblici'],
        'E-A9' => ['entrata', 'A', '9) Entrate da contratti con enti pubblici'],
        'E-A10' => ['entrata', 'A', '10) Altre entrate'],
        'E-B1' => ['entrata', 'B', '1) Entrate per prestazioni e cessioni ad associati e fondatori'],
        'E-B2' => ['entrata', 'B', '2) Contributi da soggetti privati'],
        'E-B3' => ['entrata', 'B', '3) Entrate per prestazioni e cessioni a terzi'],
        'E-B4' => ['entrata', 'B', '4) Contributi da enti pubblici'],
        'E-B5' => ['entrata', 'B', '5) Entrate da contratti con enti pubblici'],
        'E-B6' => ['entrata', 'B', '6) Altre entrate'],
        'E-C1' => ['entrata', 'C', '1) Entrate da raccolte fondi abituali'],
        'E-C2' => ['entrata', 'C', '2) Entrate da raccolte fondi occasionali'],
        'E-C3' => ['entrata', 'C', '3) Altre entrate'],
        'E-D1' => ['entrata', 'D', '1) Da rapporti bancari'],
        'E-D2' => ['entrata', 'D', '2) Da altri investimenti finanziari'],
        'E-D3' => ['entrata', 'D', '3) Da patrimonio edilizio'],
        'E-D4' => ['entrata', 'D', '4) Da altri beni patrimoniali'],
        'E-D5' => ['entrata', 'D', '5) Altre entrate'],
        'E-E1' => ['entrata', 'E', '1) Entrate da distacco del personale'],
        'E-E2' => ['entrata', 'E', '2) Altre entrate di supporto generale'],
        'E-I1' => ['entrata', 'I', '1) Disinvestimenti di immobilizzazioni inerenti alle attività di interesse generale'],
        'E-I2' => ['entrata', 'I', '2) Disinvestimenti di immobilizzazioni inerenti alle attività diverse'],
        'E-I3' => ['entrata', 'I', '3) Disinvestimenti di attività finanziarie e patrimoniali'],
        'E-I4' => ['entrata', 'I', '4) Ricevimento di finanziamenti e di prestiti'],
    ];

    /** Le voci di un tipo, raggruppate per sezione: per i <select>. @return array<string,array<string,string>> */
    public static function vociPerSezione(string $tipo): array
    {
        $gruppi = [];
        foreach (self::VOCI as $codice => [$t, $sez, $testo]) {
            if ($t !== $tipo) {
                continue;
            }
            $titolo = match ($sez) {
                'IMP' => 'Imposte',
                'IMPI' => 'Investimenti e disinvestimenti',
                default => self::SEZIONI[$sez][$tipo === 'uscita' ? 0 : 1],
            };
            $gruppi[$titolo][$codice] = $testo;
        }
        return $gruppi;
    }

    /** «E-A4» → «A4 Erogazioni liberali», per gli elenchi. */
    public static function nomeVoce(?string $codice): string
    {
        if ($codice === null || !isset(self::VOCI[$codice])) {
            return '';
        }
        [, $sez, $testo] = self::VOCI[$codice];
        $testo = (string) preg_replace('/^\d+\) /', '', $testo);
        return in_array($sez, ['IMP', 'IMPI'], true) ? $testo : $sez . substr($codice, 3) . ' ' . $testo;
    }

    // ---------------------------------------------------------- importi

    /**
     * Un importo scritto da una persona: «1.234,56», «1234.56», «12,5»,
     * «€ 30». Restituisce la stringa per il database («1234.56»): niente
     * float, che arrotonderebbe i centesimi.
     *
     * @throws RegolaEccezione
     */
    public static function importo(mixed $valore, string $etichetta = 'Importo', bool $ammessoZero = false): string
    {
        $v = str_replace(['€', ' ', "\u{00A0}"], '', trim((string) $valore));
        if (str_contains($v, ',')) {
            $v = str_replace(',', '.', str_replace('.', '', $v));
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $v)) {
            $v = str_replace('.', '', $v); // «1.500»: punto delle migliaia
        }
        $negativo = str_starts_with($v, '-');
        if ($negativo) {
            $v = substr($v, 1);
        }
        if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $v)) {
            throw new RegolaEccezione("$etichetta non valido: scrivi un numero con al massimo due decimali, per esempio 25,50.");
        }
        [$interi, $dec] = array_pad(explode('.', $v), 2, '');
        $v = ltrim($interi, '0') === '' ? '0' : ltrim($interi, '0');
        $v .= '.' . str_pad($dec, 2, '0');
        if ($negativo && $v !== '0.00') {
            if (!$ammessoZero) {
                throw new RegolaEccezione("$etichetta deve essere maggiore di zero.");
            }
            $v = '-' . $v;
        }
        if (!$ammessoZero && $v === '0.00') {
            throw new RegolaEccezione("$etichetta deve essere maggiore di zero.");
        }
        return $v;
    }

    /** Due importi del database uguali al centesimo, senza confronti fra float. */
    public static function stessoImporto(string|float $a, string|float $b): bool
    {
        return (int) round((float) $a * 100) === (int) round((float) $b * 100);
    }

    /** 1234.5 → «1.234,50». */
    public static function euro(mixed $v): string
    {
        return number_format((float) $v, 2, ',', '.');
    }

    // ------------------------------------------------------------- conti

    /** @return list<array<string,mixed>> tutti i conti con il saldo di oggi */
    public static function conti(bool $soloAttivi = false): array
    {
        $conti = Db::righe('SELECT c.*, (SELECT COUNT(*) FROM contabilita_movimenti m WHERE m.id_conto = c.id_conto OR m.id_conto_destinazione = c.id_conto) AS movimenti
                              FROM contabilita_conti c' . ($soloAttivi ? ' WHERE c.attivo = 1' : '') . ' ORDER BY c.tipo, c.nome');
        foreach ($conti as &$c) {
            $c['saldo'] = self::saldo((int) $c['id_conto'], date('Y-m-d'));
        }
        return $conti;
    }

    /** @return array<string,mixed>|null */
    public static function conto(int $id): ?array
    {
        return Db::riga('SELECT * FROM contabilita_conti WHERE id_conto = ?', [$id]);
    }

    /** Il saldo di un conto alla fine del giorno indicato. */
    public static function saldo(int $idConto, string $alGiorno): string
    {
        return (string) Db::valore(
            "SELECT c.saldo_iniziale + COALESCE((SELECT SUM(CASE
                        WHEN m.tipo = 'entrata' THEN m.importo
                        WHEN m.tipo = 'uscita' THEN -m.importo
                        WHEN m.id_conto = c.id_conto THEN -m.importo
                        ELSE m.importo END)
                      FROM contabilita_movimenti m
                     WHERE (m.id_conto = c.id_conto OR m.id_conto_destinazione = c.id_conto) AND m.data <= ?), 0)
               FROM contabilita_conti c WHERE c.id_conto = ?",
            [$alGiorno, $idConto]
        );
    }

    /**
     * Crea o modifica un conto. Il saldo iniziale e la sua data si cambiano
     * solo se non ci sono movimenti prima della nuova data (R-CONT-2).
     *
     * @param array<string,mixed> $d
     * @throws RegolaEccezione
     */
    public static function salvaConto(?int $id, array $d): int
    {
        Permessi::esigiContabile();
        $nome = Campi::testo($d['nome'] ?? '', 100, 'Nome') ?? throw new RegolaEccezione('Il nome del conto è obbligatorio.');
        $tipo = (string) ($d['tipo'] ?? '');
        if (!isset(self::TIPI_CONTO[$tipo])) {
            throw new RegolaEccezione('Scegli se il conto è una cassa o un conto in banca o in posta.');
        }
        $saldo = self::importo(($d['saldo_iniziale'] ?? '') === '' ? '0' : $d['saldo_iniziale'], 'Saldo iniziale', true);
        if ($tipo === 'cassa' && str_starts_with($saldo, '-')) {
            throw new RegolaEccezione('Una cassa non può partire da un saldo negativo.');
        }
        $data = Campi::data($d['data_saldo_iniziale'] ?? '', 'La data del saldo iniziale non è valida.');
        $attivo = !empty($d['attivo']) ? 1 : 0;
        if (Db::valore('SELECT 1 FROM contabilita_conti WHERE nome = ? AND id_conto <> ?', [$nome, $id ?? 0])) {
            throw new RegolaEccezione("Esiste già un conto «{$nome}».");
        }
        return (int) Db::transazione(static function () use ($id, $nome, $tipo, $saldo, $data, $attivo): int {
            if ($id === null) {
                Db::esegui('INSERT INTO contabilita_conti (nome, tipo, saldo_iniziale, data_saldo_iniziale, attivo) VALUES (?, ?, ?, ?, ?)',
                    [$nome, $tipo, $saldo, $data, $attivo]);
                return (int) Db::pdo()->lastInsertId();
            }
            if (self::conto($id) === null) {
                throw new RegolaEccezione('Conto non trovato.');
            }
            $prima = Db::valore('SELECT MIN(data) FROM contabilita_movimenti WHERE (id_conto = ? OR id_conto_destinazione = ?) AND data < ?', [$id, $id, $data]);
            if ($prima !== null) {
                throw new RegolaEccezione('Il conto ha movimenti dal ' . Viste::data((string) $prima) . ': la data del saldo iniziale non può essere successiva.');
            }
            Db::esegui('UPDATE contabilita_conti SET nome = ?, tipo = ?, saldo_iniziale = ?, data_saldo_iniziale = ?, attivo = ? WHERE id_conto = ?',
                [$nome, $tipo, $saldo, $data, $attivo, $id]);
            self::verificaCassa($id);
            return $id;
        });
    }

    /** R-CONT-5. @throws RegolaEccezione */
    public static function eliminaConto(int $id): void
    {
        Permessi::esigiContabile();
        if (Db::valore('SELECT 1 FROM contabilita_movimenti WHERE id_conto = ? OR id_conto_destinazione = ? LIMIT 1', [$id, $id])) {
            throw new RegolaEccezione('Il conto ha dei movimenti: non si può eliminare. Puoi segnarlo come non più in uso.');
        }
        Db::esegui('DELETE FROM contabilita_conti WHERE id_conto = ?', [$id]);
    }

    /**
     * R-CONT-3: giorno per giorno, una cassa non scende sotto zero. Si
     * guarda la fine di ogni giorno: l'ordine dei movimenti dentro la
     * stessa giornata non si conosce.
     *
     * @throws RegolaEccezione
     */
    public static function verificaCassa(int $idConto): void
    {
        $c = self::conto($idConto);
        if ($c === null || $c['tipo'] !== 'cassa') {
            return;
        }
        $giorni = Db::righe(
            "SELECT data, SUM(CASE WHEN tipo = 'entrata' THEN importo WHEN tipo = 'uscita' THEN -importo
                                   WHEN id_conto = ? THEN -importo ELSE importo END) AS delta
               FROM contabilita_movimenti WHERE id_conto = ? OR id_conto_destinazione = ?
              GROUP BY data ORDER BY data",
            [$idConto, $idConto, $idConto]
        );
        $saldo = (int) round((float) $c['saldo_iniziale'] * 100);
        foreach ($giorni as $g) {
            $saldo += (int) round((float) $g['delta'] * 100);
            if ($saldo < 0) {
                throw new RegolaEccezione('Con questo movimento «' . $c['nome'] . '» andrebbe sotto zero il ' . Viste::data((string) $g['data'])
                    . ' (' . self::euro($saldo / 100) . ' €): in una cassa non possono uscire più soldi di quanti ce ne sono. Controlla data e importo, o registra prima il prelievo.');
            }
        }
    }

    // --------------------------------------------------------- movimenti

    /**
     * I filtri della prima nota dalla richiesta.
     *
     * @return array{anno:int,conto:int,voce:string,tipo:string,testo:string}
     */
    public static function filtri(array $get): array
    {
        $anno = (int) ($get['anno'] ?? 0);
        $voce = (string) ($get['voce'] ?? '');
        $tipo = (string) ($get['tipo'] ?? '');
        return [
            'anno'  => $anno >= 1900 && $anno <= 2999 ? $anno : (int) date('Y'),
            'conto' => max(0, (int) ($get['conto'] ?? 0)),
            'voce'  => isset(self::VOCI[$voce]) ? $voce : '',
            'tipo'  => isset(self::TIPI[$tipo]) ? $tipo : '',
            'testo' => trim((string) ($get['testo'] ?? '')),
        ];
    }

    private static function sqlMovimenti(): string
    {
        return 'SELECT m.*, c.nome AS nome_conto, cd.nome AS nome_destinazione, s.label_socio,
                       r.id_ricevuta, r.anno AS ricevuta_anno, r.numero AS ricevuta_numero
                  FROM contabilita_movimenti m
                  JOIN contabilita_conti c ON c.id_conto = m.id_conto
                  LEFT JOIN contabilita_conti cd ON cd.id_conto = m.id_conto_destinazione
                  LEFT JOIN soci s ON s.id_socio = m.id_socio
                  LEFT JOIN ricevute r ON r.id_movimento = m.id_movimento AND r.annullata = 0';
    }

    /** @return list<array<string,mixed>> */
    public static function movimenti(array $f): array
    {
        $dove = ['YEAR(m.data) = ?'];
        $par = [$f['anno']];
        if ($f['conto'] > 0) {
            $dove[] = '(m.id_conto = ? OR m.id_conto_destinazione = ?)';
            array_push($par, $f['conto'], $f['conto']);
        }
        if ($f['voce'] !== '') {
            $dove[] = 'm.voce = ?';
            $par[] = $f['voce'];
        }
        if ($f['tipo'] !== '') {
            $dove[] = 'm.tipo = ?';
            $par[] = $f['tipo'];
        }
        if ($f['testo'] !== '') {
            $dove[] = "CONCAT_WS(' ', m.descrizione, m.controparte, m.documento, m.note, s.label_socio) LIKE ?";
            $par[] = '%' . $f['testo'] . '%';
        }
        return Db::righe(self::sqlMovimenti() . ' WHERE ' . implode(' AND ', $dove) . ' ORDER BY m.data, m.creato_il', $par);
    }

    /** @return array<string,mixed>|null */
    public static function movimento(string $id): ?array
    {
        return Db::riga(self::sqlMovimenti() . ' WHERE m.id_movimento = ?', [$id]);
    }

    /** Gli anni con movimenti, più quello in corso. @return list<int> */
    public static function anni(): array
    {
        $anni = array_map('intval', array_column(Db::righe('SELECT DISTINCT YEAR(data) AS a FROM contabilita_movimenti'), 'a'));
        $anni[] = (int) date('Y');
        $anni = array_unique($anni);
        rsort($anni);
        return $anni;
    }

    /**
     * Crea o modifica un movimento. Restituisce l'id.
     *
     * @param array<string,mixed> $d
     * @throws RegolaEccezione
     */
    public static function salvaMovimento(?string $id, array $d): string
    {
        Permessi::esigiContabile();
        $tipo = (string) ($d['tipo'] ?? '');
        if (!isset(self::TIPI[$tipo])) {
            throw new RegolaEccezione('Tipo di movimento non valido.');
        }
        $data = Campi::data($d['data'] ?? '', 'La data non è valida.');
        $importo = self::importo($d['importo'] ?? '');
        $voce = $tipo === 'giroconto' ? null : (string) ($d['voce'] ?? '');
        if ($voce !== null && (!isset(self::VOCI[$voce]) || self::VOCI[$voce][0] !== $tipo)) {
            throw new RegolaEccezione('Scegli la voce del rendiconto (Modello D) per questa ' . ($tipo === 'entrata' ? 'entrata.' : 'uscita.'));
        }
        $conto = (int) ($d['id_conto'] ?? 0);
        $dest = $tipo === 'giroconto' ? (int) ($d['id_conto_destinazione'] ?? 0) : null;
        if ($dest !== null && ($dest === 0 || $dest === $conto)) {
            throw new RegolaEccezione('Un giroconto sposta denaro fra due conti diversi: scegli il conto di arrivo.');
        }
        $descrizione = Campi::testo($d['descrizione'] ?? '', 255, 'Descrizione') ?? throw new RegolaEccezione('La descrizione è obbligatoria.');
        $metodo = (string) ($d['metodo'] ?? '');
        $metodo = $metodo === '' ? null : $metodo;
        if ($metodo !== null && !isset(self::METODI[$metodo])) {
            throw new RegolaEccezione('Mezzo di pagamento non valido.');
        }
        $socio = (int) ($d['id_socio'] ?? 0);
        if ($socio > 0 && !Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [$socio])) {
            throw new RegolaEccezione('Socio non trovato.');
        }
        $riga = [
            'data' => $data, 'tipo' => $tipo, 'voce' => $voce, 'importo' => $importo, 'id_conto' => $conto, 'id_conto_destinazione' => $dest,
            'descrizione' => $descrizione, 'controparte' => Campi::testo($d['controparte'] ?? '', 200, 'Controparte'),
            'id_socio' => $socio > 0 ? $socio : null, 'metodo' => $metodo,
            'documento' => Campi::testo($d['documento'] ?? '', 100, 'Documento'), 'note' => Campi::testo($d['note'] ?? '', 5000, 'Note'),
        ];

        return (string) Db::transazione(static function () use ($id, $riga): string {
            $vecchio = $id === null ? null : Db::riga('SELECT * FROM contabilita_movimenti WHERE id_movimento = ? FOR UPDATE', [$id]);
            if ($id !== null && $vecchio === null) {
                throw new RegolaEccezione('Movimento non trovato.');
            }
            foreach (array_filter([$riga['id_conto'], $riga['id_conto_destinazione']]) as $c) {
                $conto = self::conto((int) $c) ?? throw new RegolaEccezione('Conto non trovato.');
                $cambiato = $vecchio === null || !in_array((int) $c, [(int) $vecchio['id_conto'], (int) $vecchio['id_conto_destinazione']], true);
                if (!$conto['attivo'] && $cambiato) {
                    throw new RegolaEccezione("Il conto «{$conto['nome']}» non è più in uso.");
                }
                if ($riga['data'] < $conto['data_saldo_iniziale']) {
                    throw new RegolaEccezione("Il conto «{$conto['nome']}» parte dal " . Viste::data($conto['data_saldo_iniziale'])
                        . ' con il suo saldo iniziale: un movimento precedente non si può registrare. Se serve, sposta indietro la data del saldo iniziale.');
                }
            }
            if ($vecchio !== null && Db::valore('SELECT 1 FROM note_spese_righe WHERE id_movimento = ?', [$id])) {
                if ($vecchio['data'] !== $riga['data'] || $vecchio['tipo'] !== $riga['tipo'] || !self::stessoImporto($vecchio['importo'], $riga['importo'])
                    || (int) $vecchio['id_conto'] !== (int) $riga['id_conto']) {
                    throw new RegolaEccezione('Il movimento è il rimborso di una nota spese: data, importo e conto si cambiano annullando il rimborso dalla nota.');
                }
            }
            if ($vecchio !== null && Db::valore('SELECT 1 FROM ricevute WHERE id_movimento = ? AND annullata = 0', [$id])) {
                if ($vecchio['data'] !== $riga['data'] || $vecchio['tipo'] !== $riga['tipo'] || !self::stessoImporto($vecchio['importo'], $riga['importo'])) {
                    throw new RegolaEccezione('Il movimento ha una ricevuta: data, importo e tipo non si cambiano. Se sono sbagliati, annulla prima la ricevuta.');
                }
            }
            if ($vecchio === null) {
                $id = Testo::uuid();
                Db::esegui('INSERT INTO contabilita_movimenti (id_movimento, data, tipo, voce, importo, id_conto, id_conto_destinazione, descrizione, controparte,
                                id_socio, metodo, documento, note, creato_il, modificato_il)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
                    [$id, ...array_values($riga)]);
            } else {
                Db::esegui('UPDATE contabilita_movimenti SET data = ?, tipo = ?, voce = ?, importo = ?, id_conto = ?, id_conto_destinazione = ?, descrizione = ?,
                                controparte = ?, id_socio = ?, metodo = ?, documento = ?, note = ?, modificato_il = UTC_TIMESTAMP() WHERE id_movimento = ?',
                    [...array_values($riga), $id]);
            }
            $toccati = array_filter([$riga['id_conto'], $riga['id_conto_destinazione'], $vecchio['id_conto'] ?? null, $vecchio['id_conto_destinazione'] ?? null]);
            foreach (array_unique(array_map('intval', $toccati)) as $c) {
                self::verificaCassa($c);
            }
            return $id;
        });
    }

    /** R-CONT-4. @throws RegolaEccezione */
    public static function eliminaMovimento(string $id): void
    {
        Permessi::esigiContabile();
        Db::transazione(static function () use ($id): void {
            $m = Db::riga('SELECT * FROM contabilita_movimenti WHERE id_movimento = ? FOR UPDATE', [$id]) ?? throw new RegolaEccezione('Movimento non trovato.');
            $r = Db::riga('SELECT anno, numero FROM ricevute WHERE id_movimento = ? AND annullata = 0', [$id]);
            if ($r !== null) {
                throw new RegolaEccezione("Il movimento ha la ricevuta n. {$r['numero']}/{$r['anno']}: annulla prima la ricevuta.");
            }
            if (Db::valore('SELECT 1 FROM note_spese_righe WHERE id_movimento = ?', [$id])) {
                throw new RegolaEccezione('Il movimento è il rimborso di una nota spese: per toglierlo annulla il rimborso dalla nota.');
            }
            Db::esegui('DELETE FROM contabilita_movimenti WHERE id_movimento = ?', [$id]);
            foreach (array_filter([$m['id_conto'], $m['id_conto_destinazione']]) as $c) {
                self::verificaCassa((int) $c);
            }
        });
    }

    // ------------------------------------------------------- Modello D

    /**
     * Il rendiconto per cassa di un anno, con la colonna dell'anno prima.
     *
     * @return array{anno:int, voci:array<string,array{0:float,1:float}>, totali:array<string,array{0:float,1:float}>,
     *               cassa:array{0:float,1:float}, banca:array{0:float,1:float}, quadra:array{0:?float,1:?float}}
     */
    public static function modelloD(int $anno): array
    {
        $voci = array_fill_keys(array_keys(self::VOCI), [0.0, 0.0]);
        foreach ([$anno, $anno - 1] as $i => $a) {
            foreach (Db::righe("SELECT voce, SUM(importo) AS tot FROM contabilita_movimenti WHERE tipo <> 'giroconto' AND YEAR(data) = ? GROUP BY voce", [$a]) as $r) {
                if (isset($voci[$r['voce']])) {
                    $voci[$r['voce']][$i] = (float) $r['tot'];
                }
            }
        }
        $somma = static function (string $tipo, string $sez) use ($voci): array {
            $t = [0.0, 0.0];
            foreach (self::VOCI as $c => [$tv, $sv]) {
                if ($tv === $tipo && $sv === $sez) {
                    $t[0] += $voci[$c][0];
                    $t[1] += $voci[$c][1];
                }
            }
            return $t;
        };
        $diff = static fn(array $a, array $b): array => [round($a[0] - $b[0], 2), round($a[1] - $b[1], 2)];
        $piu = static fn(array $a, array $b): array => [round($a[0] + $b[0], 2), round($a[1] + $b[1], 2)];

        $tot = [];
        $uGest = $eGest = [0.0, 0.0];
        foreach (['A', 'B', 'C', 'D', 'E'] as $s) {
            $tot["U-$s"] = $somma('uscita', $s);
            $tot["E-$s"] = $somma('entrata', $s);
            $tot["AV-$s"] = $diff($tot["E-$s"], $tot["U-$s"]);
            $uGest = $piu($uGest, $tot["U-$s"]);
            $eGest = $piu($eGest, $tot["E-$s"]);
        }
        $tot['U-GEST'] = $uGest;
        $tot['E-GEST'] = $eGest;
        $tot['AV-PRIMA-IMPOSTE'] = $diff($eGest, $uGest);
        $tot['IMP'] = $voci['U-IMP'];
        $tot['AV-GESTIONE'] = $diff($tot['AV-PRIMA-IMPOSTE'], $voci['U-IMP']);
        $tot['U-I'] = $somma('uscita', 'I');
        $tot['E-I'] = $somma('entrata', 'I');
        $tot['IMPI'] = $voci['U-IMPI'];
        $tot['AV-I'] = $diff($diff($tot['E-I'], $tot['U-I']), $voci['U-IMPI']);
        $tot['AV-COMPLESSIVO'] = $piu($tot['AV-GESTIONE'], $tot['AV-I']);

        $saldi = static function (string $tipo, int $a): float {
            $fine = sprintf('%04d-12-31', $a);
            $s = 0.0;
            foreach (Db::righe('SELECT id_conto FROM contabilita_conti WHERE tipo = ? AND data_saldo_iniziale <= ?', [$tipo, $fine]) as $c) {
                $s += (float) self::saldo((int) $c['id_conto'], $fine);
            }
            return round($s, 2);
        };
        $cassa = [$saldi('cassa', $anno), $saldi('cassa', $anno - 1)];
        $banca = [$saldi('banca', $anno), $saldi('banca', $anno - 1)];

        // Quadratura: la variazione di cassa e banca nell'anno deve essere
        // l'avanzo complessivo. Non torna se nell'anno si è aperto un conto
        // con un saldo iniziale (quei soldi non sono un'entrata dell'anno).
        $quadra = [null, null];
        foreach ([0, 1] as $i) {
            $a = $anno - $i;
            $variazione = $cassa[$i] + $banca[$i] - $saldi('cassa', $a - 1) - $saldi('banca', $a - 1);
            $scarto = round($variazione - $tot['AV-COMPLESSIVO'][$i], 2);
            $quadra[$i] = abs($scarto) < 0.005 ? null : $scarto;
        }
        return ['anno' => $anno, 'voci' => $voci, 'totali' => $tot, 'cassa' => $cassa, 'banca' => $banca, 'quadra' => $quadra];
    }

    /**
     * Le righe del Modello D nell'ordine dello schema, per la pagina, la
     * stampa e il CSV: [livello, testo, [t, t-1] o null]. Livello: «sez»
     * titolo di sezione, «voce», «tot» totale, «av» avanzo/disavanzo.
     *
     * @return array{uscite:list<array>, entrate:list<array>, finale:list<array>}
     */
    public static function righeModelloD(array $md): array
    {
        $v = $md['voci'];
        $t = $md['totali'];
        $lato = static function (string $tipo, array $sezioni) use ($v, $t): array {
            $righe = [];
            foreach ($sezioni as $s) {
                $righe[] = ['sez', self::SEZIONI[$s][$tipo === 'uscita' ? 0 : 1], null];
                foreach (self::VOCI as $c => [$tv, $sv, $testo]) {
                    if ($tv === $tipo && $sv === $s) {
                        $righe[] = ['voce', $testo, $v[$c], $c];
                    }
                }
                $righe[] = ['tot', 'Totale', $s === 'I' ? $t[($tipo === 'uscita' ? 'U-' : 'E-') . 'I'] : $t[($tipo === 'uscita' ? 'U-' : 'E-') . $s]];
                if ($tipo === 'entrata' && self::SEZIONI[$s][2] !== null && $s !== 'I') {
                    $righe[] = ['av', self::SEZIONI[$s][2], $t["AV-$s"]];
                }
            }
            return $righe;
        };
        $uscite = $lato('uscita', ['A', 'B', 'C', 'D', 'E']);
        $uscite[] = ['tot', 'Totale uscite della gestione', $t['U-GEST']];
        $entrate = $lato('entrata', ['A', 'B', 'C', 'D', 'E']);
        $entrate[] = ['tot', 'Totale entrate della gestione', $t['E-GEST']];
        $entrate[] = ['av', 'Avanzo/disavanzo d\'esercizio prima delle imposte', $t['AV-PRIMA-IMPOSTE']];
        $entrate[] = ['voce', 'Imposte', $t['IMP'], 'U-IMP'];
        $entrate[] = ['av', 'Avanzo/disavanzo d\'esercizio prima di investimenti e disinvestimenti patrimoniali, e finanziamenti', $t['AV-GESTIONE']];
        $usciteI = $lato('uscita', ['I']);
        $entrateI = $lato('entrata', ['I']);
        $entrateI[] = ['voce', 'Imposte', $t['IMPI'], 'U-IMPI'];
        $entrateI[] = ['av', self::SEZIONI['I'][2], $t['AV-I']];
        $finale = [
            ['av', 'Avanzo/disavanzo d\'esercizio prima di investimenti e disinvestimenti patrimoniali e finanziamenti', $t['AV-GESTIONE']],
            ['av', 'Avanzo/disavanzo da entrate e uscite per investimenti e disinvestimenti patrimoniali e finanziamenti', $t['AV-I']],
            ['tot', 'Avanzo/disavanzo complessivo', $t['AV-COMPLESSIVO']],
            ['sez', 'Cassa e banca', null],
            ['voce', 'Cassa', $md['cassa']],
            ['voce', 'Depositi bancari e postali', $md['banca']],
        ];
        return ['uscite' => $uscite, 'entrate' => $entrate, 'usciteI' => $usciteI, 'entrateI' => $entrateI, 'finale' => $finale];
    }
}

