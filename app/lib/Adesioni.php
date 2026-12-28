<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Adesioni.php
 *  Descrizione ..: «Partecipo» alle uscite pianificate e inviti in calendario. Regole R-ADE-1…4.
 *  Versione .....: 0.36.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.36.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

/*
 * R-ADE-1  ci si iscrive da soli a un'uscita programmata e non passata,
 *          entro la chiusura e finché ci sono posti; vale subito.
 * R-ADE-2  ci si toglie da soli fino al giorno dell'uscita, anche a
 *          iscrizioni chiuse: meglio saperlo tardi che mai.
 * R-ADE-3  chi modifica l'uscita può mettere e togliere chiunque, anche
 *          oltre i posti.
 * R-ADE-4  l'invito per email arriva a chi si iscrive; se cambiano giorno,
 *          orari, luogo o ritrovo arriva quello aggiornato a tutti; se
 *          l'uscita salta o si viene tolti, l'evento si cancella. Un invio
 *          non riuscito non annulla mai l'iscrizione.
 */
final class Adesioni
{
    /** Se cambia uno di questi, l'invito va rimandato a tutti. */
    private const NEL_CALENDARIO = ['data_inizio', 'data_fine', 'ora_inizio', 'ora_fine', 'topos', 'ritrovo'];

    public static function io(): ?int
    {
        $s = Auth::utente()['id_socio'] ?? null;
        return $s === null ? null : (int) $s;
    }

    /** Programmata e non ancora finita: ha senso che stia in un calendario. */
    public static function attuale(array $v): bool
    {
        return $v['stato'] === 'programmata' && $v['data_inizio'] !== null && ($v['data_fine'] ?? $v['data_inizio']) >= date('Y-m-d');
    }

    /** Perché non ci si può iscrivere; stringa vuota se si può. */
    public static function chiusa(array $v, int $iscritti): string
    {
        $oggi = date('Y-m-d');
        return match (true) {
            $v['stato'] === 'annullata' => 'L\'uscita è annullata.',
            $v['data_inizio'] === null => 'Ci si può iscrivere quando l\'uscita avrà una data.',
            $v['data_inizio'] < $oggi => 'L\'uscita è già cominciata.',
            $v['iscrizioni_entro'] !== null && $v['iscrizioni_entro'] < $oggi => 'Le iscrizioni si sono chiuse il ' . Viste::data($v['iscrizioni_entro']) . '.',
            $v['posti_max'] !== null && $iscritti >= (int) $v['posti_max'] => 'I posti sono finiti.',
            default => '',
        };
    }

    /** @return list<array{id_socio:?int,nome:string,nota:?string}> */
    public static function elenco(string $id): array
    {
        return array_map(static fn(array $r): array => ['id_socio' => $r['id_socio'] === null ? null : (int) $r['id_socio'], 'nome' => (string) $r['nome'], 'nota' => $r['nota']],
            Db::righe('SELECT p.id_socio, p.nota, COALESCE(s.label_socio, p.nome_ospite) AS nome FROM partecipanti p LEFT JOIN soci s ON s.id_socio = p.id_socio
                        WHERE p.id_pianificazione = ? ORDER BY p.posizione, p.id_partecipante', [$id]));
    }

    /**
     * «Partecipo», o la correzione della propria nota.
     *
     * @return bool true se l'iscrizione è nuova
     * @throws RegolaEccezione
     */
    public static function partecipa(string $id, mixed $nota): bool
    {
        Permessi::esigiAccesso();
        $io = self::io() ?? throw new RegolaEccezione('Il tuo accesso non è collegato a un socio: chiedi a un amministratore di collegarlo da Utenze.');
        $nota = Campi::testo($nota, 200, 'Nota');
        return Db::transazione(static function () use ($id, $io, $nota): bool {
            // La riga bloccata mette in fila chi preme insieme: l'ultimo posto va a uno solo.
            $v = Db::riga('SELECT * FROM pianificazione WHERE id_pianificazione = ? FOR UPDATE', [$id])
                ?? throw new RegolaEccezione('Uscita non trovata: forse è stata registrata o eliminata.');
            $elenco = self::elenco($id);
            if (in_array($io, array_column($elenco, 'id_socio'), true)) {
                Db::esegui('UPDATE partecipanti SET nota = ? WHERE id_pianificazione = ? AND id_socio = ?', [$nota, $id, $io]);
                return false;
            }
            $motivo = self::chiusa($v, count($elenco));
            if ($motivo !== '') {
                throw new RegolaEccezione($motivo);
            }
            Db::esegui('INSERT INTO partecipanti (id_pianificazione, posizione, id_socio, nota) SELECT ?, COALESCE(MAX(posizione), -1) + 1, ?, ? FROM partecipanti WHERE id_pianificazione = ?',
                [$id, $io, $nota, $id]);
            return true;
        });
    }

    /** «Non vengo più». @return bool false se non c'era */
    public static function rinuncia(string $id): bool
    {
        Permessi::esigiAccesso();
        $v = Db::riga('SELECT * FROM pianificazione WHERE id_pianificazione = ?', [$id]) ?? throw new RegolaEccezione('Uscita non trovata: forse è stata registrata o eliminata.');
        if ($v['data_inizio'] !== null && $v['data_inizio'] < date('Y-m-d')) {
            throw new RegolaEccezione('L\'uscita è già cominciata: avvisa chi la organizza.');
        }
        return Db::esegui('DELETE FROM partecipanti WHERE id_pianificazione = ? AND id_socio = ?', [$id, self::io() ?? 0])->rowCount() > 0;
    }

    // ------------------------------------------------------------- inviti

    /** L'uscita com'è adesso, da confrontare dopo una modifica. @return array{v:array<string,mixed>,soci:list<int>}|null */
    public static function foto(string $id): ?array
    {
        $v = Pianificazione::scheda($id);
        return $v === null ? null : ['v' => $v, 'soci' => array_values(array_filter(array_column(self::elenco($id), 'id_socio'), static fn(?int $s): bool => $s !== null))];
    }

    /**
     * R-ADE-4: manda gli inviti che servono per passare da $prima a $dopo.
     * Con $tutti si rimandano anche a chi non è cambiato niente.
     *
     * @return string una frase per chi ha premuto il pulsante; vuota se non c'era niente da mandare
     */
    public static function avvisa(?array $prima, ?array $dopo, bool $tutti = false): string
    {
        if (!Posta::attiva()) {
            return '';
        }
        $avevano = $prima !== null && self::attuale($prima['v']) ? $prima['soci'] : [];
        $hanno = $dopo !== null && self::attuale($dopo['v']) ? $dopo['soci'] : [];
        $cambiata = $tutti;
        foreach ($prima !== null && $dopo !== null ? self::NEL_CALENDARIO : [] as $k) {
            $cambiata = $cambiata || $prima['v'][$k] !== $dopo['v'][$k];
        }
        $invita = $cambiata ? $hanno : array_values(array_diff($hanno, $avevano));
        $togli = array_values(array_diff($avevano, $hanno));
        if ($invita === [] && $togli === []) {
            return '';
        }
        // La revisione sale sempre: chi rientra dopo una rinuncia deve superare la cancellazione.
        $id = ($dopo ?? $prima)['v']['id_pianificazione'];
        Db::esegui('UPDATE pianificazione SET invito_rev = invito_rev + 1 WHERE id_pianificazione = ?', [$id]);
        $rev = 1 + (int) ($dopo ?? $prima)['v']['invito_rev'];
        $messaggi = $senza = [];
        foreach ([['REQUEST', $invita, $dopo], ['CANCEL', $togli, $prima]] as [$metodo, $soci, $foto]) {
            foreach ($soci as $s) {
                $m = self::messaggio($metodo, $s, ['invito_rev' => $rev] + $foto['v'], $metodo === 'REQUEST' && in_array($s, $avevano, true), $dopo === null || !self::attuale($dopo['v']));
                is_array($m) ? $messaggi[] = $m : $senza[] = $m;
            }
        }
        $frasi = [];
        if ($messaggi !== []) {
            try {
                $esito = Posta::invia($messaggi, ['tipo' => 'invito']);
                $frasi[] = $esito['inviate'] === 1 ? 'Email per il calendario inviata.' : ($esito['inviate'] > 1 ? "{$esito['inviate']} email per il calendario inviate." : '');
                if ($esito['errori'] !== []) {
                    $frasi[] = 'Email non partite: ' . implode('; ', $esito['errori']) . '.';
                }
            } catch (RegolaEccezione $ex) {
                $frasi[] = 'L\'email per il calendario non è partita: ' . rtrim($ex->getMessage(), '.') . '.';
            }
        }
        if ($senza !== []) {
            $frasi[] = 'Senza email nella scheda: ' . implode('; ', $senza) . '.';
        }
        return implode(' ', array_filter($frasi));
    }

    /** @return array<string,mixed>|string il messaggio, o il nome di chi non ha l'indirizzo */
    private static function messaggio(string $metodo, int $socio, array $v, bool $aggiornato, bool $saltata): array|string
    {
        $s = Db::riga('SELECT s.label_socio, s.nome, r.email FROM soci s LEFT JOIN soci_riservati r ON r.id_socio = s.id_socio WHERE s.id_socio = ?', [$socio]);
        $email = trim((string) ($s['email'] ?? ''));
        if (!Posta::indirizzoValido($email)) {
            return (string) ($s['label_socio'] ?? '?');
        }
        $ev = Calendario::evento($v);
        $quando = Pianificazione::periodo($v['data_inizio'], $v['data_fine']);
        $testo = "Ciao {$s['nome']},\n\n" . match (true) {
            $metodo === 'CANCEL' && $saltata => "l'uscita «{$ev['titolo']}» ($quando) non è più in programma.\nL'evento allegato la toglie dal tuo calendario.\n",
            $metodo === 'CANCEL' => "non sei più tra i partecipanti di «{$ev['titolo']}» ($quando).\nL'evento allegato la toglie dal tuo calendario.\n",
            $aggiornato => "è cambiato qualcosa in «{$ev['titolo']}». Ora è: $quando.\nL'evento allegato aggiorna quello che hai in calendario.\n\n{$ev['testo']}\n",
            default => "sei tra i partecipanti di «{$ev['titolo']}», $quando.\nL'evento allegato la mette nel tuo calendario.\n\n{$ev['testo']}\n",
        };
        if ($metodo === 'REQUEST') {
            $testo .= "\nSe non puoi più venire, apri l'uscita nel gestionale e premi «Non vengo più»:\nrispondere all'invito dal calendario non basta.\n";
        }
        $imp = Posta::impostazioni();
        return [
            'a' => $email, 'nome' => $s['label_socio'], 'id_socio' => $socio,
            'oggetto' => ($metodo === 'CANCEL' ? ($saltata ? 'Annullata: ' : 'Non partecipi più: ') : ($aggiornato ? 'Aggiornamento: ' : 'Uscita: ')) . $ev['titolo'] . " ($quando)",
            'testo' => $testo,
            'calendario' => ['metodo' => $metodo, 'ics' => Calendario::ics($v, $metodo, ['email' => $email, 'nome' => (string) $s['label_socio']], (string) $imp['mittente_email'])],
        ];
    }
}
