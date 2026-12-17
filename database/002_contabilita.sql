-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/002_contabilita.sql
--  Descrizione ..: Contabilità per cassa dell'APS (Modello D del DM 5 marzo
--                  2020) e ricevute. Modulo nuovo: nell'originale non c'è.
--
--                  Si applica da sé: sulle installazioni nuove subito dopo
--                  001_installazione.sql, su quelle esistenti alla prima
--                  richiesta dopo l'aggiornamento dei file (Schema::aggiorna).
--                  Per questo ogni istruzione si può ripetere senza danni.
--
--                  Le voci del Modello D non stanno in una tabella: sono
--                  fisse per decreto e vivono in Contabilita::VOCI. Qui c'è
--                  solo il loro codice (es. «E-A1»).
--  Versione .....: 0.10.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.10.0  2026-12-17  D.Candela  Prima stesura.
-- ============================================================================

-- Dati dell'ente per le ricevute e regime del bollo. Una sola riga.
CREATE TABLE IF NOT EXISTS contabilita_impostazioni (
    id                  TINYINT       NOT NULL DEFAULT 1,
    denominazione       VARCHAR(200)  NOT NULL DEFAULT '',
    codice_fiscale      VARCHAR(16)   NOT NULL DEFAULT '',
    sede                VARCHAR(255)  NOT NULL DEFAULT '',
    iscrizione_runts    VARCHAR(100)  NOT NULL DEFAULT '',
    firmatario          VARCHAR(150)  NOT NULL DEFAULT 'Il Tesoriere',
    -- esente = APS iscritta al RUNTS (art. 82, c. 5, D.Lgs. 117/2017);
    -- dovuto = sopra la soglia la ricevuta porta la marca da bollo.
    regime_bollo        ENUM('esente','dovuto') NOT NULL DEFAULT 'dovuto',
    dicitura_esenzione  VARCHAR(255)  NOT NULL DEFAULT 'Esente da imposta di bollo ai sensi dell''art. 82, comma 5, del D.Lgs. 117/2017.',
    soglia_bollo        DECIMAL(10,2) NOT NULL DEFAULT 77.47,
    importo_bollo       DECIMAL(10,2) NOT NULL DEFAULT 2.00,
    -- Se pieno, il bollo si assolve in modo virtuale con questi estremi.
    bollo_virtuale      VARCHAR(255)  NOT NULL DEFAULT '',
    testo_liberalita    TEXT          NULL,
    PRIMARY KEY (id),
    CONSTRAINT contabilita_impostazioni_id_check CHECK (id = 1),
    CONSTRAINT contabilita_impostazioni_soglia_check CHECK (soglia_bollo >= 0 AND importo_bollo >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO contabilita_impostazioni (id, testo_liberalita) VALUES (1,
    'Si attesta che la somma è stata ricevuta a titolo di erogazione liberale, senza alcuna controprestazione, per lo svolgimento delle attività statutarie.');

-- Cassa e conti in banca o in posta. Il saldo iniziale vale alla data
-- indicata: prima di quella data non si registrano movimenti (R-CONT-2).
CREATE TABLE IF NOT EXISTS contabilita_conti (
    id_conto             INT           NOT NULL AUTO_INCREMENT,
    nome                 VARCHAR(100)  NOT NULL,
    tipo                 ENUM('cassa','banca') NOT NULL,
    saldo_iniziale       DECIMAL(12,2) NOT NULL DEFAULT 0,
    data_saldo_iniziale  DATE          NOT NULL,
    attivo               TINYINT(1)    NOT NULL DEFAULT 1,
    PRIMARY KEY (id_conto),
    UNIQUE KEY contabilita_conti_nome_uq (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO contabilita_conti (id_conto, nome, tipo, data_saldo_iniziale) VALUES
    (1, 'Cassa', 'cassa', MAKEDATE(YEAR(CURDATE()), 1)),
    (2, 'Banca', 'banca', MAKEDATE(YEAR(CURDATE()), 1));

-- Prima nota. Un giroconto sposta denaro fra due conti dell'ente: non è
-- né entrata né uscita e non ha voce del Modello D.
CREATE TABLE IF NOT EXISTS contabilita_movimenti (
    id_movimento           CHAR(36)      NOT NULL,
    data                   DATE          NOT NULL,
    tipo                   ENUM('entrata','uscita','giroconto') NOT NULL,
    voce                   VARCHAR(10)   NULL,
    importo                DECIMAL(12,2) NOT NULL,
    id_conto               INT           NOT NULL,
    id_conto_destinazione  INT           NULL,
    descrizione            VARCHAR(255)  NOT NULL,
    controparte            VARCHAR(200)  NULL,
    id_socio               INT           NULL,
    metodo                 ENUM('contanti','bonifico','carta','assegno','altro') NULL,
    documento              VARCHAR(100)  NULL,
    note                   TEXT          NULL,
    creato_il              DATETIME      NOT NULL,
    modificato_il          DATETIME      NOT NULL,
    PRIMARY KEY (id_movimento),
    KEY contabilita_movimenti_data_idx (data),
    KEY contabilita_movimenti_voce_idx (voce),
    CONSTRAINT contabilita_movimenti_conto_fk FOREIGN KEY (id_conto) REFERENCES contabilita_conti (id_conto),
    CONSTRAINT contabilita_movimenti_destinazione_fk FOREIGN KEY (id_conto_destinazione) REFERENCES contabilita_conti (id_conto),
    CONSTRAINT contabilita_movimenti_socio_fk FOREIGN KEY (id_socio) REFERENCES soci (id_socio) ON DELETE SET NULL,
    CONSTRAINT contabilita_movimenti_importo_check CHECK (importo > 0),
    CONSTRAINT contabilita_movimenti_tipo_check CHECK (
        (tipo = 'giroconto' AND voce IS NULL AND id_conto_destinazione IS NOT NULL AND id_conto_destinazione <> id_conto)
        OR (tipo <> 'giroconto' AND voce IS NOT NULL AND id_conto_destinazione IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ricevute: numero progressivo per anno, senza buchi. Non si cancellano:
-- una ricevuta sbagliata si annulla e il suo numero resta. I dati dell'ente
-- e il bollo si fissano all'emissione, così una ristampa è identica.
CREATE TABLE IF NOT EXISTS ricevute (
    id_ricevuta          CHAR(36)      NOT NULL,
    anno                 SMALLINT      NOT NULL,
    numero               INT           NOT NULL,
    data                 DATE          NOT NULL,
    tipo                 ENUM('quota','liberalita','corso') NOT NULL,
    id_movimento         CHAR(36)      NULL,
    id_socio             INT           NULL,
    intestatario         VARCHAR(200)  NOT NULL,
    codice_fiscale       VARCHAR(16)   NULL,
    indirizzo            VARCHAR(255)  NULL,
    importo              DECIMAL(12,2) NOT NULL,
    causale              VARCHAR(255)  NOT NULL,
    metodo               ENUM('contanti','bonifico','carta','assegno','altro') NOT NULL,
    bollo                ENUM('esente','marca','virtuale','nessuno') NOT NULL,
    testo_bollo          VARCHAR(255)  NULL,
    dati_ente            TEXT          NOT NULL,
    annullata            TINYINT(1)    NOT NULL DEFAULT 0,
    annullata_il         DATETIME      NULL,
    motivo_annullamento  VARCHAR(255)  NULL,
    creata_il            DATETIME      NOT NULL,
    PRIMARY KEY (id_ricevuta),
    UNIQUE KEY ricevute_numero_uq (anno, numero),
    KEY ricevute_movimento_idx (id_movimento),
    CONSTRAINT ricevute_movimento_fk FOREIGN KEY (id_movimento) REFERENCES contabilita_movimenti (id_movimento) ON DELETE SET NULL,
    CONSTRAINT ricevute_socio_fk FOREIGN KEY (id_socio) REFERENCES soci (id_socio) ON DELETE SET NULL,
    CONSTRAINT ricevute_importo_check CHECK (importo > 0),
    CONSTRAINT ricevute_numero_check CHECK (numero > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'OK: contabilità installata' AS esito,
       (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()) AS tabelle;
