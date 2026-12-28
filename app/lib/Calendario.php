<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Calendario.php
 *  Descrizione ..: Eventi per il calendario (iCalendar, RFC 5545) delle uscite pianificate.
 *  Versione .....: 0.36.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.36.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

final class Calendario
{
    private const FUSO = 'Europe/Rome';

    /**
     * L'evento di un'uscita. Con i due orari ha inizio e fine; altrimenti è
     * di tutto il giorno. Le coordinate non ci sono di proposito: l'evento
     * finisce in calendari esterni, e quelle di una grotta restano nel sito.
     *
     * @param array<string,mixed> $v la scheda della pianificazione
     * @return array{giornata:bool,inizio:string,fine:string,titolo:string,luogo:string,testo:string,url:string}
     */
    public static function evento(array $v): array
    {
        $ultimo = (string) ($v['data_fine'] ?? $v['data_inizio']);
        $giornata = $v['ora_inizio'] === null || $v['ora_fine'] === null;
        $utc = static fn(string $giorno, string $ora): string => (new DateTimeImmutable("$giorno $ora", new DateTimeZone(self::FUSO)))
            ->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
        $nome = (string) ($v['topos'] ?: ($v['descrizione'] ?: 'Uscita'));
        $ora = static fn(?string $o): string => substr((string) $o, 0, 5);
        $righe = [];
        $metti = static function (string $etichetta, ?string $valore) use (&$righe): void {
            if ($valore !== null && trim($valore) !== '') {
                $righe[] = ($etichetta !== '' ? "$etichetta: " : '') . trim($valore);
            }
        };
        $metti('Luogo', $v['topos']);
        $metti('Ritrovo', trim(($v['ora_inizio'] !== null ? 'ore ' . $ora($v['ora_inizio']) : '') . ($v['ora_inizio'] !== null && $v['ritrovo'] !== null ? ', ' : '') . $v['ritrovo']));
        $metti('Rientro previsto', $v['ora_fine'] !== null ? 'ore ' . $ora($v['ora_fine']) . ($ultimo !== $v['data_inizio'] ? ' del ' . Viste::data($ultimo) : '') : null);
        $metti('Organizza', $v['organizzatore']);
        $metti('', $v['descrizione']);
        $metti('Note', $v['note']);
        $materiale = array_map(static fn(array $m): string => $m['da_portare'] . ' × ' . (trim((string) $m['label_articolo']) ?: $m['codice_articolo']),
            array_filter(Pianificazione::materiale($v['id_pianificazione']), static fn(array $m): bool => (int) $m['da_portare'] > 0));
        $metti('Materiale del gruppo', implode(', ', $materiale));
        $metti('Altro materiale', $v['materiale_extra']);
        $app = (string) (Posta::impostazioni()['indirizzo_app'] ?? '');
        $url = $app !== '' ? $app . '/index.php?p=pianificazione-scheda&id=' . rawurlencode($v['id_pianificazione']) : '';
        $metti('Dettagli e chi viene', $url);
        return [
            'giornata' => $giornata,
            'inizio' => $giornata ? str_replace('-', '', (string) $v['data_inizio']) : $utc((string) $v['data_inizio'], (string) $v['ora_inizio']),
            // Negli eventi di tutto il giorno la fine è il giorno dopo l'ultimo.
            'fine' => $giornata ? (new DateTimeImmutable($ultimo))->modify('+1 day')->format('Ymd') : $utc($ultimo, (string) $v['ora_fine']),
            'titolo' => ($v['tipo'] !== null ? $v['tipo'] . ': ' : '') . $nome,
            'luogo' => (string) ($v['ritrovo'] ?? $v['topos'] ?? ''),
            'testo' => implode("\n", $righe),
            'url' => $url,
        ];
    }

    /**
     * Il file .ics. Metodi: PUBLISH (da scaricare), REQUEST (invito per
     * email), CANCEL (toglie l'evento dal calendario).
     *
     * @param array{email:string,nome:string}|null $invitato
     */
    public static function ics(array $v, string $metodo = 'PUBLISH', ?array $invitato = null, string $organizzatore = ''): string
    {
        $ev = self::evento($v);
        $tipo = $ev['giornata'] ? ';VALUE=DATE' : '';
        $r = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//GIC-PHP//' . GIC_VERSIONE . '//IT', 'CALSCALE:GREGORIAN', "METHOD:$metodo",
            'BEGIN:VEVENT', 'UID:' . $v['id_pianificazione'] . '@gic-php', 'DTSTAMP:' . gmdate('Ymd\THis\Z'), 'SEQUENCE:' . (int) $v['invito_rev'],
            "DTSTART$tipo:" . $ev['inizio'], "DTEND$tipo:" . $ev['fine'],
            'SUMMARY:' . self::testo($ev['titolo']), 'LOCATION:' . self::testo($ev['luogo']), 'DESCRIPTION:' . self::testo($ev['testo']),
            'STATUS:' . ($metodo === 'CANCEL' ? 'CANCELLED' : 'CONFIRMED'),
        ];
        if ($ev['url'] !== '') {
            $r[] = 'URL:' . $ev['url'];
        }
        if ($organizzatore !== '') {
            $r[] = 'ORGANIZER;CN=' . self::parametro((string) (Configurazione::gruppo()['nome_gruppo'] ?? 'GIC-PHP')) . ':mailto:' . $organizzatore;
        }
        if ($invitato !== null) {
            // Ha già detto «Partecipo» (o l'ha messo in elenco chi organizza): nessuna risposta da dare.
            $r[] = 'ATTENDEE;CN=' . self::parametro($invitato['nome']) . ';ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:' . $invitato['email'];
        }
        if ($metodo !== 'CANCEL') {
            array_push($r, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . self::testo($ev['titolo']), 'TRIGGER:-P1D', 'END:VALARM');
        }
        array_push($r, 'END:VEVENT', 'END:VCALENDAR');
        return implode("\r\n", array_map([self::class, 'piega'], $r)) . "\r\n";
    }

    /** «Aggiungi a Google Calendar», per chi non riceve le email. */
    public static function linkGoogle(array $v): string
    {
        $ev = self::evento($v);
        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action' => 'TEMPLATE', 'text' => $ev['titolo'], 'dates' => $ev['inizio'] . '/' . $ev['fine'],
            'location' => $ev['luogo'], 'details' => mb_substr($ev['testo'], 0, 1000),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private static function testo(string $s): string
    {
        return str_replace(["\\", "\r\n", "\n", "\r", ',', ';'], ["\\\\", '\n', '\n', '\n', '\,', '\;'], $s);
    }

    /** Un parametro sta tra virgolette, e dentro non può averne. */
    private static function parametro(string $s): string
    {
        return '"' . trim((string) preg_replace('/["\x00-\x1f\x7f]+/', ' ', $s)) . '"';
    }

    /** Righe di 75 byte al massimo, senza spezzare i caratteri. */
    private static function piega(string $riga): string
    {
        $pezzi = [''];
        foreach (mb_str_split($riga, 1, 'UTF-8') as $c) {
            if (strlen(end($pezzi)) + strlen($c) > 73) {
                $pezzi[] = '';
            }
            $pezzi[count($pezzi) - 1] .= $c;
        }
        return implode("\r\n ", $pezzi);
    }
}
