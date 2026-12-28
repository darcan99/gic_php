<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/riunione-stampa.php
 *  Descrizione ..: Stampe delle riunioni: l'avviso di convocazione, il
 *                  verbale di una riunione, il libro dei verbali di un anno
 *                  (?libro=A|O<id>&anno=). I soci stampano solo verbali
 *                  chiusi; la bozza è degli admin.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.13.0 2026-12-17  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Modello comune; foglio delle presenze; ordine del giorno e voti nel verbale.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$admin = Permessi::isAdmin();
$cosa = in_array($_GET['cosa'] ?? '', ['convocazione', 'presenze'], true) ? $_GET['cosa'] : 'verbale';
$riunioni = [];
if (is_string($_GET['libro'] ?? null)) {
    $f = Riunioni::filtri($_GET);
    if ($f['libro'] === '' || $f['anno'] === 0) {
        http_response_code(404);
        echo 'Libro o anno non validi.';
        return;
    }
    $cosa = 'verbale';
    $ids = Db::righe('SELECT id_riunione FROM riunioni WHERE libro = ? AND anno = ? AND numero IS NOT NULL ORDER BY numero', [$f['libro'], $f['anno']]);
    foreach ($ids as $x) {
        $riunioni[] = Riunioni::scheda($x['id_riunione']);
    }
    $titolo = 'Libro dei verbali — ' . Riunioni::nomeLibro($f['libro']) . ' — ' . $f['anno'];
    $torna = 'index.php?p=riunioni&libro=' . $f['libro'] . '&anno=' . $f['anno'];
} else {
    $r = Riunioni::scheda(is_string($_GET['id'] ?? null) ? $_GET['id'] : '');
    if ($r === null || ($cosa === 'verbale' && !$r['chiusa'] && (!$admin || $r['stato'] === 'annullata'))) {
        http_response_code(404);
        echo 'Riunione o verbale non trovati.';
        return;
    }
    if ($cosa === 'presenze' && (!$admin || $r['stato'] === 'annullata')) {
        throw new AuthEccezione('Il foglio delle presenze lo stampano gli amministratori.');
    }
    $riunioni = [$r];
    $titolo = ['convocazione' => 'Convocazione', 'presenze' => 'Foglio presenze', 'verbale' => 'Verbale'][$cosa] . ' — ' . Riunioni::titolo($r);
    $torna = 'index.php?p=riunione&id=' . rawurlencode($r['id_riunione']);
}
$giorni = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'];
$quando = static fn(string $dt): string => $giorni[(int) date('w', strtotime($dt))] . ' ' . Viste::data(substr($dt, 0, 10)) . ' alle ore ' . substr($dt, 11, 5);
// «l'assemblea…» e «la riunione del…», con l'articolo giusto davanti.
$nomeRiunione = static fn(array $r): string => $r['tipo'] === 'assemblea' ? 'l\'' . $e(mb_strtolower(Riunioni::titolo($r), 'UTF-8')) : 'la riunione dell\'organo «' . $e($r['nome_organo']) . '»';
$imp = Organi::impostazioni();
Stampa::apri($titolo, ['testata' => false, 'data' => $cosa === 'presenze' || ($cosa === 'verbale' && empty($riunioni[0]['chiusa'])), 'torna' => $torna]);
if ($riunioni === []): ?><p class="vuoto">Nessun verbale chiuso in questo libro per l'anno.</p><?php endif;
foreach ($riunioni as $r):
    $assemblea = $r['tipo'] === 'assemblea'; ?>
<section class="documento" data-gic="<?= $cosa ?>">
<?php if ($cosa === 'convocazione'): ?>
<?= Stampa::testata('Avviso di convocazione', [Riunioni::titolo($r)]) ?>
<p><?= $assemblea ? 'A tutti i soci' : 'Ai componenti dell\'organo «' . $e($r['nome_organo']) . '»' ?></p>
<p class="corpo">È convocata <?= $nomeRiunione($r) ?>, in prima convocazione <b><?= $quando($r['prima_convocazione']) ?></b><?= $r['seconda_convocazione'] ? ' e, occorrendo, in seconda convocazione <b>' . $quando($r['seconda_convocazione']) . '</b>,' : ',' ?>
  presso <b><?= $e($r['luogo']) ?></b><?= $r['collegamento'] ? ' (partecipazione anche a distanza: ' . $e($r['collegamento']) . ')' : '' ?>, per discutere e deliberare sul seguente</p>
<h2>Ordine del giorno</h2>
<ol class="odg"><?php foreach ($r['punti'] as $p): ?><li><?= $e($p['titolo']) ?></li><?php endforeach; ?></ol>
<?php if ($r['note_convocazione']): ?><p class="corpo"><?= nl2br($e($r['note_convocazione'])) ?></p><?php endif; ?>
<?= Stampa::firme(['Il Presidente' => Stampa::inCarica('Presidente')], true) ?>
<?php if ($assemblea && ($max = (int) $imp['deleghe_massime']) > 0): ?>
<div class="taglio"><h3>Delega</h3>
<p class="piccolo">Il socio che non può intervenire può farsi rappresentare da un altro socio con delega scritta; ogni socio può portare al più <?= $max === 1 ? 'una delega' : $max . ' deleghe' ?>.</p>
<p>Io sottoscritto/a <span class="riga"></span> delego il socio <span class="riga"></span> a rappresentarmi all'<?= $e(mb_strtolower(Riunioni::titolo($r), 'UTF-8')) ?> del <?= Viste::data(substr($r['prima_convocazione'], 0, 10)) ?>.</p>
<p>Data <span class="riga" style="width: 30mm"></span> &nbsp; Firma <span class="riga"></span></p></div>
<?php endif; ?>

<?php elseif ($cosa === 'presenze'):
    // A verbale chiuso valgono le presenze registrate; prima, tutti gli aventi diritto di oggi.
    $segnate = array_column($r['presenze'], null, 'id_socio');
    $chi = $r['chiusa'] ? array_map(static fn(array $p): array => ['id_socio' => $p['id_socio'], 'nome' => $p['nome_socio']], $r['presenze']) : Riunioni::aventiDiritto($r);
    $conta = $r['chiusa'] && $r['aventi_diritto'] !== null ? (int) $r['aventi_diritto'] : count($chi);
    $colonne = ['N.' => 'stretta', 'Cognome e nome' => '', 'Firma' => 'scrivi'] + ($assemblea ? ['Per delega, rappresentato da' => 'scrivi'] : []);
    $righe = [];
    foreach ($chi as $n => $s) {
        $p = $segnate[$s['id_socio']] ?? null;
        $righe[] = [...[$n + 1, $s['nome'], ''], ...($assemblea ? [$p !== null && $p['modo'] === 'delega' ? $p['nome_delegato'] : ''] : [])];
    }
    $legale = ['Prima convocazione' => 'prima'] + ($r['seconda_convocazione'] ? ['Seconda convocazione' => 'seconda'] : []); ?>
<?= Stampa::testata('Foglio delle presenze', [Riunioni::titolo($r), $quando($r['prima_convocazione']) . ($r['seconda_convocazione'] ? ' · in seconda convocazione ' . $quando($r['seconda_convocazione']) : ''), (string) $r['luogo']]) ?>
<?= str_replace('<table', '<table class="a-mano"', Stampa::tabella($colonne, $righe, ['gic' => 'foglio-presenze', 'vuoto' => 'Nessun avente diritto.'])) ?>
<?= Stampa::campi(['Aventi diritto' => (string) $conta]
    + array_map(static function (string $c) use ($r, $conta): string { $q = Riunioni::regola($r, $c); return Organi::QUORUM[$q] . ' — ' . (($n = Organi::servono($q, $conta)) === 1 ? 'basta 1' : "servono $n") . ' fra presenti e deleghe'; }, $legale)
    + ['Presenti' => ['html' => '<span class="riga" style="width: 20mm"></span>' . ($assemblea ? ' &nbsp; <b>Deleghe</b> <span class="riga" style="width: 20mm"></span>' : '') . ' &nbsp; <b>Totale</b> <span class="riga" style="width: 20mm"></span>']]) ?>
<?= Stampa::firme(['Il Presidente' => $r['presidente'], 'Il Segretario' => $r['segretario']]) ?>

<?php else: $q = $r['tenuta_in'] ? Riunioni::quorum($r, $r['tenuta_in']) : null;
    $presenti = array_column(array_filter($r['presenze'], static fn($p) => $p['modo'] === 'presente'), 'nome_socio');
    $deleghe = array_map(static fn($p) => $p['nome_socio'] . ' (a ' . $p['nome_delegato'] . ')', array_filter($r['presenze'], static fn($p) => $p['modo'] === 'delega')); ?>
<?= Stampa::testata('Verbale' . ($r['chiusa'] ? ' n. ' . (int) $r['numero'] . '/' . (int) $r['anno'] : ''), [Riunioni::titolo($r), Riunioni::nomeLibro($r['libro']) !== Riunioni::titolo($r) ? 'Libro: ' . Riunioni::nomeLibro($r['libro']) : '']) ?>
<?php if (!$r['chiusa']): ?><p class="bozza">BOZZA, non ancora chiusa</p><?php endif; ?>
<p class="corpo">Il giorno <?= Viste::data(substr($r[$r['tenuta_in'] === 'seconda' ? 'seconda_convocazione' : 'prima_convocazione'], 0, 10)) ?><?= $r['ora_inizio'] ? ', alle ore ' . substr($r['ora_inizio'], 0, 5) : '' ?>, presso <?= $e($r['luogo']) ?>,
  si è tenuta <?= $nomeRiunione($r) ?><?= $r['tenuta_in'] ? ' in ' . $r['tenuta_in'] . ' convocazione' : '' ?>.
  Presiede <?= $r['presidente'] !== null ? $e($r['presidente']) : '<span class="riga"></span>' ?>; verbalizza <?= $r['segretario'] !== null ? $e($r['segretario']) : '<span class="riga"></span>' ?>.</p>
<?php if ($q !== null): ?>
<p class="corpo">Sono presenti <?= $q['presenti'] ?> aventi diritto<?= $q['deleghe'] ? ' e ' . $q['deleghe'] . ($q['deleghe'] === 1 ? ' rappresentato' : ' rappresentati') . ' per delega' : '' ?>, su <?= $q['aventi'] ?>: il numero legale (<?= Organi::QUORUM[$q['regola']] ?>, <?= $q['servono'] ?>) <?= $q['raggiunto'] ? 'è raggiunto e la riunione è validamente costituita' : 'NON è raggiunto' ?>.</p>
<?php endif; ?>
<h2>Ordine del giorno</h2>
<ol class="odg"><?php foreach ($r['punti'] as $p): ?><li><?= $e($p['titolo']) ?></li><?php endforeach; ?></ol>
<?php if ($presenti !== []): ?><h2>Presenti</h2><ul class="nomi"><?php foreach ($presenti as $n): ?><li><?= $e($n) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if ($deleghe !== []): ?><h2>Rappresentati per delega</h2><ul class="nomi"><?php foreach ($deleghe as $n): ?><li><?= $e($n) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php foreach ($r['punti'] as $i => $p): ?>
<h2><?= $i + 1 ?>. <?= $e($p['titolo']) ?></h2>
<?php if (trim((string) $p['verbale']) !== ''): ?><p class="corpo"><?= nl2br($e($p['verbale'])) ?></p><?php endif; ?>
<?php foreach ($p['delibere'] as $d): ?>
<div class="delibera"><p class="esito">Delibera<?= $d['numero'] ? ' n. ' . (int) $d['numero'] . '/' . (int) $d['anno'] : '' ?> — <?= $d['esito'] ?></p>
<p><?= nl2br($e($d['testo'])) ?></p>
<?php if ($d['favorevoli'] !== null || $d['contrari'] !== null): ?><p class="piccolo">Favorevoli <?= (int) $d['favorevoli'] ?> · contrari <?= (int) $d['contrari'] ?> · astenuti <?= (int) $d['astenuti'] ?></p><?php endif; ?></div>
<?php endforeach; endforeach; ?>
<p class="corpo">Esauriti i punti all'ordine del giorno, la riunione si chiude<?= $r['ora_fine'] ? ' alle ore ' . substr($r['ora_fine'], 0, 5) : '' ?>.</p>
<?= Stampa::firme(['Il Segretario' => $r['segretario'], 'Il Presidente' => $r['presidente']]) ?>
<?php endif; ?>
</section>
<?php endforeach;
Stampa::chiudi();
