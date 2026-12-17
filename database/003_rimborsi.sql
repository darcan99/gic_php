-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/003_rimborsi.sql
--  Descrizione ..: Note spese dei soci e loro rimborso. Il pagamento crea le
--                  uscite nella prima nota e, per le righe che sono materiale,
--                  il carico in magazzino. Modulo nuovo: nell'originale non
--                  c'è. Si applica da sé come 002 (Schema::aggiorna) e si può
--                  ripetere senza danni.
--  Versione .....: 0.11.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
--                  Aggiunge al materiale l'anno di acquisto e la spesa.
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.11.0 2026-12-17  D.Candela  Prima stesura.
-- ============================================================================

-- presentata: inserita dal socio, in attesa; approvata: pronta da pagare
-- (o inserita direttamente da un admin); respinta: il socio può correggerla
-- e ripresentarla; rimborsata: pagata, non si tocca più.
-- nome_socio fissa il nome: se il socio sparisce (importazione) la nota resta leggibile.
CREATE TABLE IF NOT EXISTS note_spese (
    id_nota          CHAR(36)      NOT NULL,
    id_socio         INT           NULL,
    nome_socio       VARCHAR(204)  NOT NULL,
    data             DATE          NOT NULL,
    descrizione      VARCHAR(255)  NULL,
    stato            ENUM('presentata','approvata','respinta','rimborsata') NOT NULL,
    inserita_da      CHAR(36)      NULL,
    approvata_da     CHAR(36)      NULL,
    approvata_il     DATETIME      NULL,
    motivo_respinta  VARCHAR(255)  NULL,
    rimborsata_il    DATE          NULL,
    id_conto         INT           NULL,
    metodo           ENUM('contanti','bonifico','carta','assegno','altro') NULL,
    creata_il        DATETIME      NOT NULL,
    modificata_il    DATETIME      NOT NULL,
    PRIMARY KEY (id_nota),
    KEY note_spese_socio_idx (id_socio),
    KEY note_spese_stato_idx (stato),
    CONSTRAINT note_spese_socio_fk FOREIGN KEY (id_socio) REFERENCES soci (id_socio) ON DELETE SET NULL,
    CONSTRAINT note_spese_inserita_fk FOREIGN KEY (inserita_da) REFERENCES utenti (id_utente) ON DELETE SET NULL,
    CONSTRAINT note_spese_approvata_fk FOREIGN KEY (approvata_da) REFERENCES utenti (id_utente) ON DELETE SET NULL,
    CONSTRAINT note_spese_conto_fk FOREIGN KEY (id_conto) REFERENCES contabilita_conti (id_conto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una spesa con il suo scontrino. Se è materiale per il magazzino ha
-- l'articolo e i pezzi; al pagamento nascono il carico (id_carico) e
-- l'uscita della prima nota (id_movimento, una per voce).
CREATE TABLE IF NOT EXISTS note_spese_righe (
    id_riga          CHAR(36)      NOT NULL,
    id_nota          CHAR(36)      NOT NULL,
    posizione        SMALLINT      NOT NULL,
    data_spesa       DATE          NOT NULL,
    descrizione      VARCHAR(255)  NOT NULL,
    importo          DECIMAL(12,2) NOT NULL,
    documento        VARCHAR(100)  NULL,
    voce             VARCHAR(10)   NOT NULL DEFAULT 'U-A1',
    codice_articolo  VARCHAR(50)   NULL,
    pezzi            INT           NULL,
    id_carico        CHAR(36)      NULL,
    id_movimento     CHAR(36)      NULL,
    PRIMARY KEY (id_riga),
    UNIQUE KEY note_spese_righe_posizione_uq (id_nota, posizione),
    KEY note_spese_righe_articolo_idx (codice_articolo),
    CONSTRAINT note_spese_righe_nota_fk FOREIGN KEY (id_nota) REFERENCES note_spese (id_nota) ON DELETE CASCADE,
    CONSTRAINT note_spese_righe_articolo_fk FOREIGN KEY (codice_articolo) REFERENCES materiale (codice_articolo) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT note_spese_righe_carico_fk FOREIGN KEY (id_carico) REFERENCES carico_scarico_magazzino (id_carico_scarico_materiale) ON DELETE SET NULL,
    CONSTRAINT note_spese_righe_movimento_fk FOREIGN KEY (id_movimento) REFERENCES contabilita_movimenti (id_movimento) ON DELETE SET NULL,
    CONSTRAINT note_spese_righe_importo_check CHECK (importo > 0),
    -- Articolo e pezzi vanno insieme: lo controlla Rimborsi (un CHECK qui non è
    -- ammesso da MySQL su una colonna con ON DELETE SET NULL).
    CONSTRAINT note_spese_righe_pezzi_check CHECK (pezzi IS NULL OR pezzi > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Anno di acquisto dell'articolo (per le verifiche dei DPI, che contano gli
-- anni anche dall'acquisto) e l'uscita della prima nota che l'ha pagato.
ALTER TABLE materiale
    ADD COLUMN anno_acquisto SMALLINT NULL AFTER anno_fabbricazione,
    ADD COLUMN id_movimento_acquisto CHAR(36) NULL AFTER anno_acquisto,
    ADD CONSTRAINT materiale_anno_acquisto_check CHECK (anno_acquisto >= 1950),
    ADD CONSTRAINT materiale_movimento_acquisto_fk FOREIGN KEY (id_movimento_acquisto) REFERENCES contabilita_movimenti (id_movimento) ON DELETE SET NULL;

SELECT 'OK: note spese installate' AS esito,
       (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()) AS tabelle;
