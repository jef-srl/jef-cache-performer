 listen 80; listen 443 ssl; server_name test.local; ssl_certificate /etc/ssl/c.pem; ssl_certificate_key /etc/ssl/k.pem;
 root /var/www/vhosts/test.local/httpdocs;
 error_page 404 /error_docs/not_found.html;
 location ^~ /.well-known/acme-challenge/ { default_type text/plain; }
