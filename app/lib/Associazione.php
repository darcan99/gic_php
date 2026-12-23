<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/lib/Associazione.php
 *  Descrizione ..: Dati associativi: anagrafica dell'associazione, tipologie di
 *                  socio con la quota annuale (R-QUO-1) e affiliazioni ad altri
 *                  enti con il costo annuale (R-AFF-1…3). Li vedono tutti i
 *                  soci; li cambia chi gestisce la contabilità.
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.28.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

final class Associazione
{
    public const STATI = ['attiva' => 'Attiva', 'in_corso' => 'Domanda in corso', 'cessata' => 'Cessata'];

    /** La quota di affiliazione va fra le uscite diverse delle attività di interesse generale. */
    private const VOCE_AFFILIAZIONE = 'U-A5';

    // ------------------------------------------------------------ dati

    /** Denominazione, codice fiscale, recapiti… @return array<string,mixed> */
    public static function dati(): array
    {
        Permessi::esigiAccesso();
        return Ricevute::impostazioni();
    }

    /** @param array<string,mixed> $d @throws RegolaEccezione */
    public static function salvaDati(array $d): void
    {
        Permessi::esigiContabile();
        $piva = str_replace(' ', '', trim((string) ($d['partita_iva'] ?? '')));
        if ($piva !== '' && !preg_match('/^\d{11}$/', $piva)) {
            throw new RegolaEccezione('La partita IVA è di 11 cifre.');
        }
        $email = static function (string $campo, string $nome) use ($d): string {
            $v = trim((string) ($d[$campo] ?? ''));
            if ($v !== '' && (mb_strlen($v) > 255 || filter_var($v, FILTER_VALIDATE_EMAIL) === false)) {
                throw new RegolaEccezione("$nome non è un indirizzo valido.");
            }
            return $v;
        };
        $sito = Campi::link($d['sito'] ?? '') ?? '';
        Db::esegui('UPDATE contabilita_impostazioni SET denominazione = ?, codice_fiscale = ?, partita_iva = ?, sede = ?, iscrizione_runts = ?,
                        data_costituzione = ?, email = ?, pec = ?, telefono = ?, sito = ?, iban = ? WHERE id = 1', [
            Campi::testo($d['denominazione'] ?? '', 200, 'Denominazione') ?? '',
            Ricevute::codiceFiscale($d['codice_fiscale'] ?? '', 'dell\'ente') ?? '',
            $piva,
            Campi::testo($d['sede'] ?? '', 255, 'Sede') ?? '',
            Campi::testo($d['iscrizione_runts'] ?? '', 100, 'Iscrizione al RUNTS') ?? '',
            Campi::data($d['data_costituzione'] ?? '', 'La data di costituzione non è valida.', false),
            $email('email', 'L\'email'),
            $email('pec', 'La PEC'),
            Campi::testo($d['telefono'] ?? '', 50, 'Telefono') ?? '',
            Campi::testo($sito, 255, 'Sito') ?? '',
            self::iban($d['iban'] ?? ''),
        ]);
    }

    /** Un IBAN si controlla con il resto 97: scoprire qui la cifra sbagliata evita bonifici persi. */
    private static function iban(mixed $valore): string
    {
        $v = strtoupper((string) preg_replace('/\s+/', '', (string) $valore));
        if ($v === '') {
            return '';
        }
        $errore = new RegolaEccezione('L\'IBAN non è valido: ricontrolla lettere e cifre.');
        if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $v) || (str_starts_with($v, 'IT') && strlen($v) !== 27)) {
            throw $errore;
        }
        $resto = 0;
        foreach (str_split(substr($v, 4) . substr($v, 0, 4)) as $c) {
            foreach (str_split(ctype_digit($c) ? $c : (string) (ord($c) - 55)) as $cifra) {
                $resto = ($resto * 10 + (int) $cifra) % 97;
            }
        }
        if ($resto !== 1) {
            throw $errore;
        }
        return $v;
    }

    /** Vuoto: non ancora stabilito. Zero è ammesso, un importo negativo no. */
    private static function costoAnnuale(mixed $valore, string $cosa): ?string
    {
        if (trim((string) $valore) === '') {
            return null;
        }
        $v = Contabilita::importo($valore, $cosa, true);
        if (str_starts_with($v, '-')) {
            throw new RegolaEccezione("$cosa non può essere negativo.");
        }
        return $v;
    }

    // ------------------------------------------------ tipologie di socio

    /** @return list<array<string,mixed>> con il numero di soci di ognuna */
    public static function tipologie(): array
    {
        Permessi::esigiAccesso();
        return Db::righe('SELECT t.*, (SELECT COUNT(*) FROM soci s WHERE s.id_tipologia = t.id_tipologia) AS soci,
                                 (SELECT COUNT(*) FROM soci s WHERE s.id_tipologia = t.id_tipologia AND s.attivo = 1) AS soci_attivi
                            FROM tipologie_socio t ORDER BY t.id_tipologia');
    }

    /** Quella che si propone per un socio nuovo: la prima dell'elenco. */
    public static function tipologiaDiSerie(): ?int
    {
        $id = Db::valore('SELECT MIN(id_tipologia) FROM tipologie_socio');
        return $id === null ? null : (int) $id;
    }

    /** Quota vuota: da impostare. Zero: non dovuta. @throws RegolaEccezione */
    public static function salvaTipologia(?int $id, mixed $nome, mixed $quota): void
    {
        Permessi::esigiContabile();
        $nome = Campi::testo($nome, 60, 'Tipologia') ?? throw new RegolaEccezione('Scrivi il nome della tipologia.');
        $quota = self::costoAnnuale($quota, 'La quota annuale');
        if (Db::valore('SELECT 1 FROM tipologie_socio WHERE nome = ? AND id_tipologia <> ?', [$nome, $id ?? 0])) {
            throw new RegolaEccezione("Esiste già la tipologia «{$nome}».");
        }
        if ($id === null) {
            Db::esegui('INSERT INTO tipologie_socio (nome, quota) VALUES (?, ?)', [$nome, $quota]);
            return;
        }
        if (Db::valore('SELECT 1 FROM tipologie_socio WHERE id_tipologia = ?', [$id]) === null) {
            throw new RegolaEccezione('Tipologia non trovata.');
        }
        Db::esegui('UPDATE tipologie_socio SET nome = ?, quota = ? WHERE id_tipologia = ?', [$nome, $quota, $id]);
    }

    /** @throws RegolaEccezione */
    public static function eliminaTipologia(int $id): void
    {
        Permessi::esigiContabile();
        if (Db::valore('SELECT 1 FROM soci WHERE id_tipologia = ? LIMIT 1', [$id])) {
            throw new RegolaEccezione('Ci sono soci di questa tipologia: prima cambiala nelle loro schede.');
        }
        if ((int) Db::valore('SELECT COUNT(*) FROM tipologie_socio') <= 1) {
            throw new RegolaEccezione('Serve almeno una tipologia di socio.');
        }
        Db::esegui('DELETE FROM tipologie_socio WHERE id_tipologia = ?', [$id]);
    }

    // ------------------------------------------------------ affiliazioni

    /**
     * Le affiliazioni con la situazione dell'anno: «pagata», «da_pagare»,
     * «gratuita» (costo zero) o «no» (cessata, domanda in corso, non ancora iniziata).
     *
     * @return list<array<string,mixed>>
     */
    public static function affiliazioni(int $anno): array
    {
        Permessi::esigiAccesso();
        $righe = Db::righe('SELECT a.*, p.id_movimento, m.importo AS pagato, m.data AS pagato_il
                              FROM affiliazioni a
                              LEFT JOIN affiliazioni_pagamenti p ON p.id_affiliazione = a.id_affiliazione AND p.anno = ?
                              LEFT JOIN contabilita_movimenti m ON m.id_movimento = p.id_movimento
                             ORDER BY a.stato, a.sigla', [$anno]);
        foreach ($righe as &$r) {
            $r['situazione'] = match (true) {
                $r['id_movimento'] !== null => 'pagata',
                $r['stato'] !== 'attiva' || ($r['dal_anno'] !== null && (int) $r['dal_anno'] > $anno) => 'no',
                $r['costo'] !== null && (float) $r['costo'] === 0.0 => 'gratuita',
                default => 'da_pagare',
            };
        }
        return $righe;
    }

    /** @return array<string,mixed>|null con i pagamenti, dal più recente */
    public static function affiliazione(int $id): ?array
    {
        Permessi::esigiAccesso();
        $a = Db::riga('SELECT * FROM affiliazioni WHERE id_affiliazione = ?', [$id]);
        if ($a !== null) {
            $a['pagamenti'] = Db::righe('SELECT p.anno, p.id_movimento, m.data, m.importo FROM affiliazioni_pagamenti p
                                           JOIN contabilita_movimenti m ON m.id_movimento = p.id_movimento
                                          WHERE p.id_affiliazione = ? ORDER BY p.anno DESC', [$id]);
        }
        return $a;
    }

    /** @param array<string,mixed> $d @throws RegolaEccezione */
    public static function salvaAffiliazione(?int $id, array $d): int
    {
        Permessi::esigiContabile();
        $sigla = Campi::testo($d['sigla'] ?? '', 20, 'Sigla') ?? throw new RegolaEccezione('Scrivi la sigla dell\'ente.');
        $nome = Campi::testo($d['nome'] ?? '', 150, 'Nome') ?? throw new RegolaEccezione('Scrivi il nome dell\'ente.');
        $stato = (string) ($d['stato'] ?? '');
        if (!isset(self::STATI[$stato])) {
            throw new RegolaEccezione('Scegli lo stato dell\'affiliazione.');
        }
        $dal = trim((string) ($d['dal_anno'] ?? ''));
        if ($dal !== '' && (!ctype_digit($dal) || (int) $dal < 1900 || (int) $dal > (int) date('Y') + 1)) {
            throw new RegolaEccezione('L\'anno di affiliazione non è valido.');
        }
        $costo = self::costoAnnuale($d['costo'] ?? '', 'Il costo annuale');
        if (Db::valore('SELECT 1 FROM affiliazioni WHERE sigla = ? AND id_affiliazione <> ?', [$sigla, $id ?? 0])) {
            throw new RegolaEccezione("L'affiliazione «{$sigla}» c'è già.");
        }
        $valori = [$sigla, $nome, $stato, Campi::testo($d['codice'] ?? '', 50, 'Numero di affiliazione'), $dal === '' ? null : (int) $dal, $costo,
                   Campi::testo($d['note'] ?? '', 5000, 'Note')];
        if ($id === null) {
            Db::esegui('INSERT INTO affiliazioni (sigla, nome, stato, codice, dal_anno, costo, note) VALUES (?, ?, ?, ?, ?, ?, ?)', $valori);
            return (int) Db::pdo()->lastInsertId();
        }
        if (Db::valore('SELECT 1 FROM affiliazioni WHERE id_affiliazione = ?', [$id]) === null) {
            throw new RegolaEccezione('Affiliazione non trovata.');
        }
        Db::esegui('UPDATE affiliazioni SET sigla = ?, nome = ?, stato = ?, codice = ?, dal_anno = ?, costo = ?, note = ? WHERE id_affiliazione = ?', [...$valori, $id]);
        return $id;
    }

    /**
     * R-AFF-2: il pagamento di un anno è un'uscita della prima nota. Pagare
     * una domanda in corso la rende attiva.
     *
     * @param array<string,mixed> $d anno, importo, data, id_conto, metodo
     * @throws RegolaEccezione
     */
    public static function paga(int $id, array $d): void
    {
        Permessi::esigiContabile();
        $anno = trim((string) ($d['anno'] ?? ''));
        if (!ctype_digit($anno) || (int) $anno < 1990 || (int) $anno > (int) date('Y') + 1) {
            throw new RegolaEccezione('L\'anno della quota di affiliazione non è valido.');
        }
        $anno = (int) $anno;
        if (!isset(Contabilita::METODI[(string) ($d['metodo'] ?? '')])) {
            throw new RegolaEccezione('Indica come è stata pagata.');
        }
        Db::transazione(static function () use ($id, $d, $anno): void {
            $a = Db::riga('SELECT * FROM affiliazioni WHERE id_affiliazione = ? FOR UPDATE', [$id]) ?? throw new RegolaEccezione('Affiliazione non trovata.');
            if ($a['stato'] === 'cessata') {
                throw new RegolaEccezione('L\'affiliazione è cessata: se è ripresa, prima riportala ad «Attiva».');
            }
            if (Db::valore('SELECT 1 FROM affiliazioni_pagamenti WHERE id_affiliazione = ? AND anno = ?', [$id, $anno])) {
                throw new RegolaEccezione("La quota {$a['sigla']} $anno è già pagata.");
            }
            $mov = Contabilita::salvaMovimento(null, [
                'tipo' => 'uscita', 'data' => $d['data'] ?? '', 'importo' => $d['importo'] ?? '', 'voce' => self::VOCE_AFFILIAZIONE,
                'id_conto' => $d['id_conto'] ?? 0, 'descrizione' => "Affiliazione {$a['sigla']} $anno", 'controparte' => $a['nome'],
                'metodo' => $d['metodo'],
            ]);
            Db::esegui('INSERT INTO affiliazioni_pagamenti (id_affiliazione, anno, id_movimento) VALUES (?, ?, ?)', [$id, $anno, $mov]);
            Db::esegui("UPDATE affiliazioni SET stato = 'attiva', dal_anno = COALESCE(dal_anno, ?) WHERE id_affiliazione = ?", [$anno, $id]);
        });
    }

    /** R-AFF-3. @throws RegolaEccezione */
    public static function eliminaAffiliazione(int $id): void
    {
        Permessi::esigiContabile();
        if (Db::valore('SELECT 1 FROM affiliazioni_pagamenti WHERE id_affiliazione = ? LIMIT 1', [$id])) {
            throw new RegolaEccezione('Ci sono pagamenti registrati: segnala come «Cessata» invece di eliminarla.');
        }
        Db::esegui('DELETE FROM affiliazioni WHERE id_affiliazione = ?', [$id]);
    }
}
