-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/005_organi.sql
--  Descrizione ..: Organi sociali e cariche, assemblee e riunioni degli
--                  organi: convocazione, ordine del giorno, presenze e
--                  deleghe, verbale, delibere numerate. Modulo nuovo, non
--                  c'è nell'originale. Si applica da sé (Schema::aggiorna).
--  Versione .....: 0.13.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.13.0 2026-12-17  D.Candela  Prima stesura.
-- ============================================================================

-- Regole delle riunioni, una riga. Numero legale: 'meta' = almeno la metà
-- degli aventi diritto, 'maggioranza' = più della metà, 'due_terzi',
-- 'tre_quarti', 'qualsiasi' = qualunque numero (almeno uno). I predefiniti
-- seguono l'art. 21 del codice civile; le deleghe l'art. 24 del CTS.
CREATE TABLE IF NOT EXISTS organi_impostazioni (
    id                           TINYINT     NOT NULL,
    quorum_ordinaria_prima       ENUM('meta','maggioranza','due_terzi','tre_quarti','qualsiasi') NOT NULL DEFAULT 'meta',
    quorum_ordinaria_seconda     ENUM('meta','maggioranza','due_terzi','tre_quarti','qualsiasi') NOT NULL DEFAULT 'qualsiasi',
    quorum_straordinaria_prima   ENUM('meta','maggioranza','due_terzi','tre_quarti','qualsiasi') NOT NULL DEFAULT 'tre_quarti',
    quorum_straordinaria_seconda ENUM('meta','maggioranza','due_terzi','tre_quarti','qualsiasi') NOT NULL DEFAULT 'tre_quarti',
    quorum_organi                ENUM('meta','maggioranza','due_terzi','tre_quarti','qualsiasi') NOT NULL DEFAULT 'maggioranza',
    deleghe_massime              TINYINT     NOT NULL DEFAULT 3,
    voto_solo_quota              TINYINT(1)  NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    CONSTRAINT organi_impostazioni_una CHECK (id = 1),
    CONSTRAINT organi_impostazioni_deleghe CHECK (deleghe_massime BETWEEN 0 AND 20)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO organi_impostazioni (id) VALUES (1);

CREATE TABLE IF NOT EXISTS organi (
    id_organo   INT          NOT NULL AUTO_INCREMENT,
    nome        VARCHAR(100) NOT NULL,
    posizione   SMALLINT     NOT NULL DEFAULT 0,
    attivo      TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (id_organo),
    UNIQUE KEY organi_nome_uq (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- «unico»: una sola persona alla volta (presidente, tesoriere…).
CREATE TABLE IF NOT EXISTS organi_ruoli (
    id_ruolo   INT          NOT NULL AUTO_INCREMENT,
    id_organo  INT          NOT NULL,
    nome       VARCHAR(100) NOT NULL,
    posizione  SMALLINT     NOT NULL DEFAULT 0,
    unico      TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (id_ruolo),
    UNIQUE KEY organi_ruoli_nome_uq (id_organo, nome),
    CONSTRAINT organi_ruoli_organo_fk FOREIGN KEY (id_organo) REFERENCES organi (id_organo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO organi (id_organo, nome, posizione) VALUES
    (1, 'Consiglio direttivo', 1), (2, 'Organo di controllo', 2), (3, 'Collegio dei probiviri', 3);
INSERT IGNORE INTO organi_ruoli (id_organo, nome, posizione, unico) VALUES
    (1, 'Presidente', 1, 1), (1, 'Vicepresidente', 2, 1), (1, 'Segretario', 3, 1), (1, 'Tesoriere', 4, 1), (1, 'Consigliere', 5, 0),
    (2, 'Presidente', 1, 1), (2, 'Componente', 2, 0),
    (3, 'Presidente', 1, 1), (3, 'Proboviro', 2, 0);

-- Assemblee dei soci e riunioni di un organo. Le ore sono locali (è l'ora
-- della convocazione, non un istante tecnico). «libro» è il registro dei
-- verbali: 'A' per le assemblee, 'O' + id per ogni organo; il numero del
-- verbale e quello delle delibere si assegnano alla chiusura, per anno e
-- libro, senza buchi. aventi_diritto fissa il conto del numero legale.
CREATE TABLE IF NOT EXISTS riunioni (
    id_riunione           CHAR(36)     NOT NULL,
    tipo                  ENUM('assemblea','organo') NOT NULL,
    straordinaria         TINYINT(1)   NOT NULL DEFAULT 0,
    id_organo             INT          NULL,
    libro                 VARCHAR(12)  NOT NULL,
    prima_convocazione    DATETIME     NOT NULL,
    seconda_convocazione  DATETIME     NULL,
    luogo                 VARCHAR(255) NOT NULL,
    collegamento          VARCHAR(500) NULL,
    note_convocazione     TEXT         NULL,
    stato                 ENUM('convocata','svolta','annullata') NOT NULL DEFAULT 'convocata',
    tenuta_in             ENUM('prima','seconda') NULL,
    ora_inizio            TIME         NULL,
    ora_fine              TIME         NULL,
    presidente            VARCHAR(204) NULL,
    segretario            VARCHAR(204) NULL,
    aventi_diritto        INT          NULL,
    anno                  SMALLINT     NULL,
    numero                INT          NULL,
    verbale_chiuso_il     DATETIME     NULL,
    creata_il             DATETIME     NOT NULL,
    modificata_il         DATETIME     NOT NULL,
    PRIMARY KEY (id_riunione),
    UNIQUE KEY riunioni_numero_uq (libro, anno, numero),
    KEY riunioni_data_idx (prima_convocazione),
    CONSTRAINT riunioni_organo_fk FOREIGN KEY (id_organo) REFERENCES organi (id_organo),
    CONSTRAINT riunioni_tipo_check CHECK ((tipo = 'assemblea' AND id_organo IS NULL) OR (tipo = 'organo' AND id_organo IS NOT NULL AND straordinaria = 0)),
    CONSTRAINT riunioni_seconda_check CHECK (seconda_convocazione IS NULL OR seconda_convocazione > prima_convocazione),
    CONSTRAINT riunioni_numero_check CHECK (numero IS NULL OR numero > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS riunioni_punti (
    id_punto     CHAR(36)     NOT NULL,
    id_riunione  CHAR(36)     NOT NULL,
    posizione    SMALLINT     NOT NULL,
    titolo       VARCHAR(255) NOT NULL,
    verbale      TEXT         NULL,
    PRIMARY KEY (id_punto),
    UNIQUE KEY riunioni_punti_posizione_uq (id_riunione, posizione),
    CONSTRAINT riunioni_punti_riunione_fk FOREIGN KEY (id_riunione) REFERENCES riunioni (id_riunione) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS delibere (
    id_delibera  CHAR(36)     NOT NULL,
    id_riunione  CHAR(36)     NOT NULL,
    id_punto     CHAR(36)     NOT NULL,
    posizione    SMALLINT     NOT NULL,
    libro        VARCHAR(12)  NOT NULL,
    anno         SMALLINT     NULL,
    numero       INT          NULL,
    testo        TEXT         NOT NULL,
    favorevoli   INT          NULL,
    contrari     INT          NULL,
    astenuti     INT          NULL,
    esito        ENUM('approvata','respinta') NOT NULL,
    PRIMARY KEY (id_delibera),
    UNIQUE KEY delibere_numero_uq (libro, anno, numero),
    UNIQUE KEY delibere_posizione_uq (id_punto, posizione),
    CONSTRAINT delibere_riunione_fk FOREIGN KEY (id_riunione) REFERENCES riunioni (id_riunione) ON DELETE CASCADE,
    CONSTRAINT delibere_punto_fk FOREIGN KEY (id_punto) REFERENCES riunioni_punti (id_punto) ON DELETE CASCADE,
    CONSTRAINT delibere_voti_check CHECK ((favorevoli IS NULL OR favorevoli >= 0) AND (contrari IS NULL OR contrari >= 0) AND (astenuti IS NULL OR astenuti >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chi era presente, o rappresentato per delega da un presente (id_delegato).
-- Il nome si copia: se il socio sparisce, il verbale resta leggibile.
CREATE TABLE IF NOT EXISTS presenze (
    id_presenza  CHAR(36)     NOT NULL,
    id_riunione  CHAR(36)     NOT NULL,
    id_socio     INT          NULL,
    nome_socio   VARCHAR(204) NOT NULL,
    modo         ENUM('presente','delega') NOT NULL,
    id_delegato  INT          NULL,
    PRIMARY KEY (id_presenza),
    UNIQUE KEY presenze_socio_uq (id_riunione, id_socio),
    CONSTRAINT presenze_riunione_fk FOREIGN KEY (id_riunione) REFERENCES riunioni (id_riunione) ON DELETE CASCADE,
    CONSTRAINT presenze_socio_fk FOREIGN KEY (id_socio) REFERENCES soci (id_socio) ON DELETE SET NULL,
    CONSTRAINT presenze_delegato_fk FOREIGN KEY (id_delegato) REFERENCES soci (id_socio) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chi ha ricoperto quale ruolo, da quando a quando (al vuoto = in carica).
-- id_riunione: la riunione che l'ha eletto, se registrata.
CREATE TABLE IF NOT EXISTS cariche (
    id_carica    CHAR(36)     NOT NULL,
    id_ruolo     INT          NOT NULL,
    id_socio     INT          NULL,
    nome_socio   VARCHAR(204) NOT NULL,
    dal          DATE         NOT NULL,
    al           DATE         NULL,
    id_riunione  CHAR(36)     NULL,
    note         VARCHAR(255) NULL,
    PRIMARY KEY (id_carica),
    KEY cariche_socio_idx (id_socio),
    KEY cariche_ruolo_idx (id_ruolo, dal),
    CONSTRAINT cariche_ruolo_fk FOREIGN KEY (id_ruolo) REFERENCES organi_ruoli (id_ruolo),
    CONSTRAINT cariche_socio_fk FOREIGN KEY (id_socio) REFERENCES soci (id_socio) ON DELETE SET NULL,
    CONSTRAINT cariche_riunione_fk FOREIGN KEY (id_riunione) REFERENCES riunioni (id_riunione) ON DELETE SET NULL,
    CONSTRAINT cariche_date_check CHECK (al IS NULL OR al >= dal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'OK: organi e riunioni installati' AS esito;
