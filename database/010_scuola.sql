-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/010_scuola.sql
--  Descrizione ..: Scuola di speleologia: registro delle qualifiche degli
--                  istruttori, corsi con direttore e istruttori, allievi
--                  esterni (gli allievi soci restano nella tabella soci),
--                  iscrizioni con requisiti ed esito, lezioni e uscite con
--                  le presenze, pagamenti legati alle ricevute.
--                  L'archivio impara a collegare documenti a corsi e allievi.
--  Versione .....: 0.20.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.20.0 2026-12-17  D.Candela  Prima stesura.
-- ============================================================================

CREATE TABLE IF NOT EXISTS scuola_qualifiche (
    id_qualifica  CHAR(36)     NOT NULL,
    id_socio      INT          NOT NULL,
    id_ente       INT          NULL,
    titolo        VARCHAR(100) NOT NULL,
    conseguita    DATE         NULL,
    scadenza      DATE         NULL,
    note          VARCHAR(255) NULL,
    PRIMARY KEY (id_qualifica),
    KEY scuola_qualifiche_socio_idx (id_socio),
    CONSTRAINT scuola_qualifiche_socio_fk FOREIGN KEY (id_socio) REFERENCES soci (id_socio),
    CONSTRAINT scuola_qualifiche_ente_fk FOREIGN KEY (id_ente) REFERENCES enti (id_ente),
    CONSTRAINT scuola_qualifiche_date_check CHECK (scadenza IS NULL OR conseguita IS NULL OR scadenza >= conseguita)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS corsi (
    id_corso          CHAR(36)      NOT NULL,
    titolo            VARCHAR(150)  NOT NULL,
    livello           VARCHAR(80)   NULL,
    id_ente           INT           NULL,
    anno              SMALLINT      NOT NULL,
    data_inizio       DATE          NOT NULL,
    data_fine         DATE          NULL,
    luogo             VARCHAR(255)  NULL,
    id_direttore      INT           NULL,
    quota             DECIMAL(10,2) NULL,
    posti             SMALLINT      NULL,
    presenze_minime   TINYINT       NOT NULL DEFAULT 75,
    stato             ENUM('preparazione','iscrizioni','in-corso','concluso','annullato') NOT NULL DEFAULT 'preparazione',
    descrizione       TEXT          NULL,
    PRIMARY KEY (id_corso),
    KEY corsi_anno_idx (anno, data_inizio),
    CONSTRAINT corsi_ente_fk FOREIGN KEY (id_ente) REFERENCES enti (id_ente),
    CONSTRAINT corsi_direttore_fk FOREIGN KEY (id_direttore) REFERENCES soci (id_socio),
    CONSTRAINT corsi_date_check CHECK (data_fine IS NULL OR data_fine >= data_inizio),
    CONSTRAINT corsi_anno_check CHECK (anno BETWEEN 1950 AND 2100),
    CONSTRAINT corsi_quota_check CHECK (quota IS NULL OR quota >= 0),
    CONSTRAINT corsi_posti_check CHECK (posti IS NULL OR posti > 0),
    CONSTRAINT corsi_presenze_check CHECK (presenze_minime BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS corsi_istruttori (
    id_corso  CHAR(36)  NOT NULL,
    id_socio  INT       NOT NULL,
    ruolo     ENUM('vicedirettore','istruttore','aiuto') NOT NULL DEFAULT 'istruttore',
    PRIMARY KEY (id_corso, id_socio),
    KEY corsi_istruttori_socio_idx (id_socio),
    CONSTRAINT corsi_istruttori_corso_fk FOREIGN KEY (id_corso) REFERENCES corsi (id_corso) ON DELETE CASCADE,
    CONSTRAINT corsi_istruttori_socio_fk FOREIGN KEY (id_socio) REFERENCES soci (id_socio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS allievi (
    id_allievo          CHAR(36)     NOT NULL,
    nome                VARCHAR(100) NOT NULL,
    cognome             VARCHAR(100) NOT NULL,
    sesso               ENUM('M','F') NULL,
    data_nascita        DATE         NULL,
    luogo_nascita       VARCHAR(100) NULL,
    codice_fiscale      VARCHAR(16)  NULL,
    email               VARCHAR(255) NULL,
    telefono            VARCHAR(50)  NULL,
    indirizzo           VARCHAR(255) NULL,
    cap                 VARCHAR(10)  NULL,
    comune              VARCHAR(100) NULL,
    provincia           VARCHAR(2)   NULL,
    genitore            VARCHAR(200) NULL,
    genitore_telefono   VARCHAR(50)  NULL,
    note                TEXT         NULL,
    id_socio            INT          NULL,
    creato_il           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_allievo),
    UNIQUE KEY allievi_cf_uk (codice_fiscale),
    UNIQUE KEY allievi_socio_uk (id_socio),
    KEY allievi_nome_idx (cognome, nome),
    CONSTRAINT allievi_socio_fk FOREIGN KEY (id_socio) REFERENCES soci (id_socio) ON DELETE SET NULL,
    CONSTRAINT allievi_cf_check CHECK (codice_fiscale IS NULL OR CHAR_LENGTH(codice_fiscale) IN (11, 16))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS corsi_iscritti (
    id_iscritto          CHAR(36)      NOT NULL,
    id_corso             CHAR(36)      NOT NULL,
    id_allievo           CHAR(36)      NULL,
    id_socio             INT           NULL,
    data_iscrizione      DATE          NOT NULL,
    quota                DECIMAL(10,2) NULL,
    certificato_scadenza DATE          NULL,
    assicurazione_il     DATE          NULL,
    privacy_il           DATE          NULL,
    liberatoria_il       DATE          NULL,
    genitore_il          DATE          NULL,
    ritirato_il          DATE          NULL,
    esito                ENUM('idoneo','non-idoneo','frequenza','ritirato') NULL,
    note                 TEXT          NULL,
    PRIMARY KEY (id_iscritto),
    UNIQUE KEY corsi_iscritti_allievo_uk (id_corso, id_allievo),
    UNIQUE KEY corsi_iscritti_socio_uk (id_corso, id_socio),
    KEY corsi_iscritti_socio_idx (id_socio),
    KEY corsi_iscritti_allievo_idx (id_allievo),
    CONSTRAINT corsi_iscritti_corso_fk FOREIGN KEY (id_corso) REFERENCES corsi (id_corso) ON DELETE CASCADE,
    CONSTRAINT corsi_iscritti_allievo_fk FOREIGN KEY (id_allievo) REFERENCES allievi (id_allievo),
    CONSTRAINT corsi_iscritti_socio_fk FOREIGN KEY (id_socio) REFERENCES soci (id_socio),
    CONSTRAINT corsi_iscritti_chi_check CHECK ((id_allievo IS NULL) <> (id_socio IS NULL)),
    CONSTRAINT corsi_iscritti_quota_check CHECK (quota IS NULL OR quota >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS corsi_lezioni (
    id_lezione   CHAR(36)     NOT NULL,
    id_corso     CHAR(36)     NOT NULL,
    tipo         ENUM('teoria','palestra','grotta','altro') NOT NULL,
    data         DATE         NOT NULL,
    ora          TIME         NULL,
    titolo       VARCHAR(150) NOT NULL,
    luogo        VARCHAR(255) NULL,
    id_attivita  CHAR(36)     NULL,
    note         TEXT         NULL,
    presenze_segnate TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id_lezione),
    KEY corsi_lezioni_corso_idx (id_corso, data),
    CONSTRAINT corsi_lezioni_corso_fk FOREIGN KEY (id_corso) REFERENCES corsi (id_corso) ON DELETE CASCADE,
    CONSTRAINT corsi_lezioni_attivita_fk FOREIGN KEY (id_attivita) REFERENCES attivita (id_attivita) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS corsi_presenze (
    id_lezione   CHAR(36)  NOT NULL,
    id_iscritto  CHAR(36)  NOT NULL,
    PRIMARY KEY (id_lezione, id_iscritto),
    KEY corsi_presenze_iscritto_idx (id_iscritto),
    CONSTRAINT corsi_presenze_lezione_fk FOREIGN KEY (id_lezione) REFERENCES corsi_lezioni (id_lezione) ON DELETE CASCADE,
    CONSTRAINT corsi_presenze_iscritto_fk FOREIGN KEY (id_iscritto) REFERENCES corsi_iscritti (id_iscritto) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS corsi_lezioni_istruttori (
    id_lezione  CHAR(36)  NOT NULL,
    id_socio    INT       NOT NULL,
    PRIMARY KEY (id_lezione, id_socio),
    KEY corsi_lezioni_istruttori_socio_idx (id_socio),
    CONSTRAINT corsi_lezioni_istruttori_lezione_fk FOREIGN KEY (id_lezione) REFERENCES corsi_lezioni (id_lezione) ON DELETE CASCADE,
    CONSTRAINT corsi_lezioni_istruttori_socio_fk FOREIGN KEY (id_socio) REFERENCES soci (id_socio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS corsi_pagamenti (
    id_ricevuta  CHAR(36)  NOT NULL,
    id_iscritto  CHAR(36)  NOT NULL,
    PRIMARY KEY (id_ricevuta),
    KEY corsi_pagamenti_iscritto_idx (id_iscritto),
    CONSTRAINT corsi_pagamenti_ricevuta_fk FOREIGN KEY (id_ricevuta) REFERENCES ricevute (id_ricevuta),
    CONSTRAINT corsi_pagamenti_iscritto_fk FOREIGN KEY (id_iscritto) REFERENCES corsi_iscritti (id_iscritto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE documenti
    MODIFY rif_tipo ENUM('socio','articolo','riunione','corso','allievo') NULL;
