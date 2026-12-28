<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/delibere-stampa.php
 *  Descrizione ..: Registro delle delibere da stampare, con i filtri della pagina.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.39.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$f = Riunioni::filtri($_GET);
// Sullo schermo le più recenti prima; in un registro, in ordine di libro e numero.
$delibere = Riunioni::delibere($f);
usort($delibere, static fn(array $a, array $b): int => [$a['libro'], (int) $a['anno'], (int) $a['numero']] <=> [$b['libro'], (int) $b['anno'], (int) $b['numero']]);
$e = [Viste::class, 'esc'];
Stampa::apri('Registro delle delibere', ['sotto' => [($f['libro'] !== '' ? Riunioni::nomeLibro($f['libro']) : 'Assemblee e organi') . ($f['anno'] > 0 ? ' · anno ' . $f['anno'] : ''), count($delibere) . ' delibere'],
    'torna' => 'index.php?' . http_build_query(['p' => 'delibere', 'libro' => $f['libro'], 'anno' => $f['anno']]), 'indietro' => 'Torna alle delibere']);
if ($delibere === []): ?><p class="vuoto">Nessuna delibera nei verbali chiusi.</p><?php endif;
$libro = null;
foreach ($delibere as $d):
    if ($d['libro'] !== $libro): $libro = $d['libro']; ?><h2><?= $e($libro === 'A' ? 'Assemblee dei soci' : $d['nome_organo']) ?></h2><?php endif; ?>
<div class="delibera" data-gic="delibera"><p class="esito">N. <?= (int) $d['numero'] ?>/<?= (int) $d['anno'] ?> del <?= Viste::data(substr($d['prima_convocazione'], 0, 10)) ?> — <?= $e($d['esito']) ?></p>
<p class="piccolo"><?= $e($d['punto']) ?> · verbale n. <?= (int) $d['numero_verbale'] ?>/<?= (int) $d['anno'] ?></p>
<p><?= nl2br($e($d['testo'])) ?></p>
<?php if ($d['favorevoli'] !== null || $d['contrari'] !== null): ?><p class="piccolo">Favorevoli <?= (int) $d['favorevoli'] ?> · contrari <?= (int) $d['contrari'] ?> · astenuti <?= (int) $d['astenuti'] ?></p><?php endif; ?></div>
<?php endforeach;
echo Stampa::firme(['Il Segretario' => Stampa::inCarica('Segretario'), 'Il Presidente' => Stampa::inCarica('Presidente')]);
Stampa::chiudi();
