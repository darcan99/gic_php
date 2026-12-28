<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Stampa.php
 *  Descrizione ..: Il modello comune di tutte le stampe (R-STA-1…3).
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.39.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */

/**
 * R-STA-1  ogni foglio ha la stessa testata (logo, denominazione, sede,
 *          codice fiscale, RUNTS), il titolo e un piè di pagina con ente,
 *          titolo, data di stampa e numero di pagina.
 * R-STA-2  verticale per i documenti, orizzontale per gli elenchi larghi.
 * R-STA-3  una stampa mostra solo ciò che chi stampa vede già sullo schermo:
 *          i dati si leggono sempre dalle stesse classi delle pagine.
 */
final class Stampa
{
    /** I dati dell'ente per la testata: quelli associativi, o almeno il nome del gruppo. @return array<string,string> */
    public static function ente(): array
    {
        $d = Ricevute::impostazioni();
        return [
            'denominazione'    => (string) (($d['denominazione'] ?? '') ?: (Configurazione::gruppo()['nome_gruppo'] ?? '')),
            'sede'             => (string) ($d['sede'] ?? ''),
            'codice_fiscale'   => (string) ($d['codice_fiscale'] ?? ''),
            'iscrizione_runts' => (string) ($d['iscrizione_runts'] ?? ''),
        ];
    }

    /**
     * Apre la pagina fino al titolo compreso.
     *
     * @param array{sotto?:list<string>,torna?:string,indietro?:string,largo?:bool,classe?:string,foglio?:bool,testata?:bool,
     *              data?:bool,avvisi?:string,main?:string,ente?:array<string,mixed>} $o
     *        sotto = righe sotto il titolo (testo); torna = indirizzo del ritorno; indietro = il suo testo; avvisi = HTML già
     *        protetto accanto ai pulsanti, non si stampa; data = la data di stampa nel piè di pagina; testata = false se la
     *        mette la pagina, una per documento; foglio = false per tesserini e attestati, che hanno un formato loro.
     */
    public static function apri(string $titolo, array $o = []): void
    {
        $gruppo = Configurazione::gruppo();
        $ente = $o['ente'] ?? self::ente();
        $foglio = $o['foglio'] ?? true;
        $largo = $o['largo'] ?? false;
        $blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
        $e = [Viste::class, 'esc'];
        $piede = $titolo . (($o['data'] ?? true) ? ' · stampato il ' . date('d/m/Y') : '');
        $css = ":root{--gic-blu:$blu;}";
        if ($foglio) {
            $css .= '@page{size:A4 ' . ($largo ? 'landscape' : 'portrait') . ';margin:14mm 14mm 17mm;'
                . '@bottom-left{content:"' . self::css((string) ($ente['denominazione'] ?? '')) . '";}'
                . '@bottom-center{content:"' . self::css($piede) . '";}'
                . '@bottom-right{content:"pag. " counter(page) " di " counter(pages);}}';
        }
        echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">',
            '<title>', $e($titolo), ' · ', $e($gruppo['nome_app'] ?? 'Gestionale'), '</title>',
            '<link rel="stylesheet" href="assets/css/stampa.css?v=', $e(GIC_VERSIONE), '">',
            '<style>', $css, '</style>',
            '<script src="assets/js/stampa.js?v=', $e(GIC_VERSIONE), '" defer></script></head>',
            '<body class="', $e(trim(($foglio ? ($largo ? 'largo ' : 'alto ') : '') . ($o['classe'] ?? ''))), "\">\n",
            '<div class="comandi"><button type="button" data-gic="stampa">Stampa o salva in PDF</button>';
        if (($o['torna'] ?? '') !== '') {
            echo ' <a href="', $e($o['torna']), '">', $e($o['indietro'] ?? 'Torna indietro'), '</a>';
        }
        echo $o['avvisi'] ?? '', "</div>\n";
        if ($foglio) {
            echo "<main class=\"foglio\">\n";
            if ($o['testata'] ?? true) {
                echo self::testata($titolo, $o['sotto'] ?? [], $ente);
            }
        } else {
            echo '<main class="', $e($o['main'] ?? 'libero'), "\">\n";
        }
    }

    public static function chiudi(): void
    {
        echo "</main>\n</body>\n</html>\n";
    }

    /** Carta intestata e titolo. @param list<string> $sotto @param array<string,mixed>|null $ente */
    public static function testata(string $titolo, array $sotto = [], ?array $ente = null): string
    {
        $ente ??= self::ente();
        $e = [Viste::class, 'esc'];
        $dati = array_filter([(string) ($ente['sede'] ?? ''), ($ente['codice_fiscale'] ?? '') !== '' ? 'C.F. ' . $ente['codice_fiscale'] : '', (string) ($ente['iscrizione_runts'] ?? '')]);
        $h = '<header class="testata"><img src="' . $e(Configurazione::urlLogo('stampa')) . '" alt="" class="logo">'
            . '<div><strong>' . $e($ente['denominazione'] ?? '') . '</strong>' . ($dati !== [] ? '<span>' . $e(implode(' · ', $dati)) . '</span>' : '') . "</div></header>\n"
            . '<div class="titolo"><h1>' . $e($titolo) . '</h1>';
        foreach (array_filter($sotto) as $riga) {
            $h .= '<p>' . $e($riga) . '</p>';
        }
        return $h . "</div>\n";
    }

    /**
     * Una tabella. Le celle sono testo (gli a capo restano) oppure
     * ['html' => …] già protetto; una riga può avere la chiave «classe».
     *
     * @param array<string,string> $colonne titolo della colonna → classi CSS ('' se nessuna; «num», «centro», «stretta», «cf»)
     * @param list<array<int|string,mixed>> $righe
     * @param array{gic?:string,vuoto?:string,totale?:list<mixed>} $o
     */
    public static function tabella(array $colonne, array $righe, array $o = []): string
    {
        $e = [Viste::class, 'esc'];
        if ($righe === []) {
            return '<p class="vuoto" data-gic="vuoto">' . $e($o['vuoto'] ?? 'Niente da elencare.') . "</p>\n";
        }
        $classi = array_values($colonne);
        $cella = static function (mixed $v, int $i, string $tag = 'td') use ($classi, $e): string {
            $c = $classi[$i] ?? '';
            return "<$tag" . ($c !== '' ? " class=\"$c\"" : '') . '>' . (is_array($v) ? $v['html'] : nl2br($e($v))) . "</$tag>";
        };
        $h = '<table' . (isset($o['gic']) ? ' data-gic="' . $e($o['gic']) . '"' : '') . '><thead><tr>';
        foreach (array_keys($colonne) as $i => $nome) {
            $h .= $cella((string) $nome, $i, 'th');
        }
        $h .= "</tr></thead>\n<tbody>\n";
        foreach ($righe as $r) {
            $classe = $r['classe'] ?? '';
            unset($r['classe']);
            $h .= '<tr' . ($classe !== '' ? " class=\"$classe\"" : '') . '>' . implode('', array_map($cella, array_values($r), array_keys(array_values($r)))) . "</tr>\n";
        }
        // Dentro tbody e non in tfoot: il totale si stampa una volta, in fondo, e non su ogni foglio.
        if (isset($o['totale'])) {
            $h .= '<tr class="totale">' . implode('', array_map($cella, $o['totale'], array_keys($o['totale']))) . "</tr>\n";
        }
        return $h . "</tbody></table>\n";
    }

    /** Coppie nome → valore; salta quelle vuote. Il valore è testo, o ['html' => …]. @param array<string,mixed> $campi */
    public static function campi(array $campi, string $gic = ''): string
    {
        $h = '';
        foreach ($campi as $nome => $v) {
            if ($v !== null && $v !== '') {
                $h .= '<dt>' . Viste::esc($nome) . '</dt><dd>' . (is_array($v) ? $v['html'] : nl2br(Viste::esc($v))) . '</dd>';
            }
        }
        return $h === '' ? '' : '<dl class="campi"' . ($gic !== '' ? ' data-gic="' . Viste::esc($gic) . '"' : '') . '>' . $h . "</dl>\n";
    }

    /** Le firme affiancate: qualifica → nome (vuoto se non si sa). @param array<string,?string> $firme */
    public static function firme(array $firme, bool $data = false): string
    {
        $h = $data ? '<div class="firma data"><span>Luogo e data</span><i></i></div>' : '';
        foreach ($firme as $ruolo => $nome) {
            $h .= '<div class="firma"><span>' . Viste::esc($ruolo) . '</span><i></i><b>' . Viste::esc($nome ?? '') . '</b></div>';
        }
        return '<div class="firme">' . $h . "</div>\n";
    }

    /** Chi ricopre oggi una carica, cercata per nome del ruolo. */
    public static function inCarica(string $ruolo): ?string
    {
        foreach (Organi::inCarica() as $cariche) {
            foreach ($cariche as $c) {
                if (strcasecmp(trim((string) $c['ruolo']), $ruolo) === 0) {
                    return (string) $c['nome_socio'];
                }
            }
        }
        return null;
    }

    /** Il pulsante che apre una stampa in un'altra scheda. @param array<string,mixed> $parametri quelli vuoti si tolgono */
    public static function pulsante(string $pagina, array $parametri = [], string $testo = 'Stampa', string $classi = 'btn btn-outline-secondary btn-sm'): string
    {
        $url = 'index.php?' . http_build_query(['p' => $pagina] + array_filter($parametri, static fn($v): bool => $v !== '' && $v !== 0 && $v !== null));
        return '<a class="' . $classi . '" href="' . Viste::esc($url) . '" target="_blank" data-stampa="' . Viste::esc($pagina . (isset($parametri['cosa']) ? ':' . $parametri['cosa'] : ''))
            . '"><i class="bi bi-printer" aria-hidden="true"></i> ' . Viste::esc($testo) . '</a>';
    }

    /** Un testo dentro content:"…" e dentro <style>: niente virgolette, barre, a capo o tag. */
    private static function css(string $t): string
    {
        return strtr((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $t), ['\\' => '\\5C ', '"' => '\\22 ', '<' => '\\3C ', '>' => '\\3E ']);
    }
}
