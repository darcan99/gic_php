<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/finto-smtp.php
 *  Descrizione ..: Server SMTP finto per le prove: accetta le connessioni
 *                  in chiaro, chiede AUTH LOGIN con l'utente e la password
 *                  indicati, rifiuta i destinatari che contengono
 *                  «rifiuta» e salva ogni messaggio in un file della
 *                  cartella indicata. Si ferma quando nella cartella compare
 *                  il file «ferma» o dopo 10 minuti.
 *
 *                  Uso:
 *                    php prove/finto-smtp.php PORTA CARTELLA UTENTE PASSWORD
 *  Versione .....: 0.14.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.14.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */

[, $porta, $cartella, $utente, $password] = array_pad($argv, 5, '');
if ($cartella === '' || !is_dir($cartella)) {
    exit("Uso: php prove/finto-smtp.php PORTA CARTELLA UTENTE PASSWORD\n");
}
$server = stream_socket_server("tcp://127.0.0.1:$porta", $codice, $errore);
if ($server === false) {
    exit("Porta $porta non disponibile: $errore\n");
}
file_put_contents("$cartella/pronto", '1');
$fine = time() + 600;
$n = 0;
while (time() < $fine && !is_file("$cartella/ferma")) {
    $c = @stream_socket_accept($server, 1);
    if ($c === false) {
        continue;
    }
    stream_set_timeout($c, 30);
    $scrivi = static fn(string $r) => fwrite($c, $r . "\r\n");
    $scrivi('220 finto.smtp ESMTP pronto');
    $autenticato = $utente === '';
    $da = '';
    $a = [];
    while (($riga = fgets($c)) !== false) {
        $riga = rtrim($riga, "\r\n");
        $verbo = strtoupper(strtok($riga, ' ') ?: '');
        if ($verbo === 'EHLO' || $verbo === 'HELO') {
            $scrivi('250-finto.smtp');
            $scrivi('250 AUTH LOGIN');
        } elseif ($verbo === 'AUTH') {
            $scrivi('334 VXNlcm5hbWU6');
            $u = base64_decode(rtrim((string) fgets($c), "\r\n"));
            $scrivi('334 UGFzc3dvcmQ6');
            $p = base64_decode(rtrim((string) fgets($c), "\r\n"));
            $autenticato = $u === $utente && $p === $password;
            $scrivi($autenticato ? '235 autenticato' : '535 credenziali errate');
        } elseif ($verbo === 'MAIL') {
            if (!$autenticato) {
                $scrivi('530 serve l\'autenticazione');
                continue;
            }
            $da = $riga;
            $a = [];
            $scrivi('250 ok');
        } elseif ($verbo === 'RCPT') {
            if (str_contains(strtolower($riga), 'rifiuta')) {
                $scrivi('550 casella inesistente');
            } else {
                $a[] = $riga;
                $scrivi('250 ok');
            }
        } elseif ($verbo === 'DATA') {
            $scrivi('354 avanti');
            $dati = '';
            while (($l = fgets($c)) !== false && $l !== ".\r\n") {
                $dati .= $l;
            }
            file_put_contents(sprintf('%s/messaggio-%03d.eml', $cartella, ++$n), $da . "\n" . implode("\n", $a) . "\n\n" . $dati);
            $scrivi('250 accodato');
        } elseif ($verbo === 'RSET') {
            $a = [];
            $scrivi('250 ok');
        } elseif ($verbo === 'QUIT') {
            $scrivi('221 ciao');
            break;
        } else {
            $scrivi('502 non so');
        }
    }
    fclose($c);
}
