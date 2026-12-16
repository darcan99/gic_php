<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/Browser.php
 *  Descrizione ..: Un browser minimo per le prove: tiene i cookie, non segue
 *                  i reindirizzamenti (le prove li vogliono vedere) e mette
 *                  da sé nei POST l'ultimo gettone anti-CSRF ricevuto, come
 *                  farebbe un modulo vero.
 *
 *                  Usa gli stream di PHP e non cURL, che non è detto ci sia.
 *  Versione .....: 0.2.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

final class Browser
{
    /** @var array<string,string> */
    private array $cookie = [];
    private string $gettone = '';

    public function __construct(private string $base)
    {
    }

    /** @return array{stato:int,location:string,intestazioni:string,corpo:string} */
    public function get(string $percorso): array
    {
        return $this->richiesta('GET', $percorso, null);
    }

    /**
     * @param array<string,string> $dati
     * @param bool $conGettone false per provare una POST senza il gettone della pagina
     * @return array{stato:int,location:string,intestazioni:string,corpo:string}
     */
    public function post(string $percorso, array $dati, bool $conGettone = true): array
    {
        if ($conGettone && !isset($dati['_token'])) {
            $dati['_token'] = $this->gettone;
        }
        return $this->richiesta('POST', $percorso, http_build_query($dati));
    }

    /** La password temporanea mostrata nella pagina delle utenze. */
    public static function passwordTemporanea(string $corpo): string
    {
        return preg_match('/class="gic-password-temporanea[^"]*">([^<]+)</', $corpo, $m) ? trim($m[1]) : '';
    }

    /** @return array{stato:int,location:string,intestazioni:string,corpo:string} */
    private function richiesta(string $metodo, string $percorso, ?string $corpo): array
    {
        $intestazioni = [];
        if ($this->cookie !== []) {
            $coppie = [];
            foreach ($this->cookie as $n => $v) {
                $coppie[] = "$n=$v";
            }
            $intestazioni[] = 'Cookie: ' . implode('; ', $coppie);
        }
        if ($corpo !== null) {
            $intestazioni[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $contesto = stream_context_create(['http' => [
            'method'          => $metodo,
            'header'          => implode("\r\n", $intestazioni),
            'content'         => $corpo ?? '',
            'follow_location' => 0,
            'ignore_errors'   => true,
            'timeout'         => 30,
        ]]);
        $risposta = (string) file_get_contents($this->base . $percorso, false, $contesto);
        $righe = $http_response_header ?? [];

        $stato = 0;
        $location = '';
        foreach ($righe as $riga) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $riga, $m)) {
                $stato = (int) $m[1];
            } elseif (stripos($riga, 'Location:') === 0) {
                $location = trim(substr($riga, 9));
            } elseif (stripos($riga, 'Set-Cookie:') === 0) {
                $coppia = explode(';', trim(substr($riga, 11)))[0];
                [$n, $v] = array_pad(explode('=', $coppia, 2), 2, '');
                if ($v === '' || $v === 'deleted') {
                    unset($this->cookie[$n]);
                } else {
                    $this->cookie[$n] = $v;
                }
            }
        }
        if (preg_match('/name="_token" value="([0-9a-f]+)"/', $risposta, $m)) {
            $this->gettone = $m[1];
        }
        return ['stato' => $stato, 'location' => $location, 'intestazioni' => implode("\n", $righe), 'corpo' => $risposta];
    }
}
