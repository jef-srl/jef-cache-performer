#!/bin/bash
# modo.sh proxy|nginx : come il cambio di proxy mode in Plesk
touch /var/www/vhosts/system/test.local/conf/vhost_nginx.conf
cp /etc/nginx/mode-$1.conf /etc/nginx/sites-enabled/sito.conf; nginx -t 2>&1 | grep -v 'syntax is ok\|successful'; nginx -s reload 2>/dev/null || nginx
