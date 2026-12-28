-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/017_promemoria.sql
--  Descrizione ..: Promemoria automatici via email: quote, tessere, scadenze
--                  e riunioni. Nascono spenti.
--  Versione .....: 0.38.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ============================================================================

-- chiave: di che cosa parla il promemoria, per non mandarlo due volte.
ALTER TABLE email_invii
    MODIFY tipo ENUM('convocazione','prova','invito','promemoria') NOT NULL,
    ADD COLUMN chiave VARCHAR(100) NULL,
    ADD KEY email_invii_chiave_idx (chiave);

-- pro_cartella: dove sono stati accesi. Una copia ripristinata altrove non
-- deve scrivere ai soci da sola.
-- pro_ultimo per ultima: da lì si capisce che lo script è già passato.
ALTER TABLE email_impostazioni
    ADD COLUMN pro_quota    TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN pro_tessera  TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN pro_scadenze TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN pro_riunioni TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN pro_giorno   TINYINT      NOT NULL DEFAULT 1,
    ADD COLUMN pro_mese     TINYINT      NOT NULL DEFAULT 2,
    ADD COLUMN pro_cartella VARCHAR(500) NULL,
    ADD COLUMN pro_esito    VARCHAR(500) NULL,
    ADD COLUMN pro_ultimo   DATE         NULL;

SELECT 'OK: promemoria installati' AS esito;
