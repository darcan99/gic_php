<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Avvio.php
 *  Descrizione ..: Avvio guidato del primo accesso (AvvioGuidato.tsx
 *                  dell'originale). Si propone all'admin dopo l'accesso
 *                  finché configurazione_gruppo.avvio_completato è 0.
 *
 *                  Lo stato della procedura per la sessione in corso sta in
 *                  $_SESSION['gic_avvio'], come nell'originale stava nella
 *                  memoria della scheda:
 *                    proposto  già mostrato dopo questo accesso
 *                              («Più tardi» lo rimanda al prossimo);
 *                    ridotto   numero del passo da cui l'admin è andato a
 *                              un'altra pagina: il layout mostra il pulsante
 *                              «Torna all'avvio guidato»;
 *                    visti     passi solo informativi già visti, che si
 *                              spuntano.
 *  Versione .....: 0.8.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.8.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

final class Avvio
{
    private const K = 'gic_avvio';

    /** Le pagine verso cui l'avvio guidato manda, con l'ancora della sezione. */
    public const DESTINAZIONI = [
        'gruppo'       => 'index.php?p=configurazione#gruppo',
        'loghi'        => 'index.php?p=configurazione#loghi',
        'permessi'     => 'index.php?p=configurazione#permessi',
        'tipologie'    => 'index.php?p=tipologie',
        'soci'         => 'index.php?p=soci',
        'magazzinieri' => 'index.php?p=magazzinieri',
        'utenze'       => 'index.php?p=utenze',
    ];

    public static function completato(): bool
    {
        return (bool) (Configurazione::gruppo()['avvio_completato'] ?? true);
    }

    /**
     * Va proposto adesso? Solo a un admin, solo se non è concluso, una volta
     * per accesso.
     */
    public static function daProporre(): bool
    {
        return Permessi::isAdmin() && !self::completato() && empty($_SESSION[self::K]['proposto']);
    }

    /** Conteggi per i passi che si spuntano da soli. @return array<string,int> */
    public static function stato(): array
    {
        return [
            'tipologie'    => (int) Db::valore('SELECT COUNT(*) FROM tipologia_materiale'),
            'soci'         => (int) Db::valore('SELECT COUNT(*) FROM soci'),
            'magazzinieri' => (int) Db::valore('SELECT COUNT(*) FROM magazzinieri'),
            'utenti'       => (int) Db::valore('SELECT COUNT(*) FROM utenti'),
        ];
    }

    /** Si apre la procedura: è proposta, e non è più ridotta a pulsante. */
    public static function apri(int $passo): void
    {
        $_SESSION[self::K]['proposto'] = true;
        unset($_SESSION[self::K]['ridotto']);
        $visti = $_SESSION[self::K]['visti'] ?? [];
        if (!in_array($passo, $visti, true)) {
            $visti[] = $passo;
        }
        $_SESSION[self::K]['visti'] = $visti;
    }

    /** @return list<int> */
    public static function visti(): array
    {
        return $_SESSION[self::K]['visti'] ?? [];
    }

    /** L'admin va a un'altra pagina: la procedura diventa un pulsante. */
    public static function riduci(int $passo): void
    {
        $_SESSION[self::K]['proposto'] = true;
        $_SESSION[self::K]['ridotto'] = $passo;
    }

    /** Il passo da cui riprendere, se la procedura è ridotta a pulsante. */
    public static function ridotto(): ?int
    {
        $p = $_SESSION[self::K]['ridotto'] ?? null;
        return is_int($p) && Permessi::isAdmin() ? $p : null;
    }

    /** «Più tardi»: si chiude fino al prossimo accesso. */
    public static function rimanda(): void
    {
        $_SESSION[self::K]['proposto'] = true;
        unset($_SESSION[self::K]['ridotto']);
    }

    /** «Concludi»: non si propone più (si riapre da Configurazione). */
    public static function concludi(): void
    {
        Permessi::esigiAdmin();
        Db::esegui('UPDATE configurazione_gruppo SET avvio_completato = 1 WHERE id = 1');
        unset($_SESSION[self::K]);
        $_SESSION[self::K]['proposto'] = true;
    }
}
