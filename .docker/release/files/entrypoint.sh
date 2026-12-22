#!/bin/sh
set -eu

DEBUG=${DEBUG:-}
if [ "$DEBUG" = 'true' ]; then
    set -x
fi
UPLOAD_MAX_SIZE=${UPLOAD_MAX_SIZE:-25M}
MEMORY_LIMIT=${MEMORY_LIMIT:-128M}
SECURE_COOKIES=${SECURE_COOKIES:-true}

# Disable listening on ipv6 for ipv4-only environments, or nginx will fail to start
if ! ip a | grep 'inet6 ' > /dev/null; then
    echo "[INFO] ipv6 is disabled. Configuring nginx to not listen on ipv6"
    sed -i '/listen \[::\]:/d' /etc/nginx/nginx.conf
fi

# Behind a reverse proxy, take the client address from X-Forwarded-For, but
# only from the proxies listed: anyone else could put any address there
TRUSTED_PROXIES=${TRUSTED_PROXIES:-}
echo '# Written by entrypoint.sh from TRUSTED_PROXIES' > /etc/nginx/real_ip.conf
if [ -n "$TRUSTED_PROXIES" ]; then
    for proxy in $TRUSTED_PROXIES; do
        case "$proxy" in
            *[!0-9A-Fa-f.:/]*) echo "[ERROR] TRUSTED_PROXIES: '$proxy' is not an address or CIDR range"; exit 1 ;;
        esac
        echo "set_real_ip_from $proxy;" >> /etc/nginx/real_ip.conf
    done
    {
        echo 'real_ip_header X-Forwarded-For;'
        echo 'real_ip_recursive on;'
    } >> /etc/nginx/real_ip.conf
    echo "[INFO] Taking the client address from X-Forwarded-For of: $TRUSTED_PROXIES"
fi

# Set attachment size limit
sed -i "s/<UPLOAD_MAX_SIZE>/$UPLOAD_MAX_SIZE/g" /usr/local/etc/php-fpm.d/php-fpm.conf /etc/nginx/nginx.conf
sed -i "s/<MEMORY_LIMIT>/$MEMORY_LIMIT/g" /usr/local/etc/php-fpm.d/php-fpm.conf

# Secure cookies
if [ "${SECURE_COOKIES}" = 'true' ]; then
    echo "[INFO] Secure cookies activated"
        {
        	echo 'session.cookie_httponly = On';
        	echo 'session.cookie_secure = On';
        	echo 'session.use_only_cookies = On';
        } > /usr/local/etc/php/conf.d/cookies.ini;
fi

echo "[INFO] Tachyon version: $( ls /tachyon/tachyon/v )"

# Set permissions on tachyon data
echo "[INFO] Setting permissions on /var/lib/tachyon"
chown -R www-data:www-data /var/lib/tachyon/
chmod 550 /var/lib/tachyon/
find /var/lib/tachyon/ -type d -exec chmod 750 {} \;

# Create tachyon default config if absent
TACHYON_CONFIG_FILE=/var/lib/tachyon/_data_/_default_/configs/application.ini
if [ ! -f "$TACHYON_CONFIG_FILE" ]; then
    echo "[INFO] Creating default Tachyon configuration: $TACHYON_CONFIG_FILE"
    # Run tachyon and exit. This populates the data directory and generates the config file
    # On error, print php exception and exit
    EXITCODE=
    su - www-data -s /bin/sh -c 'php /tachyon/index.php' > /tmp/out || EXITCODE=$?
    if [ -n "$EXITCODE" ]; then
        cat /tmp/out
        exit "$EXITCODE"
    fi
fi

echo "[INFO] Overriding values in Tachyon configuration: $TACHYON_CONFIG_FILE"
# Enable output of tachyon logs
sed '/^\; Enable logging/{
N
s/enable = Off/enable = On/
}' -i $TACHYON_CONFIG_FILE
# Redirect tachyon logs to stderr /stdout
sed 's/^filename = .*/filename = "stderr"/' -i $TACHYON_CONFIG_FILE
sed 's/^write_on_error_only = .*/write_on_error_only = Off/' -i $TACHYON_CONFIG_FILE
sed 's/^write_on_php_error_only = .*/write_on_php_error_only = On/' -i $TACHYON_CONFIG_FILE
# Always enable tachyon Auth logging
sed 's/^auth_logging = .*/auth_logging = On/' -i $TACHYON_CONFIG_FILE
sed 's/^auth_logging_filename = .*/auth_logging_filename = "auth.log"/' -i $TACHYON_CONFIG_FILE
sed 's/^auth_logging_format = .*/auth_logging_format = "[{date:Y-m-d H:i:s}] Auth failed: ip={request:ip} user={imap:login} host={imap:host} port={imap:port}"/' -i $TACHYON_CONFIG_FILE
sed 's/^auth_syslog = .*/auth_syslog = Off/' -i $TACHYON_CONFIG_FILE

(
    while ! nc -vz -w 1 127.0.0.1 8888 > /dev/null 2>&1; do echo "[INFO] Checking whether nginx is alive"; sleep 1; done
    while ! nc -vz -w 1 127.0.0.1 9000 > /dev/null 2>&1; do echo "[INFO] Checking whether php-fpm is alive"; sleep 1; done
    # Create tachyon admin password if absent
    TACHYON_ADMIN_PASSWORD_FILE=/var/lib/tachyon/_data_/_default_/admin_password.txt
    # Three cases, and only the last of them is a problem. The file holds the
    # generated password and is written once, on the first run; an administrator
    # who has read it and deleted it, which is the sensible thing to do with a
    # password in clear, is in the same position as one who set their own. Both
    # have admin_password in the configuration, so the server generates nothing
    # and the file never comes back. Keying off the file alone meant every
    # upgrade of a working installation announced a failure that had not
    # happened (#158).
    if [ -f "$TACHYON_ADMIN_PASSWORD_FILE" ]; then
        echo "[INFO] Tachyon Admin Panel ready at http://localhost:8888/?admin. Login using password in $TACHYON_ADMIN_PASSWORD_FILE"
    elif grep -q '^[[:space:]]*admin_password[[:space:]]*=[[:space:]]*"[^"]' "$TACHYON_CONFIG_FILE"; then
        echo "[INFO] Tachyon Admin Panel ready at http://localhost:8888/?admin, using the password already configured"
    else
        echo "[INFO] Creating Tachyon admin password file: $TACHYON_ADMIN_PASSWORD_FILE"
        wget -T 1 -qO- 'http://127.0.0.1:8888/?/AdminAppData/0/12345/' > /dev/null
        # Said only once there is something to say it about. This used to be
        # printed either way, so an install where the password could not be
        # stored still told people where to read it (#133).
        if [ -f "$TACHYON_ADMIN_PASSWORD_FILE" ]; then
            echo "[INFO] Tachyon Admin Panel ready at http://localhost:8888/?admin. Login using password in $TACHYON_ADMIN_PASSWORD_FILE"
        else
            echo "[ERROR] No admin password was generated. Check that /var/lib/tachyon is writable by www-data, then restart."
        fi
    fi

    wget -T 1 -qO- 'http://127.0.0.1:8888/' > /dev/null
    echo "[INFO] Tachyon ready at http://localhost:8888/"
) &

# RUN !
exec /usr/bin/supervisord -c /supervisor.conf --pidfile /run/supervisord.pid
