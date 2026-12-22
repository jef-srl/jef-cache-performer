# JEF Cache Performer

Plugin WordPress che misura quante pagine nginx serve senza PHP, spiega perché le altre arrivano a PHP e offre le correzioni. Lavora con W3 Total Cache (Disk: Enhanced) su server nginx, in particolare Plesk.

La guida passo per passo è nelle skill `/wp:configure-nginx` e `/wp:configure-cache` del marketplace JEF.

## Installazione

1. Scarica `jef-cache-performer.zip` dall'[ultimo rilascio](https://github.com/jef-srl/jef-cache-performer/releases/latest).
2. WordPress → Plugin → Aggiungi → Carica plugin, poi attiva.
3. Strumenti → Cache statica.

All'inizio osserva soltanto: impostazioni di W3TC e correzioni si applicano dal pannello, una alla volta.

Il plugin installa da sé `wp-content/mu-plugins/00-jef-cache.php`, che fa partire registro e correzioni prima degli altri plugin. Disattivandolo il file viene tolto, insieme alle copie di REST e 404. Eliminandolo spariscono anche registri e opzioni; le impostazioni di W3TC restano.

Richiede WordPress 6.2 e PHP 7.4. Non supporta il multisite. Non sono stati provati WordPress in sottocartella e lingue su domini diversi.

## Aggiornamenti

I siti controllano ogni 12 ore `info.json` dell'ultimo rilascio e mostrano l'aggiornamento tra quelli normali di WordPress. Per farli partire da soli: Plugin → JEF Cache Performer → "Attiva gli aggiornamenti automatici". I rilasci devono essere scaricabili senza accesso.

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

## Rilasciare

1. Aggiorna la versione in `jef-cache-performer.php` **e** in `includes/avvio.php`.
2. Commit su `main`, poi `git tag v1.2.3 && git push origin v1.2.3`.

L'action ripete tutte le prove, controlla che le versioni coincidano e pubblica il rilascio. **Un rilascio arriva da solo sui siti con gli aggiornamenti automatici**: per provarlo prima usa un tag con il trattino (`v1.2.3-beta`, stessa versione nei file), che i siti non vedono.

Progetto indipendente, non affiliato a W3 Total Cache o BoldGrid. Licenza GPL-2.0-or-later.
