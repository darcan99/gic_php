-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/011_drive.sql
--  Descrizione ..: Specchio dell'archivio documenti su Google Drive, a senso
--                  unico: GIC-PHP è l'originale, Drive la copia. Collegamento
--                  OAuth all'account del gruppo, cartelle già create, file
--                  inviati e coda di quelli da allineare. Si applica da sé
--                  (Schema::aggiorna). Nessuna di queste tabelle entra nelle
--                  copie di sicurezza: valgono solo per quell'account Drive.
--  Versione .....: 0.21.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.21.0 2026-12-17  D.Candela  Prima stesura.
-- ============================================================================

-- Una riga. client_id e segreto vengono dal progetto Google Cloud del
-- gruppo; segreto, refresh token e access token sono cifrati con il segreto
-- di config.php. Due cartelle radice: «archivio» (da condividere con i soci)
-- e «riservati» (documenti solo admin, mai condivisa).
CREATE TABLE IF NOT EXISTS drive_impostazioni (
    id                      TINYINT       NOT NULL,
    client_id               VARCHAR(255)  NULL,
    client_secret_cifrato   VARCHAR(600)  NULL,
    refresh_token_cifrato   VARCHAR(1200) NULL,
    access_token_cifrato    VARCHAR(4000) NULL,
    access_scade_il         DATETIME      NULL,
    account_email           VARCHAR(254)  NULL,
    id_radice_archivio      VARCHAR(100)  NULL,
    id_radice_riservati     VARCHAR(100)  NULL,
    collegato_il            DATETIME      NULL,
    ultimo_giro             DATETIME      NULL,
    PRIMARY KEY (id),
    CONSTRAINT drive_impostazioni_una CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO drive_impostazioni (id) VALUES (1);

-- Le cartelle già create su Drive: radice + percorso (es. «verbali/2026»).
CREATE TABLE IF NOT EXISTS drive_cartelle (
    radice       ENUM('archivio','riservati') NOT NULL,
    percorso     VARCHAR(255)  NOT NULL,
    id_drive     VARCHAR(100)  NOT NULL,
    PRIMARY KEY (radice, percorso)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Un documento inviato: dove sta su Drive e con quale contenuto. Senza
-- chiave esterna: quando il documento sparisce, la riga serve per
-- cestinare la copia.
CREATE TABLE IF NOT EXISTS drive_file (
    id_documento  CHAR(36)      NOT NULL,
    id_drive      VARCHAR(100)  NOT NULL,
    id_cartella   VARCHAR(100)  NOT NULL,
    nome          VARCHAR(255)  NOT NULL,
    impronta      CHAR(64)      NOT NULL,
    inviato_il    DATETIME      NOT NULL,
    PRIMARY KEY (id_documento),
    UNIQUE KEY drive_file_drive_uq (id_drive)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- La coda: un documento da allineare (inviare, spostare, rinominare o
-- cestinare: si decide guardandolo quando tocca a lui). Un invio grosso
-- interrotto riprende dalla sessione di caricamento e dai byte già inviati.
CREATE TABLE IF NOT EXISTS drive_coda (
    id_documento  CHAR(36)      NOT NULL,
    tentativi     INT           NOT NULL DEFAULT 0,
    prossimo      DATETIME      NOT NULL,
    errore        VARCHAR(500)  NULL,
    sessione      VARCHAR(2000) NULL,
    inviati       BIGINT        NOT NULL DEFAULT 0,
    accodato_il   DATETIME(6)   NOT NULL,
    PRIMARY KEY (id_documento),
    KEY drive_coda_prossimo_idx (prossimo),
    CONSTRAINT drive_coda_tentativi CHECK (tentativi >= 0),
    CONSTRAINT drive_coda_inviati CHECK (inviati >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
