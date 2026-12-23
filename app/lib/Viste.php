<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Viste.php
 *  Descrizione ..: Pezzi di pagina usati da più schede: scelta dei
 *                  partecipanti, campo organizzatore, campi comuni di
 *                  attività e uscite, sezione «Materiale» di attività e
 *                  progetti, navigazione precedente/successiva.
 *
 *                  Niente JavaScript necessario: i partecipanti sono
 *                  caselle di spunta per i soci e un campo «uno per riga»
 *                  per gli ospiti, al posto del menu con ricerca
 *                  dell'originale.
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.26.0 2026-12-23  D.Candela  Materiale: «Consegna materiale» con più articoli; il trasferimento unico è già aperto.
 *  0.27.0 2026-12-23  D.Candela  Un pulsante «Riconsegna di …» per socio, accanto a «Consegna materiale».
 *  0.28.0 2026-12-23  D.Candela  Materiale previsto nella sezione Materiale.
 * ============================================================================
 */

final class Viste
{
    public static function esc(mixed $v): string
    {
        return Testo::esc($v === null ? null : (string) $v);
    }

    /** gg/mm/aaaa, o «—». */
    public static function data(?string $d): string
    {
        return $d === null || $d === '' ? '—' : Csv::data($d);
    }

    /** Testo accorciato con i puntini e il testo intero nel title. */
    public static function tronca(?string $s, int $max = 50): string
    {
        if ($s === null || $s === '') {
            return '—';
        }
        return mb_strlen($s) > $max
            ? '<span title="' . self::esc($s) . '">' . self::esc(mb_substr($s, 0, $max)) . '…</span>'
            : self::esc($s);
    }

    /** I primi tre nomi e «+N». */
    public static function abbrevia(?string $nomi, int $max = 3): string
    {
        $elenco = $nomi === null || $nomi === '' ? [] : explode('; ', $nomi);
        if ($elenco === []) {
            return '—';
        }
        $testo = count($elenco) <= $max ? implode('; ', $elenco) : implode('; ', array_slice($elenco, 0, $max)) . ' +' . (count($elenco) - $max);
        return '<span title="' . self::esc(implode('; ', $elenco)) . '">' . self::esc($testo) . '</span>';
    }

    /**
     * Scelta dei partecipanti: caselle per i soci, campo per gli ospiti.
     *
     * @param array{soci:list<int>,ospiti:list<string>} $scelti
     */
    public static function partecipanti(array $scelti): string
    {
        $soci = Partecipanti::sociDaProporre($scelti['soci']);
        $html = '<fieldset class="mb-3"><legend class="form-label fs-6 mb-1">Partecipanti</legend>'
            . '<div class="gic-scelta-soci border rounded p-2 mb-2" role="group" aria-label="Soci partecipanti">';
        if ($soci === []) {
            $html .= '<p class="small text-secondary mb-0">Nessun socio attivo.</p>';
        }
        foreach ($soci as $s) {
            $id = 'part-' . $s['id_socio'];
            $html .= '<div class="form-check"><input class="form-check-input" type="checkbox" name="partecipanti[]" value="' . $s['id_socio'] . '" id="' . $id . '"'
                . (in_array($s['id_socio'], $scelti['soci'], true) ? ' checked' : '') . '>'
                . '<label class="form-check-label" for="' . $id . '">' . self::esc($s['label_socio'])
                . ($s['attivo'] ? '' : ' <span class="badge text-bg-secondary">non attivo</span>') . '</label></div>';
        }
        $noti = Partecipanti::ospitiNoti();
        $html .= '</div><label class="form-label small" for="ospiti">Ospiti esterni (uno per riga)</label>'
            . '<textarea class="form-control" id="ospiti" name="ospiti" rows="2" placeholder="Nome Cognome">' . self::esc(implode("\n", $scelti['ospiti'])) . '</textarea>'
            . '<div class="form-text">Un nome uguale a quello di un socio diventa quel socio.'
            . ($noti !== [] ? ' Ospiti già incontrati: ' . self::esc(implode(', ', $noti)) . '.' : '') . '</div></fieldset>';
        return $html;
    }

    /** I partecipanti letti dal database nel formato del modulo. @return array{soci:list<int>,ospiti:list<string>} */
    public static function partecipantiDa(string $tipo, string $id): array
    {
        $soci = [];
        $ospiti = [];
        foreach (Partecipanti::leggi($tipo, $id) as $p) {
            if ($p['ospite']) {
                $ospiti[] = $p['nome'];
            } else {
                $soci[] = (int) $p['id_socio'];
            }
        }
        return ['soci' => $soci, 'ospiti' => $ospiti];
    }

    /** Elenco dei partecipanti per una scheda, con gli ospiti segnati. */
    public static function elencoPartecipanti(string $tipo, string $id): string
    {
        $p = Partecipanti::leggi($tipo, $id);
        if ($p === []) {
            return '—';
        }
        return implode('; ', array_map(static fn(array $x): string => $x['ospite']
            ? '<span class="gic-ospite" title="Ospite esterno (non socio)">' . self::esc($x['nome']) . '</span>'
            : self::esc($x['nome']), $p));
    }

    /** Campo di testo con i soci attivi proposti (organizzatore, referente). */
    public static function persona(string $nome, string $etichetta, ?string $valore): string
    {
        static $elenco = null;
        $html = '';
        if ($elenco === null) {
            $elenco = array_column(Db::righe('SELECT label_socio FROM soci WHERE attivo = 1 ORDER BY label_socio'), 'label_socio');
            $html .= '<datalist id="gic-soci-attivi">' . implode('', array_map(static fn($l): string => '<option value="' . self::esc($l) . '">', $elenco)) . '</datalist>';
        }
        return $html . '<label class="form-label" for="' . $nome . '">' . $etichetta . '</label>'
            . '<input class="form-control" id="' . $nome . '" name="' . $nome . '" list="gic-soci-attivi" maxlength="255" autocomplete="off"'
            . ' placeholder="Scegli un socio o scrivi un nome" value="' . self::esc($valore) . '">';
    }

    /**
     * I campi comuni di attività e uscite: data, tipo (con i tipi proposti
     * ma testo libero, come nell'originale), luogo, descrizione,
     * organizzatore, link ad allegati, note. $s è il suffisso delle colonne
     * («attivita» o «uscita»).
     *
     * @param array<string,?string> $v
     * @param list<string> $tipi
     */
    public static function campiScheda(string $s, array $v, array $tipi, string $compilatore): string
    {
        $c = static fn(string $k): string => self::esc($v[$k] ?? '');
        return '<div class="row g-3">'
            . '<div class="col-sm-4"><label class="form-label" for="data_' . $s . '">Data</label><input class="form-control" type="date" id="data_' . $s . '" name="data_' . $s . '" required value="' . $c('data_' . $s) . '"></div>'
            . '<div class="col-sm-8"><label class="form-label" for="tipo_' . $s . '">Tipo</label><input class="form-control" id="tipo_' . $s . '" name="tipo_' . $s . '" list="tipi-' . $s . '" maxlength="100" autocomplete="off" value="' . $c('tipo_' . $s) . '">'
            . '<datalist id="tipi-' . $s . '">' . implode('', array_map(static fn(string $t): string => '<option value="' . self::esc($t) . '">', $tipi)) . '</datalist></div>'
            . '<div class="col-12"><label class="form-label" for="topos_' . $s . '">Luogo</label><input class="form-control" id="topos_' . $s . '" name="topos_' . $s . '" maxlength="255" value="' . $c('topos_' . $s) . '">'
            . '<div class="form-text">Nome della grotta, palestra o zona; dopo un trattino il Comune o la montagna.</div></div>'
            . '<div class="col-12"><label class="form-label" for="descrizione_' . $s . '">Descrizione</label><textarea class="form-control" id="descrizione_' . $s . '" name="descrizione_' . $s . '" rows="3">' . $c('descrizione_' . $s) . '</textarea></div>'
            . '<div class="col-sm-6">' . self::compilatore($compilatore) . '</div>'
            . '<div class="col-sm-6">' . self::persona('organizzatore', 'Organizzatore', $v['organizzatore'] ?? '') . '</div>'
            . '</div>';
    }

    /** Link ad allegati e note, in fondo ai moduli di attività e uscite. @param array<string,?string> $v */
    public static function campiFinali(array $v): string
    {
        return '<div class="mb-3"><label class="form-label" for="link_allegati">Link ad allegati</label>'
            . '<input class="form-control" id="link_allegati" name="link_allegati" maxlength="2000" placeholder="https://… (cartella condivisa, album di foto)" value="' . self::esc($v['link_allegati'] ?? '') . '">'
            . '<div class="form-text">Se manca, si aggiunge https:// davanti.</div></div>'
            . '<div class="mb-3"><label class="form-label" for="note">Note</label><textarea class="form-control" id="note" name="note" rows="2">' . self::esc($v['note'] ?? '') . '</textarea></div>';
    }

    /** Il compilatore, in sola lettura (R-COMP-1). */
    public static function compilatore(?string $label): string
    {
        return '<label class="form-label">Socio compilatore</label><div class="form-control bg-body-secondary"><i class="bi bi-lock me-1" aria-hidden="true"></i>'
            . self::esc($label ?? 'Nessun socio associato al tuo utente') . '</div>';
    }

    /** Pulsanti «Precedente» e «Successiva». @param array{0:?array,1:?array} $vicine */
    public static function frecce(array $vicine, string $url, string $chiaveId, string $chiaveData): string
    {
        $link = static function (?array $v, string $testo, bool $prima) use ($url, $chiaveId, $chiaveData): string {
            if ($v === null) {
                return '<span class="btn btn-sm btn-outline-secondary disabled" aria-disabled="true">' . $testo . '</span>';
            }
            $data = ' <span class="small">· ' . self::data($v[$chiaveData]) . '</span>';
            return '<a class="btn btn-sm btn-outline-secondary" href="' . self::esc($url . rawurlencode($v[$chiaveId])) . '">'
                . ($prima ? '<i class="bi bi-chevron-left" aria-hidden="true"></i> ' . $testo . $data : $testo . $data . ' <i class="bi bi-chevron-right" aria-hidden="true"></i>') . '</a>';
        };
        return '<div class="d-flex gap-2">' . $link($vicine[0], 'Precedente', true) . $link($vicine[1], 'Successiva', false) . '</div>';
    }

    /** I messaggi in attesa: tutti, o quelli di una sezione (vedi Auth::messaggi). */
    public static function messaggi(?string $dove = null): string
    {
        $html = '';
        foreach (Auth::messaggi($dove) as $m) {
            $classe = ['successo' => 'success', 'avviso' => 'warning', 'errore' => 'danger'][$m['tipo']] ?? 'info';
            $html .= '<div class="alert alert-' . $classe . '" role="alert">' . self::esc($m['testo']) . '</div>';
        }
        return $html;
    }

    /** Il link ad allegati, se c'è. */
    public static function allegati(?string $link): string
    {
        return $link === null || $link === '' ? '—'
            : '<a href="' . self::esc($link) . '" target="_blank" rel="noopener noreferrer">Apri allegati <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>';
    }

    /**
     * Sezione «Materiale» di un'attività o di un progetto: riepilogo per
     * articolo e trasferimenti con le loro righe.
     */
    public static function materiale(string $tipo, string $idDest): string
    {
        $puo = Permessi::ha('movimentazione');
        $base = 'index.php?p=trasferimento&amp;tipo=' . $tipo;
        $righe = Movimentazione::righe($tipo, $idDest);
        $html = '<section id="materiale" class="mt-4"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">'
            . '<h2 class="h5 mb-0">Materiale <span class="badge text-bg-light border">' . count($righe) . ' movimenti</span></h2><div class="d-flex flex-wrap gap-2">';
        if ($righe !== []) {
            $html .= '<a class="btn btn-sm btn-outline-secondary" href="index.php?p=materiale-csv&amp;tipo=' . $tipo . '&amp;id=' . self::esc(rawurlencode($idDest)) . '"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Esporta CSV</a>';
        }
        $trasferimenti = Movimentazione::trasferimenti($tipo, $idDest);
        if ($puo) {
            // Un pulsante per ogni socio che ha ancora materiale: la riconsegna sta accanto alla consegna.
            foreach (array_column($trasferimenti, null, 'id_socio') as $t) {
                $n = $t['id_socio'] === null ? 0 : array_sum(Movimentazione::inGiroSocio($tipo, $idDest, (int) $t['id_socio']));
                if ($n > 0) {
                    $html .= '<a class="btn btn-sm btn-success" data-riconsegna="' . (int) $t['id_socio'] . '" href="index.php?p=riconsegna&amp;tipo=' . $tipo . '&amp;trasf=' . self::esc(rawurlencode($t['id'])) . '"><i class="bi bi-box-arrow-in-left" aria-hidden="true"></i> Riconsegna di ' . self::esc($t['socio']) . ' (' . $n . ')</a>';
                }
            }
            $html .= '<a class="btn btn-sm btn-primary" href="' . $base . '&amp;dest=' . self::esc(rawurlencode($idDest)) . '"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Consegna materiale</a>';
        }
        $html .= '</div></div>' . self::messaggi('materiale');
        $previsto = Movimentazione::previsto($tipo, $idDest);
        if ($previsto !== []) {
            $html .= '<div class="alert alert-info d-flex flex-wrap justify-content-between align-items-start gap-2" data-gic="previsto"><div><strong>Da portare, secondo la pianificazione:</strong> '
                . self::esc(implode('; ', array_map(static fn(array $p): string => $p['quantita'] . ' × ' . ($p['label_articolo'] ?: $p['codice_articolo']), $previsto))) . '.'
                . ($puo ? ' «Consegna materiale» si apre con l\'elenco già compilato.' : '') . '</div>'
                . ($puo ? '<form method="post" action="' . $base . '&amp;dest=' . self::esc(rawurlencode($idDest)) . '">' . Auth::campoToken()
                    . '<button class="btn btn-sm btn-outline-secondary" type="submit" name="azione" value="scarta-previsto">Non serve più</button></form>' : '') . '</div>';
        }

        $riepilogo = Movimentazione::riepilogo($tipo, $idDest);
        $chi = $tipo === 'attivita' ? 'questa attività' : 'questo progetto';
        if ($riepilogo === []) {
            $html .= '<p class="text-secondary">Nessun materiale registrato per ' . $chi . '.'
                . ($puo ? ' Usa «Consegna materiale» per iniziare.' : '') . '</p></section>';
            return $html;
        }
        $html .= '<div class="table-responsive"><table class="table table-sm align-middle"><caption class="caption-top">Materiale per ' . $chi . '</caption>'
            . '<thead><tr><th>Articolo</th><th class="text-center">Consegnati</th><th class="text-center">Riconsegnati</th><th class="text-center">Ancora in giro</th></tr></thead><tbody>';
        foreach ($riepilogo as $r) {
            $g = (int) $r['in_giro'];
            $html .= '<tr data-riepilogo="' . self::esc($r['codice_articolo']) . '"><td><a href="index.php?p=articolo&amp;codice=' . self::esc(rawurlencode($r['codice_articolo'])) . '">'
                . self::esc($r['label_articolo'] ?? $r['codice_articolo']) . '</a> <span class="small text-secondary font-monospace">' . self::esc($r['codice_articolo']) . '</span></td>'
                . '<td class="text-center">' . ((int) $r['consegnati'] ?: '—') . '</td><td class="text-center">' . ((int) $r['riconsegnati'] ?: '—') . '</td><td class="text-center">'
                . ($g < 0 ? '<span class="badge text-bg-danger" title="Sono state registrate più riconsegne dei pezzi consegnati">Riconsegne in eccesso (' . -$g . ')</span>'
                          : ($g > 0 ? '<span class="badge text-bg-warning">' . $g . '</span>' : '—')) . '</td></tr>';
        }
        $html .= '</tbody></table></div>';

        foreach ($trasferimenti as $t) {
            $url = $base . '&amp;id=' . self::esc(rawurlencode($t['id']));
            $html .= '<details class="card mb-2" data-trasferimento="' . self::esc($t['id']) . '"' . (count($trasferimenti) === 1 ? ' open' : '') . '><summary class="card-header d-flex flex-wrap justify-content-between gap-2">'
                . '<span><strong>' . self::esc($t['socio'] ?? '—') . '</strong> <span class="small text-secondary">· magazziniere: ' . self::esc($t['magazziniere'] ?? '—') . '</span></span>'
                . '<span class="small text-secondary">' . count($t['righe']) . (count($t['righe']) === 1 ? ' movimento' : ' movimenti')
                . ' · consegnati ' . $t['consegnati'] . ' · riconsegnati ' . $t['riconsegnati'] . '</span></summary><div class="card-body">';
            if ($puo) {
                $html .= '<div class="d-flex flex-wrap gap-2 mb-2"><a class="btn btn-sm btn-outline-primary" href="' . $base . '&amp;trasf=' . self::esc(rawurlencode($t['id'])) . '">+ Altri articoli</a>';
                $html .= '<a class="btn btn-sm btn-outline-secondary ms-auto" href="' . $url . '">Modifica o elimina il trasferimento</a></div>';
            }
            if ($t['righe'] === []) {
                $html .= '<p class="small text-secondary mb-0">Nessun movimento in questo trasferimento.</p>';
            } else {
                $html .= '<table class="table table-sm mb-0"><thead><tr><th>Data</th><th>Tipo</th><th>Articolo</th><th class="text-end">Pezzi</th>' . ($puo ? '<th></th>' : '') . '</tr></thead><tbody>';
                foreach ($t['righe'] as $r) {
                    $n = (int) $r['numero_per_in_giro'];
                    $html .= '<tr data-riga="' . self::esc($r['id']) . '"><td>' . self::data($r['data']) . '</td><td><span class="badge '
                        . ($r['ingresso_uscita'] === 'Consegna' ? 'text-bg-primary' : 'text-bg-warning') . '">' . self::esc($r['ingresso_uscita']) . '</span></td>'
                        . '<td>' . self::esc($r['label_articolo'] ?? $r['codice_articolo']) . '</td><td class="text-end">' . ($n > 0 ? '+' : '') . $n . '</td>'
                        . ($puo ? '<td class="text-end"><a class="btn btn-sm btn-link" href="index.php?p=riga-materiale&amp;tipo=' . $tipo . '&amp;id=' . self::esc(rawurlencode($r['id'])) . '">Modifica</a></td>' : '')
                        . '</tr>';
                }
                $html .= '</tbody></table>';
            }
            $html .= '</div></details>';
        }
        return $html . '</section>';
    }

    /** Dove tornare dopo un'operazione sul materiale. */
    public static function urlDestinazione(string $tipo, string $idDest): string
    {
        return ($tipo === 'attivita' ? 'index.php?p=attivita-scheda&id=' : 'index.php?p=progetto&scheda=materiale&id=') . rawurlencode($idDest) . '#materiale';
    }
}
