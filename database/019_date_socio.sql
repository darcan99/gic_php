-- ============================================================================
--  GIC-PHP — Gestionale per gruppi speleologici
-- ============================================================================
--  File .........: database/019_date_socio.sql
--  Descrizione ..: Data precisa di ammissione e di cessazione del socio, accanto
--                  all'anno: dove il giorno non si sa, resta l'anno.
--  Versione .....: 0.40.0
--  Sviluppatore .: Dario Candela <darcan99@gmail.com>
--  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
-- ============================================================================

ALTER TABLE soci
    ADD COLUMN data_associazione DATE NULL,
    ADD CONSTRAINT soci_data_associazione_check CHECK (data_associazione IS NULL OR (anno_di_associazione IS NOT NULL AND YEAR(data_associazione) = anno_di_associazione));

-- Per ultima: dalla sua colonna si capisce che lo script è già passato.
ALTER TABLE soci_periodi_attivita
    ADD COLUMN data_inizio DATE NULL,
    ADD COLUMN data_fine DATE NULL,
    ADD CONSTRAINT soci_periodi_data_inizio_check CHECK (data_inizio IS NULL OR YEAR(data_inizio) = anno_inizio),
    ADD CONSTRAINT soci_periodi_data_fine_check CHECK (data_fine IS NULL OR (anno_fine IS NOT NULL AND YEAR(data_fine) = anno_fine)),
    ADD CONSTRAINT soci_periodi_date_check CHECK (data_inizio IS NULL OR data_fine IS NULL OR data_fine >= data_inizio);

SELECT 'OK: date di ammissione e cessazione installate' AS esito;
