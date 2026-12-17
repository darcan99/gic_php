-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/006_email.sql
--  Descrizione ..: Invio delle email (convocazioni): impostazioni del
--                  server di posta e registro degli invii. Si applica da sé
--                  (Schema::aggiorna).
--  Versione .....: 0.14.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.14.0 2026-12-17  D.Candela  Prima stesura.
-- ============================================================================

-- Una riga. modo: 'spento' (nessun invio), 'mail' (la funzione mail() di
-- PHP, cioè il server di posta dell'hosting), 'smtp' (un server SMTP con
-- utente e password). La password è cifrata con il segreto di config.php
-- e non entra nelle copie di sicurezza. indirizzo_app: l'indirizzo con cui i
-- soci aprono GIC-PHP, per il collegamento nelle email.
CREATE TABLE IF NOT EXISTS email_impostazioni (
    id                     TINYINT      NOT NULL,
    modo                   ENUM('spento','mail','smtp') NOT NULL DEFAULT 'spento',
    mittente_email         VARCHAR(254) NULL,
    mittente_nome          VARCHAR(150) NULL,
    rispondi_a             VARCHAR(254) NULL,
    indirizzo_app          VARCHAR(255) NULL,
    smtp_host              VARCHAR(255) NULL,
    smtp_porta             INT          NOT NULL DEFAULT 587,
    smtp_sicurezza         ENUM('starttls','ssl','nessuna') NOT NULL DEFAULT 'starttls',
    smtp_utente            VARCHAR(254) NULL,
    smtp_password_cifrata  VARCHAR(600) NULL,
    PRIMARY KEY (id),
    CONSTRAINT email_impostazioni_una CHECK (id = 1),
    CONSTRAINT email_impostazioni_porta CHECK (smtp_porta BETWEEN 1 AND 65535)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO email_impostazioni (id) VALUES (1);

-- Registro: un messaggio per riga, riuscito o no. Nome, indirizzo e oggetto
-- sono copiati: il registro resta leggibile anche se socio o riunione
-- spariscono.
CREATE TABLE IF NOT EXISTS email_invii (
    id_invio      CHAR(36)     NOT NULL,
    tipo          ENUM('convocazione','prova') NOT NULL,
    id_riunione   CHAR(36)     NULL,
    id_socio      INT          NULL,
    nome          VARCHAR(204) NULL,
    destinatario  VARCHAR(254) NOT NULL,
    oggetto       VARCHAR(255) NOT NULL,
    esito         ENUM('inviata','errore') NOT NULL,
    errore        VARCHAR(500) NULL,
    inviata_il    DATETIME     NOT NULL,
    inviata_da    VARCHAR(254) NULL,
    PRIMARY KEY (id_invio),
    KEY email_invii_riunione_idx (id_riunione, esito),
    KEY email_invii_data_idx (inviata_il),
    CONSTRAINT email_invii_riunione_fk FOREIGN KEY (id_riunione) REFERENCES riunioni (id_riunione) ON DELETE SET NULL,
    CONSTRAINT email_invii_socio_fk FOREIGN KEY (id_socio) REFERENCES soci (id_socio) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'OK: email installata' AS esito;
