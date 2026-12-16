-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/001_installazione.sql
--  Descrizione ..: Crea lo schema MySQL/MariaDB su un database NUOVO e VUOTO
--                  e carica le impostazioni iniziali. Non contiene dati.
--
--                  Lo script usa solo tabelle, chiavi, indici, vincoli CHECK
--                  e colonne calcolate: niente trigger, viste, procedure o
--                  funzioni. Sugli hosting condivisi quei privilegi spesso
--                  mancano (TRIGGER, CREATE ROUTINE, SUPER con binlog attivo),
--                  quindi tutta la logica vive nel codice PHP. La mappa di
--                  dove è finita ogni regola dell'originale è in
--                  docs/ANALISI.md.
--
--                  Requisiti: MySQL 8.0.16+ oppure MariaDB 10.4+ (servono i
--                  vincoli CHECK applicati davvero). InnoDB, utf8mb4.
--
--                  Si esegue da phpMyAdmin (Importa) o da riga di comando:
--                    mysql -u UTENTE -p NOME_DATABASE < 001_installazione.sql
--  Versione .....: 0.1.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Origine ......: riscrittura di "Gestionale Speleo" (GIC) 1.3.4,
--                  Copyright (C) 2026 POPORNI,
--                  https://github.com/poporni/GIC-gestionale-speleo
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.1.0  2026-12-16  Prima traduzione dello schema PostgreSQL/Supabase.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET foreign_key_checks = 0;

-- ----------------------------------------------------------------------------
--  Versione dello schema: le migrazioni future si leggono da qui
-- ----------------------------------------------------------------------------
CREATE TABLE schema_versione (
    versione      VARCHAR(20)  NOT NULL,
    applicata_il  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    note          VARCHAR(255) NULL,
    PRIMARY KEY (versione)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
--  SOCI
-- ============================================================================

-- label_socio è "Cognome, Nome" come nell'originale. La colonna
-- label_chiave è la stessa etichetta senza spazi ai bordi e serve solo
-- all'indice di unicità: con la collation _ci il confronto ignora già le
-- maiuscole, quindi equivale a lower(btrim(label_socio)) di PostgreSQL.
-- (MariaDB non permette a una colonna calcolata di leggerne un'altra:
-- per questo l'espressione è ripetuta.)
CREATE TABLE soci (
    id_socio              INT          NOT NULL AUTO_INCREMENT,
    nome                  VARCHAR(100) NULL,
    cognome               VARCHAR(100) NULL,
    anno_di_associazione  SMALLINT     NULL,
    attivo                TINYINT(1)   NOT NULL DEFAULT 1,
    label_socio           VARCHAR(204)
        AS (CONCAT(COALESCE(cognome, ''), ', ', COALESCE(nome, ''))) STORED,
    label_chiave          VARCHAR(204)
        AS (TRIM(CONCAT(COALESCE(cognome, ''), ', ', COALESCE(nome, '')))) STORED,
    PRIMARY KEY (id_socio),
    UNIQUE KEY soci_label_unica (label_chiave),
    CONSTRAINT soci_anno_di_associazione_check CHECK (anno_di_associazione >= 1950)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dati personali: li vede e modifica solo il socio stesso o un admin
-- (email e telefono anche gli altri utenti, se configurazione_gruppo lo
-- consente). Tenuti in una tabella separata come nell'originale.
CREATE TABLE soci_riservati (
    id_socio         INT          NOT NULL,
    email            VARCHAR(254) NULL,
    numero_telefono  VARCHAR(40)  NULL,
    data_di_nascita  DATE         NULL,
    PRIMARY KEY (id_socio),
    CONSTRAINT soci_riservati_id_socio_fkey FOREIGN KEY (id_socio)
        REFERENCES soci (id_socio) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un solo periodo aperto (anno_fine NULL) per socio. In PostgreSQL era un
-- indice parziale; qui la colonna "aperto" vale 1 se il periodo è aperto e
-- NULL se è chiuso, e i NULL non collidono nell'indice unico.
CREATE TABLE soci_periodi_attivita (
    id_periodo     BIGINT     NOT NULL AUTO_INCREMENT,
    id_socio       INT        NOT NULL,
    anno_inizio    SMALLINT   NOT NULL,
    anno_fine      SMALLINT   NULL,
    provvisorio    TINYINT(1) NOT NULL DEFAULT 0,
    aperto         TINYINT(1) AS (IF(anno_fine IS NULL, 1, NULL)) STORED,
    PRIMARY KEY (id_periodo),
    UNIQUE KEY soci_periodi_attivita_aperto_uq (id_socio, aperto),
    CONSTRAINT soci_periodi_attivita_anno_inizio_check CHECK (anno_inizio >= 1950),
    CONSTRAINT soci_periodi_attivita_check CHECK (anno_fine IS NULL OR anno_fine >= anno_inizio),
    CONSTRAINT soci_periodi_attivita_id_socio_fkey FOREIGN KEY (id_socio)
        REFERENCES soci (id_socio) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
--  UTENTI E ACCESSO
--  In Supabase erano due tabelle: auth.users (gestita da Supabase) e
--  public.profili_utenti. Qui sono una sola. L'id resta un UUID in testo
--  perché così si importano gli account di un'installazione Supabase senza
--  rinumerare nulla.
-- ============================================================================
CREATE TABLE utenti (
    id_utente               CHAR(36)     NOT NULL,
    email                   VARCHAR(254) NOT NULL,
    password_hash           VARCHAR(255) NOT NULL,
    ruolo                   ENUM('admin','utente') NOT NULL DEFAULT 'utente',
    id_socio                INT          NULL,
    deve_cambiare_password  TINYINT(1)   NOT NULL DEFAULT 1,
    creato_il               DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultimo_accesso_il       DATETIME     NULL,
    PRIMARY KEY (id_utente),
    UNIQUE KEY utenti_email_key (email),
    UNIQUE KEY utenti_id_socio_key (id_socio),
    CONSTRAINT utenti_id_socio_fkey FOREIGN KEY (id_socio)
        REFERENCES soci (id_socio) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Freno ai tentativi di accesso falliti (Supabase Auth lo faceva da sé).
-- "chiave" è un hash di email o indirizzo IP: nessun dato in chiaro.
CREATE TABLE tentativi_accesso (
    id        BIGINT    NOT NULL AUTO_INCREMENT,
    chiave    CHAR(64)  NOT NULL,
    momento   DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY tentativi_accesso_chiave_idx (chiave, momento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
--  CONFIGURAZIONE
-- ============================================================================
CREATE TABLE configurazione_gruppo (
    id                     TINYINT      NOT NULL DEFAULT 1,
    nome_app               VARCHAR(100) NOT NULL DEFAULT 'Gestionale',
    sottotitolo            VARCHAR(200) NOT NULL DEFAULT 'Gruppo speleologico',
    nome_gruppo            VARCHAR(200) NOT NULL DEFAULT '',
    colore_giallo_logo     CHAR(7)      NOT NULL DEFAULT '#F5C400',
    colore_giallo_sfondo   CHAR(7)      NOT NULL DEFAULT '#FFF1A8',
    colore_blu_logo        CHAR(7)      NOT NULL DEFAULT '#1F3A5F',
    colore_blu_sfondo      CHAR(7)      NOT NULL DEFAULT '#BBD6F2',
    logo_file              VARCHAR(255) NULL,
    logo_versione          INT          NOT NULL DEFAULT 0,
    logo_stampa_file       VARCHAR(255) NULL,
    logo_stampa_versione   INT          NOT NULL DEFAULT 0,
    pagina_soci_utenti     TINYINT(1)   NOT NULL DEFAULT 1,
    contatti_soci_utenti   TINYINT(1)   NOT NULL DEFAULT 0,
    avvio_completato       TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    CONSTRAINT configurazione_gruppo_id_check CHECK (id = 1),
    CONSTRAINT configurazione_gruppo_colore_giallo_logo_check   CHECK (colore_giallo_logo   REGEXP '^#[0-9A-Fa-f]{6}$'),
    CONSTRAINT configurazione_gruppo_colore_giallo_sfondo_check CHECK (colore_giallo_sfondo REGEXP '^#[0-9A-Fa-f]{6}$'),
    CONSTRAINT configurazione_gruppo_colore_blu_logo_check      CHECK (colore_blu_logo      REGEXP '^#[0-9A-Fa-f]{6}$'),
    CONSTRAINT configurazione_gruppo_colore_blu_sfondo_check    CHECK (colore_blu_sfondo    REGEXP '^#[0-9A-Fa-f]{6}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chi può fare cosa nel magazzino. Si cambia dalla pagina Configurazione.
CREATE TABLE configurazione_permessi (
    chiave       ENUM('tipi_articolo','articoli','carico_scarico','movimentazione') NOT NULL,
    livello      ENUM('admin','admin_magazzinieri','tutti') NOT NULL,
    descrizione  VARCHAR(255) NOT NULL,
    PRIMARY KEY (chiave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
--  MAGAZZINO
-- ============================================================================
CREATE TABLE magazzinieri (
    id_magazziniere  INT        NOT NULL AUTO_INCREMENT,
    attivo           TINYINT(1) NOT NULL DEFAULT 1,
    id_socio         INT        NOT NULL,
    PRIMARY KEY (id_magazziniere),
    UNIQUE KEY magazzinieri_id_socio_key (id_socio),
    CONSTRAINT magazzinieri_id_socio_fkey FOREIGN KEY (id_socio)
        REFERENCES soci (id_socio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Il codice tipologia è di 6 lettere: le prime 3 decidono quali campi
-- tecnici ha l'articolo (CRD/CDN/FTT lunghezza, NCR ancoraggio, MSC
-- moschettone).
CREATE TABLE tipologia_materiale (
    codice_tipologia  CHAR(6)      NOT NULL,
    tipologia         VARCHAR(100) NOT NULL,
    PRIMARY KEY (codice_tipologia),
    CONSTRAINT tipologia_materiale_codice_tipologia_check
        CHECK (CHAR_LENGTH(codice_tipologia) = 6 AND codice_tipologia NOT REGEXP '[0-9]')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Il codice articolo è libero e lo sceglie chi registra l'articolo. Con la
-- collation _ci la chiave primaria rifiuta già i doppioni che differiscono
-- solo per maiuscole (l'originale lo controllava con ilike nell'interfaccia).
-- I vincoli su tipo_ancoraggio e forma_moschettone ignorano le maiuscole per
-- lo stesso motivo, come il lower() dell'originale.
CREATE TABLE materiale (
    codice_articolo     VARCHAR(50)   NOT NULL,
    marca               VARCHAR(100)  NULL,
    modello             VARCHAR(100)  NULL,
    codice_tipologia    CHAR(6)       NULL,
    anno_fabbricazione  SMALLINT      NULL,
    lunghezza_corda     DECIMAL(8,2)  NULL,
    tipo_ancoraggio     VARCHAR(20)   NULL,
    forma_moschettone   VARCHAR(30)   NULL,
    sicura_moschettone  TINYINT(1)    NULL,
    note                TEXT          NULL,
    rottamato           TINYINT(1)    NOT NULL DEFAULT 0,
    PRIMARY KEY (codice_articolo),
    KEY materiale_codice_tipologia_idx (codice_tipologia),
    CONSTRAINT materiale_anno_fabbricazione_check CHECK (anno_fabbricazione >= 1950),
    CONSTRAINT materiale_lunghezza_corda_check CHECK (lunghezza_corda >= 0),
    CONSTRAINT materiale_tipo_ancoraggio_check
        CHECK (tipo_ancoraggio IN ('vrillee','coudee','anello')),
    CONSTRAINT materiale_forma_moschettone_check
        CHECK (forma_moschettone IN ('asimmetrico (d)','falsamaglia','simmetrico (ovale)','hms (pera)')),
    CONSTRAINT materiale_codice_tipologia_fkey FOREIGN KEY (codice_tipologia)
        REFERENCES tipologia_materiale (codice_tipologia) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Carichi (pezzi nuovi) e scarichi (pezzi rottamati). La giacenza di un
-- articolo è la somma di numero_per_giacenza.
CREATE TABLE carico_scarico_magazzino (
    id_carico_scarico_materiale  CHAR(36)    NOT NULL,
    carico_scarico               ENUM('Carico','Scarico') NULL,
    codice_articolo              VARCHAR(50) NULL,
    pezzi_nuovi                  INT         NULL DEFAULT 0,
    pezzi_rottamati              INT         NULL DEFAULT 0,
    data_carico                  DATE        NULL,
    data_scarico                 DATE        NULL,
    numero_per_giacenza          INT AS (
        CASE WHEN carico_scarico = 'Carico' THEN COALESCE(pezzi_nuovi, 0)
             ELSE 0 - COALESCE(pezzi_rottamati, 0) END) STORED,
    PRIMARY KEY (id_carico_scarico_materiale),
    KEY carico_scarico_magazzino_codice_articolo_idx (codice_articolo),
    CONSTRAINT carico_scarico_magazzino_codice_articolo_fkey FOREIGN KEY (codice_articolo)
        REFERENCES materiale (codice_articolo) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
--  ATTIVITÀ, PROGETTI, USCITE DI PROGETTO, PIANIFICAZIONE
--  id_socio è il compilatore (chi ha registrato la scheda): lo imposta il
--  PHP con il socio dell'utente collegato e non si cambia in modifica.
-- ============================================================================
CREATE TABLE progetti (
    id_progetto           CHAR(36)     NOT NULL,
    data_compilazione     DATE         NULL,
    tipo_progetto         VARCHAR(100) NULL,
    topos_progetto        VARCHAR(255) NULL,
    descrizione_progetto  TEXT         NULL,
    id_socio              INT          NULL,
    organizzatore         VARCHAR(255) NULL,
    data_inizio_progetto  DATE         NULL,
    data_fine_progetto    DATE         NULL,
    chiuso                TINYINT(1)   NOT NULL DEFAULT 0,
    note                  TEXT         NULL,
    anno_progetto         SMALLINT AS (YEAR(data_inizio_progetto)) STORED,
    PRIMARY KEY (id_progetto),
    KEY progetti_id_socio_idx (id_socio),
    CONSTRAINT progetti_id_socio_fkey FOREIGN KEY (id_socio)
        REFERENCES soci (id_socio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attivita (
    id_attivita           CHAR(36)     NOT NULL,
    data_compilazione     DATE         NULL,
    data_attivita         DATE         NULL,
    tipo_attivita         VARCHAR(100) NULL,
    topos_attivita        VARCHAR(255) NULL,
    descrizione_attivita  TEXT         NULL,
    id_socio              INT          NULL,
    organizzatore         VARCHAR(255) NULL,
    note                  TEXT         NULL,
    link_allegati         TEXT         NULL,
    PRIMARY KEY (id_attivita),
    KEY attivita_id_socio_idx (id_socio),
    KEY attivita_data_idx (data_attivita),
    CONSTRAINT attivita_id_socio_fkey FOREIGN KEY (id_socio)
        REFERENCES soci (id_socio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE uscite_di_progetto (
    id_uscita           CHAR(36)     NOT NULL,
    data_compilazione   DATE         NULL,
    progetto_padre      CHAR(36)     NULL,
    data_uscita         DATE         NULL,
    tipo_uscita         VARCHAR(100) NULL,
    topos_uscita        VARCHAR(255) NULL,
    descrizione_uscita  TEXT         NULL,
    id_socio            INT          NULL,
    organizzatore       VARCHAR(255) NULL,
    note                TEXT         NULL,
    link_allegati       TEXT         NULL,
    PRIMARY KEY (id_uscita),
    KEY uscite_di_progetto_id_socio_idx (id_socio),
    KEY uscite_di_progetto_progetto_padre_idx (progetto_padre),
    KEY uscite_di_progetto_data_idx (data_uscita),
    CONSTRAINT uscite_di_progetto_id_socio_fkey FOREIGN KEY (id_socio)
        REFERENCES soci (id_socio),
    CONSTRAINT uscite_di_progetto_progetto_padre_fkey FOREIGN KEY (progetto_padre)
        REFERENCES progetti (id_progetto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lo stato si allinea alla data (senza data inizio non può essere
-- "programmata", con la data non può restare "da_pianificare"): lo fa il
-- PHP prima di ogni salvataggio. modificata_il si aggiorna da sé.
CREATE TABLE pianificazione (
    id_pianificazione    CHAR(36)     NOT NULL,
    data_compilazione    DATE         NULL,
    id_socio             INT          NULL,
    data_inizio          DATE         NULL,
    data_fine            DATE         NULL,
    tipo                 VARCHAR(100) NULL,
    topos                VARCHAR(255) NULL,
    descrizione          TEXT         NULL,
    organizzatore        VARCHAR(255) NULL,
    note                 TEXT         NULL,
    stato                ENUM('da_pianificare','programmata','annullata') NOT NULL DEFAULT 'programmata',
    priorita             ENUM('alta','media','bassa') NULL,
    numero_catasto       VARCHAR(50)  NULL,
    tipo_coordinate      VARCHAR(50)  NULL,
    coordinate           VARCHAR(255) NULL,
    perche_interessante  TEXT         NULL,
    segnalata_da         VARCHAR(255) NULL,
    link_allegati        TEXT         NULL,
    id_progetto          CHAR(36)     NULL,
    materiale_extra      TEXT         NULL,
    registrata_come      ENUM('attivita','uscita') NULL,
    id_registrata        CHAR(36)     NULL,
    creata_il            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    modificata_il        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_pianificazione),
    KEY pianificazione_data_idx (data_inizio),
    KEY pianificazione_progetto_idx (id_progetto),
    KEY pianificazione_socio_idx (id_socio),
    CONSTRAINT pianificazione_date_ok
        CHECK (data_fine IS NULL OR data_inizio IS NULL OR data_fine >= data_inizio),
    CONSTRAINT pianificazione_id_progetto_fkey FOREIGN KEY (id_progetto)
        REFERENCES progetti (id_progetto) ON DELETE SET NULL,
    CONSTRAINT pianificazione_id_socio_fkey FOREIGN KEY (id_socio)
        REFERENCES soci (id_socio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pianificazione_materiale (
    id_riga            CHAR(36)    NOT NULL,
    id_pianificazione  CHAR(36)    NOT NULL,
    codice_articolo    VARCHAR(50) NOT NULL,
    quantita           INT         NOT NULL,
    PRIMARY KEY (id_riga),
    UNIQUE KEY pianificazione_materiale_pian_art_key (id_pianificazione, codice_articolo),
    KEY pianificazione_materiale_art_idx (codice_articolo),
    CONSTRAINT pianificazione_materiale_quantita_check CHECK (quantita > 0),
    CONSTRAINT pianificazione_materiale_codice_articolo_fkey FOREIGN KEY (codice_articolo)
        REFERENCES materiale (codice_articolo) ON UPDATE CASCADE,
    CONSTRAINT pianificazione_materiale_id_pianificazione_fkey FOREIGN KEY (id_pianificazione)
        REFERENCES pianificazione (id_pianificazione) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  PARTECIPANTI
--  Nell'originale ogni scheda aveva tre array paralleli (id_partecipanti,
--  ospiti_partecipanti, soci_partecipanti) tenuti allineati da un trigger,
--  più un secondo trigger che riscriveva i nomi quando un socio cambiava
--  cognome. Qui è una riga per partecipante: o un socio (id_socio) o un
--  ospite (nome_ospite), mai tutti e due. L'elenco dei nomi si ottiene con
--  una JOIN su soci, quindi un cambio di nome si vede ovunque da sé, e la
--  chiave esterna impedisce di eliminare un socio che ha partecipato.
--
--  Ogni riga appartiene a una sola scheda: una delle quattro colonne
--  id_attivita / id_uscita / id_progetto / id_pianificazione è valorizzata.
--  MySQL 8 non ammette un CHECK su colonne con ON DELETE CASCADE, quindi
--  questa regola la garantisce il PHP (vedi docs/ANALISI.md).
-- ----------------------------------------------------------------------------
CREATE TABLE partecipanti (
    id_partecipante    BIGINT       NOT NULL AUTO_INCREMENT,
    id_attivita        CHAR(36)     NULL,
    id_uscita          CHAR(36)     NULL,
    id_progetto        CHAR(36)     NULL,
    id_pianificazione  CHAR(36)     NULL,
    posizione          SMALLINT     NOT NULL DEFAULT 0,
    id_socio           INT          NULL,
    nome_ospite        VARCHAR(204) NULL,
    PRIMARY KEY (id_partecipante),
    UNIQUE KEY partecipanti_attivita_socio_key        (id_attivita, id_socio),
    UNIQUE KEY partecipanti_attivita_ospite_key       (id_attivita, nome_ospite),
    UNIQUE KEY partecipanti_uscita_socio_key          (id_uscita, id_socio),
    UNIQUE KEY partecipanti_uscita_ospite_key         (id_uscita, nome_ospite),
    UNIQUE KEY partecipanti_progetto_socio_key        (id_progetto, id_socio),
    UNIQUE KEY partecipanti_progetto_ospite_key       (id_progetto, nome_ospite),
    UNIQUE KEY partecipanti_pianificazione_socio_key  (id_pianificazione, id_socio),
    UNIQUE KEY partecipanti_pianificazione_ospite_key (id_pianificazione, nome_ospite),
    KEY partecipanti_id_socio_idx (id_socio),
    CONSTRAINT partecipanti_socio_o_ospite
        CHECK ((id_socio IS NULL) <> (nome_ospite IS NULL)),
    CONSTRAINT partecipanti_id_attivita_fkey FOREIGN KEY (id_attivita)
        REFERENCES attivita (id_attivita) ON DELETE CASCADE,
    CONSTRAINT partecipanti_id_uscita_fkey FOREIGN KEY (id_uscita)
        REFERENCES uscite_di_progetto (id_uscita) ON DELETE CASCADE,
    CONSTRAINT partecipanti_id_progetto_fkey FOREIGN KEY (id_progetto)
        REFERENCES progetti (id_progetto) ON DELETE CASCADE,
    CONSTRAINT partecipanti_id_pianificazione_fkey FOREIGN KEY (id_pianificazione)
        REFERENCES pianificazione (id_pianificazione) ON DELETE CASCADE,
    CONSTRAINT partecipanti_id_socio_fkey FOREIGN KEY (id_socio)
        REFERENCES soci (id_socio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
--  MOVIMENTAZIONE DEL MATERIALE
--  Un trasferimento è "il socio X preleva tramite il magazziniere Y per
--  l'attività/progetto Z"; le righe di dettaglio sono le consegne e le
--  riconsegne. La somma di numero_per_in_giro per destinazione e articolo
--  non deve mai scendere sotto zero: nell'originale era un trigger differito
--  a fine transazione, qui lo controlla il PHP prima del COMMIT.
-- ============================================================================
CREATE TABLE trasferimento_materiale_attivita (
    id_trasferimento_materiale_attivita  CHAR(36) NOT NULL,
    id_attivita                          CHAR(36) NOT NULL,
    id_magazziniere                      INT      NULL,
    id_socio                             INT      NULL,
    PRIMARY KEY (id_trasferimento_materiale_attivita),
    KEY trasferimento_materiale_attivita_attivita_idx (id_attivita),
    CONSTRAINT trasferimento_materiale_attivita_id_attivita_fkey FOREIGN KEY (id_attivita)
        REFERENCES attivita (id_attivita) ON DELETE CASCADE,
    CONSTRAINT trasferimento_materiale_attivita_id_magazziniere_fkey FOREIGN KEY (id_magazziniere)
        REFERENCES magazzinieri (id_magazziniere),
    CONSTRAINT trasferimento_materiale_attivita_id_socio_fkey FOREIGN KEY (id_socio)
        REFERENCES soci (id_socio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dettaglio_trasferimento_attivita (
    id_dettaglio_attivita                CHAR(36)    NOT NULL,
    id_trasferimento_materiale_attivita  CHAR(36)    NOT NULL,
    data_trasferimento_materiale         DATE        NULL,
    ingresso_uscita                      ENUM('Consegna','Riconsegna') NULL,
    codice_articolo                      VARCHAR(50) NULL,
    pezzi_consegnati                     INT         NULL DEFAULT 0,
    pezzi_restituiti                     INT         NULL DEFAULT 0,
    numero_per_in_giro                   INT AS (
        CASE WHEN ingresso_uscita = 'Consegna' THEN COALESCE(pezzi_consegnati, 0)
             ELSE 0 - COALESCE(pezzi_restituiti, 0) END) STORED,
    PRIMARY KEY (id_dettaglio_attivita),
    KEY dettaglio_trasferimento_attivita_codice_articolo_idx (codice_articolo),
    KEY dettaglio_trasferimento_attivita_trasf_idx (id_trasferimento_materiale_attivita),
    CONSTRAINT dettaglio_trasferimento_attivita_codice_articolo_fkey FOREIGN KEY (codice_articolo)
        REFERENCES materiale (codice_articolo) ON UPDATE CASCADE,
    CONSTRAINT dettaglio_trasferimento_attivita_trasf_fkey FOREIGN KEY (id_trasferimento_materiale_attivita)
        REFERENCES trasferimento_materiale_attivita (id_trasferimento_materiale_attivita) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE trasferimento_materiale_progetto (
    id_trasferimento_materiale_progetto  CHAR(36) NOT NULL,
    id_progetto                          CHAR(36) NULL,
    id_magazziniere                      INT      NULL,
    id_socio                             INT      NULL,
    PRIMARY KEY (id_trasferimento_materiale_progetto),
    KEY trasferimento_materiale_progetto_id_magazziniere_idx (id_magazziniere),
    KEY trasferimento_materiale_progetto_id_progetto_idx (id_progetto),
    KEY trasferimento_materiale_progetto_id_socio_idx (id_socio),
    CONSTRAINT trasferimento_materiale_progetto_id_magazziniere_fkey FOREIGN KEY (id_magazziniere)
        REFERENCES magazzinieri (id_magazziniere),
    CONSTRAINT trasferimento_materiale_progetto_id_progetto_fkey FOREIGN KEY (id_progetto)
        REFERENCES progetti (id_progetto),
    CONSTRAINT trasferimento_materiale_progetto_id_socio_fkey FOREIGN KEY (id_socio)
        REFERENCES soci (id_socio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dettaglio_trasferimento_progetti (
    id_dettaglio_progetto                CHAR(36)    NOT NULL,
    id_trasferimento_materiale_progetto  CHAR(36)    NULL,
    data_trasferimento_materiale         DATE        NULL,
    ingresso_uscita                      ENUM('Consegna','Riconsegna') NULL,
    codice_articolo                      VARCHAR(50) NULL,
    pezzi_consegnati                     INT         NULL DEFAULT 0,
    pezzi_restituiti                     INT         NULL DEFAULT 0,
    numero_per_in_giro                   INT AS (
        CASE WHEN ingresso_uscita = 'Consegna' THEN COALESCE(pezzi_consegnati, 0)
             ELSE 0 - COALESCE(pezzi_restituiti, 0) END) STORED,
    PRIMARY KEY (id_dettaglio_progetto),
    KEY dettaglio_trasferimento_progetti_trasf_idx (id_trasferimento_materiale_progetto),
    KEY dettaglio_trasferimento_progetti_codice_articolo_idx (codice_articolo),
    CONSTRAINT dettaglio_trasferimento_progetti_codice_articolo_fkey FOREIGN KEY (codice_articolo)
        REFERENCES materiale (codice_articolo) ON UPDATE CASCADE,
    CONSTRAINT dettaglio_trasferimento_progetti_trasf_fkey FOREIGN KEY (id_trasferimento_materiale_progetto)
        REFERENCES trasferimento_materiale_progetto (id_trasferimento_materiale_progetto) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
--  COPIE DI SICUREZZA
--  Una copia è il contenuto di tutte le tabelle in JSON. Se ne tengono le
--  ultime 10. Le crea e le legge solo un admin.
-- ============================================================================
CREATE TABLE backup_dati (
    id            BIGINT      NOT NULL AUTO_INCREMENT,
    creato_il     DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    versione_app  VARCHAR(20) NULL,
    righe         INT         NOT NULL DEFAULT 0,
    contenuto     LONGTEXT    NOT NULL,
    PRIMARY KEY (id),
    CONSTRAINT backup_dati_contenuto_json CHECK (JSON_VALID(contenuto))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET foreign_key_checks = 1;

-- ============================================================================
--  IMPOSTAZIONI INIZIALI
--  Nome, colori e permessi del magazzino si cambiano poi dalla pagina
--  Configurazione; le tipologie dalla pagina Tipologie articoli.
-- ============================================================================
INSERT INTO configurazione_gruppo (id) VALUES (1);

INSERT INTO configurazione_permessi (chiave, livello, descrizione) VALUES
  ('tipi_articolo',  'admin',              'Gestire i tipi di articolo'),
  ('articoli',       'admin_magazzinieri', 'Creare, modificare ed eliminare articoli'),
  ('carico_scarico', 'admin_magazzinieri', 'Registrare carico e scarico'),
  ('movimentazione', 'admin_magazzinieri', 'Movimentare materiale su attività e progetti');

INSERT INTO tipologia_materiale (codice_tipologia, tipologia) VALUES
  ('NCRACC', 'Ancoraggio acciaio'),
  ('NCRACI', 'Ancoraggio acciaio inox'),
  ('NCRALL', 'Ancoraggio alluminio'),
  ('CRRFSS', 'Carrucola flange fisse'),
  ('DPICSC', 'Casco'),
  ('CRDDNM', 'Corda dinamica'),
  ('CRDSTT', 'Corda statica'),
  ('CDNKVL', 'Cordino in kevlar'),
  ('DPICRL', 'Croll'),
  ('DPIDSC', 'Discensore'),
  ('FTTNYL', 'Fettuccia in nylon'),
  ('DPIFRN', 'Freno discensore'),
  ('DPIMBR', 'Imbrago'),
  ('DPILNG', 'Longe'),
  ('DPIMNG', 'Maniglia'),
  ('MSCACC', 'Moschettone acciaio'),
  ('MSCALL', 'Moschettone alluminio'),
  ('DPIPDL', 'Pedale'),
  ('SCCTBL', 'Sacco tubolare');

INSERT INTO schema_versione (versione, note)
VALUES ('0.1.0', 'Installazione iniziale, schema equivalente a GIC 1.3.4');

-- Verifica finale: deve dare 23 tabelle
SELECT 'OK: installazione completata' AS esito,
       (SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE') AS tabelle;
