<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-avvio.php
 *  Descrizione ..: Prova via HTTP dell'avvio guidato: proposta dopo
 *                  l'accesso, passi che si spuntano, «Apri …» con il
 *                  pulsante per tornare, «Più tardi», collegamento
 *                  dell'account (F-27), «Concludi», riapertura da
 *                  Configurazione, permessi.
 *
 *                  Uso:
 *                    php prove/prova-avvio.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 *  Versione .....: 0.8.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.8.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-avvio.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];

function testo(array $r): string
{
    return html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** I passi spuntati nella barra dei pallini. @return list<int> */
function spuntati(array $r): array
{
    preg_match_all('/data-passo="(\d+)" data-fatto="1"/', $r['corpo'], $m);
    return array_map('intval', $m[1]);
}

function entra(string $base, string $email, string $password): Browser
{
    $b = new Browser($base);
    $b->get('index.php?p=login');
    $b->post('index.php?p=login', ['email' => $email, 'password' => $password]);
    return $b;
}

$server = new PDO("mysql:host=$dbHost;port=$dbPorta;charset=utf8mb4", $dbUtente, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE `$sigla` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

try {
    copia(dirname(__DIR__), $cartella);
    $inst = new Browser($base);
    $inst->get('installa.php');
    $r = $inst->post('installa.php', ['host' => $dbHost, 'porta' => $dbPorta, 'nome' => $sigla, 'utente' => $dbUtente,
        'password_db' => $dbPassword, 'nome_gruppo' => 'Gruppo Grotte Prova', 'email' => 'admin@prova.it',
        'password' => 'Admin-Prova-1', 'conferma' => 'Admin-Prova-1']);
    if (!str_contains($r['corpo'], 'Installazione completata')) {
        throw new RuntimeException('Installazione non riuscita');
    }
    $db = new PDO("mysql:host=$dbHost;port=$dbPorta;dbname=$sigla;charset=utf8mb4", $dbUtente, $dbPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $uno = static fn(string $sql) => $db->query($sql)->fetchColumn();
    echo "Istanza di prova: $base\n";

    echo "\n1. Proposta dopo l'accesso\n";
    $admin = entra($base, 'admin@prova.it', 'Admin-Prova-1');
    $r = $admin->get('index.php');
    verifica($r['stato'] === 302 && $r['location'] === 'index.php?p=avvio', 'dopo l\'accesso la pagina iniziale porta all\'avvio guidato', $esito, $r['location']);
    $r = $admin->get('index.php?p=avvio');
    verifica(str_contains(testo($r), 'Avvio guidato · passo 1 di 10') && str_contains(testo($r), 'Benvenuto'), 'si apre al passo 1 di 10', $esito);
    verifica(str_contains(testo($r), 'Versione dell\'app: ' . trim((string) preg_replace("/.*define\\('GIC_VERSIONE', '([^']+)'\\).*/s", '$1', file_get_contents(dirname(__DIR__) . '/app/bootstrap.php')))),
        '...con la versione dell\'app', $esito);
    verifica(spuntati($r) === [1, 4], 'già spuntati: il nome del gruppo (dall\'installazione) e le tipologie di serie', $esito, json_encode(spuntati($r)));
    $r = $admin->get('index.php');
    verifica($r['stato'] === 200, 'proposto una sola volta per accesso: la pagina iniziale ora si apre', $esito, (string) $r['stato']);

    echo "\n2. Passi e navigazione\n";
    $r = $admin->get('index.php?p=avvio&passo=3');
    verifica(str_contains(testo($r), 'Permessi del magazzino') && in_array(0, spuntati($r), true), 'passo 4; il benvenuto già visto si spunta', $esito, json_encode(spuntati($r)));
    verifica(str_contains($r['corpo'], 'href="index.php?p=avvio&amp;passo=2"') && str_contains($r['corpo'], 'href="index.php?p=avvio&amp;passo=4"'), 'Indietro e Avanti', $esito);
    $r = $admin->get('index.php?p=avvio&passo=99');
    verifica(str_contains(testo($r), 'passo 10 di 10') && str_contains($r['corpo'], 'value="concludi"') && !str_contains(testo($r), 'Avanti'), 'passo fuori misura: l\'ultimo, con Concludi', $esito);
    $r = $admin->get('index.php?p=avvio&passo=-3');
    verifica(str_contains(testo($r), 'passo 1 di 10') && !str_contains(testo($r), 'Indietro'), 'passo non valido: il primo, senza Indietro', $esito);

    echo "\n3. «Apri …» e il pulsante per tornare\n";
    $r = $admin->get('index.php?p=avvio&passo=5');
    verifica(str_contains(testo($r), 'Soci presenti: 0.') && str_contains($r['corpo'], 'href="index.php?p=avvio&amp;vai=soci&amp;passo=5"'), 'passo Soci con il conteggio e «Apri Soci»', $esito);
    $r = $admin->get('index.php?p=avvio&vai=soci&passo=5');
    verifica($r['stato'] === 302 && $r['location'] === 'index.php?p=soci', '«Apri Soci» porta alla pagina dei soci', $esito, $r['location']);
    $r = $admin->get('index.php?p=soci');
    verifica(str_contains($r['corpo'], 'data-gic="torna-avvio"') && str_contains($r['corpo'], 'href="index.php?p=avvio&amp;passo=5"') && str_contains(testo($r), 'passo 6'),
        'lì compare «Torna all\'avvio guidato · passo 6»', $esito);
    $r = $admin->get('index.php?p=magazzino');
    verifica(str_contains($r['corpo'], 'data-gic="torna-avvio"'), '...anche nelle altre pagine', $esito);
    $r = $admin->get('index.php?p=avvio&vai=../../etc&passo=1');
    verifica($r['stato'] === 200 && str_contains(testo($r), 'passo 2 di 10'), 'destinazione inventata: si resta nell\'avvio', $esito, (string) $r['stato']);
    $r = $admin->get('index.php?p=soci');
    verifica(!str_contains($r['corpo'], 'data-gic="torna-avvio"'), 'riaperto l\'avvio, il pulsante sparisce', $esito);
    $admin->get('index.php?p=avvio&vai=gruppo&passo=1');
    $r = $admin->get('index.php?p=avvio&tardi=1');
    verifica($r['stato'] === 302 && $r['location'] === 'index.php', '«Più tardi» porta alla pagina iniziale', $esito, $r['location']);
    $r = $admin->get('index.php?p=soci');
    verifica(!str_contains($r['corpo'], 'data-gic="torna-avvio"'), '...e toglie il pulsante', $esito);

    echo "\n4. Passi che si spuntano da soli e collegamento dell'account\n";
    $r = $admin->get('index.php?p=avvio&passo=6');
    verifica(str_contains(testo($r), 'Prima inserisci almeno il tuo socio'), 'senza soci non si può collegare', $esito);
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES (1, 'Mario', 'Rossi', 2000, 1), (2, 'Anna', 'Bianchi', 2010, 1)");
    $db->exec("INSERT INTO magazzinieri (id_magazziniere, id_socio) VALUES (1, 2)");
    $r = $admin->get('index.php?p=avvio&passo=6');
    verifica(str_contains($r['corpo'], '<option value="1">Rossi, Mario</option>') && str_contains($r['corpo'], 'value="collega"'), 'con i soci: si sceglie il proprio nome', $esito);
    $r = $admin->post('index.php?p=avvio&passo=6', ['azione' => 'collega', 'id_socio' => '999']);
    verifica(str_contains(testo($r), 'Socio inesistente.'), 'socio inesistente: rifiutato', $esito);
    $admin->get('index.php?p=avvio&passo=6');
    $r = $admin->post('index.php?p=avvio&passo=6', ['azione' => 'collega', 'id_socio' => '1']);
    verifica($r['stato'] === 302 && (int) $uno("SELECT id_socio FROM utenti WHERE email = 'admin@prova.it'") === 1, 'collegato al socio 1', $esito);
    $r = $admin->get('index.php?p=avvio&passo=6');
    verifica(str_contains(testo($r), 'Fatto: il tuo account è collegato a Rossi, Mario.') && str_contains($r['corpo'], 'data-gic="gia-fatto"'), '...il passo dice «Già fatto»', $esito);
    verifica(array_values(array_intersect([5, 6, 7], spuntati($r))) === [5, 7], 'spuntati anche Soci e Magazzinieri (il corrente non si spunta)', $esito, json_encode(spuntati($r)));
    verifica(!in_array(8, spuntati($r), true), 'Utenze: non spuntato finché c\'è solo l\'admin', $esito);

    echo "\n5. Concludi e riapertura\n";
    $admin->get('index.php?p=avvio&passo=9');
    $r = $admin->post('index.php?p=avvio&passo=9', ['azione' => 'concludi']);
    verifica($r['stato'] === 302 && (int) $uno('SELECT avvio_completato FROM configurazione_gruppo') === 1, '«Concludi» segna l\'avvio come completato', $esito);
    $r = $admin->get('index.php');
    verifica($r['stato'] === 200 && str_contains(testo($r), 'Avvio guidato concluso'), '...si torna alla pagina iniziale con il messaggio', $esito);
    $admin2 = entra($base, 'admin@prova.it', 'Admin-Prova-1');
    $r = $admin2->get('index.php');
    verifica($r['stato'] === 200, 'al prossimo accesso non si propone più', $esito, (string) $r['stato']);
    $r = $admin2->get('index.php?p=configurazione');
    verifica(str_contains($r['corpo'], 'href="index.php?p=avvio" data-gic="apri-avvio"'), 'si riapre da Configurazione', $esito);
    $r = $admin2->get('index.php?p=avvio&passo=2');
    verifica($r['stato'] === 200 && str_contains(testo($r), 'Loghi'), '...e funziona anche a procedura conclusa', $esito);

    echo "\n6. Più tardi rimanda al prossimo accesso\n";
    $db->exec('UPDATE configurazione_gruppo SET avvio_completato = 0');
    $b = entra($base, 'admin@prova.it', 'Admin-Prova-1');
    $r = $b->get('index.php');
    verifica($r['location'] === 'index.php?p=avvio', 'ripristinato a 0: si propone di nuovo', $esito, $r['location']);
    $b->get('index.php?p=avvio&tardi=1');
    verifica($b->get('index.php')['stato'] === 200, 'dopo «Più tardi» non insiste nello stesso accesso', $esito);
    $b->get('index.php?p=esci');
    $b = entra($base, 'admin@prova.it', 'Admin-Prova-1');
    verifica($b->get('index.php')['location'] === 'index.php?p=avvio', '...ma al prossimo accesso sì', $esito);

    echo "\n7. Permessi\n";
    $b->get('index.php?p=utenze');
    $r = $b->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => '2', 'email' => 'anna@prova.it', 'ruolo' => 'utente']);
    $temp = Browser::passwordTemporanea($r['corpo']);
    $anna = entra($base, 'anna@prova.it', $temp);
    $anna->get('index.php?p=cambia-password');
    $anna->post('index.php?p=cambia-password', ['nuova' => 'Anna-Nuova-1', 'conferma' => 'Anna-Nuova-1']);
    $r = $anna->get('index.php');
    verifica($r['stato'] === 200, 'a un utente l\'avvio non si propone', $esito, $r['location']);
    $r = $anna->get('index.php?p=avvio');
    verifica($r['stato'] === 403, '...né si apre', $esito, (string) $r['stato']);
    $r = $anna->get('index.php?p=avvio&vai=soci');
    verifica($r['stato'] === 403, '...neanche per «Apri»', $esito, (string) $r['stato']);
    $r = $b->get('index.php?p=avvio&passo=8');
    verifica(in_array(8, spuntati($b->get('index.php?p=avvio&passo=9')), true), 'con un\'utenza in più si spunta il passo Utenze', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
