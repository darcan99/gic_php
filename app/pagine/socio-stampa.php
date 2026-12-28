<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/socio-stampa.php
 *  Descrizione ..: Scheda del socio da stampare (admin e il socio stesso).
 *  Versione .....: 0.40.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.39.0 2026-12-28  D.Candela  Prima stesura.
 *  0.40.0 2026-12-28  D.Candela  Date precise dei periodi.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
if (!Permessi::isAdmin() && !Soci::eIlMio($id)) {
    throw new AuthEccezione('Puoi stampare solo la tua scheda.');
}
$s = Soci::scheda($id);
if ($s === null) {
    http_response_code(404);
    echo 'Socio non trovato.';
    return;
}
$r = Soci::riservati($id);
$foto = Soci::urlFoto($id);
Stampa::apri('Scheda del socio', ['sotto' => [$s['cognome'] . ' ' . $s['nome']], 'torna' => 'index.php?p=socio&id=' . $id, 'indietro' => 'Torna alla scheda']);
if ($foto !== null) {
    echo '<img src="' . Viste::esc($foto) . '" alt="Foto" class="foto-socio">';
}
echo '<h2>Dati associativi</h2>', Stampa::campi(['Codice socio' => $s['codice_socio'], 'Categoria' => $s['tipologia'], 'Associato dal' => Soci::quando($s['data_associazione'], $s['anno_di_associazione']), 'Stato' => $s['attivo'] ? 'attivo' : 'non attivo',
    'Periodi di attività' => implode(', ', array_map(static fn(array $p): string => Soci::quando($p['data_inizio'], $p['anno_inizio']) . ' – ' . (Soci::quando($p['data_fine'], $p['anno_fine']) ?: 'oggi'), array_reverse(Soci::periodi($id))))]);
echo '<h2>Dati personali</h2>', Stampa::campi(['Nascita' => Soci::nascita($r), 'Codice fiscale' => $r['codice_fiscale'], 'Residenza' => Soci::residenza($r), 'Telefono' => $r['numero_telefono'], 'Email' => $r['email'],
    'In caso di emergenza' => trim($r['emergenza_nome'] . ' ' . $r['emergenza_telefono']), 'Certificato medico' => $r['certificato_scadenza'] !== null ? 'valido fino al ' . Viste::data($r['certificato_scadenza']) : ''], 'personali');
$tessere = Tesseramenti::diSocio($id);
if ($tessere !== []) {
    echo '<h2>Tessere</h2>', Stampa::tabella(['Anno' => 'stretta', 'Ente' => '', 'Tessera' => '', 'Categoria' => '', 'Rinnovata il' => ''],
        array_map(static fn(array $t): array => [$t['anno'], $t['ente'], $t['numero_tessera'], $t['categoria'], Csv::data($t['data_rinnovo'])], $tessere));
}
$cariche = Organi::diSocio($id);
if ($cariche !== []) {
    echo '<h2>Cariche</h2>', Stampa::tabella(['Organo' => '', 'Carica' => '', 'Dal' => 'stretta', 'Al' => 'stretta'],
        array_map(static fn(array $c): array => [$c['organo'], $c['ruolo'], Viste::data($c['dal']), $c['al'] !== null ? Viste::data($c['al']) : 'in carica'], $cariche));
}
$qualifiche = array_values(array_filter(Scuola::qualifiche(), static fn(array $q): bool => (int) $q['id_socio'] === $id));
if ($qualifiche !== []) {
    echo '<h2>Qualifiche</h2>', Stampa::tabella(['Qualifica' => '', 'Ente' => '', 'Conseguita' => 'stretta', 'Scadenza' => 'stretta'],
        array_map(static fn(array $q): array => [$q['titolo'], $q['ente'], Csv::data($q['conseguita']), Csv::data($q['scadenza'])], $qualifiche));
}
echo Stampa::firme(['Il socio' => $s['nome'] . ' ' . $s['cognome']], true);
Stampa::chiudi();
