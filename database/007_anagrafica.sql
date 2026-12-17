-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/007_anagrafica.sql
--  Descrizione ..: Anagrafica completa dei soci (codice socio, nascita,
--                  residenza, codice fiscale, foto) e iscrizioni annuali
--                  agli enti (SSI, CAI, altri). Si applica da sé
--                  (Schema::aggiorna): il segno è l'ultima colonna aggiunta.
--  Versione .....: 0.15.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.15.0 2026-12-17  D.Candela  Prima stesura.
-- ============================================================================

-- Enti a cui i soci si iscrivono ogni anno, con una tessera.
CREATE TABLE IF NOT EXISTS enti (
    id_ente    INT          NOT NULL AUTO_INCREMENT,
    sigla      VARCHAR(20)  NOT NULL,
    nome       VARCHAR(150) NOT NULL,
    posizione  SMALLINT     NOT NULL DEFAULT 0,
    attivo     TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (id_ente),
    UNIQUE KEY enti_sigla_uq (sigla)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO enti (id_ente, sigla, nome, posizione) VALUES
    (1, 'SSI', 'Società Speleologica Italiana', 1),
    (2, 'CAI', 'Club Alpino Italiano', 2);

-- Un'iscrizione per socio, ente e anno. Senza movimenti di denaro: è il
-- registro da cui nasce la lista dei rinnovi.
CREATE TABLE IF NOT EXISTS iscrizioni_enti (
    id_iscrizione   CHAR(36)     NOT NULL,
    id_socio        INT          NOT NULL,
    id_ente         INT          NOT NULL,
    anno            SMALLINT     NOT NULL,
    numero_tessera  VARCHAR(50)  NULL,
    categoria       VARCHAR(50)  NULL,
    data_rinnovo    DATE         NULL,
    note            VARCHAR(255) NULL,
    PRIMARY KEY (id_iscrizione),
    UNIQUE KEY iscrizioni_enti_uq (id_socio, id_ente, anno),
    KEY iscrizioni_enti_anno_idx (id_ente, anno),
    CONSTRAINT iscrizioni_enti_socio_fk FOREIGN KEY (id_socio) REFERENCES soci (id_socio) ON DELETE CASCADE,
    CONSTRAINT iscrizioni_enti_ente_fk FOREIGN KEY (id_ente) REFERENCES enti (id_ente),
    CONSTRAINT iscrizioni_enti_anno_check CHECK (anno >= 1950 AND anno <= 2999)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Codice socio: libero (numero di tessera del gruppo), unico se c'è.
ALTER TABLE soci
    ADD COLUMN codice_socio VARCHAR(20) NULL AFTER id_socio,
    ADD UNIQUE KEY soci_codice_uq (codice_socio);

-- Dati personali: come email e data di nascita, li vedono solo il socio e
-- gli admin. Codice fiscale di 16 caratteri, o di 11 cifre se provvisorio.
-- cf_forzato = un admin ha accettato un codice fiscale che non
-- torna con cognome, nome, data di nascita o sesso, o un codice provvisorio.
-- foto_file: il nome del file in dati/foto.
ALTER TABLE soci_riservati
    ADD COLUMN sesso              ENUM('M','F') NULL AFTER data_di_nascita,
    ADD COLUMN luogo_nascita      VARCHAR(100) NULL AFTER sesso,
    ADD COLUMN provincia_nascita  CHAR(2)      NULL AFTER luogo_nascita,
    ADD COLUMN codice_fiscale     VARCHAR(16)  NULL AFTER provincia_nascita,
    ADD COLUMN cf_forzato         TINYINT(1)   NOT NULL DEFAULT 0 AFTER codice_fiscale,
    ADD COLUMN indirizzo          VARCHAR(200) NULL AFTER cf_forzato,
    ADD COLUMN cap                VARCHAR(10)  NULL AFTER indirizzo,
    ADD COLUMN comune             VARCHAR(100) NULL AFTER cap,
    ADD COLUMN provincia          CHAR(2)      NULL AFTER comune,
    ADD COLUMN foto_file          VARCHAR(80)  NULL AFTER provincia,
    ADD UNIQUE KEY soci_riservati_cf_uq (codice_fiscale),
    ADD CONSTRAINT soci_riservati_cf_check CHECK (codice_fiscale IS NULL OR CHAR_LENGTH(codice_fiscale) IN (11, 16));

SELECT 'OK: anagrafica installata' AS esito;
