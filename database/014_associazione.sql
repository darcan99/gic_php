-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/014_associazione.sql
--  Descrizione ..: Dati associativi: tipologie di socio con la quota annuale
--                  (R-QUO-1), anno a cui si riferisce la ricevuta di una
--                  quota (R-QUO-2), recapiti dell'associazione, affiliazioni
--                  ad altri enti con il costo annuale (R-AFF-1), materiale
--                  previsto dalla pianificazione (R-MOV-6). Si applica da sé
--                  (Schema::aggiorna): il segno è l'ultima tabella creata.
--  Versione .....: 0.28.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.28.0 2026-12-23  D.Candela  Prima stesura.
-- ============================================================================

-- quota NULL = importo da impostare; 0 = quota non dovuta.
CREATE TABLE tipologie_socio (
    id_tipologia  INT           NOT NULL AUTO_INCREMENT,
    nome          VARCHAR(60)   NOT NULL,
    quota         DECIMAL(10,2) NULL,
    PRIMARY KEY (id_tipologia),
    UNIQUE KEY tipologie_socio_nome_uq (nome),
    CONSTRAINT tipologie_socio_quota_check CHECK (quota IS NULL OR quota >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tipologie_socio (id_tipologia, nome, quota) VALUES (1, 'Ordinario', NULL), (2, 'Giovane', NULL), (3, 'Onorario', 0);

ALTER TABLE soci
    ADD COLUMN id_tipologia INT NULL,
    ADD CONSTRAINT soci_tipologia_fk FOREIGN KEY (id_tipologia) REFERENCES tipologie_socio (id_tipologia);

UPDATE soci SET id_tipologia = 1;

-- Una quota si può pagare a dicembre per l'anno dopo: l'anno della quota
-- non è sempre quello della ricevuta.
ALTER TABLE ricevute
    ADD COLUMN anno_quota SMALLINT NULL AFTER tipo,
    ADD KEY ricevute_quota_idx (anno_quota, id_socio);

UPDATE ricevute SET anno_quota = anno WHERE tipo = 'quota';

ALTER TABLE contabilita_impostazioni
    ADD COLUMN partita_iva       VARCHAR(11)  NOT NULL DEFAULT '' AFTER codice_fiscale,
    ADD COLUMN data_costituzione DATE         NULL                AFTER iscrizione_runts,
    ADD COLUMN email             VARCHAR(255) NOT NULL DEFAULT '' AFTER data_costituzione,
    ADD COLUMN pec               VARCHAR(255) NOT NULL DEFAULT '' AFTER email,
    ADD COLUMN telefono          VARCHAR(50)  NOT NULL DEFAULT '' AFTER pec,
    ADD COLUMN sito              VARCHAR(255) NOT NULL DEFAULT '' AFTER telefono,
    ADD COLUMN iban              VARCHAR(34)  NOT NULL DEFAULT '' AFTER sito;

-- Gli enti a cui è iscritta l'associazione stessa. Le tessere dei singoli
-- soci restano in enti e iscrizioni_enti.
CREATE TABLE affiliazioni (
    id_affiliazione  INT           NOT NULL AUTO_INCREMENT,
    sigla            VARCHAR(20)   NOT NULL,
    nome             VARCHAR(150)  NOT NULL,
    stato            ENUM('attiva','in_corso','cessata') NOT NULL DEFAULT 'attiva',
    codice           VARCHAR(50)   NULL,
    dal_anno         SMALLINT      NULL,
    costo            DECIMAL(10,2) NULL,
    note             TEXT          NULL,
    PRIMARY KEY (id_affiliazione),
    UNIQUE KEY affiliazioni_sigla_uq (sigla),
    CONSTRAINT affiliazioni_costo_check CHECK (costo IS NULL OR costo >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un pagamento è un'uscita della prima nota: importo, data e conto stanno lì.
-- Se l'uscita si elimina, l'anno torna da pagare.
CREATE TABLE affiliazioni_pagamenti (
    id_affiliazione  INT       NOT NULL,
    anno             SMALLINT  NOT NULL,
    id_movimento     CHAR(36)  NOT NULL,
    PRIMARY KEY (id_affiliazione, anno),
    UNIQUE KEY affiliazioni_pagamenti_movimento_uq (id_movimento),
    CONSTRAINT affiliazioni_pagamenti_affiliazione_fk FOREIGN KEY (id_affiliazione) REFERENCES affiliazioni (id_affiliazione),
    CONSTRAINT affiliazioni_pagamenti_movimento_fk FOREIGN KEY (id_movimento) REFERENCES contabilita_movimenti (id_movimento) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quello che la voce pianificata diceva di portare e non è ancora stato consegnato.
CREATE TABLE materiale_previsto (
    id_riga          CHAR(36)    NOT NULL,
    id_attivita      CHAR(36)    NULL,
    id_progetto      CHAR(36)    NULL,
    codice_articolo  VARCHAR(50) NOT NULL,
    quantita         INT         NOT NULL,
    PRIMARY KEY (id_riga),
    UNIQUE KEY materiale_previsto_attivita_uq (id_attivita, codice_articolo),
    UNIQUE KEY materiale_previsto_progetto_uq (id_progetto, codice_articolo),
    KEY materiale_previsto_articolo_idx (codice_articolo),
    CONSTRAINT materiale_previsto_attivita_fk FOREIGN KEY (id_attivita) REFERENCES attivita (id_attivita) ON DELETE CASCADE,
    CONSTRAINT materiale_previsto_progetto_fk FOREIGN KEY (id_progetto) REFERENCES progetti (id_progetto) ON DELETE CASCADE,
    CONSTRAINT materiale_previsto_articolo_fk FOREIGN KEY (codice_articolo) REFERENCES materiale (codice_articolo) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT materiale_previsto_quantita_check CHECK (quantita > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
