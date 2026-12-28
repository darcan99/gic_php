<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Sicurezza.php
 *  Descrizione ..: Scheda di sicurezza delle uscite pianificate. Regole R-SIC-1…3.
 *  Versione .....: 0.37.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.37.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

/*
 * R-SIC-1  la scheda, con telefoni e contatti di emergenza, la apre solo chi
 *          partecipa a quell'uscita, o un amministratore. Chi la organizza
 *          senza partecipare non la vede.
 * R-SIC-2  l'ora dell'allarme è il rientro previsto più le ore di margine;
 *          senza uno dei due non si inventa: si lascia lo spazio per scriverla.
 * R-SIC-3  il programma non avvisa nessuno: la scheda serve alla persona che
 *          aspetta notizie.
 */
final class Sicurezza
{
    public static function puoVedere(string $id): bool
    {
        Permessi::esigiAccesso();
        $io = Adesioni::io();
        return Permessi::isAdmin()
            || ($io !== null && Db::valore('SELECT 1 FROM partecipanti WHERE id_pianificazione = ? AND id_socio = ?', [$id, $io]) !== null);
    }

    /**
     * Chi va, con i numeri da chiamare. Gli ospiti hanno solo il nome.
     *
     * @return list<array{id_socio:?int,nome:string,nota:?string,numero_telefono:?string,emergenza_nome:?string,emergenza_telefono:?string}>
     */
    public static function persone(string $id): array
    {
        if (!self::puoVedere($id)) {
            throw new AuthEccezione('La scheda di sicurezza la vedono solo i partecipanti all\'uscita e gli amministratori.');
        }
        return Db::righe('SELECT p.id_socio, COALESCE(s.label_socio, p.nome_ospite) AS nome, p.nota, r.numero_telefono, r.emergenza_nome, r.emergenza_telefono
                            FROM partecipanti p LEFT JOIN soci s ON s.id_socio = p.id_socio LEFT JOIN soci_riservati r ON r.id_socio = p.id_socio
                           WHERE p.id_pianificazione = ? ORDER BY p.posizione, p.id_partecipante', [$id]);
    }

    /** Il rientro previsto, o null se manca il giorno o l'ora. */
    public static function rientro(array $v): ?DateTimeImmutable
    {
        return $v['data_inizio'] === null || $v['ora_fine'] === null ? null
            : new DateTimeImmutable(($v['data_fine'] ?? $v['data_inizio']) . ' ' . $v['ora_fine'], new DateTimeZone('Europe/Rome'));
    }

    /** Quando dare l'allarme (R-SIC-2). */
    public static function allarme(array $v): ?DateTimeImmutable
    {
        $rientro = self::rientro($v);
        return $rientro === null || $v['allarme_ore'] === null ? null : $rientro->modify('+' . (int) $v['allarme_ore'] . ' hours');
    }

    /** A chi è collegato manca il proprio contatto di emergenza? */
    public static function mancaIlMio(): bool
    {
        $io = Adesioni::io();
        return $io !== null && Db::valore('SELECT 1 FROM soci_riservati WHERE id_socio = ? AND emergenza_telefono IS NOT NULL', [$io]) === null;
    }
}
