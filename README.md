# GIC-PHP

Gestionale gratuito e open source per gruppi speleologici: soci, attività e
progetti, pianificazione, magazzino del materiale (chi ha preso cosa e quando
lo riporta) e rendiconto annuale.

È la riscrittura in **PHP + MySQL** di
[Gestionale Speleo (GIC)](https://github.com/poporni/GIC-gestionale-speleo) di
POPORNI, nato in React + Supabase. Lo scopo è farlo girare su un normale
hosting condiviso: niente servizi esterni, niente Node, niente compilazione.

## Stato

**In costruzione.** Per ora c'è lo schema del database, provato su MariaDB
10.4. L'applicativo PHP verrà dopo.

| Parte | Stato |
| --- | --- |
| Schema MySQL (`database/001_installazione.sql`) | fatto, 60 prove superate |
| Mappa delle regole dell'originale (`docs/ANALISI.md`) | fatta |
| Accesso, utenti e permessi | da fare |
| Soci, attività, progetti, pianificazione | da fare |
| Magazzino e movimentazione | da fare |
| Rendiconto ed esportazioni | da fare |
| Importazione da un'installazione Supabase | da fare |

## Requisiti

- PHP 8.1 o successivo con PDO MySQL
- MySQL 8.0.16+ oppure MariaDB 10.4+

Il database usa solo tabelle, chiavi e vincoli: niente trigger, viste o
procedure. Si installa quindi anche dove l'hosting non dà quei privilegi.

## Installare lo schema

Su un database vuoto in utf8mb4, da phpMyAdmin (Importa) oppure:

```
mysql -u UTENTE -p NOME_DATABASE < database/001_installazione.sql
```

L'ultima riga deve dire `OK: installazione completata` con 23 tabelle.

## Provare lo schema

Lo script crea un database usa e getta, ci installa lo schema, verifica che i
vincoli respingano i dati sbagliati e poi lo elimina. Non usarlo su un server
di produzione.

```
php strumenti/prova_schema.php 127.0.0.1 3306 root
```

## Struttura

| Cartella | Contenuto |
| --- | --- |
| `database/` | Script di installazione dello schema |
| `docs/` | Analisi: decisioni e mappa di ogni regola dell'originale |
| `strumenti/` | Script da riga di comando (prove) |

## Licenza

GIC-PHP è un'opera derivata da Gestionale Speleo (GIC),
Copyright (C) 2026 POPORNI, e ne mantiene la licenza:
**GNU Affero General Public License v3.0** (AGPL-3.0). Chi pubblica una
versione modificata, anche solo come sito web, deve rendere disponibile agli
utenti il codice sorgente della propria versione con la stessa licenza. Il
testo completo è in [LICENSE](LICENSE).

Riscrittura in PHP: Dario Candela.
