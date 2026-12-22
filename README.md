# JEF Cache Tuner

Plugin WordPress che misura quante pagine nginx serve senza PHP, spiega perché le altre arrivano a PHP e offre le correzioni. Lavora con W3 Total Cache (Disk: Enhanced) su server nginx, in particolare Plesk.

La guida passo per passo è nelle skill `/wp:configure-nginx` e `/wp:configure-cache` del marketplace JEF.

## Installazione

1. Scarica `jef-cache-tuner.zip` dall'[ultimo rilascio](https://github.com/jef-srl/jef-cache-tuner/releases/latest).
2. WordPress → Plugin → Aggiungi → Carica plugin, poi attiva.
3. Strumenti → Cache statica.

All'inizio osserva soltanto: impostazioni di W3TC e correzioni si applicano dal pannello, una alla volta.

Il plugin installa da sé `wp-content/mu-plugins/00-jef-cache.php`, che fa partire registro e correzioni prima degli altri plugin. Disattivandolo il file viene tolto, insieme alle copie di REST e 404. Eliminandolo spariscono anche registri e opzioni; le impostazioni di W3TC restano.

Richiede WordPress 6.2 e PHP 7.4. Non supporta il multisite. Non sono stati provati WordPress in sottocartella e lingue su domini diversi.

## Aggiornamenti

I siti controllano ogni 12 ore `info.json` dell'ultimo rilascio e mostrano l'aggiornamento tra quelli normali di WordPress. Per farli partire da soli: Plugin → JEF Cache Tuner → "Attiva gli aggiornamenti automatici". I rilasci devono essere scaricabili senza accesso.

## Dati

Il registro sta in `wp-content/cache/jef-registro`, dura 15 giorni e non contiene indirizzi IP né valori dei parametri. Non è leggibile dal web.

## Sviluppo

```bash
composer install --no-dev
tests/run.sh             # prova completa in Docker, circa un minuto
PHP=8.5 tests/run.sh     # con un'altra versione di PHP
```

| Percorso | Contenuto |
| :- | :- |
| `includes/avvio.php` | ciò che parte presto: opzioni, registro, correzioni |
| `includes/misura.php` | percentuale, dai log di nginx e dal registro |
| `includes/w3tc.php`, `includes/w3tc-fix.php` | impostazioni di base; difetti di W3TC riprodotti |
| `includes/htaccess.php`, `includes/regole.php`, `nginx/` | inventario dei `.htaccess` e blocco nginx |
| `mu/` | il mini mu-plugin |

## Contribuire e rilasciare

Il codice è pubblico, ma scrive solo il team JEF. Ogni modifica passa da una pull request verso `main`, che si può unire solo con le prove superate.

Per rilasciare, nella stessa pull request aggiorna la versione in `jef-cache-tuner.php` **e** in `includes/avvio.php`. Al merge l'action ripete le prove, controlla che le due versioni coincidano, crea il tag e pubblica. Se la versione non cambia non pubblica nulla.

**Un rilascio arriva da solo sui siti con gli aggiornamenti automatici**: nella revisione guarda soprattutto permessi, nonce, dati in ingresso, escape e file scritti. Per provarlo prima usa una versione con il trattino (`1.2.3-beta`), che i siti non vedono.

Progetto indipendente, non affiliato a W3 Total Cache o BoldGrid. Licenza GPL-2.0-or-later.
