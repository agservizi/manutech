# AssistMe – Sistema di manutenzione PC

Web app dimostrativa per la gestione dell'assistenza remota in PHP nativo e Tailwind CSS, conforme ai requisiti di consenso esplicito e audit trail.

## Stack

- PHP 8.x (nessun framework) con routing minimale
- PDO + MySQL/MariaDB (schema in `database/schema.sql`)
- Sessioni sicure con cookie HttpOnly/SameSite Strict
- Tailwind CSS via CDN per la UI
- API REST + signalling WebSocket (server Node.js in `signalling/`)
- Storage file con nomi offuscati e scansione antivirus (ClamAV)
- Autenticazione a due fattori TOTP e tooling GDPR

## Avvio rapido

1. Copia `.env.example` in `.env` (o esporta le variabili nel tuo orchestratore) e personalizza credenziali DB, chiavi signalling, antivirus, STUN/TURN, GDPR.
2. Crea il database ed esegui lo script `database/schema.sql` (oppure `pwsh scripts/apply-schema.ps1` se hai il client `mysql` nel PATH).
3. Configura un host virtuale che punti alla cartella `public/` (obbligatorio HTTPS in produzione).
4. Assicurati che la cartella `storage/` sia scrivibile dall'utente del web server.
5. Avvia il server WebSocket in `signalling/` con `npm install && npm run start` e verifica che usi la stessa `SIGNALLING_SERVICE_KEY` del backend.
6. Esegui `php tests/run.php` per convalidare lint PHP e vettori TOTP.
7. Visita la home (`/`) per utilizzare la dashboard demo.

## Rotte principali

| Metodo | Rotta | Descrizione |
|--------|-------|-------------|
| POST | `/api/register` | Registrazione nuovo cliente |
| POST | `/api/login` | Autenticazione (session cookie) |
| GET | `/api/profile` | Profilo utente autenticato |
| POST | `/api/devices/register` | Associa device al cliente |
| POST | `/api/devices/heartbeat` | Ping periodico da helper device |
| GET | `/api/devices` | Lista dispositivi (scope per ruolo) |
| POST | `/api/tickets` | Crea ticket assistenza |
| GET | `/api/tickets` | Lista ticket |
| POST | `/api/tickets/{id}/status` | Aggiorna stato ticket (tecnico/admin) |
| POST | `/api/sessions/start` | Avvio sessione remota con consenso |
| POST | `/api/sessions/{id}/end` | Chiusura sessione |
| GET | `/api/sessions` | Storico sessioni per utente/tecnico |
| POST | `/api/signalling` | Pubblica messaggi signalling WebRTC |
| GET | `/api/signalling/{sessionId}?after=ID` | Riceve messaggi signalling |
| POST | `/api/signalling/token` | Genera token monouso per WebSocket |
| POST | `/api/file/upload` | Upload file sicuro (max 20 MB) |
| GET | `/api/file/{id}` | Download file autorizzato |
| GET | `/api/logs/session/{id}` | Audit trail per sessione |
| POST | `/api/2fa/setup` / `enable` / `disable` | Gestione TOTP per l'utente |
| GET | `/api/privacy/export` | Export dati personali (GDPR) |
| DELETE | `/api/privacy/delete` | Cancellazione account (GDPR) |

## Sicurezza

- Password hash con `password_hash()`
- Rate limiting session-based su login e API sensibili
- Regole CSP restrittive e blocco frame embedding
- Audit trail su tabelle `logs`, `signalling_messages` e `privacy_requests`
- File caricati con nomi random in `storage/files` e scansione antivirus ClamAV
- Endpoint signalling con verifiche di ruolo, token monouso e service key lato WebSocket
- Autenticazione a due fattori TOTP opzionale ma enforceable per gli utenti
- Tooling GDPR per export/cancellazione dati con logging e pulizia storage

## Signalling WebSocket & TURN

1. Porta il terminale nella cartella `signalling/` e installa le dipendenze:
	```bash
	npm install
	npm run start
	```
2. Imposta le variabili ambiente principali:
	- `SIGNAL_PORT`: porta del server WebSocket (default `4000`).
	- `SIGNAL_VERIFY_URL`: URL pubblico verso `/internal/signalling/token/consume` esposto dal backend PHP.
	- `SIGNAL_SERVICE_KEY`: deve coincidere con `SIGNALLING_SERVICE_KEY` definito in `config/config.php` (non usare il valore di default in produzione).
	- `SIGNAL_ORIGINS`: lista (separata da virgole) delle origin autorizzate a connettersi.
3. Il backend fornisce token monouso tramite `/api/signalling/token`; i client WebRTC li usano come query string (`ws://host:4000?token=...`).
4. Configura STUN/TURN via variabili `STUN_SERVERS` e `TURN_SERVERS` (liste separate da virgole) per gestire NAT traversal.

## Autenticazione a due fattori (TOTP)

- `/api/2fa/setup` genera un segreto e l'URI `otpauth://`; il frontend mostra il token e consente la conferma.
- `/api/2fa/enable` abilita definitivamente la 2FA dopo aver validato il codice a 6 cifre.
- `/api/2fa/disable` richiede un codice valido per disattivare la protezione.
- Durante il login, se la 2FA è attiva il server restituisce `totp_required` finché non viene fornito un codice valido (`totp_token`).
- Personalizza issuer e finestra di tolleranza via `TWO_FACTOR_ISSUER` e `two_factor.window` (config.php).

## Integrazione agente remoto

- Imposta `REMOTE_AGENT_ENABLED=true` e completa `REMOTE_AGENT_VENDOR`, `REMOTE_AGENT_HOST`, `REMOTE_AGENT_PORT` per mostrare i dettagli operativi al tecnico.
- Configura l'endpoint API del vendor (`REMOTE_AGENT_TOKEN_ENDPOINT` o `REMOTE_AGENT_API_URL`) e la relativa chiave `REMOTE_AGENT_API_KEY`; il backend richiede un token temporaneo ad ogni `/api/sessions/start` e lo include nella risposta insieme a host/porta.
- Se necessario disabilita la verifica TLS con `REMOTE_AGENT_VERIFY_TLS=false` (solo ambienti di test).
- Il servizio PHP (`App\Services\RemoteAgentService`) registra nel log eventuali errori di provisioning token per audit.
- Il frontend riceve `remote_agent.token`, `remote_agent.connection_url` ed eventuali dati extra per avviare la sessione out-of-band (RustDesk, MeshCentral, Apache Guacamole, ecc.).

## Privacy & GDPR

- `/api/privacy/export` produce un pacchetto JSON con utenti, dispositivi, ticket, sessioni, log, file e messaggi di signalling.
- `/api/privacy/delete` elimina l'account (configurabile via `GDPR_ALLOW_SELF_DELETE`) e rimuove i file dal filesystem.
- Ogni richiesta viene tracciata in `privacy_requests` per audit successivi.
- Se `GDPR_DELETION_GRACE` > 0, le richieste lato utente vengono pianificate (risposta HTTP 202) e l'account resta attivo finché non scade il periodo di grazia.

## Antivirus per upload

- La configurazione (`CLAMAV_ENABLED`, `CLAMAV_COMMAND`) determina se usare `clamscan` o un comando personalizzato.
- I file vengono scansionati appena caricati; in caso di minacce il file viene eliminato e l'API restituisce `malware_detected`.
- Se `exec()` non è disponibile viene segnalato errore durante l'esecuzione dei test (`tests/run.php`).

## Pipeline CI

- Workflow GitHub Actions (`.github/workflows/ci.yml`) che avvia `php tests/run.php`.
- Lo script `tests/run.php` esegue il lint (`php -l`) di tutti i file PHP e confronta l'implementazione TOTP con i vettori dell'RFC 6238.
- Puoi replicare l'esecuzione locale con: `php tests/run.php`.
- Il lint richiede che la funzione `exec()` sia abilitata sull'ambiente di esecuzione.

## Prossimi passi suggeriti

- Collegare un servizio TURN gestito (es. coturn) con generazione credenziali temporanee
- Automatizzare l'integrazione con RustDesk / MeshCentral / Guacamole tramite token ephimeri
- Introdurre codici di recupero 2FA e flussi di reset out-of-band
- Usare `clamd` per scansioni antivirus in streaming e segnalazione avanzata
- Ampliare i test end-to-end degli endpoint (es. Pest/PHPUnit con SQLite in-memory)
