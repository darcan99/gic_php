# Cronologia

## 0.2.0 — 2026-12-16

Accesso, utenze e permessi. Dettagli e differenze dall'originale in
`docs/ANALISI.md` §8.

- **Installazione dal browser** (`installa.php`): schema, primo
  amministratore e `config.php` in un passo. Controlla i dati dell'admin
  prima di toccare il database, e riprende un tentativo interrotto.
- **Accesso** con email e password (`password_hash`), freno ai tentativi
  falliti (5 per email, 30 per IP, 15 minuti), stesso messaggio per email
  sconosciuta e password sbagliata.
- **Sessione** con solo l'id dell'utente e un'impronta della password: ruolo
  e socio si rileggono a ogni richiesta, quindi revoca, promozione e cambio
  password hanno effetto subito.
- **Cambio password** obbligatorio dopo una password temporanea; quello
  facoltativo chiede la password attuale.
- **Utenze** (solo admin): crea da un socio, reimposta la password, revoca,
  collega il proprio account a un socio. Un admin non può revocare sé stesso.
- **Permessi** di magazzino (`Permessi::ha()`) letti da
  `configurazione_permessi`, mostrati nella pagina iniziale.
- Barriere `.htaccess` su `app/`, `database/`, `docs/`, `prove/`,
  `strumenti/` e su `config.php`.
- `prove/prova-accesso.php`: 70 verifiche via HTTP su un'istanza usa e getta.
- Difetto trovato prima del rilascio: l'hash fittizio per le email
  inesistenti, scritto a mano, non era un bcrypt valido. `password_verify()`
  avrebbe risposto subito, e il tempo di risposta avrebbe rivelato quali
  email hanno un'utenza. Sostituito con un hash vero.

## 0.1.0 — 2026-12-16

- Schema MySQL/MariaDB equivalente a GIC 1.3.4: 23 tabelle, senza trigger,
  viste o procedure.
- Partecipanti in una tabella relazionale al posto degli array.
- Utenti in una sola tabella, pronta per login con `password_hash()`.
- `strumenti/prova_schema.php`: 60 prove sui vincoli.
- `docs/ANALISI.md`: dove finiscono in PHP le 51 regole di accesso, le 27
  funzioni, i 23 trigger e le 10 viste dell'originale.
