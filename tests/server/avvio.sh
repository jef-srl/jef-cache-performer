#!/bin/bash
L=/var/www/vhosts/system/test.local/logs; for f in access_ssl_log proxy_access_ssl_log access_log; do touch $L/$f; chmod 644 $L/$f; ln -f $L/$f /var/www/vhosts/test.local/logs/$f; done
chown sito /var/www/vhosts/test.local/logs; chmod 700 /var/www/vhosts/test.local/logs
apachectl start; modo.sh nginx; exec php-fpm
