<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Tesserini.php
 *  Descrizione ..: I dati del tesserino del socio (R-TESSERINO-1/2): chi può
 *                  stamparlo, quali soci, cosa ci va sopra.
 *  Versione .....: 0.18.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.18.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */

final class Tesserini
{
    /** Quali soci stampare in blocco (solo admin). */
    public const QUALI = ['attivi' => 'Tutti i soci attivi', 'iscritti' => 'Solo chi ha un\'iscrizione all\'ente scelto nell\'anno'];

    /**
     * R-TESSERINO-1: l'admin stampa il tesserino di chiunque, il socio solo
     * il proprio. Nessun altro, perché sopra c'è la data di nascita.
     */
    public static function puoStampare(int $idSocio): bool
    {
        return Permessi::isAdmin() || Soci::eIlMio($idSocio);
    }

    /**
     * I soci da stampare in blocco, in ordine di cognome.
     *
     * @return list<int>
     */
    public static function sociInBlocco(string $quali, int $ente, int $anno): array
    {
        Permessi::esigiAdmin();
        if ($quali === 'iscritti' && $ente > 0) {
            return array_map('intval', array_column(Db::righe(
                'SELECT s.id_socio FROM soci s JOIN iscrizioni_enti i ON i.id_socio = s.id_socio
                  WHERE i.id_ente = ? AND i.anno = ? ORDER BY s.cognome, s.nome', [$ente, $anno]), 'id_socio'));
        }
        return array_map('intval', array_column(Db::righe(
            'SELECT id_socio FROM soci WHERE attivo = 1 ORDER BY cognome, nome'), 'id_socio'));
    }

    /**
     * Quanto va sul tesserino di un socio per un anno, o null se il socio
     * non c'è o chi guarda non può stamparlo.
     *
     * @return array<string,mixed>|null
     */
    public static function dati(int $idSocio, int $anno): ?array
    {
        if (!self::puoStampare($idSocio)) {
            return null;
        }
        $s = Db::riga(
            'SELECT s.id_socio, s.codice_socio, s.nome, s.cognome, s.anno_di_associazione, s.attivo,
                    r.data_di_nascita, r.luogo_nascita, r.provincia_nascita
               FROM soci s LEFT JOIN soci_riservati r ON r.id_socio = s.id_socio
              WHERE s.id_socio = ?', [$idSocio]);
        if ($s === null) {
            return null;
        }
        $s['iscrizioni'] = Db::righe(
            'SELECT e.sigla, i.numero_tessera, i.categoria FROM iscrizioni_enti i JOIN enti e ON e.id_ente = i.id_ente
              WHERE i.id_socio = ? AND i.anno = ? ORDER BY e.posizione, e.sigla', [$idSocio, $anno]);
        $s['foto'] = Soci::urlFoto($idSocio);
        return $s;
    }

    /**
     * R-TESSERINO-2: firma il presidente del primo organo (il direttivo)
     * in carica al 1° gennaio dell'anno, o oggi se l'anno è quello in corso.
     */
    public static function presidente(int $anno): ?string
    {
        $data = $anno === (int) date('Y') ? date('Y-m-d') : sprintf('%04d-01-01', $anno);
        foreach (Organi::inCarica($data) as $cariche) {
            foreach ($cariche as $c) {
                if (strcasecmp(trim((string) $c['ruolo']), 'Presidente') === 0) {
                    return (string) $c['nome_socio'];
                }
            }
        }
        return null;
    }
}
