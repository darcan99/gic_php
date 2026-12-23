-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/012_relazioni.sql
--  Descrizione ..: Chi può modificare attività, progetti e uscite (R-REL-1):
--                  1 = solo chi le ha compilate e gli admin; 0 = tutti gli
--                  utenti, come fino alla 0.22. Si applica da sé
--                  (Schema::aggiorna): il segno è la colonna aggiunta.
--  Versione .....: 0.23.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.23.0 2026-12-23  D.Candela  Prima stesura.
-- ============================================================================

ALTER TABLE configurazione_gruppo
    ADD COLUMN relazioni_solo_proprie TINYINT(1) NOT NULL DEFAULT 1 AFTER contatti_soci_utenti;
