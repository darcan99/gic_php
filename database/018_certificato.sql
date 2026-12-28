-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/018_certificato.sql
--  Descrizione ..: Certificato medico nella scheda del socio; interruttore per
--                  chi lo richiede a tutti.
--  Versione .....: 0.39.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ============================================================================

ALTER TABLE soci_riservati
    ADD COLUMN certificato_scadenza DATE NULL;

-- Per ultima: dalla sua colonna si capisce che lo script è già passato.
ALTER TABLE configurazione_gruppo
    ADD COLUMN certificato_richiesto TINYINT(1) NOT NULL DEFAULT 0;

SELECT 'OK: certificato medico del socio installato' AS esito;
