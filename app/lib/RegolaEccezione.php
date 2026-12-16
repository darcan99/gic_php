<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/RegolaEccezione.php
 *  Descrizione ..: Dato rifiutato da una regola (per esempio una password
 *                  troppo corta o un socio già collegato). Il messaggio è
 *                  scritto per chi usa l'applicativo e si mostra così com'è.
 *
 *                  È distinta da AuthEccezione perché le due si rendono in
 *                  modo diverso: una regola violata si corregge e si
 *                  riprova, un permesso negato no.
 *  Versione .....: 0.2.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

final class RegolaEccezione extends RuntimeException
{
}
