-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/015_adesioni.sql
--  Descrizione ..: «Partecipo» alle uscite pianificate: orari, ritrovo,
--                  posti e chiusura delle iscrizioni; la nota di chi si
--                  iscrive; gli inviti nel registro delle email.
--  Versione .....: 0.36.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ============================================================================

ALTER TABLE partecipanti
    ADD COLUMN nota VARCHAR(200) NULL AFTER nome_ospite;

ALTER TABLE email_invii
    MODIFY tipo ENUM('convocazione','prova','invito') NOT NULL;

-- Per ultima: dalla sua colonna si capisce che lo script è già passato.
-- invito_rev: numero di revisione dell'evento in calendario (SEQUENCE), così
-- un invito nuovo aggiorna quello vecchio invece di affiancarlo.
ALTER TABLE pianificazione
    ADD COLUMN ora_inizio      TIME         NULL AFTER data_fine,
    ADD COLUMN ora_fine        TIME         NULL AFTER ora_inizio,
    ADD COLUMN ritrovo         VARCHAR(255) NULL AFTER topos,
    ADD COLUMN posti_max       SMALLINT     NULL,
    ADD COLUMN iscrizioni_entro DATE        NULL,
    ADD COLUMN invito_rev      INT          NOT NULL DEFAULT 0,
    ADD CONSTRAINT pianificazione_posti_check CHECK (posti_max > 0);

SELECT 'OK: adesioni installate' AS esito;
