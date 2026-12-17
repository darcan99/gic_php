<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Tesseramenti.php
 *  Descrizione ..: Iscrizioni annuali dei soci a SSI, CAI e altri enti:
 *                  registro, lista dei rinnovi per ente e anno, rinnovo di
 *                  più soci insieme. Nessun movimento di denaro (scelta di
 *                  Dario). Modulo nuovo, non c'è nell'originale.
 *
 *                  Regole:
 *                    R-TESS-1  un'iscrizione per socio, ente e anno;
 *                    R-TESS-2  l'anno va dal 1950 al prossimo; la data di
 *                              rinnovo cade fra l'inizio dell'anno prima
 *                              e la fine dell'anno, e non nel futuro;
 *                    R-TESS-3  le iscrizioni le scrivono gli admin; il
 *                              socio vede le proprie; la lista è degli
 *                              admin (contiene i dati personali);
 *                    R-TESS-4  un ente con iscrizioni non si elimina, si
 *                              disattiva; un ente non attivo non prende
 *                              iscrizioni nuove;
 *                    R-TESS-5  il rinnovo in blocco copia numero di tessera
 *                              e categoria dall'ultima iscrizione del
 *                              socio allo stesso ente, e salta chi ha già
 *                              rinnovato.
 *  Versione .....: 0.15.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.15.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */

defined('GIC_ROOT') or exit;

final class Tesseramenti
{
    public const FILTRI = ['tutti' => 'Tutti', 'rinnovati' => 'Rinnovati', 'da_rinnovare' => 'Da rinnovare', 'mai' => 'Mai iscritti', 'altro' => 'Fermi da più anni'];

    // ---------------------------------------------------------------- enti

    /** @return list<array<string,mixed>> con il numero di iscrizioni */
    public static function enti(bool $soloAttivi = false): array
    {
        return Db::righe('SELECT e.*, (SELECT COUNT(*) FROM iscrizioni_enti i WHERE i.id_ente = e.id_ente) AS n_iscrizioni FROM enti e'
            . ($soloAttivi ? ' WHERE e.attivo = 1' : '') . ' ORDER BY e.posizione, e.sigla');
    }

    /** @throws RegolaEccezione */
    public static function salvaEnte(?int $id, array $d): void
    {
        Permessi::esigiAdmin();
        $sigla = Campi::testo($d['sigla'] ?? '', 20, 'Sigla') ?? throw new RegolaEccezione('Scrivi la sigla dell\'ente (es. SSI).');
        $nome = Campi::testo($d['nome'] ?? '', 150, 'Nome') ?? throw new RegolaEccezione('Scrivi il nome dell\'ente.');
        $pos = (int) ($d['posizione'] ?? 0);
        try {
            if ($id === null) {
                Db::esegui('INSERT INTO enti (sigla, nome, posizione) VALUES (?, ?, ?)', [$sigla, $nome, $pos]);
            } else {
                Db::esegui('UPDATE enti SET sigla = ?, nome = ?, posizione = ?, attivo = ? WHERE id_ente = ?', [$sigla, $nome, $pos, empty($d['attivo']) ? 0 : 1, $id]);
            }
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new RegolaEccezione("C'è già un ente con la sigla «{$sigla}».");
            }
            throw $e;
        }
    }

    /** R-TESS-4. */
    public static function eliminaEnte(int $id): void
    {
        Permessi::esigiAdmin();
        if (Db::valore('SELECT 1 FROM iscrizioni_enti WHERE id_ente = ? LIMIT 1', [$id])) {
            throw new RegolaEccezione('L\'ente ha iscrizioni registrate: non si elimina, si disattiva.');
        }
        Db::esegui('DELETE FROM enti WHERE id_ente = ?', [$id]);
    }

    // ----------------------------------------------------------- iscrizioni

    /** Le iscrizioni di un socio, le più recenti prima (R-TESS-3). @return list<array<string,mixed>> */
    public static function diSocio(int $socio): array
    {
        if (!Permessi::isAdmin() && !Soci::eIlMio($socio)) {
            return [];
        }
        return Db::righe('SELECT i.*, e.sigla, e.nome AS ente FROM iscrizioni_enti i JOIN enti e ON e.id_ente = i.id_ente
                           WHERE i.id_socio = ? ORDER BY i.anno DESC, e.posizione', [$socio]);
    }

    public static function iscrizione(string $id): ?array
    {
        return Db::riga('SELECT i.*, e.sigla, e.nome AS ente, s.label_socio FROM iscrizioni_enti i JOIN enti e ON e.id_ente = i.id_ente
                           JOIN soci s ON s.id_socio = i.id_socio WHERE i.id_iscrizione = ?', [$id]);
    }

    /** L'ultima iscrizione del socio all'ente prima dell'anno, per proporre tessera e categoria. */
    public static function precedente(int $socio, int $ente, int $anno): ?array
    {
        return Db::riga('SELECT numero_tessera, categoria, anno FROM iscrizioni_enti WHERE id_socio = ? AND id_ente = ? AND anno < ? ORDER BY anno DESC LIMIT 1',
            [$socio, $ente, $anno]);
    }

    /**
     * R-TESS-1, 2, 4.
     *
     * @throws RegolaEccezione
     */
    public static function salvaIscrizione(?string $id, array $d): string
    {
        Permessi::esigiAdmin();
        $vecchia = $id === null ? null : (self::iscrizione($id) ?? throw new RegolaEccezione('Iscrizione non trovata.'));
        $socio = $vecchia !== null ? (int) $vecchia['id_socio'] : (int) ($d['id_socio'] ?? 0);
        if ($vecchia === null && Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [$socio]) === null) {
            throw new RegolaEccezione('Scegli il socio.');
        }
        $ente = (int) ($d['id_ente'] ?? 0);
        $attivo = Db::valore('SELECT attivo FROM enti WHERE id_ente = ?', [$ente]);
        if ($attivo === null) {
            throw new RegolaEccezione('Scegli l\'ente.');
        }
        if (!$attivo && ($vecchia === null || (int) $vecchia['id_ente'] !== $ente)) {
            throw new RegolaEccezione('L\'ente non è più attivo: non prende iscrizioni nuove.');
        }
        $anno = trim((string) ($d['anno'] ?? ''));
        if (!ctype_digit($anno) || (int) $anno < 1950 || (int) $anno > (int) date('Y') + 1) {
            throw new RegolaEccezione('L\'anno va dal 1950 al ' . ((int) date('Y') + 1) . '.');
        }
        $anno = (int) $anno;
        $data = Campi::data($d['data_rinnovo'] ?? '', 'La data di rinnovo non è valida.', false);
        if ($data !== null && ($data < ($anno - 1) . '-01-01' || $data > "$anno-12-31")) {
            throw new RegolaEccezione("La data di rinnovo per il $anno cade fra il " . ($anno - 1) . " e il $anno.");
        }
        if ($data !== null && $data > date('Y-m-d')) {
            throw new RegolaEccezione('La data di rinnovo non può essere nel futuro.');
        }
        $tessera = Campi::testo($d['numero_tessera'] ?? '', 50, 'Numero di tessera');
        $categoria = Campi::testo($d['categoria'] ?? '', 50, 'Categoria');
        $note = Campi::testo($d['note'] ?? '', 255, 'Note');
        try {
            if ($id === null) {
                $id = Testo::uuid();
                Db::esegui('INSERT INTO iscrizioni_enti (id_iscrizione, id_socio, id_ente, anno, numero_tessera, categoria, data_rinnovo, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $socio, $ente, $anno, $tessera, $categoria, $data, $note]);
            } else {
                Db::esegui('UPDATE iscrizioni_enti SET id_ente = ?, anno = ?, numero_tessera = ?, categoria = ?, data_rinnovo = ?, note = ? WHERE id_iscrizione = ?',
                    [$ente, $anno, $tessera, $categoria, $data, $note, $id]);
            }
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new RegolaEccezione("Il socio ha già l'iscrizione a questo ente per il $anno.");
            }
            throw $e;
        }
        return $id;
    }

    public static function eliminaIscrizione(string $id): void
    {
        Permessi::esigiAdmin();
        Db::esegui('DELETE FROM iscrizioni_enti WHERE id_iscrizione = ?', [$id]);
    }

    // ------------------------------------------------------ lista rinnovi

    /** @return array{ente:int,anno:int,filtro:string} */
    public static function filtri(array $get): array
    {
        $enti = self::enti();
        $ente = (int) ($get['ente'] ?? 0);
        if (!in_array($ente, array_map(static fn(array $e): int => (int) $e['id_ente'], $enti), true)) {
            $ente = (int) ($enti[0]['id_ente'] ?? 0);
        }
        $anno = (int) ($get['anno'] ?? 0);
        $filtro = (string) ($get['filtro'] ?? 'tutti');
        return ['ente' => $ente, 'anno' => $anno >= 1950 && $anno <= (int) date('Y') + 1 ? $anno : (int) date('Y'),
                'filtro' => isset(self::FILTRI[$filtro]) ? $filtro : 'tutti'];
    }

    /**
     * Soci attivi, più chi è iscritto quell'anno anche se non attivo, con
     * lo stato: rinnovato, da rinnovare (iscritto l'anno prima), mai
     * iscritto o non rinnovato da più anni («altro»).
     *
     * @return list<array<string,mixed>>
     */
    public static function lista(array $f): array
    {
        Permessi::esigiAdmin();
        $righe = Db::righe(
            'SELECT s.id_socio, s.codice_socio, s.nome, s.cognome, s.label_socio, s.attivo, r.data_di_nascita, r.luogo_nascita, r.provincia_nascita, r.codice_fiscale, r.sesso,
                    r.indirizzo, r.cap, r.comune, r.provincia, r.email, r.numero_telefono,
                    i.id_iscrizione, i.numero_tessera, i.categoria, i.data_rinnovo, i.note,
                    p.numero_tessera AS tessera_prima, p.categoria AS categoria_prima,
                    (SELECT MAX(x.anno) FROM iscrizioni_enti x WHERE x.id_socio = s.id_socio AND x.id_ente = ? AND x.anno < ?) AS ultimo_anno
               FROM soci s
               LEFT JOIN soci_riservati r ON r.id_socio = s.id_socio
               LEFT JOIN iscrizioni_enti i ON i.id_socio = s.id_socio AND i.id_ente = ? AND i.anno = ?
               LEFT JOIN iscrizioni_enti p ON p.id_socio = s.id_socio AND p.id_ente = ? AND p.anno = ?
              WHERE s.attivo = 1 OR i.id_iscrizione IS NOT NULL
              ORDER BY s.label_socio',
            [$f['ente'], $f['anno'], $f['ente'], $f['anno'], $f['ente'], $f['anno'] - 1]);
        foreach ($righe as &$r) {
            $r['stato'] = match (true) {
                $r['id_iscrizione'] !== null => 'rinnovati',
                $r['ultimo_anno'] === null => 'mai',
                (int) $r['ultimo_anno'] === $f['anno'] - 1 => 'da_rinnovare',
                default => 'altro',
            };
        }
        unset($r);
        return $f['filtro'] === 'tutti' ? $righe : array_values(array_filter($righe, static fn(array $r): bool => $r['stato'] === $f['filtro']));
    }

    /**
     * R-TESS-5.
     *
     * @param list<int|string> $soci
     * @return int quanti rinnovati
     * @throws RegolaEccezione
     */
    public static function rinnovaInBlocco(int $ente, int $anno, array $soci, mixed $data): int
    {
        Permessi::esigiAdmin();
        $soci = array_values(array_unique(array_filter(array_map('intval', $soci))));
        if ($soci === []) {
            throw new RegolaEccezione('Spunta i soci da rinnovare.');
        }
        return (int) Db::transazione(static function () use ($ente, $anno, $soci, $data): int {
            $n = 0;
            foreach ($soci as $s) {
                if (Db::valore('SELECT 1 FROM iscrizioni_enti WHERE id_socio = ? AND id_ente = ? AND anno = ?', [$s, $ente, $anno])) {
                    continue;
                }
                $prima = self::precedente($s, $ente, $anno);
                self::salvaIscrizione(null, ['id_socio' => $s, 'id_ente' => $ente, 'anno' => (string) $anno, 'data_rinnovo' => $data,
                    'numero_tessera' => $prima['numero_tessera'] ?? '', 'categoria' => $prima['categoria'] ?? '']);
                $n++;
            }
            return $n;
        });
    }
}
