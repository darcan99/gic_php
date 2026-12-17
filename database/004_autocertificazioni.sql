-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/004_autocertificazioni.sql
--  Descrizione ..: Rimborsi ai volontari su autocertificazione, senza
--                  scontrino (art. 17, comma 4, D.Lgs. 117/2017): la
--                  delibera, le tipologie ammesse e i limiti nelle
--                  impostazioni; la spesa autocertificata nelle note spese.
--                  Si applica da sé (Schema::aggiorna) quando manca la
--                  colonna note_spese_righe.autocertificata.
--  Versione .....: 0.12.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.12.0 2026-12-17  D.Candela  Prima stesura.
-- ============================================================================

-- Le tipologie sono una per riga. I limiti di legge (10 € al giorno e 150 €
-- al mese) sono anche i massimi: la delibera può solo abbassarli.
ALTER TABLE contabilita_impostazioni
    ADD COLUMN autocert_attive        TINYINT(1)    NOT NULL DEFAULT 0,
    ADD COLUMN autocert_delibera      VARCHAR(255)  NOT NULL DEFAULT '',
    ADD COLUMN autocert_tipologie     TEXT          NULL,
    ADD COLUMN autocert_limite_giorno DECIMAL(6,2)  NOT NULL DEFAULT 10.00,
    ADD COLUMN autocert_limite_mese   DECIMAL(7,2)  NOT NULL DEFAULT 150.00,
    ADD CONSTRAINT autocert_limiti_check CHECK (autocert_limite_giorno > 0 AND autocert_limite_giorno <= 10
                                                AND autocert_limite_mese > 0 AND autocert_limite_mese <= 150);

-- Una spesa autocertificata non ha scontrino né articolo di magazzino: ha
-- la tipologia ammessa dalla delibera, copiata com'era al momento.
ALTER TABLE note_spese_righe
    ADD COLUMN autocertificata TINYINT(1)   NOT NULL DEFAULT 0 AFTER documento,
    ADD COLUMN tipologia       VARCHAR(150) NULL AFTER autocertificata,
    ADD CONSTRAINT note_spese_righe_autocert_check CHECK (autocertificata = 0 OR (tipologia IS NOT NULL AND pezzi IS NULL));

SELECT 'OK: autocertificazioni installate' AS esito;
