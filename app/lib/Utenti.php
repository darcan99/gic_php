<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Utenti.php
 *  Descrizione ..: Utenze: elenco, creazione, password temporanea, revoca e
 *                  collegamento dell'admin a un socio.
 *
 *                  Sostituisce la Edge Function gestione-utenze (F-28) e la
 *                  funzione collega_mio_account (F-27). Come nell'originale
 *                  un'utenza nasce sempre da un socio: l'utenza è il modo in
 *                  cui un socio entra, non una persona a sé.
 *
 *                  Ogni metodo controlla da sé di essere chiamato da un
 *                  admin: è il punto di scrittura, e la pagina che mostra i
 *                  pulsanti non è l'unica strada possibile.
 *  Versione .....: 0.33.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 *  0.33.0 2026-12-23  D.Candela  creaConSocio(): scheda e accesso insieme.
 * ============================================================================
 */

final class Utenti
{
    public const RUOLI = ['utente' => 'Utente', 'admin' => 'Admin'];

    /**
     * Policy 42: l'admin vede tutte le utenze. I soci senza utenza ci sono
     * comunque, perché da qui si crea. L'email proposta viene dai dati
     * riservati del socio, che l'admin può leggere (policy 41).
     *
     * @return array<int,array<string,mixed>>
     */
    public static function elenco(): array
    {
        Permessi::esigiAdmin();
        return Db::righe(
            'SELECT s.id_socio, s.label_socio, s.attivo,
                    r.email AS email_socio,
                    u.id_utente, u.email, u.ruolo, u.deve_cambiare_password,
                    u.creato_il, u.ultimo_accesso_il
               FROM soci s
               LEFT JOIN utenti u ON u.id_socio = s.id_socio
               LEFT JOIN soci_riservati r ON r.id_socio = s.id_socio
              ORDER BY s.cognome, s.nome'
        );
    }

    /**
     * Utenze che non sono collegate a nessun socio (per esempio il primo
     * admin, creato dall'installazione). Senza questo elenco sarebbero
     * invisibili dalla pagina delle utenze.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function senzaSocio(): array
    {
        Permessi::esigiAdmin();
        return Db::righe(
            'SELECT id_utente, email, ruolo, ultimo_accesso_il FROM utenti WHERE id_socio IS NULL ORDER BY email'
        );
    }

    /**
     * F-28 «crea». Restituisce la password temporanea, da mostrare una volta.
     *
     * @throws RegolaEccezione
     */
    public static function crea(int $idSocio, string $email, string $ruolo): string
    {
        Permessi::esigiAdmin();
        $email = trim($email);
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RegolaEccezione('Scrivi un indirizzo email valido.');
        }
        if (!isset(self::RUOLI[$ruolo])) {
            throw new RegolaEccezione("Ruolo non valido: deve essere 'utente' o 'admin'.");
        }
        $socio = Db::riga('SELECT label_socio FROM soci WHERE id_socio = ?', [$idSocio]);
        if ($socio === null) {
            throw new RegolaEccezione('Socio inesistente.');
        }
        if (Db::valore('SELECT 1 FROM utenti WHERE id_socio = ?', [$idSocio])) {
            throw new RegolaEccezione("{$socio['label_socio']} ha già un'utenza.");
        }
        if (Db::valore('SELECT 1 FROM utenti WHERE email = ?', [$email])) {
            throw new RegolaEccezione("L'email {$email} è già usata da un'altra utenza.");
        }

        $temporanea = Password::temporanea();
        Db::esegui(
            'INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio, deve_cambiare_password)
             VALUES (?, ?, ?, ?, ?, 1)',
            [Testo::uuid(), $email, Password::hash($temporanea), $ruolo, $idSocio]
        );
        return $temporanea;
    }

    /**
     * Il socio nuovo con il suo accesso, tutto o niente. L'accesso usa
     * l'email scritta nella scheda.
     *
     * @param array<string,mixed> $dati come per Soci::salva()
     * @return array{id_socio:int,password:string} la password temporanea, da mostrare una volta
     * @throws RegolaEccezione
     */
    public static function creaConSocio(array $dati, string $ruolo): array
    {
        Permessi::esigiAdmin();
        if (trim((string) ($dati['email'] ?? '')) === '') {
            throw new RegolaEccezione('Per creare l\'accesso serve l\'email del socio: è quella con cui entrerà.');
        }
        return Db::transazione(static function () use ($dati, $ruolo): array {
            $id = Soci::salva(null, $dati);
            return ['id_socio' => $id, 'password' => self::crea($id, (string) $dati['email'], $ruolo)];
        });
    }

    /**
     * F-28 «reimposta_password». Sblocca anche il freno ai tentativi, o la
     * password nuova resterebbe inutilizzabile fino alla fine del blocco.
     *
     * @throws RegolaEccezione
     */
    public static function reimpostaPassword(int $idSocio): string
    {
        Permessi::esigiAdmin();
        $u = self::utenzaDelSocio($idSocio);
        $temporanea = Password::temporanea();
        Db::esegui(
            'UPDATE utenti SET password_hash = ?, deve_cambiare_password = 1 WHERE id_utente = ?',
            [Password::hash($temporanea), $u['id_utente']]
        );
        Freno::azzera((string) $u['email']);
        return $temporanea;
    }

    /**
     * F-28 «revoca». Elimina l'utenza; il socio resta.
     *
     * Aggiunta rispetto all'originale: un admin non può revocare la propria
     * utenza. L'originale lo permetteva, e l'ultimo admin che lo facesse
     * lascerebbe il gruppo senza nessuno che possa creare utenze.
     *
     * @throws RegolaEccezione
     */
    public static function revoca(int $idSocio): void
    {
        Permessi::esigiAdmin();
        $u = self::utenzaDelSocio($idSocio);
        if ($u['id_utente'] === Auth::utente()['id_utente']) {
            throw new RegolaEccezione('Non puoi revocare la tua utenza: chiedilo a un altro amministratore.');
        }
        Db::esegui('DELETE FROM utenti WHERE id_utente = ?', [$u['id_utente']]);
    }

    /**
     * F-27: l'admin collegato si lega a un socio. Serve al primo admin, che
     * nasce dall'installazione quando i soci ancora non ci sono.
     *
     * @throws RegolaEccezione
     */
    public static function collegaMioAccount(int $idSocio): void
    {
        Permessi::esigiAdmin();
        if (!Db::valore('SELECT 1 FROM soci WHERE id_socio = ?', [$idSocio])) {
            throw new RegolaEccezione('Socio inesistente.');
        }
        $io = Auth::utente()['id_utente'];
        $altro = Db::valore('SELECT id_utente FROM utenti WHERE id_socio = ?', [$idSocio]);
        if ($altro !== null && $altro !== $io) {
            throw new RegolaEccezione('Questo socio è già collegato a un altro account.');
        }
        Db::esegui('UPDATE utenti SET id_socio = ? WHERE id_utente = ?', [$idSocio, $io]);
    }

    /**
     * Crea il primo amministratore. La usa solo l'installazione, che gira
     * prima che esista qualunque utenza, quindi non controlla permessi: per
     * questo rifiuta se un'utenza c'è già.
     *
     * @throws RegolaEccezione
     */
    public static function creaPrimoAdmin(PDO $pdo, string $email, string $password, string $conferma): void
    {
        $email = trim($email);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RegolaEccezione("Scrivi un indirizzo email valido per l'amministratore.");
        }
        Password::verificaNuova($password, $conferma);
        if ((int) $pdo->query('SELECT COUNT(*) FROM utenti')->fetchColumn() > 0) {
            throw new RegolaEccezione('Nel database ci sono già delle utenze: il primo amministratore esiste già.');
        }
        $st = $pdo->prepare(
            "INSERT INTO utenti (id_utente, email, password_hash, ruolo, deve_cambiare_password)
             VALUES (?, ?, ?, 'admin', 0)"
        );
        $st->execute([Testo::uuid(), $email, Password::hash($password)]);
    }

    /** @return array{id_utente:string,email:string} */
    private static function utenzaDelSocio(int $idSocio): array
    {
        $u = Db::riga('SELECT id_utente, email FROM utenti WHERE id_socio = ?', [$idSocio]);
        if ($u === null) {
            throw new RegolaEccezione('Nessuna utenza trovata per questo socio.');
        }
        return $u;
    }
}
