<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Partecipanti.php
 *  Descrizione ..: Partecipanti di attività, uscite e progetti (decisione D4:
 *                  una tabella al posto dei tre array per scheda).
 *
 *                  R-PART-1: questa classe è l'unico punto che scrive la
 *                  tabella, e ogni riga appartiene a una sola scheda.
 *                  R-PART-2: un ospite il cui nome coincide con un socio
 *                  (senza badare a maiuscole e spazi) diventa quel socio;
 *                  niente doppioni; prima i soci poi gli ospiti, nell'ordine
 *                  dato; un id di socio inesistente è un errore.
 *
 *                  Un partecipante si identifica con una «chiave»: «s:ID»
 *                  per un socio, «o:nome in minuscolo» per un ospite. Serve
 *                  a confrontare gli elenchi di uscita e progetto.
 *  Versione .....: 0.36.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.7.0  2026-12-16  D.Candela  Anche la pianificazione (per l'importazione).
 *  0.9.0  2026-12-16  D.Candela  Alias di sqlNomi() che non si scontrano con quelli di chi la usa.
 *  0.36.0 2026-12-28  D.Candela  Le note di chi si è iscritto restano quando si salva la scheda.
 * ============================================================================
 */

final class Partecipanti
{
    /** Tipo di scheda → colonna di partecipanti. */
    public const COLONNE = [
        'attivita' => 'id_attivita',
        'uscita'   => 'id_uscita',
        'progetto' => 'id_progetto',
        'pianificazione' => 'id_pianificazione',
    ];

    /**
     * I partecipanti di una scheda, in ordine.
     *
     * @return list<array{chiave:string,id_socio:?int,nome:string,ospite:bool}>
     */
    public static function leggi(string $tipo, string $id): array
    {
        $col = self::colonna($tipo);
        $righe = Db::righe(
            "SELECT p.id_socio, COALESCE(s.label_socio, p.nome_ospite) AS nome
               FROM partecipanti p LEFT JOIN soci s ON s.id_socio = p.id_socio
              WHERE p.$col = ? ORDER BY p.posizione, p.id_partecipante",
            [$id]
        );
        return array_map(static fn(array $r): array => [
            'chiave'   => $r['id_socio'] !== null ? 's:' . $r['id_socio'] : 'o:' . self::normalizza((string) $r['nome']),
            'id_socio' => $r['id_socio'] !== null ? (int) $r['id_socio'] : null,
            'nome'     => (string) $r['nome'],
            'ospite'   => $r['id_socio'] === null,
        ], $righe);
    }

    /** I nomi separati da «; », come nel CSV dell'originale. */
    public static function testo(string $tipo, string $id): string
    {
        return implode('; ', array_column(self::leggi($tipo, $id), 'nome'));
    }

    /**
     * Espressione SQL con i nomi dei partecipanti di una scheda, per gli
     * elenchi (una sola query invece di una per riga).
     */
    public static function sqlNomi(string $tipo, string $colonnaScheda): string
    {
        $col = self::colonna($tipo);
        // Alias lunghi apposta: con «p» o «s» una query che chiama la tabella
        // esterna allo stesso modo confronterebbe la colonna con se stessa.
        return "(SELECT GROUP_CONCAT(COALESCE(gic_nomi_s.label_socio, gic_nomi_p.nome_ospite) ORDER BY gic_nomi_p.posizione, gic_nomi_p.id_partecipante SEPARATOR '; ')
                   FROM partecipanti gic_nomi_p LEFT JOIN soci gic_nomi_s ON gic_nomi_s.id_socio = gic_nomi_p.id_socio WHERE gic_nomi_p.$col = $colonnaScheda)";
    }

    /**
     * Dal modulo: le caselle dei soci (partecipanti[]) e il campo degli
     * ospiti, uno per riga.
     *
     * @param array<string,mixed> $post
     * @return array{soci:list<int>,ospiti:list<string>}
     */
    public static function daModulo(array $post): array
    {
        $soci = [];
        foreach ((array) ($post['partecipanti'] ?? []) as $v) {
            if (is_string($v) && ctype_digit($v)) {
                $soci[] = (int) $v;
            }
        }
        $ospiti = is_string($post['ospiti'] ?? null) ? preg_split('/\R/u', $post['ospiti']) : [];
        return ['soci' => $soci, 'ospiti' => array_values(array_filter(array_map('trim', (array) $ospiti), 'strlen'))];
    }

    /**
     * R-PART-2: riscrive i partecipanti di una scheda. Da chiamare dentro la
     * transazione del salvataggio della scheda.
     *
     * @param array{soci:list<int>,ospiti:list<string>} $elenco
     */
    public static function salva(string $tipo, string $id, array $elenco): void
    {
        $col = self::colonna($tipo);
        $finali = self::risolvi($elenco);
        // La nota l'ha scritta il socio iscrivendosi: chi modifica la scheda non la cancella.
        $note = array_column(Db::righe("SELECT id_socio, nota FROM partecipanti WHERE $col = ? AND nota IS NOT NULL", [$id]), 'nota', 'id_socio');
        Db::esegui("DELETE FROM partecipanti WHERE $col = ?", [$id]);
        $pos = 0;
        foreach ($finali['soci'] as $idSocio) {
            Db::esegui("INSERT INTO partecipanti ($col, posizione, id_socio, nota) VALUES (?, ?, ?, ?)", [$id, $pos++, $idSocio, $note[$idSocio] ?? null]);
        }
        foreach ($finali['ospiti'] as $nome) {
            Db::esegui("INSERT INTO partecipanti ($col, posizione, nome_ospite) VALUES (?, ?, ?)", [$id, $pos++, $nome]);
        }
    }

    /**
     * Aggiunge in coda a una scheda i partecipanti che non ha ancora (uscita
     * → progetto, attività trasformata → progetto). Restituisce i nomi
     * aggiunti.
     *
     * @param list<array{chiave:string,id_socio:?int,nome:string,ospite:bool}> $nuovi
     * @return list<string>
     */
    public static function aggiungi(string $tipo, string $id, array $nuovi): array
    {
        $attuali = self::leggi($tipo, $id);
        $chiavi = array_column($attuali, 'chiave');
        $aggiunti = [];
        foreach ($nuovi as $p) {
            if (!in_array($p['chiave'], $chiavi, true)) {
                $attuali[] = $p;
                $chiavi[] = $p['chiave'];
                $aggiunti[] = $p['nome'];
            }
        }
        if ($aggiunti !== []) {
            self::riscrivi($tipo, $id, $attuali);
        }
        return $aggiunti;
    }

    /** Toglie da una scheda i partecipanti con le chiavi date. */
    public static function togli(string $tipo, string $id, array $chiavi): void
    {
        $rimasti = array_values(array_filter(self::leggi($tipo, $id), static fn(array $p): bool => !in_array($p['chiave'], $chiavi, true)));
        self::riscrivi($tipo, $id, $rimasti);
    }

    /** Soci attivi per le caselle del modulo, più quelli non attivi già scelti. @return list<array{id_socio:int,label_socio:string,attivo:bool}> */
    public static function sociDaProporre(array $giaScelti = []): array
    {
        $segnaposto = $giaScelti === [] ? '0' : implode(',', array_fill(0, count($giaScelti), '?'));
        return array_map(static fn(array $r): array => ['id_socio' => (int) $r['id_socio'], 'label_socio' => (string) $r['label_socio'], 'attivo' => (bool) $r['attivo']],
            Db::righe("SELECT id_socio, label_socio, attivo FROM soci WHERE attivo = 1 OR id_socio IN ($segnaposto) ORDER BY label_socio", array_values($giaScelti)));
    }

    /** Ospiti già incontrati, dal più frequente: si propongono nel modulo. @return list<string> */
    public static function ospitiNoti(int $quanti = 12): array
    {
        return array_column(Db::righe(
            'SELECT MIN(nome_ospite) AS nome FROM partecipanti WHERE nome_ospite IS NOT NULL
              GROUP BY LOWER(TRIM(nome_ospite)) ORDER BY COUNT(*) DESC, nome LIMIT ' . max(1, $quanti)
        ), 'nome');
    }

    // ---------------------------------------------------------------- interni

    /**
     * @param array{soci:list<int>,ospiti:list<string>} $elenco
     * @return array{soci:list<int>,ospiti:list<string>}
     */
    private static function risolvi(array $elenco): array
    {
        $soci = [];
        foreach ($elenco['soci'] as $idSocio) {
            if (!in_array($idSocio, $soci, true)) {
                if (Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [$idSocio]) === null) {
                    throw new RegolaEccezione('Uno dei soci scelti come partecipanti non esiste più: ricarica la pagina.');
                }
                $soci[] = $idSocio;
            }
        }
        $ospiti = [];
        $visti = [];
        foreach ($elenco['ospiti'] as $nome) {
            $nome = trim((string) preg_replace('/\s+/u', ' ', $nome));
            if ($nome === '' || isset($visti[self::normalizza($nome)])) {
                continue;
            }
            if (mb_strlen($nome) > 204) {
                throw new RegolaEccezione("Il nome dell'ospite «" . mb_substr($nome, 0, 30) . "…» è troppo lungo.");
            }
            // label_chiave è l'etichetta senza spazi ai bordi; la collation _ci ignora le maiuscole.
            $socio = Db::valore('SELECT id_socio FROM soci WHERE label_chiave = ? ORDER BY attivo DESC, id_socio LIMIT 1', [$nome]);
            if ($socio !== null && $socio !== false) {
                if (!in_array((int) $socio, $soci, true)) {
                    $soci[] = (int) $socio;
                }
                continue;
            }
            $visti[self::normalizza($nome)] = true;
            $ospiti[] = $nome;
        }
        return ['soci' => $soci, 'ospiti' => $ospiti];
    }

    /** @param list<array{id_socio:?int,nome:string}> $elenco */
    private static function riscrivi(string $tipo, string $id, array $elenco): void
    {
        $soci = [];
        $ospiti = [];
        foreach ($elenco as $p) {
            if ($p['id_socio'] !== null) {
                $soci[] = $p['id_socio'];
            } else {
                $ospiti[] = $p['nome'];
            }
        }
        self::salva($tipo, $id, ['soci' => $soci, 'ospiti' => $ospiti]);
    }

    private static function colonna(string $tipo): string
    {
        return self::COLONNE[$tipo] ?? throw new InvalidArgumentException("Tipo di scheda sconosciuto: $tipo");
    }

    private static function normalizza(string $nome): string
    {
        return mb_strtolower(trim($nome), 'UTF-8');
    }
}
