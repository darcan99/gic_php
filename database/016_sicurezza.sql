-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/016_sicurezza.sql
--  Descrizione ..: Scheda di sicurezza dell'uscita: contatto di emergenza del
--                  socio, chi aspetta notizie e dopo quanto dà l'allarme.
--  Versione .....: 0.37.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ============================================================================

ALTER TABLE soci_riservati
    ADD COLUMN emergenza_nome     VARCHAR(120) NULL,
    ADD COLUMN emergenza_telefono VARCHAR(40)  NULL;

-- Per ultima: dalla sua colonna si capisce che lo script è già passato.
ALTER TABLE pianificazione
    ADD COLUMN referente   VARCHAR(255) NULL,
    ADD COLUMN allarme_ore SMALLINT     NULL,
    ADD CONSTRAINT pianificazione_allarme_check CHECK (allarme_ore BETWEEN 1 AND 72);

SELECT 'OK: scheda di sicurezza installata' AS esito;
