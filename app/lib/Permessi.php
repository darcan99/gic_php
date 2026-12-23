<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Permessi.php
 *  Descrizione ..: Chi può fare cosa. Sostituisce le funzioni F-01..F-04 e,
 *                  insieme ai controlli nelle classi di dominio, le 51
 *                  regole RLS dell'originale (ANALISI.md §3).
 *
 *                  Il controllo va fatto dove si SCRIVE, nella classe che
 *                  esegue la query, e non solo nella pagina che mostra il
 *                  pulsante: una regola RLS valeva qualunque fosse la strada
 *                  per arrivare al dato, e qui deve valere lo stesso.
 *  Versione .....: 0.24.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 *  0.23.0 2026-12-23  D.Candela  puoModificareRelazione(): attività, progetti e uscite li modifica chi li ha compilati (R-REL-1).
 *  0.24.0 2026-12-23  D.Candela  isContabile(): admin o chi ha in corso una carica che gestisce la contabilità (R-TES-1).
 * ============================================================================
 */

final class Permessi
{
    /** Le chiavi di configurazione_permessi, con il nome che si mostra. */
    public const CHIAVI = [
        'tipi_articolo'  => 'Gestire i tipi di articolo',
        'articoli'       => 'Creare, modificare ed eliminare articoli',
        'carico_scarico' => 'Registrare carico e scarico',
        'movimentazione' => 'Movimentare materiale su attività e progetti',
    ];

    private static ?bool $magazziniere = null;

    private static ?bool $contabile = null;

    /** @var array<string,string>|null */
    private static ?array $livelli = null;

    /** F-01: l'utente collegato è amministratore. */
    public static function isAdmin(): bool
    {
        $u = Auth::utente();
        return $u !== null && $u['ruolo'] === 'admin';
    }

    /** F-02: il socio dell'utente collegato è un magazziniere attivo. */
    public static function isMagazziniere(): bool
    {
        $u = Auth::utente();
        if ($u === null || $u['id_socio'] === null) {
            return false;
        }
        if (self::$magazziniere === null) {
            self::$magazziniere = (bool) Db::valore(
                'SELECT 1 FROM magazzinieri WHERE id_socio = ? AND attivo = 1',
                [$u['id_socio']]
            );
        }
        return self::$magazziniere;
    }

    /**
     * R-TES-1: gestisce la contabilità chi è admin o ha oggi, da socio
     * attivo, una carica in un organo attivo il cui ruolo ha il segno
     * «contabilita» (di serie il Tesoriere). Finita la carica, finito il
     * permesso: si guarda a ogni richiesta, non c'è niente da togliere.
     */
    public static function isContabile(): bool
    {
        return self::isAdmin() || self::haCaricaContabile();
    }

    /** Come isContabile(), ma solo per la carica. */
    public static function haCaricaContabile(): bool
    {
        $u = Auth::utente();
        if ($u === null || $u['id_socio'] === null) {
            return false;
        }
        if (self::$contabile === null) {
            self::$contabile = (bool) Db::valore(
                'SELECT 1 FROM cariche c
                   JOIN organi_ruoli r ON r.id_ruolo = c.id_ruolo AND r.contabilita = 1
                   JOIN organi o ON o.id_organo = r.id_organo AND o.attivo = 1
                   JOIN soci s ON s.id_socio = c.id_socio AND s.attivo = 1
                  WHERE c.id_socio = ? AND c.dal <= ? AND (c.al IS NULL OR c.al >= ?) LIMIT 1',
                [$u['id_socio'], date('Y-m-d'), date('Y-m-d')]
            );
        }
        return self::$contabile;
    }

    /**
     * F-03: l'utente collegato ha il permesso di magazzino indicato.
     * Una chiave sconosciuta è negata: concederla per un refuso sarebbe peggio.
     */
    public static function ha(string $chiave): bool
    {
        if (!isset(self::CHIAVI[$chiave]) || !Auth::autenticato()) {
            return false;
        }
        if (self::isAdmin()) {
            return true;
        }
        switch (self::livelli()[$chiave] ?? 'admin') {
            case 'tutti':
                return true;
            case 'admin_magazzinieri':
                return self::isMagazziniere();
            default:
                return false;
        }
    }

    /**
     * F-04: tutte le chiavi con sì/no per l'utente collegato.
     *
     * @return array<string,bool>
     */
    public static function correnti(): array
    {
        $esito = [];
        foreach (array_keys(self::CHIAVI) as $chiave) {
            $esito[$chiave] = self::ha($chiave);
        }
        return $esito;
    }

    /** Il livello impostato per ogni chiave (admin, admin_magazzinieri, tutti). @return array<string,string> */
    public static function livelli(): array
    {
        if (self::$livelli === null) {
            self::$livelli = [];
            foreach (Db::righe('SELECT chiave, livello FROM configurazione_permessi') as $r) {
                self::$livelli[$r['chiave']] = $r['livello'];
            }
        }
        return self::$livelli;
    }

    /** @throws AuthEccezione */
    public static function esigiAccesso(): void
    {
        if (!Auth::autenticato()) {
            throw new AuthEccezione('Accesso richiesto.');
        }
    }

    /** @throws AuthEccezione */
    public static function esigiAdmin(): void
    {
        if (!self::isAdmin()) {
            throw new AuthEccezione('Operazione riservata agli amministratori.');
        }
    }

    /** @throws AuthEccezione */
    public static function esigiContabile(): void
    {
        if (!self::isContabile()) {
            throw new AuthEccezione('Operazione riservata agli amministratori e al tesoriere.');
        }
    }

    /** @throws AuthEccezione */
    public static function esigi(string $chiave): void
    {
        if (!self::ha($chiave)) {
            throw new AuthEccezione('Non hai il permesso di ' . mb_strtolower(self::CHIAVI[$chiave] ?? $chiave, 'UTF-8') . '.');
        }
    }

    /**
     * R-REL-1: chi può modificare ed eliminare attività, progetti e uscite.
     * Gli admin sempre; gli altri tutto, se Configurazione lo consente
     * (relazioni_solo_proprie spento), altrimenti solo quello che hanno
     * compilato. Una relazione senza compilatore è degli admin.
     *
     * @param int|string|null ...$compilatori id_socio di chi ha titolo: il
     *        compilatore e, per un'uscita, anche quello del suo progetto
     */
    public static function puoModificareRelazione(int|string|null ...$compilatori): bool
    {
        $u = Auth::utente();
        if ($u === null) {
            return false;
        }
        if (self::isAdmin() || !(Configurazione::gruppo()['relazioni_solo_proprie'] ?? true)) {
            return true;
        }
        if ($u['id_socio'] === null) {
            return false;
        }
        foreach ($compilatori as $c) {
            if ($c !== null && (int) $c === $u['id_socio']) {
                return true;
            }
        }
        return false;
    }

    /** @throws AuthEccezione */
    public static function esigiModificaRelazione(int|string|null ...$compilatori): void
    {
        if (!self::puoModificareRelazione(...$compilatori)) {
            throw new AuthEccezione('Puoi modificare solo le attività, i progetti e le uscite che hai compilato tu. Per le altre chiedi a chi le ha compilate o a un amministratore.');
        }
    }

    /** Dopo un cambio di ruoli o di magazzinieri nella stessa richiesta. */
    public static function dimentica(): void
    {
        self::$magazziniere = null;
        self::$contabile = null;
        self::$livelli = null;
    }
}
