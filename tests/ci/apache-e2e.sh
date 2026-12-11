#!/usr/bin/env bash
# CI only: serves the Go54-style layout through Apache + mod_php (the same PHP version as the CLI),
# with .htaccess files honoured, at http://127.0.0.1:8790. Test values only; never used on the server.
set -euo pipefail
PHPV="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
L=/var/www/tjlayout
sudo apt-get update -qq
if ! apt-cache show "libapache2-mod-php${PHPV}" >/dev/null 2>&1; then
  # The PHP set-up action does not always use Ubuntu packages; add the standard PHP package archive for Apache's module.
  sudo add-apt-repository -y ppa:ondrej/php >/dev/null
  sudo apt-get update -qq
fi
sudo apt-get install -y -qq apache2 "libapache2-mod-php${PHPV}" "php${PHPV}-mysql" "php${PHPV}-mbstring" "php${PHPV}-intl" "php${PHPV}-curl" >/dev/null
for m in /etc/apache2/mods-enabled/php*.load; do
  n="$(basename "$m" .load)"; [ "$n" = "php${PHPV}" ] || sudo a2dismod -q "$n"
done
sudo a2enmod -q "php${PHPV}" rewrite headers
TJ_E2E_PAYSTACK_PORT="${TJ_E2E_PAYSTACK_PORT:-8791}" bash tests/support/build-layout.sh /tmp/tjlayout
sudo rm -rf "$L" && sudo mv /tmp/tjlayout "$L" && sudo chown -R www-data:www-data "$L"
sudo tee /etc/apache2/sites-available/tjlayout.conf >/dev/null <<CONF
Listen 127.0.0.1:8790
<VirtualHost 127.0.0.1:8790>
    DocumentRoot $L/public_html
    <Directory $L/public_html>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog /var/log/apache2/tjlayout-error.log
    php_admin_value error_log /var/log/apache2/tjlayout-php.log
    php_admin_flag log_errors on
    php_admin_flag display_errors off
    php_admin_value error_reporting -1
</VirtualHost>
CONF
sudo a2ensite -q tjlayout
sudo touch /var/log/apache2/tjlayout-php.log && sudo chown www-data /var/log/apache2/tjlayout-php.log
sudo apache2ctl configtest
sudo systemctl restart apache2
v="$(curl -s -X POST -H 'Content-Type: application/json' -d '{}' http://127.0.0.1:8790/api/orders.php || true)"
echo "API answer to an empty order: $v"
echo "$v" | grep -q '"error"' || { echo "API is not answering"; sudo tail -50 /var/log/apache2/tjlayout-error.log; exit 1; }
echo -n '/checkout status: '; curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8790/checkout
