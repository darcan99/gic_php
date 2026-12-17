-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/008_magazzino.sql
--  Descrizione ..: Motivo degli scarichi di magazzino (rotto, perso,
--                  scaduto, ritirato per controllo, altro) e vita in anni di
--                  ogni tipologia, per sapere quali articoli sono scaduti o
--                  in scadenza. Si applica da sé (Schema::aggiorna): il
--                  segno è l'ultima colonna aggiunta.
--  Versione .....: 0.17.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ----------------------------------------------------------------------------
--  CRONOLOGIA
--  0.17.0 2026-12-17  D.Candela  Prima stesura.
-- ============================================================================

-- Vita in anni, contata dall'anno di fabbricazione (o di acquisto se manca).
-- NULL = nessun limite.
ALTER TABLE tipologia_materiale
    ADD COLUMN vita_anni TINYINT UNSIGNED NULL AFTER tipologia,
    ADD CONSTRAINT tipologia_materiale_vita_check CHECK (vita_anni IS NULL OR vita_anni BETWEEN 1 AND 50);

-- Perché si scaricano dei pezzi. Gli scarichi registrati prima restano senza
-- motivo («non indicato»); un carico non ne ha mai.
ALTER TABLE carico_scarico_magazzino
    ADD COLUMN nota_scarico VARCHAR(255) NULL AFTER data_scarico,
    ADD COLUMN motivo_scarico ENUM('rotto','perso','scaduto','controllo','altro') NULL AFTER data_scarico,
    ADD CONSTRAINT carico_scarico_motivo_check CHECK (motivo_scarico IS NULL OR carico_scarico = 'Scarico');
