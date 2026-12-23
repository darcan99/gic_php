-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/013_tesoriere.sql
--  Descrizione ..: Ruoli degli organi che gestiscono la contabilità
--                  (R-TES-1): chi ha in corso una carica con questo segno
--                  registra movimenti, ricevute e rimborsi senza essere
--                  admin. Di serie lo ha il ruolo «Tesoriere». Si applica
--                  da sé (Schema::aggiorna): il segno è la colonna aggiunta.
--  Versione .....: 0.24.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.24.0 2026-12-23  D.Candela  Prima stesura.
-- ============================================================================

ALTER TABLE organi_ruoli
    ADD COLUMN contabilita TINYINT(1) NOT NULL DEFAULT 0 AFTER unico;

UPDATE organi_ruoli SET contabilita = 1 WHERE nome = 'Tesoriere';
