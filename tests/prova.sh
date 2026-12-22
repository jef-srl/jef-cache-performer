#!/bin/bash
# Gira dentro il contenitore "sito": prova.sh 1 oppure 2, le due parti non dipendono una dall'altra.
# Ogni riga e() confronta un valore ottenuto con quello atteso.
R=/var/www/vhosts/test.local/httpdocs; B=https://test.local; C=$R/wp-content/cache; P=$C/page_enhanced/test.local
L=/var/www/vhosts/system/test.local/logs; V=/var/www/vhosts/system/test.local/conf/vhost_nginx.conf; ERR=0; N=0
w() { (cd $R && runuser -u sito -- wp "$@" 2>&1 ); }
e() { N=$((N + 1)); if [ "$2" = "$3" ]; then echo "ok    $1"; else ERR=$((ERR + 1)); printf 'ERRORE %s\n       atteso: %s\n       avuto:  %s\n' "$1" "$2" "$3"; fi; }
# "stato chi": chi ha risposto, dalla presenza di X-Powered-By, più l'eventuale X-Jef-Cache
g() { curl -sk -o /tmp/o -D /tmp/h "$@"; echo "$(sed -n '1s/^[^ ]* \([0-9]*\).*/\1/p' /tmp/h | tr -d '\r') $(grep -qi '^x-powered-by: php' /tmp/h && echo php || echo nginx)$(tr -d '\r' < /tmp/h | sed -n 's/^X-Jef-Cache: / /p')"; }
c() { curl -sk -o /dev/null "$@"; }
blocco() { w jef-cache blocco > $V; modo.sh nginx; sleep 1; }
opz() { w eval "jef_cache_set($1);"; }

entra() { rm -f /tmp/$1; c -c /tmp/$1 $B/wp-login.php; c -c /tmp/$1 -b /tmp/$1 -d "log=$1&pwd=$1&testcookie=1" $B/wp-login.php; }

# wordpress.org a volte rifiuta: si riprova per un paio di minuti.
scarica() { curl -fsSL --retry 8 --retry-all-errors --retry-max-time 150 -o "$2" "$1" && chmod a+r "$2"; }

echo "== installazione"
grep -q test.local /etc/hosts || echo '127.0.0.1 test.local' >> /etc/hosts
chown sito: /var/www/vhosts/test.local $R; cd $R || exit 1
scarica https://wordpress.org/latest.tar.gz /tmp/wp.tgz && runuser -u sito -- tar xzf /tmp/wp.tgz --strip-components=1; w config create --dbname=wp --dbuser=root --dbpass=prova --dbhost=db --quiet
w core install --url=$B --title=T --admin_user=a --admin_password=a --admin_email=a@example.com --skip-email --quiet
w rewrite structure '/%postname%/' --quiet; w config set DISABLE_WP_CRON true --raw --quiet
scarica https://downloads.wordpress.org/plugin/w3-total-cache.zip /tmp/w3tc.zip && w plugin install /tmp/w3tc.zip --activate --quiet; w plugin is-active w3-total-cache || { echo 'Installazione di WordPress o W3TC fallita'; exit 1; }; w post generate --count=10 --quiet
bash /repo/scripts/pacchetto.sh /tmp/dist > /tmp/versione; chmod -R a+rX /tmp/dist; e "pacchetto creato" "" "$(sed 's/[0-9.]//g' /tmp/versione)"
w plugin install /tmp/dist/jef-cache-tuner.zip --activate --quiet
e "mini mu-plugin installato" sì "$(cmp -s wp-content/mu-plugins/00-jef-cache.php /repo/mu/00-jef-cache.php && echo sì)"
modo.sh nginx; cat > wp-content/mu-plugins/zz-prova.php <<'X'
<?php // comportamenti da plugin difettosi, accesi da un file
add_action('rest_api_init',function(){ register_rest_route('prova/v1','/lista',['methods'=>'GET','permission_callback'=>'__return_true','callback'=>fn($r)=>['ora'=>microtime(true)]]); });
if(is_file(ABSPATH.'sessione')) add_action('init',function(){ @session_start(); });
if(($_GET['blocca']??'')==='1'){ http_response_code(429); exit; }
if(($_GET['blocca']??'')==='410'){ http_response_code(410); exit; }
add_action('wp_footer',function(){ echo '<i id="n">'.wp_create_nonce('x').'</i>'; });
add_action('rest_api_init',function(){ foreach(['eco','altra'] as $n) register_rest_route('prova/v1','/'.$n,['methods'=>'GET, POST','permission_callback'=>'__return_true','callback'=>fn($r)=>['r'=>$n,'m'=>$r->get_method(),'p'=>$r->get_params()]]); });
if(is_file(ABSPATH.'riflette')) add_action('wp_footer',function(){ if(isset($_GET['chi'])) $_SESSION['chi']=$_GET['chi']; echo 'chi='.($_SESSION['chi']??'').' url='.rawurldecode($_SERVER['REQUEST_URI']).' host='.($_SERVER['HTTP_X_FORWARDED_HOST']??''); });
X
chown sito: wp-content/mu-plugins/zz-prova.php

if [ "$1" = 1 ]; then

echo "== base di W3TC e regole nginx"
echo 'if (!-e $request_filename) { rewrite ^ /index.php last; }' > $V; modo.sh nginx; sleep 1
w jef-cache base --applica >/dev/null
e "seconda applicazione senza modifiche" "" "$(w jef-cache base)"
e "senza regole la prova dice no" "nginx NON serve le pagine salvate" "$(w jef-cache prova)"
blocco; e "con le regole la prova dice sì" "nginx serve le pagine salvate" "$(w jef-cache prova)"
c $B/hello-world/; e "pagina salvata servita da nginx" "200 nginx" "$(g $B/hello-world/)"
e "parametri di tracciamento" "200 nginx" "$(g "$B/hello-world/?utm_source=x&gclid=1&gad_source=1")"
for u in nginx.conf .env wp-config.php wp-content/debug.log wp-content/uploads/x.php xmlrpc.php; do e "/$u" "$([ $u = xmlrpc.php ] && echo '405 php' || echo '403 nginx')" "$(g $B/$u)"; done
w jef-cache ripristina >/dev/null; e "ritorno ai valori di prima" 3600 "$(w w3-total-cache option get pgcache.lifetime)"
w jef-cache base --applica >/dev/null; blocco

w jef-cache confermate >/dev/null; e "regole confermate" attuali "$(w eval 'echo jef_cache_block_state();')"
e "regole di W3TC incluse" 1 "$(grep -c '^include .*/nginx.conf";$' $V)"
cp nginx.conf /tmp/w3tc.conf; echo '# altro' >> nginx.conf; e "W3TC cambia le regole: basta ricaricare" w3tc "$(w eval 'echo jef_cache_block_state();')"; cat /tmp/w3tc.conf > nginx.conf
opz '["regole_sito"=>jef_cache_site_rules("location = /vecchio { return 301 /nuovo; }\r\nlocation = /spam { return 410; }\r\ninclude /var/www/x/nginx.conf;\ntry_files \$uri \$uri/ /index.php?\$args;")]'
e "regole del sito cambiate: da incollare" testo "$(w eval 'echo jef_cache_block_state();')"; blocco
e "location del sito intatte" 1 "$(w eval 'echo substr_count(jef_cache_site_rules("location /a {\n  try_files \$uri \$uri/ /index.php;\n}\ntry_files \$uri \$uri/ /index.php;"),"try_files");')"
e "regole del sito in uso, senza righe doppie" "301 nginx 1 1" "$(g $B/vecchio) $(grep -c '^include' $V) $(grep -c '^try_files' $V)"

echo "== misura: 63 pagine, 14 a PHP"
rm -rf $P/hello-world $C/jef-registro/*; w option delete jef_cache_inizio >/dev/null; sleep 1; w eval 'jef_cache_start();'; sleep 1
for i in $(seq 40); do c $B/hello-world/; done; for i in $(seq 10); do c "$B/hello-world/?gclid=$i"; done
for i in 1 2 3; do c "$B/?s=ciao"; c $B/non-esiste-$i/; c $B/Hello-World/; done
for i in 1 2; do c $B/wp-json/wp/v2/posts; c "$B/wp-admin/admin-ajax.php?action=prova"; done
c -H 'Cookie: wordpress_logged_in_x=1' $B/; c $B/wp-login.php; c $B/wp-includes/css/dashicons.min.css; c $B/.env; c $B/spam; c -A JefSonda $B/; sleep 1
M='$m=jef_cache_measure(1); echo $m["tot"]," ",$m["php"]," ",$m["pct"]??"-";'
e "percentuale" "63 14 77.8" "$(w eval "$M")"
c "$B/?blocca=1"; sleep 1; e "vede le richieste bloccate da altri mu-plugin" "64 15 76.6" "$(w eval "$M")"
c "$B/?blocca=410"; sleep 1; e "410: da nginx fuori dal totale, da PHP nel conto" "65 16 75.4" "$(w eval "$M")"
for f in access_ssl_log; do cat $L/$f >> $L/$f.processed; : > $L/$f; ln -f $L/$f.processed /var/www/vhosts/test.local/logs/$f.processed; done; chmod 644 $L/*
c "$B/?s=y"; sleep 1; e "dopo la rotazione dei log" "66 17 74.2" "$(w eval "$M")"
# le 3 con maiuscole si vedono solo dai log
chmod 600 $L/*; e "log non leggibili: nessuna percentuale" "0 14 -" "$(w eval "$M")"; chmod 644 $L/*

echo "== .htaccess"
mkdir -p wp-content/uploads/allegati; echo x > wp-content/uploads/allegati/cv.pdf; printf 'Order deny,allow\nDeny from all\n' > wp-content/uploads/allegati/.htaccess
printf 'Redirect 301 /a /b\nDeny from 10.20.30.40\nSetEnv DB_PASS segretissimo\n' > wp-content/uploads/.htaccess; chown -R sito: wp-content/uploads
e "senza regola è pubblico" "200 nginx" "$(g $B/wp-content/uploads/allegati/cv.pdf)"
w jef-cache htaccess >/dev/null; blocco; e "la regola generata lo vieta" "403 nginx" "$(g $B/wp-content/uploads/allegati/cv.pdf)"
e "indirizzi IP nascosti nel rapporto" "1 0" "$(w jef-cache rapporto > /tmp/r; grep -c 'Deny from \[IP\]' /tmp/r) $(grep -c '10\.20\.30\|segretissimo' /tmp/r)"

echo "== bacheca"
w user create ed ed@example.com --role=editor --user_pass=ed --quiet; entra a; entra ed
e "amministratore" "200 php" "$(g -b /tmp/a "$B/wp-admin/tools.php?page=jef-cache")"; e "nessun avviso di PHP" 0 "$(grep -cE '<b>(Warning|Fatal error|Deprecated|Notice)' /tmp/o)"
e "sezione nginx: tre passaggi" 3 "$(grep -oE '<h3>[123]\. ' /tmp/o | wc -l)"
NN=$(grep -o 'name="_wpnonce" value="[a-z0-9]*"' /tmp/o | head -1 | cut -d'"' -f4)
e "redattore" "403 php" "$(g -b /tmp/ed "$B/wp-admin/tools.php?page=jef-cache")"; e "senza nonce" "403 php" "$(g -b /tmp/a -d 'action=jef_cache&fai=base' $B/wp-admin/admin-post.php)"
g -b /tmp/a -d "action=jef_cache&_wpnonce=$NN&fai=correzioni&soglia=85&c404=1" $B/wp-admin/admin-post.php >/dev/null; e "salva le opzioni" "85 1 " "$(w eval 'echo jef_cache_opt("soglia")," ",jef_cache_opt("c404")," ",jef_cache_opt("rest");')"

else

w jef-cache base --applica >/dev/null; blocco; c $B/hello-world/; entra a

echo "== REST"
opz '["c404"=>true,"rest"=>true,"rest_rotte"=>"/prova/v1/lista a b -nonce\n/wp/v2/posts per_page\n/wp/v2/users"]'; sleep 3
U="$B/wp-json/prova/v1/lista?a=1&b=%2Fit&nonce=zz"
e "prima richiesta" "200 php" "$(g "$U")"; A=$(cat /tmp/o); e "seconda da nginx" "200 nginx REST" "$(g "$U")"; e "stesso contenuto" "$A" "$(cat /tmp/o)"
e "altro ordine, stessa copia" "200 php REST-PHP $A" "$(g "$B/wp-json/prova/v1/lista?nonce=q&b=%2Fit&a=1") $(cat /tmp/o)"
for x in 'Cookie: wordpress_logged_in_a=1' 'Authorization: Bearer x' 'Origin: https://altro.example'; do e "mai con ${x%%:*}" "200 php" "$(g -H "$x" "$U")"; done
c "$B/wp-json/prova/v1/lista?z=1"; e "parametro fuori elenco" "200 php" "$(g "$B/wp-json/prova/v1/lista?z=1")"
c "$B/wp-json/wp/v2/posts?per_page=2"; e "header propri: copia di PHP" "200 php REST-PHP sì" "$(g "$B/wp-json/wp/v2/posts?per_page=2") $(grep -qi '^x-wp-total' /tmp/h && echo sì)"
c $B/wp-json/wp/v2/users; e "utenti mai" "200 php" "$(g $B/wp-json/wp/v2/users)"
echo segreto > $C/jef/rest/segreto.json; e "niente uscita dalla cartella" "404 php" "$(g --path-as-is "$B/wp-json/prova/../../segreto?")"

echo "== 404"
e "prima richiesta" "404 php" "$(g $B/futura/)"; e "seconda da nginx" "404 nginx 404" "$(g $B/futura/)"; e "HEAD" "404 nginx 404" "$(g -I $B/futura/)"
e "file mancante" "404 php" "$(g $B/wp-content/uploads/no.jpg)"
w post create --post_type=page --post_title=Futura --post_status=publish --quiet; e "pagina pubblicata sullo stesso indirizzo" "200 php" "$(g $B/futura/)"
w eval 'jef_cache_room("404"); file_put_contents(JEF_CACHE_FILE."/404/_conta", str_repeat(".",5000));'; c $B/oltre/; e "numero massimo di file" "404 php" "$(g $B/oltre/)"
for k in "post update 1 --post_title=Q" "w3-total-cache flush all" "w3-total-cache flush posts"; do c "$U"; c $B/nn/; A=$(ls -d $C/jef/{rest,404} 2>/dev/null | wc -l); w $k >/dev/null; e "svuota REST e 404: $k" "2 0" "$A $(ls -d $C/jef/{rest,404} 2>/dev/null | wc -l)"; done

echo "== sessione, nonce, Additional pages"
touch sessione; rm -rf $P; c $B/hello-world/; e "sessione aperta a tutti: non salvata" 0 "$(ls $P/hello-world 2>/dev/null | wc -l)"
opz '["sessione"=>true,"nonce"=>true]'; sleep 3; c $B/hello-world/; e "con la correzione: salvata" "200 nginx" "$(g $B/hello-world/)"; rm sessione
NN=$(sed -n 's/.*<i id="n">\([a-z0-9]*\).*/\1/p' /tmp/o); e "nonce lungo solo per gli anonimi" "16 1 1" "$(w eval 'wp_set_current_user(0); echo apply_filters("nonce_life",86400)/86400," ",(int)wp_verify_nonce("'$NN'","x"); wp_set_current_user(1); echo " ",apply_filters("nonce_life",86400)/86400;')"
w rewrite structure '/%postname%' --quiet; w w3-total-cache option set pgcache.purge.pages sample-page --type=array >/dev/null
c $B/sample-page; A=$(ls $P/sample-page 2>/dev/null | grep -c 'html$'); w post update 1 --post_title=Z --quiet; e "Additional pages senza barra finale" "1 0" "$A $(ls $P/sample-page 2>/dev/null | grep -c 'html$')"
w rewrite structure '/%postname%/' --quiet

echo "== sicurezza: nessuno decide cosa ricevono gli altri"
opz '["c404"=>true,"rest"=>true,"sessione"=>true,"rest_rotte"=>"/prova/v1/eco a\n/prova/v1/altra a"]'; sleep 3; E=$B/wp-json/prova/v1/eco
c -H 'X-HTTP-Method-Override: POST' "$E?a=1"; g "$E?a=1" >/dev/null; e "metodo cambiato con un header" 1 "$(grep -c '"m":"GET"' /tmp/o)"
c -X GET -H 'Content-Type: application/json' -d '{"a":"rubato"}' "$E?a=2"; g "$E?a=2" >/dev/null; e "corpo dentro una GET" 0 "$(grep -c rubato /tmp/o)"
c "$E?rest_route=/prova/v1/altra&a=3"; g "$E?a=3" >/dev/null; e "rotta scambiata con rest_route" 1 "$(grep -c '"r":"eco"' /tmp/o)"
touch sessione riflette
c -b PHPSESSID=abc123 "$B/?s=x&chi=Mario"; c -b PHPSESSID=abc123 $B/sample-page/; g $B/sample-page/ >/dev/null; e "dati di sessione nella pagina" 0 "$(grep -c Mario /tmp/o)"
c -b PHPSESSID=abc123 $B/no-uno/; g $B/no-uno/ >/dev/null; e "dati di sessione nel 404" 0 "$(grep -c Mario /tmp/o)"
w eval 'jef_cache_clear();'; c $B/no-ciao-uno/; c $B/no-due/; g $B/no-due/ >/dev/null; e "indirizzo di un altro nel 404" 0 "$(grep -c 'ciao' /tmp/o)"
w eval 'jef_cache_clear();'; c -H 'X-Forwarded-Host: cattivo.example' $B/no-tre/; g $B/no-tre/ >/dev/null; e "host falso nel 404" 0 "$(grep -c cattivo /tmp/o)"
rm sessione riflette
c -g --request-target '/<<??php' $B/; e "niente codice PHP nel registro" 0 "$(tail -q -n +2 $C/jef-registro/php-*.php | grep -c '<?')"
for i in 1 2 3; do c "$B/wp-admin/admin-ajax.php?action=inventata$i"; done; e "azioni inventate: una voce sola" 1 "$(cut -f5 $C/jef-registro/php-*.php | grep admin-ajax | grep -v heartbeat | sort -u | wc -l)"
c "$B/?s=x&eyJhbGciOiJIUzI1NiJ9eyJhbGciOiJIUzI1NiJ9eyJhbGciOiJI"; e "codici lunghi nella query non registrati" 0 "$(grep -c eyJhbGci $C/jef-registro/php-*.php)"

echo "== aggiornamento, disattivazione, eliminazione"
mkdir -p /tmp/n /tmp/repo2 && cp -r /repo/{jef-cache-tuner.php,uninstall.php,includes,mu,nginx,vendor,scripts} /tmp/repo2/; sed -i -E 's/^( \* Version: +).*/\199.0.0/' /tmp/repo2/jef-cache-tuner.php; sed -i -E "s/(JEF_CACHE_VER +?= ')[^']+/\199.0.0/" /tmp/repo2/includes/avvio.php; echo '// nuovo' >> /tmp/repo2/mu/00-jef-cache.php
bash /tmp/repo2/scripts/pacchetto.sh /tmp/n >/dev/null; mkdir -p agg; cp /tmp/n/* agg/; sed -i "s#https://github.com/jef-srl/jef-cache-tuner/releases/download/v99.0.0#$B/agg#" agg/info.json; chown -R sito: agg
w config set JEF_CACHE_INFO_URL $B/agg/info.json --quiet
echo '<?php add_filter("https_ssl_verify","__return_false"); add_filter("https_local_ssl_verify","__return_false"); add_filter("http_request_host_is_external","__return_true"); add_filter("http_request_args",function($a){ $a["sslverify"]=false; return $a; });' > wp-content/mu-plugins/zz-ssl.php
w transient delete update_plugins --network >/dev/null; w option delete external_updates-jef-cache-tuner >/dev/null; w eval 'wp_update_plugins();'
e "WordPress vede la versione nuova" 99.0.0 "$(w plugin list --name=jef-cache-tuner --field=update_version)"
e "aggiornamenti automatici attivabili" "Success: Enabled 1 of 1 plugin auto-updates." "$(w plugin auto-updates enable jef-cache-tuner)"
w plugin update jef-cache-tuner >/dev/null; e "aggiornato e ancora attivo" "99.0.0 active" "$(w plugin list --name=jef-cache-tuner --fields=version,status --format=csv | tail -1 | tr ',' ' ')"
c -b /tmp/a $B/wp-admin/; e "mini mu-plugin aggiornato da solo" 1 "$(grep -c '// nuovo' wp-content/mu-plugins/00-jef-cache.php)"
e "sito a posto dopo l'aggiornamento" "200 php" "$(g "$B/?s=fine")"
c $B/zz/; w plugin deactivate jef-cache-tuner --quiet; e "disattivato: via mu-plugin e copie" "0 0" "$(ls wp-content/mu-plugins/00-jef-cache.php 2>/dev/null | wc -l) $(ls -d $C/jef/404 2>/dev/null | wc -l)"
e "sito a posto da disattivato" "200 php" "$(g "$B/?s=fine")"
w plugin uninstall jef-cache-tuner --quiet; e "eliminato: nessun residuo" "0 0" "$(ls -d $C/jef $C/jef-registro 2>/dev/null | wc -l) $(w option list --search='jef_cache*' --format=count)"

fi

echo; [ $ERR = 0 ] && echo "Parte $1: tutte le $N prove superate (PHP $(php -r 'echo PHP_VERSION;'), W3TC $(w plugin get w3-total-cache --field=version))" || { echo "Parte $1: $ERR prove fallite su $N"; exit 1; }
