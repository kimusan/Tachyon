# Security Policy

## Supported Versions

Only the latest release receives security updates.

| Version  | Supported |
| -------- | --------- |
| 4.x      | ✔         |
| < 4.0.0  | ❌         |

## Reporting a Vulnerability

Use [GitHub's private vulnerability reporting](https://github.com/kimusan/Tachyon/security/advisories/new).
It is enabled on this repository, so the report stays between you and the
maintainers until there is a fix, and no key exchange is needed to get started.

Please do not open a public issue for a security problem.

A useful report has clear steps to reproduce, the Tachyon version, and what an
attacker gains. If you have a view on severity, say so, but do not let working
that out delay telling us.

Reports will be analyzed and fixed as fast as possible. Disclosure is planned together with the reporter. Credits are granted and can be included in all public communication if desired.

## Deployment

- Serve Tachyon over HTTPS.
- Give it a hostname of its own (for example `mail.example.com`), served at
  `/`, with nothing else on that origin. Every application on the same host
  shares Tachyon's origin, whatever its path: one with a cross-site scripting
  hole can run script in Tachyon's pages and set cookies for it. A cookie
  path is not a security boundary.
- Over HTTPS, Tachyon names its cookies with the `__Host-` prefix. Browsers
  accept such cookies only from this exact host over HTTPS, so a sibling
  subdomain, or a man in the middle on a plain HTTP connection, cannot plant
  a session (session fixation, login CSRF).
- Behind a reverse proxy that terminates TLS, have the proxy send
  `X-Forwarded-Proto: https` (or `X-Forwarded-Ssl: on`). Without it Tachyon
  sees a plain connection, and its cookies get neither the `Secure` flag nor
  the `__Host-` prefix.
- Behind a reverse proxy, Tachyon sees the proxy's address, not the
  client's, which matters for the auth log and fail2ban. Prefer having the
  web server restore it (nginx `set_real_ip_from` + `real_ip_header
  X-Forwarded-For`, Apache `mod_remoteip`). Otherwise turn on
  `labs.http_client_ip_check_proxy` and list the proxies in
  `labs.http_trusted_proxies` (default: loopback). `X-Forwarded-For` from
  anyone else is ignored, since any client can send it with any address;
  Tachyon logs a warning about that, at most once a day, in case it is a
  proxy missing from the list (one on a Docker network, say).
- `labs.cookie_default_path` is only for running several instances under one
  hostname, which would otherwise overwrite each other's cookies. Such
  instances keep plain cookie names, without the `__Host-` protection; prefer
  one hostname per instance.
- The Nextcloud integration runs inside Nextcloud's origin by design, so this
  advice applies to the Nextcloud installation.
- Some plugins let anyone on the internet have a logged-in session:
  `auto-domain-grab` (with a catch-all domain, anyone who runs a mail server
  for their own domain logs in with it), `demo-account`, and
  `login-autoconfig` with `*` under Domains (it then sets up a domain for
  whatever address is typed in).
  Everything a logged-in user can reach then needs no account on the site,
  such as server-side requests to the addresses a user gives (address book
  and calendar sync, the image proxy). Enable them only where that is
  intended.

### The data folder

The data folder holds the configuration (the admin password hash and two
factor secret, database passwords), logs and every user's stored data. The
web server must never serve it. Docker, the Debian package and the Nextcloud
app keep it outside the document root. The zip and tar releases keep it next
to `index.php`, where only Apache's `.htaccess` files refuse requests for
it; nginx, Caddy and lighttpd ignore those files, and so does Apache with
`AllowOverride None`. A new install names it `data-<random>/`, so its files
are not at a known URL; installs from before keep `data/`.

Best, move it out of the document root: rename `_include.php` to
`include.php` and set `APP_DATA_FOLDER_PATH` there, then move the folder's
contents.

Otherwise have the web server refuse it, and tell Tachyon it does by setting
`TACHYON_DATA_DENIED`. While the data folder is in the document root and
that variable is missing, the admin panel warns that it may be served. The
shipped `.htaccess` sets it, so Apache needs nothing more when it reads
`.htaccess` files. For an install at `/` (the rules cover `data/` and
`data-<random>/`):

```nginx
location ^~ /data { deny all; }
# in the location that passes requests to PHP
fastcgi_param TACHYON_DATA_DENIED 1;
```

```caddy
respond /data* 403
php_fastcgi unix//run/php/php-fpm.sock {
	env TACHYON_DATA_DENIED 1
}
```

```lighttpd
$HTTP["url"] =~ "^/data" { url.access-deny = ("") }
setenv.add-environment = ("TACHYON_DATA_DENIED" => "1")
```

With Apache and `AllowOverride None`, use `<Directory "/path/to/data">
Require all denied </Directory>` and `SetEnv TACHYON_DATA_DENIED 1`.

Where the data folder is in the document root, the generated admin password
is written to `admin_password-<random>.txt` rather than `admin_password.txt`;
`ls data*/_data_/_default_/admin_password*` finds it.

### Password guessing

Tachyon slows down password guessing, but does not limit requests:

- A failed login waits `login.fault_delay` seconds (5 by default) before
  the answer. Each request waits on its own, so parallel requests are not
  slowed down by it.
- With `logs.auth_logging` or `logs.auth_syslog`, failed logins are logged
  with the client's address for fail2ban; filters and jails are in
  `fail2ban/`. Both are off by default, and need the client's real address
  (see above).
- two-factor-auth refuses codes for 15 minutes after 5 wrong ones within 15
  minutes.
- The mail server checks every password, so its own failure delay and
  fail2ban on its logs limit guessing as well.

For a real limit, use the web server. All JSON actions, the login among
them, go to the same URL, so a limit cannot single out logins: give the
site a generous one per client address, for example in nginx

```nginx
limit_req_zone $binary_remote_addr zone=tachyon:10m rate=10r/s;
# in the server block
limit_req zone=tachyon burst=50 nodelay;
```

Behind a reverse proxy, restore the client's address first
(`set_real_ip_from`), or the limit counts the proxy.

## Upgrade path

Existing SnappyMail installations (2.x) can upgrade directly to Tachyon 4.x. The on-disk data format is backward compatible. PHP 8.2+ is required.
