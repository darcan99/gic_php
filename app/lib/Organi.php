<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Organi.php
 *  Descrizione ..: Organi sociali, ruoli e cariche; regole delle riunioni
 *                  (numero legale, deleghe). Modulo nuovo, non c'è
 *                  nell'originale.
 *
 *                  Regole:
 *                    R-ORG-1  un ruolo «unico» (presidente, tesoriere…) ha
 *                             una sola persona alla volta: i periodi non si
 *                             sovrappongono;
 *                    R-ORG-2  un socio non ha due cariche nello stesso
 *                             organo nello stesso periodo;
 *                    R-ORG-3  un organo o un ruolo con cariche o riunioni
 *                             non si elimina: si disattiva l'organo;
 *                    R-ORG-4  l'elezione da una riunione chiude, se si
 *                             chiede il rinnovo, le cariche dell'organo in
 *                             corso al giorno prima, e apre le nuove dal
 *                             giorno della riunione, tutto insieme.
 *  Versione .....: 0.24.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.13.0 2026-12-17  D.Candela  Prima stesura.
 *  0.24.0 2026-12-23  D.Candela  Segno «contabilita» dei ruoli (R-TES-1).
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

final class Organi
{
    /** Regole del numero legale, come le leggono gli statuti. */
    public const QUORUM = [
        'meta'        => 'almeno la metà',
        'maggioranza' => 'più della metà',
        'due_terzi'   => 'almeno due terzi',
        'tre_quarti'  => 'almeno tre quarti',
        'qualsiasi'   => 'qualunque numero',
    ];

    /** Quanti servono su $aventi con la regola $regola. */
    public static function servono(string $regola, int $aventi): int
    {
        return match ($regola) {
            'meta'        => max(1, (int) ceil($aventi / 2)),
            'maggioranza' => intdiv($aventi, 2) + 1,
            'due_terzi'   => max(1, (int) ceil($aventi * 2 / 3)),
            'tre_quarti'  => max(1, (int) ceil($aventi * 3 / 4)),
            default       => 1,
        };
    }

    // ------------------------------------------------------- impostazioni

    /** @return array<string,mixed> */
    public static function impostazioni(): array
    {
        return Db::riga('SELECT * FROM organi_impostazioni WHERE id = 1') ?? [];
    }

    /** @throws RegolaEccezione */
    public static function salvaImpostazioni(array $d): void
    {
        Permessi::esigiAdmin();
        $campi = ['quorum_ordinaria_prima', 'quorum_ordinaria_seconda', 'quorum_straordinaria_prima', 'quorum_straordinaria_seconda', 'quorum_organi'];
        $valori = [];
        foreach ($campi as $c) {
            $v = (string) ($d[$c] ?? '');
            if (!isset(self::QUORUM[$v])) {
                throw new RegolaEccezione('Scegli tutte le regole del numero legale.');
            }
            $valori[] = $v;
        }
        $deleghe = (string) ($d['deleghe_massime'] ?? '');
        if (!ctype_digit($deleghe) || (int) $deleghe > 20) {
            throw new RegolaEccezione('Le deleghe per socio vanno da 0 a 20.');
        }
        Db::esegui('UPDATE organi_impostazioni SET quorum_ordinaria_prima = ?, quorum_ordinaria_seconda = ?, quorum_straordinaria_prima = ?,
                        quorum_straordinaria_seconda = ?, quorum_organi = ?, deleghe_massime = ?, voto_solo_quota = ? WHERE id = 1',
            [...$valori, (int) $deleghe, empty($d['voto_solo_quota']) ? 0 : 1]);
    }

    // ------------------------------------------------------ organi e ruoli

    /** @return list<array<string,mixed>> con «ruoli» */
    public static function organi(bool $soloAttivi = false): array
    {
        $organi = Db::righe('SELECT o.*, (SELECT COUNT(*) FROM riunioni r WHERE r.id_organo = o.id_organo) AS n_riunioni FROM organi o'
            . ($soloAttivi ? ' WHERE o.attivo = 1' : '') . ' ORDER BY o.posizione, o.nome');
        $ruoli = Db::righe('SELECT r.*, (SELECT COUNT(*) FROM cariche c WHERE c.id_ruolo = r.id_ruolo) AS n_cariche FROM organi_ruoli r ORDER BY r.posizione, r.nome');
        foreach ($organi as &$o) {
            $o['ruoli'] = array_values(array_filter($ruoli, static fn(array $r): bool => (int) $r['id_organo'] === (int) $o['id_organo']));
        }
        return $organi;
    }

    public static function organo(int $id): ?array
    {
        return Db::riga('SELECT * FROM organi WHERE id_organo = ?', [$id]);
    }

    /** @throws RegolaEccezione */
    public static function salvaOrgano(?int $id, array $d): int
    {
        Permessi::esigiAdmin();
        $nome = Campi::testo($d['nome'] ?? '', 100, 'Nome') ?? throw new RegolaEccezione('Scrivi il nome dell\'organo.');
        $pos = (int) ($d['posizione'] ?? 0);
        $attivo = empty($d['attivo']) ? 0 : 1;
        try {
            if ($id === null) {
                Db::esegui('INSERT INTO organi (nome, posizione, attivo) VALUES (?, ?, 1)', [$nome, $pos]);
                return (int) Db::pdo()->lastInsertId();
            }
            Db::esegui('UPDATE organi SET nome = ?, posizione = ?, attivo = ? WHERE id_organo = ?', [$nome, $pos, $attivo, $id]);
            return $id;
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new RegolaEccezione("C'è già un organo che si chiama «{$nome}».");
            }
            throw $e;
        }
    }

    /** R-ORG-3. */
    public static function eliminaOrgano(int $id): void
    {
        Permessi::esigiAdmin();
        $n = (int) Db::valore('SELECT (SELECT COUNT(*) FROM riunioni WHERE id_organo = ?) + (SELECT COUNT(*) FROM cariche c JOIN organi_ruoli r ON r.id_ruolo = c.id_ruolo WHERE r.id_organo = ?)', [$id, $id]);
        if ($n > 0) {
            throw new RegolaEccezione('L\'organo ha cariche o riunioni registrate: non si elimina, si disattiva.');
        }
        Db::transazione(static function () use ($id): void {
            Db::esegui('DELETE FROM organi_ruoli WHERE id_organo = ?', [$id]);
            Db::esegui('DELETE FROM organi WHERE id_organo = ?', [$id]);
        });
    }

    /** @throws RegolaEccezione */
    public static function salvaRuolo(?int $id, array $d): void
    {
        Permessi::esigiAdmin();
        $organo = (int) ($d['id_organo'] ?? 0);
        if ($id === null && self::organo($organo) === null) {
            throw new RegolaEccezione('Organo non trovato.');
        }
        $nome = Campi::testo($d['nome'] ?? '', 100, 'Nome') ?? throw new RegolaEccezione('Scrivi il nome del ruolo.');
        $unico = empty($d['unico']) ? 0 : 1;
        $conti = empty($d['contabilita']) ? 0 : 1;
        if ($id !== null && $unico === 1) {
            self::controllaUnico($id, null);
        }
        try {
            if ($id === null) {
                Db::esegui('INSERT INTO organi_ruoli (id_organo, nome, posizione, unico, contabilita) VALUES (?, ?, ?, ?, ?)', [$organo, $nome, (int) ($d['posizione'] ?? 0), $unico, $conti]);
            } else {
                Db::esegui('UPDATE organi_ruoli SET nome = ?, posizione = ?, unico = ?, contabilita = ? WHERE id_ruolo = ?', [$nome, (int) ($d['posizione'] ?? 0), $unico, $conti, $id]);
            }
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new RegolaEccezione("L'organo ha già un ruolo «{$nome}».");
            }
            throw $e;
        }
    }

    /** R-ORG-3. */
    public static function eliminaRuolo(int $id): void
    {
        Permessi::esigiAdmin();
        if (Db::valore('SELECT 1 FROM cariche WHERE id_ruolo = ? LIMIT 1', [$id])) {
            throw new RegolaEccezione('Il ruolo ha cariche registrate: non si elimina.');
        }
        Db::esegui('DELETE FROM organi_ruoli WHERE id_ruolo = ?', [$id]);
    }

    // ------------------------------------------------------------- cariche

    private static function sqlCariche(): string
    {
        return 'SELECT c.*, r.nome AS ruolo, r.unico, r.contabilita, r.posizione AS pos_ruolo, o.id_organo, o.nome AS organo, o.posizione AS pos_organo
                  FROM cariche c JOIN organi_ruoli r ON r.id_ruolo = c.id_ruolo JOIN organi o ON o.id_organo = r.id_organo';
    }

    /**
     * Le cariche in corso a una data, per organo.
     *
     * @return array<string,list<array<string,mixed>>> nome dell'organo → cariche
     */
    public static function inCarica(?string $data = null): array
    {
        $data ??= date('Y-m-d');
        $righe = Db::righe(self::sqlCariche() . ' WHERE o.attivo = 1 AND c.dal <= ? AND (c.al IS NULL OR c.al >= ?)
                            ORDER BY o.posizione, o.nome, r.posizione, r.nome, c.nome_socio', [$data, $data]);
        $esito = [];
        foreach ($righe as $r) {
            $esito[$r['organo']][] = $r;
        }
        return $esito;
    }

    /** Tutte le cariche, le più recenti prima; filtro per organo. @return list<array<string,mixed>> */
    public static function storico(int $organo = 0): array
    {
        return Db::righe(self::sqlCariche() . ($organo > 0 ? ' WHERE o.id_organo = ?' : '') . ' ORDER BY c.dal DESC, o.posizione, r.posizione, c.nome_socio',
            $organo > 0 ? [$organo] : []);
    }

    public static function carica(string $id): ?array
    {
        return Db::riga(self::sqlCariche() . ' WHERE c.id_carica = ?', [$id]);
    }

    /** I soci in carica in un organo a una data (per le presenze). @return list<array{id_socio:int,nome:string}> */
    public static function componenti(int $organo, string $data): array
    {
        return Db::righe('SELECT DISTINCT c.id_socio, s.label_socio AS nome FROM cariche c JOIN organi_ruoli r ON r.id_ruolo = c.id_ruolo
                            JOIN soci s ON s.id_socio = c.id_socio
                           WHERE r.id_organo = ? AND c.dal <= ? AND (c.al IS NULL OR c.al >= ?) ORDER BY s.label_socio', [$organo, $data, $data]);
    }

    /** Le cariche di un socio, per la sua scheda. @return list<array<string,mixed>> */
    public static function diSocio(int $socio): array
    {
        return Db::righe(self::sqlCariche() . ' WHERE c.id_socio = ? ORDER BY c.dal DESC', [$socio]);
    }

    /**
     * @throws RegolaEccezione
     */
    public static function salvaCarica(?string $id, array $d): string
    {
        Permessi::esigiAdmin();
        $vecchia = $id === null ? null : (self::carica($id) ?? throw new RegolaEccezione('Carica non trovata.'));
        $ruolo = $vecchia !== null ? (int) $vecchia['id_ruolo'] : (int) ($d['id_ruolo'] ?? 0);
        if ($vecchia === null && !Db::valore('SELECT 1 FROM organi_ruoli r JOIN organi o ON o.id_organo = r.id_organo WHERE r.id_ruolo = ? AND o.attivo = 1', [$ruolo])) {
            throw new RegolaEccezione('Scegli il ruolo.');
        }
        $socio = (int) ($d['id_socio'] ?? ($vecchia['id_socio'] ?? 0));
        $nome = Db::valore('SELECT label_socio FROM soci WHERE id_socio = ?', [$socio]) ?? throw new RegolaEccezione('Scegli il socio.');
        $dal = Campi::data($d['dal'] ?? '', 'La data di inizio non è valida.');
        $al = Campi::data($d['al'] ?? '', 'La data di fine non è valida.', false);
        if ($al !== null && $al < $dal) {
            throw new RegolaEccezione('La carica non può finire prima di cominciare.');
        }
        $note = Campi::testo($d['note'] ?? '', 255, 'Note');
        return (string) Db::transazione(static function () use ($id, $ruolo, $socio, $nome, $dal, $al, $note, $d): string {
            self::controllaSovrapposizioni($ruolo, $socio, $dal, $al, $id);
            if ($id === null) {
                $id = Testo::uuid();
                Db::esegui('INSERT INTO cariche (id_carica, id_ruolo, id_socio, nome_socio, dal, al, id_riunione, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $ruolo, $socio, $nome, $dal, $al, ($d['id_riunione'] ?? null) ?: null, $note]);
            } else {
                Db::esegui('UPDATE cariche SET id_socio = ?, nome_socio = ?, dal = ?, al = ?, note = ? WHERE id_carica = ?', [$socio, $nome, $dal, $al, $note, $id]);
            }
            return $id;
        });
    }

    /** Fine della carica (dimissioni, scadenza). */
    public static function termina(string $id, mixed $al): void
    {
        $c = self::carica($id) ?? throw new RegolaEccezione('Carica non trovata.');
        self::salvaCarica($id, ['id_socio' => $c['id_socio'], 'dal' => $c['dal'], 'al' => $al, 'note' => $c['note']]);
    }

    public static function eliminaCarica(string $id): void
    {
        Permessi::esigiAdmin();
        Db::esegui('DELETE FROM cariche WHERE id_carica = ?', [$id]);
    }

    /** R-ORG-1 e R-ORG-2. @throws RegolaEccezione */
    private static function controllaSovrapposizioni(int $ruolo, int $socio, string $dal, ?string $al, ?string $esclusa): void
    {
        $fine = $al ?? '9999-12-31';
        $sovrapposte = 'c.dal <= ? AND COALESCE(c.al, \'9999-12-31\') >= ? AND c.id_carica <> ?';
        $r = Db::riga('SELECT r.nome, r.unico, r.id_organo FROM organi_ruoli r WHERE r.id_ruolo = ?', [$ruolo]);
        if ($r['unico']) {
            $altro = Db::riga("SELECT c.nome_socio, c.dal, c.al FROM cariche c WHERE c.id_ruolo = ? AND $sovrapposte LIMIT 1", [$ruolo, $fine, $dal, $esclusa ?? '']);
            if ($altro !== null) {
                throw new RegolaEccezione("{$r['nome']}: nello stesso periodo c'è già {$altro['nome_socio']} (dal " . Viste::data($altro['dal'])
                    . ($altro['al'] ? ' al ' . Viste::data($altro['al']) : ', in carica') . '). Chiudi prima quella carica.');
            }
        }
        $doppia = Db::riga("SELECT r.nome FROM cariche c JOIN organi_ruoli r ON r.id_ruolo = c.id_ruolo
                             WHERE r.id_organo = ? AND c.id_socio = ? AND $sovrapposte LIMIT 1", [$r['id_organo'], $socio, $fine, $dal, $esclusa ?? '']);
        if ($doppia !== null) {
            throw new RegolaEccezione("Nello stesso periodo il socio è già {$doppia['nome']} in questo organo.");
        }
    }

    /** Il ruolo diventa «unico»: non deve avere già due persone insieme. */
    private static function controllaUnico(int $ruolo, ?string $esclusa): void
    {
        $doppie = Db::valore('SELECT 1 FROM cariche a JOIN cariche b ON b.id_ruolo = a.id_ruolo AND b.id_carica > a.id_carica
                               WHERE a.id_ruolo = ? AND a.dal <= COALESCE(b.al, \'9999-12-31\') AND b.dal <= COALESCE(a.al, \'9999-12-31\') LIMIT 1', [$ruolo]);
        if ($doppie) {
            throw new RegolaEccezione('Il ruolo ha già più persone nello stesso periodo: non può diventare a persona unica.');
        }
    }

    /**
     * R-ORG-4: le cariche elette in una riunione.
     *
     * @param array<int|string,mixed> $scelte id_ruolo => id_socio o lista di id_socio
     * @throws RegolaEccezione
     */
    public static function registraElezione(string $idRiunione, int $organo, array $scelte, bool $rinnovo): int
    {
        Permessi::esigiAdmin();
        $riunione = Db::riga('SELECT DATE(prima_convocazione) AS data, stato FROM riunioni WHERE id_riunione = ?', [$idRiunione]) ?? throw new RegolaEccezione('Riunione non trovata.');
        if ($riunione['stato'] === 'annullata') {
            throw new RegolaEccezione('La riunione è annullata.');
        }
        if (self::organo($organo) === null) {
            throw new RegolaEccezione('Scegli l\'organo.');
        }
        $ruoli = array_column(Db::righe('SELECT id_ruolo, nome FROM organi_ruoli WHERE id_organo = ?', [$organo]), 'nome', 'id_ruolo');
        $nuove = [];
        foreach ($scelte as $ruolo => $soci) {
            foreach ((array) $soci as $s) {
                if ((string) $s !== '' && isset($ruoli[(int) $ruolo])) {
                    $nuove[] = [(int) $ruolo, (int) $s];
                }
            }
        }
        if ($nuove === []) {
            throw new RegolaEccezione('Indica almeno un eletto.');
        }
        $data = $riunione['data'];
        return (int) Db::transazione(static function () use ($nuove, $organo, $data, $rinnovo, $idRiunione): int {
            if ($rinnovo) {
                $ieri = date('Y-m-d', strtotime("$data -1 day"));
                Db::esegui('UPDATE cariche c JOIN organi_ruoli r ON r.id_ruolo = c.id_ruolo SET c.al = ?
                             WHERE r.id_organo = ? AND c.dal < ? AND (c.al IS NULL OR c.al >= ?)', [$ieri, $organo, $data, $data]);
            }
            foreach ($nuove as [$ruolo, $socio]) {
                self::salvaCarica(null, ['id_ruolo' => $ruolo, 'id_socio' => $socio, 'dal' => $data, 'al' => '', 'id_riunione' => $idRiunione]);
            }
            return count($nuove);
        });
    }
}
