-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/009_archivio.sql
--  Descrizione ..: Archivio documenti in locale. I file stanno su disco in
--                  dati/archivio/<cartella>/<anno>/, con un nome leggibile
--                  tratto dal titolo; qui ci sono le cartelle e la scheda
--                  di ogni documento. Un documento può avere, invece del
--                  file o insieme, un collegamento esterno (es. Google Drive).
--                  Il legame a socio, articolo o riunione è libero (senza
--                  chiave esterna): l'importazione dei dati non tocca
--                  l'archivio, e i documenti non devono sparire con i soci.
--  Versione .....: 0.19.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.19.0 2026-12-17  D.Candela  Prima stesura.
-- ============================================================================

CREATE TABLE IF NOT EXISTS archivio_cartelle (
    id_cartella  INT          NOT NULL AUTO_INCREMENT,
    codice       VARCHAR(30)  NOT NULL,
    nome         VARCHAR(80)  NOT NULL,
    posizione    SMALLINT     NOT NULL DEFAULT 0,
    riservata    TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (id_cartella),
    UNIQUE KEY archivio_cartelle_codice_uk (codice),
    CONSTRAINT archivio_cartelle_codice_check CHECK (codice = LOWER(codice) COLLATE utf8mb4_bin AND codice REGEXP '^[a-z0-9]+(-[a-z0-9]+)*$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO archivio_cartelle (codice, nome, posizione, riservata) VALUES
    ('verbali', 'Verbali e delibere', 1, 0),
    ('statuto', 'Statuto e regolamenti', 2, 0),
    ('attivita', 'Attività, relazioni e rilievi', 3, 0),
    ('materiale', 'Materiale e DPI', 4, 0),
    ('contabilita', 'Contabilità e fisco', 5, 1),
    ('soci', 'Documenti dei soci', 6, 1),
    ('corrispondenza', 'Corrispondenza', 7, 0),
    ('altro', 'Altro', 8, 0);

CREATE TABLE IF NOT EXISTS documenti (
    id_documento    CHAR(36)      NOT NULL,
    id_cartella     INT           NOT NULL,
    anno            SMALLINT      NOT NULL,
    titolo          VARCHAR(200)  NOT NULL,
    descrizione     TEXT          NULL,
    data_documento  DATE          NULL,
    visibilita      ENUM('soci','admin') NOT NULL DEFAULT 'soci',
    rif_tipo        ENUM('socio','articolo','riunione') NULL,
    rif_id          VARCHAR(64)   NULL,
    file_percorso   VARCHAR(255)  NULL,
    nome_originale  VARCHAR(255)  NULL,
    tipo_mime       VARCHAR(100)  NULL,
    dimensione      INT UNSIGNED  NULL,
    impronta        CHAR(64)      NULL,
    collegamento    VARCHAR(500)  NULL,
    caricato_da     CHAR(36)      NULL,
    caricato_il     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_documento),
    UNIQUE KEY documenti_file_uk (file_percorso),
    KEY documenti_cartella_idx (id_cartella, anno),
    KEY documenti_rif_idx (rif_tipo, rif_id),
    KEY documenti_impronta_idx (impronta),
    CONSTRAINT documenti_cartella_fk FOREIGN KEY (id_cartella) REFERENCES archivio_cartelle (id_cartella),
    CONSTRAINT documenti_anno_check CHECK (anno BETWEEN 1900 AND 2100),
    CONSTRAINT documenti_contenuto_check CHECK (file_percorso IS NOT NULL OR collegamento IS NOT NULL),
    CONSTRAINT documenti_rif_check CHECK ((rif_tipo IS NULL) = (rif_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
