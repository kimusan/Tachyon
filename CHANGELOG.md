## 4.9.1 - 2026-12-31

Godt nytår! At midnight Danes jump off a chair into the new year, and 4.9.1 is something solid to land on. It's a security release. @ZaphodB found that 4.9.0 could let markup out of a message's `<style>` block when "allow styles" is on. @Alphix spent the days between Christmas and New Year reading our address parser and the admin login, and came back with ten more: a From header that showed one sender next to another domain's DKIM result, lookalike punycode domains, an admin TOTP code with no attempt limit, and a package delete that took `../..` for an answer. Update before the fireworks.

Not all of it is security. Nextcloud users whose CryptKey was still sealed with an old password can log in again, and double-clicking a message while another one is ticked no longer drops you into a black fullscreen.

### Before you update
- **With `login.sign_me_auto = Unused`,** users with a remember-me cookie are logged out once and the cookie is removed
- **A login outside a domain's whitelist shows "Authentication failed".** Look in the log for the "not whitelisted" line

### Security
- **Markup out of a message's `<style>` block.** With "allow styles" on, 4.9.0 wrote a `<style>` block back the way the browser reads it, with escapes resolved, so `"\3c/style\3e"` in a string came back as `</style>`. That ended the block when the message was shown, and the markup after it skipped the cleaning: images that load without asking, forms, and styles over the whole webmail. Scripts stay blocked by the Content Security Policy. 4.8.3 and earlier are not affected. Reported by @ZaphodB
- **Sender addresses are parsed the way the mail servers read them.** A comma inside a quoted name or a comment split the mailbox, and a second `<...>` in a comment replaced the address, so a From could show `CEO <ceo@bank.com>` next to the DKIM and DMARC results for another domain. Address lists and mailboxes now follow RFC 5322, a mailbox with two addresses gets none, and encoded words are decoded in the name only. A 64 KB address header no longer takes 9 s per message list. (#286, by @Alphix)
- **Lookalike sender domains stay in punycode.** `xn--pypal-4ve.com` was shown as `pаypal.com` with a Cyrillic а. A domain is shown in Unicode only if every label passes ICU's spoof checks, and without intl it stays punycode. (#286, by @Alphix)
- **The avatar contact lookup matches the whole address,** so `ceo@example.co` no longer gets the photo of the contact `ceo@example.com`. (#286, by @Alphix)
- **The admin TOTP code has an attempt limit.** With the admin password known, parallel requests could guess the code, and an accepted code worked for about 90 s. A code can't be used twice now, and five failures in fifteen minutes lock it for fifteen minutes. (#287, by @Alphix)
- **`AdminPackageDelete` deletes plugin folders only.** It took `../..` in the package id and deleted the directory. (#287, by @Alphix)
- **The admin panel key is no longer in the AppData** anyone can fetch before login. (#287, by @Alphix)
- **The raw config editor no longer shows or writes the admin login, password hash and TOTP secret.** Change them under Security, which asks for the current password. (#287, by @Alphix)
- **A login outside a domain's whitelist is answered like a wrong password,** so the error no longer tells which addresses the whitelist holds. The reason is in the log. (#287, by @Alphix)
- **Logout needs the `X-SM-Token` header,** so an image in a message can't log the reader out. (#287, by @Alphix)
- **`login.sign_me_auto = Unused` means no remember-me cookie.** A login posting `signMe=1` still got the 30-day cookie, which also turned AutoLogout off. Existing cookies are no longer honoured. (#287, by @Alphix)

### Fixed
- Nextcloud: a user whose Tachyon CryptKey was still sealed with an earlier password, after a password change for one, could not get in. The Nextcloud plugin saved the contacts sync settings at every page load, which needs the key, so the login failed with "CryptKeyError", asking for the old password failed with "Token mismatch", and the page then failed with error 500. The settings are no longer saved while the key is locked. nextcloud 2.42.1. Reported by @lvarnava (#289)
- Without the preview pane, double-clicking a message while another was ticked went fullscreen on an empty message view, a black screen. A double-click with messages ticked no longer goes fullscreen. Reported by @GodfreyJH (#282)

## 4.9.0 - 2026-12-24

Glædelig jul! In Denmark the presents are opened on the evening of the 24th, so here is ours. 4.9.0 spent most of December on @Alphix's desk, and @Alphix reads code the way other people read crime novels: a stack of pull requests and 38 security entries later, Tachyon checks the certificate of every server it fetches from over HTTPS, no longer ships the private key of an S/MIME CA in its code tree (yes, really), keeps the Docker image's php-fpm away from the other containers on the network, and notices when the web server hands the data folder to anyone who asks. Update soon.

Read "Before you update" first. It has 23 entries, because a lot of code that used to take things on trust now asks for proof, and some setups will notice: self-signed certificates on panels and identity providers, whitelist entries that matched half an address, Docker behind a reverse proxy without `TRUSTED_PROXIES`.

There are presents with no CVE attached too. Unread mail can get a light background, a double-click no longer has to throw you into fullscreen, and the message view counts the tracking pixels it blocked, a sobering number for some newsletters. The simple filter script converts to an advanced one and back, and the calendar no longer freezes on repeat rules that walk to the year 9999, which is longer than even the Christmas leftovers last.

### Before you update
- **Outgoing HTTPS checks certificates.** The image proxy, avatars, HIBP, keyservers, reCAPTCHA, DeepL, phishing-guard, the Hestia and cPanel password drivers and the OAuth2 token exchange now refuse a server whose certificate no trusted CA vouches for. A panel or identity provider with a self-signed or private-CA certificate needs `[ssl] cafile` pointing at its CA or certificate. `[ssl] verify_certificate = Off` still works, but turns checking off for IMAP, SMTP and Sieve too
- **`[ssl] cafile` and `capath` now apply to all outgoing HTTPS,** not only mail and DAV, and they replace the system's CAs. A file holding only a private CA breaks fetches from public hosts, so use a bundle that includes the system CAs
- **The OAuth2 client always checks the provider's certificate,** even with `verify_certificate` off: against `[ssl] cafile`/`capath` when set, otherwise the system's CAs
- **S/MIME certificates made with "Create self-signed" before this release** stay as they were, issued by the old shipped CA and marked as a CA. Create them again to get a real self-signed certificate
- **S/MIME certificates imported by clicking Verify before this release stay trusted,** including a self-signed one a forged mail brought in. They are listed in Settings, under Security and S/MIME Certificates. There is no delete button yet: remove unwanted ones from the user's `.smime` folder under `storage` in the data folder
- **Plugin JSON actions need a logged-in user,** or an admin session through the admin panel. A third-party plugin with an action that runs before login passes `true` as the new third argument of `addJsonHook()`. The bundled plugins need nothing
- **Nextcloud and ownCloud log everyone out of Tachyon once** after the update, and log them in again where credentials are stored. The apps no longer set remember-me, whatever `login.sign_me_auto` says
- **Contacts whose PHOTO is a URL show no photo.** The vCard keeps it
- **login-o365 refuses an unverified email claim.** In work or school tenants, an `email` claim that differs from the sign-in name is refused unless the app registration adds the optional claim `xms_edov`. Tenants whose mail address differs from the UPN need that claim before they update. The new "Allowed tenants" setting accepts only the listed tenant IDs
- **login-oauth2 refuses a userinfo answer with `email_verified: false`**
- **login-override ignores a password in the IMAP mapping.** Users of a listed address log in with their own password, which the IMAP server checks; set it there if you relied on the mapping. The SMTP mapping is unchanged
- **Address lists match whole and ignore case.** black-list, white-list, override-smtp-credentials, the change-password allowed addresses and wildcard domain names: `*@example.com` no longer matches `x@example.com.example.net`, so an entry that relied on matching part of an address needs a `*` there
- **black-list and white-list check the account's final address,** after the default domain is added and login plugins have mapped it, and again when a session resumes, so listing an address ends its open sessions
- **Caches start empty once** after the update, because cache keys now end with a hash of the exact address
- **recaptcha counts failed logins per client address too,** not only per browser. Users behind one NAT or proxy share the count, so the captcha can show up for them sooner
- **A CalDAV URL that names one calendar syncs only that calendar.** If you set such a URL and relied on getting every calendar, set the account's DAV address (for Nextcloud `https://cloud.example/remote.php/dav/`) instead. Otherwise the other calendars disappear from Tachyon at the next sync; they stay on the server
- **The admin panel warns about the data folder again** where it sits in the web root or beside `index.php` and the web server has not said it refuses requests for it. Apache reading `.htaccess` says so on its own. With nginx, Caddy, lighttpd or `AllowOverride None`, add a deny rule and set `TACHYON_DATA_DENIED`, or move the data folder out; SECURITY.md has the rules. On such installs a new admin password goes to `admin_password-<random>.txt`, so look for `admin_password*`
- **Non-ASCII tags are written the way Thunderbird writes them** (`perch=c3=a9` for "perché") instead of in modified UTF-7. Both forms are read, and removing or searching a tag covers both, so tags set before keep working. Other clients that only know the old form show new tags garbled
- **New domains check the mail server's certificate.** Domains added in the admin panel, and the default domain of a fresh install, start with certificate checks on for IMAP, SMTP and Sieve. A new domain that reaches its server as `localhost` or by IP, with a certificate for `mail.example.com`, fails the Test button until it uses that name or the box is unticked. Existing domains keep their setting
- **Docker: php-fpm is no longer reachable from outside the container.** Anything that talked to `tachyon:9000` stops working, such as the php-fpm exporter from the old example compose files or a separate web server container in front of the image. Run the exporter with `network_mode: service:tachyon` and `PHP_FPM_SCRAPE_URI=tcp://127.0.0.1:9000/status`, as the examples now do
- **Docker: behind a reverse proxy, set `TRUSTED_PROXIES`.** The image no longer believes `X-Real-IP`, so until the proxy's addresses are listed, the log, fail2ban and recaptcha see the proxy instead of the client. The client address is then taken from `X-Forwarded-For`, which Traefik and Caddy send; an nginx proxy needs `proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;`
- **Remote images whitelist entries match an address, a domain or a host,** not any part of the sender's address or the image URL. `user@example.com` is that address, `example.com` or `@example.com` that domain and its subdomains, `://cdn.example.com` (or `https://cdn.example.com`) that host, and a path after the host narrows it. An entry such as a bare `bank` matches nothing now. `+spf`, `+dkim` and `+dmarc` need a pass for the From domain
- **Safari before 16.4 shows messages as if "allow styles" were off.** It cannot parse a message's `<style>` blocks the safe way

### Security
- **No certificate checks on outgoing HTTPS.** HTTP requests skipped certificate checks by default, the bundled OAuth2 client skipped them unless given a certificate file, and the cPanel driver sent the old and new password without them. Anyone between Tachyon and those servers could read or change the traffic, including the OAuth2 client secret and tokens. They now follow the `[ssl]` section like mail does. change-password-cpanel 2.37. By @Alphix (#249)
- **S/MIME: a CA key in the code tree.** "Create self-signed" signed every user's certificate with a CA whose private key shipped with Tachyon, so anyone could issue certificates under the same CA. The certificates are now signed with their own key and are not CAs; the CA certificate and key are gone. By @Alphix (#249)
- **Nextcloud and ownCloud: the previous user's mailbox.** A Tachyon session outlived the Nextcloud session it was made in, so when that ran out, or the browser was closed without logging out, the next Nextcloud user on that browser got the previous user's mail. Tachyon now remembers whose session it is and ends anyone else's, the admin session included. By @Alphix (#254)
- **Attendees could change your calendar.** Anyone who knew an event's UID, every attendee for a start, could send an update or cancellation that moved or removed the event. Only the stored event's organizer can now, and events you organise are left alone. By @Alphix (#254)
- **Plugin JSON actions without a login.** Core never checked for a session before running a plugin's JSON action, so deepl-translate, for one, could be used anonymously on the install's DeepL key. By @Alphix (#254)
- **Named elements in messages.** An `<img name="createElement">` in a mail hid `document.createElement` from the app while the message was shown. Names in messages now get a `msg-` prefix. By @Alphix (#254)
- **Contact photos from anywhere.** A PHOTO URL in a vCard, imported or synced from someone else's address book, loaded from wherever it pointed when the contact was opened, without the consent remote content in mail needs. Only photos inside the vCard are shown now. By @Alphix (#254)
- **login-override: any password for a listed address.** A password in the IMAP mapping replaced the one typed at login just before the IMAP login, the only place it is checked, so anyone who knew a listed address got in with any password. It is now ignored and logged. The email mapping, stored encrypted but read as stored, never matched once saved and now works. login-override 2.5. By @Alphix (#256)
- **login-o365: someone else's address from any tenant ("nOAuth").** With a multi-tenant setting, any work or school tenant could put any address in the `email` claim and log in as it. login-o365 0.8. By @Alphix (#255)
- **login-oauth2: unverified addresses.** An address the provider marked as not verified was taken as the login. login-oauth2 2.3. By @Alphix (#255)
- **two-factor-auth: guesses in parallel.** Wrong codes sent at the same time counted as one, so the lockout no longer limited guessing. two-factor-auth 2.21.0. By @Alphix (#255)
- **Address lists matched part of an address.** `*@example.com` also matched `x@example.com.example.net`, and `User@example.com` got past a black list listing `user@example.com`. black-list and white-list 2.3. By @Alphix (#255)
- **poppassd: commands in a password.** A line break in the login or a password sent poppassd commands of the user's choosing. change-password-poppassd 2.37. By @Alphix (#255)
- **change-password: LDAP DN injection and fast guessing.** A comma, plus or equals sign in a login or address named another entry than the user's own; the values are now escaped. A wrong current password now waits `login.fault_delay` seconds like a failed login. change-password 2.40. By @Alphix (#255)
- **mail-templates: unclean template HTML.** A template is a message in a folder, so whoever could put one there wrote HTML that went into the composer as is. It is now cleaned like a received message. mail-templates 0.4. By @Alphix (#255)
- **deepl-translate** asks for a session in every action, also on cores before 4.9.0. deepl-translate 0.5. By @Alphix (#255)
- **GnuPG: links in the shared temp directory.** For a long storage path, Tachyon linked the user's GnuPG homedir from `<temp dir>/tachyon`, a directory another local user could create first. It is now used only when owned by the PHP user and closed to others, links pointing elsewhere are replaced, and otherwise the `~/.gnupg` fallback is used. By @Alphix (#249, #253)
- **Fast password guessing outside the login form.** Only the login form waited `login.fault_delay` after a failed login. login-external, login-http, login-remote, login-cpanel, proxy-auth, the SSO login and adding an additional account answered at once. Every failed login now waits. By @Alphix (#257)
- **recaptcha: dropping cookies skipped the captcha.** Failed logins were counted per browser token, a cookie, so a client without cookies never reached the limit. They now count per client address as well. recaptcha 2.17. By @Alphix (#257)
- **Similar addresses shared a cache.** The cache drivers keep only letters, digits and underscores of an account's prefix, so `a.b@`, `a-b@` and `a_b@example.com` used one cache, including thread maps and search results. By @Alphix (#257)
- **An additional account's own SMTP password was sent encrypted.** It was never decrypted when the account was loaded, so SMTP got the ciphertext, and it was not cleared when the HMAC did not match. By @Alphix (#257)
- **OpenPGP.js: any listed signature counted as valid.** OpenPGP.js lists a signature whether or not it checks out, so a tampered message, or one signed with another key, showed as signed by the sender. This also applied when decrypting. By @Alphix (#261)
- **Nextcloud and ownCloud: the saved login was not escaped** in the personal settings form, so a `"` in the email or password ended the attribute and the rest became markup. By @Alphix (#261)
- **The data folder served to anyone.** The zip and tar releases keep `data/` beside `index.php`, protected only by `.htaccess`, which nginx, Caddy, lighttpd and Apache with `AllowOverride None` ignore. That served the configuration, logs and user data, and `admin_password.txt`, which anyone could make appear by opening `?admin` on a fresh install. The admin panel warns about it again, without the browser check that got admins banned by fail2ban, and the generated password gets a random file name there. By @Alphix (#273)
- **Autocrypt: any key from any sender.** Replying to a message imported the key in its Autocrypt header without asking, into the browser and the GnuPG keyring: a key for someone else's address, one with user IDs for other people, even a private key. A planted key then showed mail forged in another name as correctly signed, and its address went unescaped into the passphrase prompt. Only a public key for the sender's own address is imported now, only when the sender's domain signed the message with DKIM, and the prompt shows the address as text. With only GnuPG turned on, Autocrypt keys are no longer imported. By @Alphix (#272)
- **S/MIME: any PEM key on the server.** A key or certificate given as `file://path` was read from disk, and exporting the private key returned it, so any logged-in user could read the server's TLS key or any other PEM key the web server can read. Only inline keys and certificates are taken now. By @Alphix (#277)
- **S/MIME: certificates written outside the store.** A stored certificate was named after its subjectKeyIdentifier, raw bytes when it does not decode, so a certificate in a signed mail could name a path such as another user's store, and clicking Verify wrote it there. Certificates are named after their sha256 fingerprint now, and existing files are renamed. By @Alphix (#277)
- **S/MIME: a green badge for any signature.** A valid signature turned the badge green whoever had signed, a self-signed certificate claiming the From address included, and clicking Verify stored every certificate in the mail for later encryption. The badge is green only when a CA or the user's own store vouches for the certificate and it is issued to the From address; otherwise it says "Signer not verified" and names the signer. Only a CA-vouched signer's certificate is imported. By @Alphix (#277)
- **S/MIME: decrypted mail in a shared temp directory.** Decrypted mail and mail about to be signed went to `<temp dir>/tachyon` whoever had made it. It is used only when private to the PHP user, otherwise a `tmp` folder in the data folder. By @Alphix (#277)
- **IMAP commands in a sequence set.** A logged-in user could add IMAP commands to a FETCH by sending a message list as a string, a gap in the fix for GHSA-3w5p-7qc3-89gm. APPEND and the account import now check flags the way STORE does, so a hostile source server cannot do the same through a flag. By @Alphix (#276)
- **sendmail options in the From address.** With `mail()` and `labs.mail_func_additional_parameters`, a From with quotes and spaces added options to sendmail's command line. Only a plain address is passed now. By @Alphix (#276)
- **STARTTLS that could be stripped or prefixed.** With the security type "detect", a man in the middle who removed the STARTTLS offer got the login in clear; it is now refused unless the server is local. Data sent before TLS began after STARTTLS was read as if it came through TLS; that connection is now dropped. By @Alphix (#276)
- **A mail server could keep a worker busy.** A huge SCRAM iteration count kept PHP hashing for as long as it liked, as PHP's time limit does not interrupt it, and a connection that ended in the middle of an IMAP literal made the reader spin at full CPU. The count is capped at a million and the reader stops at the end of the connection. By @Alphix (#276)
- **Docker: code execution from the Docker network.** php-fpm listened on port 9000 on every interface, and FastCGI has no authentication, so any container on the same network could run code in the Tachyon container. It now listens on 127.0.0.1 only. By @Alphix (#284)
- **Message styles outside the message, and remote content without consent.** With "allow styles" on, `<style>` blocks went through a parser of our own that read some blocks differently than the browser, so a rule could get out of the message and restyle the whole webmail, or a `url()` could get past the filter and load. The browser parses them now. A style attribute looked only at the first `url()`, so remote layers after an inline image loaded without asking, and a `var()` fallback in a shorthand was never checked in either place. By @Alphix (#285)
- **Remote images whitelist entries matched part of an address or URL,** so `://cdn.bank.example` also allowed images from `cdn.bank.example.evil.example`, and `+spf`, `+dkim` and `+dmarc` passed on a result for any domain, not the sender's. By @Alphix (#285)
- **Markup from attachment names and sender names.** The new window and print view wrote attachment names as HTML, and `{{FROM}}` and `{{FROM-FULL}}` put the replied-to sender's name into HTML signatures as markup. By @Alphix (#285)
- **Docker: any client address.** nginx in the image passed the client's `X-Real-IP` header to PHP as its address, so anyone could pick one: enough to pass proxy-auth's proxy check and log in as any user, get around recaptcha's per-address count, or get someone else banned by fail2ban. PHP now gets the connecting address, or the one from `X-Forwarded-For` when it comes from an address in `TRUSTED_PROXIES`. By @Alphix (#284)

### Added
- **Give unread messages a light background** (Settings, General). Most themes show unread messages only in bold; this tints them slightly, in light and dark themes alike. Off by default, and admins can turn it on for everyone with `mail_list_highlight_unread`. A theme can set `--unread-highlight` to use its own colour
- **Double-click no longer has to go fullscreen** (Settings, General). Untick "Double-click a message to view it fullscreen" to keep double-clicks in the normal view. A double-click on a thread still opens the thread. Requested by @GodfreyJH (#280)
- **More tracking pixels blocked, and a count of them.** Images from the open-tracking addresses of SendGrid, Amazon SES, HubSpot, Mailjet, Postmark, Constant Contact, ActiveCampaign, Salesforce and others are hidden like tiny images, so "Display external images" or a whitelisted sender no longer loads them, and neither does an image made invisible with `opacity` or sized into a pixel by a `<style>` block. The message view shows how many were blocked

### Fixed
- Text typed into the Sieve view of the simple filter script was thrown away on save, as that script is always written from its filters. The view is read-only now, and the script popup can convert the simple script to an advanced one and back. Converting to simple keeps the filters the simple editor wrote and warns first when anything else in the script would be lost, so a filter script copied from another account can be pasted into a new advanced script and converted (#259)
- Inline PGP: a block between other text, such as the lines a web form adds around it, failed with "Not armored text", and decrypted text was read as a MIME message, so form lines like "Name: ..." at the top were taken for headers and the body came out empty. The decrypted text now replaces the block in the body. Decrypt errors also go to the browser console with their stack (#265)
- Unread counts in the account list were fetched once, 3 to 30 seconds after the page loaded, and never again, so mail that came in later did not show until a reload. They now refresh with the check mail interval. The count of the account you are in no longer goes missing when its INBOX loads before the account list, and the main account shows its count while you are in an additional account
- PHP 8.5 logged a deprecation notice for `PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT` on every MySQL connection, in core and in the change-password PDO driver. They now use `Pdo\Mysql::ATTR_*` where it exists. Reported by @domoxs (#252)
- An address book whose CryptKey was locked (sealed with an earlier password) came back empty without an error. It now shows with sync off, and a sync asks for the old password. By @Alphix (#257, #263)
- A CalDAV URL pointing at one calendar, such as Nextcloud's `.../calendars/user1/personal/`, synced every calendar of the account. Reported by @lvarnava (#260)
- A reply chain through iPhone Mail and FairEmail showed a row of empty quote folds, one for each empty quote those clients leave behind. Empty quotes are dropped now
- change-password LDAP driver: the salt was always empty, so `{CRYPT}` stored `*0`, which no password matches, and `{SSHA}` hashed without salt. change-password 2.41. By @Alphix (#261)
- Auto-collected contacts: a new contact was added for every message to an address written with capitals. By @Alphix (#261)
- Nextcloud: OpenID Connect auto-login never worked. By @Alphix (#261)
- IMAP: a search by tag sent the keyword quoted, which strict servers refuse; a literal right after a partial fetch's `<origin>` (GreenMail) failed the fetch; folder rights for non-ASCII folder names came back empty. By @Alphix (#261)
- Negative spam scores were read as positive, so a clean message could show a high score. By @Alphix (#261)
- Decrypted PGP/MIME messages with a part that has no blank line after its headers, or no Content-Type, could not be shown. By @Alphix (#261)
- PGP: a failed verify now shows why, cancelling the passphrase dialog is no longer an error, and verifying again keeps the signed parts. By @Alphix (#261)
- A forward, edit as new or draft copied the original's detached signature as an attachment. By @Alphix (#261)
- Editor: a list, quote or indent made from a selection skipped its first and last lines. By @Alphix (#261)
- "Detect hidden images" hid real images sized in `in` or `em`. By @Alphix (#261)
- login-gmail and login-oauth2: the callback also works as `?LoginGMail=` and `?LoginOAuth2=` (Pocket ID and others). login-gmail 2.41, login-oauth2 2.4. By @Alphix (#261)
- A dropped connection during the per-request IMAP login showed as a wrong password, and a send that failed before connecting to SMTP lost its real error. By @Alphix (#261)
- An additional account added with a name sent mail with the bare address until its identity got a name. By @Alphix (#261)
- change-password showed "could not save" for every refusal instead of the reason. By @Alphix (#261)
- avatars: a broken image instead of the identicon in the open message when the avatar failed. avatars 1.30. By @Alphix (#261)
- A click in the reading pane left the keyboard on the message list. By @Alphix (#261)
- A BIMI record without a logo gave the whole record as the logo URL. By @Alphix (#261)
- ics-viewer: the invitation panel did not appear for most invitations. ics-viewer 1.1. By @Alphix (#261)
- Contacts sync logged an undefined variable when its DAV client could not be made. By @Alphix (#261)
- PHP 8.5 logged a deprecation for `curl_close()` in cache-redis, change-password-cpanel and change-password-mailcow. By @Alphix (#261)
- With pcntl loaded, every gpg or openssl process that ended normally was logged as critical. By @Alphix (#261)
- An unreadable login cookie threw on every request until the next login; it is cleared now. By @Alphix (#261)
- GnuPG: without `HOME`, the `~/.gnupg` fallback became a relative path. By @Alphix (#261)
- Calendar: some repeat rules froze the calendar view, looping forever or walking to the year 9999 on every view, and the server worker with it: an hour of 24, zero-padded hours or months, yearly rules by year day or week number with a weekday, and long weekday lists. Rules by the second or minute, which no calendar app makes, are refused, and the event is left out with a warning in the log. A rule that never matches now gives up 100 years ahead. By @Alphix (#271)
- Calendar: BYMONTH was ignored in daily, weekly and monthly repeat rules, so `FREQ=MONTHLY;BYMONTH=3` showed every month. Such events now show only in the months they name, so existing ones show fewer dates. By @Alphix (#271)
- CardDAV and CalDAV: a DAV server on the same machine as Tachyon was refused with "URI host is not a public IP" although its address was public. The log now says the host is an address of this server itself, and both warnings name `[security] dav_allowed_hosts`, the setting that allows such a host (#275)

### Changed
- Settings, Folders: "Hide unsubscribed folders" is now "Manage folder subscription and visibility", with a hint that it shows the eye icon next to each folder and leaves the folders you hide out of the folder list (#266)
- Removed the unused gpgsm wrapper. By @Alphix (#249)
- Removed the HestiaCP integration (`integrations/hestiacp`). It came from SnappyMail and never worked: the install script aborted after a successful download, and Hestia only sets up webmail for the clients it ships templates for. The change-password-hestia plugin stays. By @Alphix (#258)

## 4.8.3 - 2026-12-10

Third release today, and the coffee machine has filed a complaint. @Alphix came back with three more holes, two of them already public through SnappyMail: the GnuPG actions let any logged-in user slip gpg an option of their choice, and proxy-auth believed the `Remote-User` header from anyone who sent one, because its safety check read a setting that does not exist. The third turned a backup restore into a way to install PHP of your own.

There is also the less dramatic matter of 4.8.1's new key asking people to type their additional account passwords again. Nothing was lost, the key just got replaced in the middle of the first account switch. It now gets replaced before anything looks.

### Before you update
- **proxy-auth takes the user header only from the proxy.** "Check Proxy" now works and is on, and it compares the connecting address with "Proxy IPNet" (default `10.1.0.0/24`). Set that to your proxy's address, for Docker the proxy container's network, or header logins fall back to the login form. Turn the check off only when nothing but the proxy can reach Tachyon
- **A backup restore leaves out the plugins.** Install them again from Extensions after a restore; their settings come back with the backup

### Security
- **gpg options from the browser.** Key IDs (export, delete) and the name and address of a new key went to gpg without a `--`, so a value starting with `--` was read as an option, one per request, for any logged-in user. With `--attribute-file` that wrote bytes of the user's choosing to any file the PHP user can write. Every value now comes after `--`, export and delete take only hex key IDs, and so does the key backup, where the ID becomes part of a file name. Public as item 2 of SnappyMail GHSA-q76m-wrw4-pc7q. By @Alphix (#243)
- **proxy-auth: login as anyone** for whoever reached Tachyon other than through the authenticating proxy, or through a proxy that passed a client's `Remote-User` on. The check read `proxy_check` where the setting is `check_proxy`, and had it run, it would have trusted X-Forwarded-For. It now checks the connecting address against "Proxy IPNet" (IPv4 and IPv6, CIDR), an empty header logs nobody in, and refusals are logged. proxy-auth 0.6. By @Alphix (#240)
- **backup: plugin code in a restore.** A restore unpacked `plugins/` along with the configuration that enables them, so the admin password was enough to run any PHP on the server, where plugin code otherwise comes only from the signed repository. backup 1.5. By @Alphix (#244)

### Fixed
- After the update to 4.8.1, the first switch to an additional account asked for its password again, in sessions started before the update. The new key replaced the old one while the switch was running, and the switch checked the passwords it had read just before. CardDAV and CalDAV sync could miss their password once the same way. The key is now replaced as soon as such a session is recognised. Reported by @codiflow and @ivnmad (#246)
- CardDAV sync with the account URL (or `account URL|book name`) instead of the address book's own URL found an empty book on Radicale and other servers that list their books under the account, so discovery and the name never got a say. Reported by @Cricx (#236)
- A deprecation notice from Calendar::jsonSerialize() on every sync. Reported by @Cricx (#236)
- phishing-guard took file names like `SECURITY.md` for domains, counted a router's own 192.168.x.x links as bare IP links, and raised the red flag for every newsletter whose links go through Brevo, Mailchimp and the like. Those links now get the amber warning, the list of services is a setting, and red warnings come first. phishing-guard 0.2. Reported by @codiflow (#233)

### Changed
- The message list shows DKIM, DMARC, SPF in the message view's order, lined up with the spam dot, with a bit of room between the icons. Asked for by @codiflow (#245)

## 4.8.2 - 2026-12-10

Update now, again. Yes, the same day. 4.8.1 had barely left the building when SnappyMail published the proof of concept for a hole we had looked for and missed: a sender with a name but no address got that name into the page as HTML, and from there into script. Opening the mail was enough. We had checked every sender name we could think of, as long as it came with an address. Lesson learned, encoding added.

The second fix is for anyone running the login-autoconfig plugin, which would cheerfully look up the mail servers of any domain typed on the login form, before checking a password, and then keep whatever it found.

### Before you update
- **login-autoconfig looks up only the domains you list.** Its new Domains setting is empty by default, which means no lookups: new domains are no longer set up automatically until you add them (`example.com`, `*.example.org`, or `*` for any domain, which lets anyone who runs a mail server log in here). Existing domain configurations are kept; check the `domains/` folder for ones you did not create

### Security
- **HTML in a sender name without an address.** A From header with only a display name, brackets escaped with backslashes, put that name unencoded into the message view header and the reply and forward quotes. Knockout reads bindings from planted templates, so this ran script in the reader's session as soon as the message was opened. Reported by @the-djmaze (SnappyMail GHSA-63mh-fhjg-6288)
- **login-autoconfig: unauthenticated SSRF and lasting mail server settings** ([GHSA-v4p2-47r6-wj2w](https://github.com/kimusan/Tachyon/security/advisories/GHSA-v4p2-47r6-wj2w)). For any domain typed on the login form, before a password was checked, the plugin fetched autoconfig and autodiscover URLs wherever the domain's DNS pointed, the server's own network included, and saved the servers it found as the domain's configuration. Lookups now happen only for listed domains, go to public addresses over https with same-host redirects, accept only mail servers on public addresses, and the configuration is dropped again unless a login with it works. The admin panel's lookup verifies certificates too. login-autoconfig 1.2. Reported and fixed by @Alphix

## 4.8.1 - 2026-12-10

Update now. The version number says "small patch", the Security section disagrees by about fifteen items, and one of them is critical: Tachyon downloaded plugins and core updates without checking who it was talking to, so anyone sitting between your server and GitHub could hand it a plugin of their own, and on Nextcloud it would install that without anyone clicking anything. Downloads now check the certificate and the release signature. Meanwhile @Alphix went through the code with a torch and a checklist, and the key that guards your stored passwords is now sealed with Argon2id instead of a single, rather lonely round of SHA-1.

Not all of it is armour plating. The new phishing-guard plugin squints at senders whose domain is one letter off yours, the message list can show the sender's address, SPF/DKIM/DMARC and the spam score before you open anything, replies can come from the alias a mail was sent to, and VirusTotal moves in as a plugin.

### Before you update
- **Internal CardDAV and CalDAV servers have to be listed.** Sync now reaches public hosts only. If yours runs on localhost, the LAN or a Docker network, add it to `security.dav_allowed_hosts` (names, addresses or CIDR ranges), unless dav-autoconfig already points there
- **Reverse proxies off loopback have to be listed** in `labs.http_trusted_proxies` for `http_client_ip_check_proxy`, set-remote-addr and add-x-originating-ip-header to read X-Forwarded-For. Otherwise every client is logged with the proxy's address, and fail2ban bans the proxy. Tachyon logs a warning once a day when it sees X-Forwarded-For from an address not on the list
- Admin panel sessions now end after 30 minutes idle and 12 hours in all (`security.admin_session_idle`, `security.admin_session_lifetime`), and every admin has to log in again after the update
- OAuth2 users (login-gmail, login-o365, login-oauth2) logged in from several browsers may have to log in again on all but one, when their stored key is replaced
- A user whose login has `+ & : | ? * < > " [ ] / \` in it gets a storage folder of their own (see Security). Their settings move along when the old folder holds a key that only their password opens; otherwise they start with default settings once
- `security.csp_report_only` replaces debug mode as the way to make the CSP report-only

### Security
- **Plugin and core downloads were not verified** ([GHSA-xhj7-xx2c-4hcv](https://github.com/kimusan/Tachyon/security/advisories/GHSA-xhj7-xx2c-4hcv)). The repository client skipped the TLS certificate check and unpacked whatever came back, and the signature in packages.json was read by nothing. Both clients now verify the peer, and an archive is kept only when its signature verifies against the Tachyon release key. Critical. Reported upstream by Jahn Kohlhas (SnappyMail GHSA-9cmw-3ghj-9q55)
- **An admin could write a web shell through the log file name** ([GHSA-xhj7-xx2c-4hcv](https://github.com/kimusan/Tachyon/security/advisories/GHSA-xhj7-xx2c-4hcv)). Log folder and file name are both set in the admin panel, and the log holds request data. Log files now always end in .txt or .log and other dots become dashes. Same report
- **Plain text messages could add attributes to links.** A URL or address with a quote in it closed the `href` and added an attribute of its own, such as a `style` that dresses the message up as something else. Quotes are now escaped, and the `)` or `>` after a link is no longer lost. Reported by @the-djmaze
- **Two logins could share one storage folder.** Folder names turned `+ & :` and the like into `-`, so `alice+tag@` and `alice-tag@` got the same folder, settings, sessions and stored keys included. Names are now encoded one to one. An existing folder is moved to the new name only when its key opens with the login's own secret. Reported by @the-djmaze
- **The CryptKey is sealed with Argon2id.** It protects additional account passwords, CardDAV and CalDAV passwords, PGP key backups and OAuth2 tokens, and was derived from the mail password with one SHA-1, so a copy of the data folder allowed cheap guessing. New keys are random, old ones are replaced at the next login and their data re-encrypted, and the seal is opened once per login. By @Alphix (#226)
- **CardDAV and CalDAV sync could reach the server's own network**, with methods and bodies the user picks, and the sync test showed what came back. Sync now reaches public hosts only, connects to the address it checked (no DNS rebinding), and shows an HTTP status at most. The sync actions refuse when sync is off. By @Alphix (#228)
- Admin panel sessions ran until the cache was cleaned, 48 hours or longer, and a password change left the other sessions running. By @Alphix (#228)
- Proxied SVG images are sandboxed, debug mode no longer relaxes the CSP, the default CSP gets `form-action 'self'`, and attachment downloads are always application/octet-stream. By @Alphix (#228)
- With "allow styles" on, a `<style>` block in a message could load a URL as soon as it was opened, without asking. By @Alphix (#228)
- Uploads (attachments, contact import, background image) now need the CSRF token like every other request. By @Alphix (#228)
- The contacts CSV export starts cells beginning with `=`, `+`, `-` or `@` with a `'`, so a sender's chosen display name can't become a spreadsheet formula. Phone numbers are left alone. By @Alphix (#228)
- X-Forwarded-For was taken from anyone, so a password guesser could pick a new address per request and never get banned. It is now read only from trusted proxies, and Client-IP not at all. By @Alphix (#228)
- login-external-sso compared the key with `==`, where `"1e3"` matched `"1000"`, and answered wrong keys at once. By @Alphix (#228)
- ldap-login-mapping escapes the login in the LDAP filter, and no longer writes every login to syslog. By @Alphix (#228)
- The image proxy answered a closed port differently from an open one, which made the server a port scanner for public hosts. Every failure is now the same 404

### Added
- **phishing-guard**, a new plugin with a banner above the message when the sender's name is another address, the domain uses punycode or looks like your own, Reply-To goes elsewhere, DMARC failed, or a link shows one domain and leads to another. Short links get a button that asks the server where they lead. Asked for by @codiflow (#233)
- **Sender address, SPF/DKIM/DMARC and spam score in the message list**, three settings under General, off by default. Asked for by @codiflow (#233)
- **Reply from the alias a message was delivered to**, per account and off by default. A reply comes from the To or Cc address on your domain that the delivery headers confirm. Asked for by @Quiwy (#192)
- **VirusTotal**, a new plugin with check buttons on attachments and links, and inline reports with a free API key. By @master3395 (#227, #239)
- A `messageView.attachment` plugin slot on each attachment of a message
- The invitation card offers the calendar the last answer went into

### Fixed
- Typing `1. ` or `* ` in a table cell, say in a signature laid out as a table, made the text vanish and broke the table. Reported by @codiflow (#5)
- Opening a message from a search with a space or non-Latin letters in it emptied the list. By @lavrentious (#229, #234)
- A Nextcloud install that came from SnappyMail ran on SnappyMail's data folder, so both apps wrote the same files, and an update of a disabled SnappyMail could switch Tachyon to a fresh empty folder. Tachyon now copies it once to a folder of its own. Reported by @plinss (#231)
- OAuth2 logins lost their token on the request after the login. By @Alphix (#228)
- The contacts CSV export put the display name in Title; it now holds the name prefix, with the job title in Job Title. By @Alphix (#228)
- Back from settings could show an empty message list

### Changed
- compact-composer 1.0.9 carries the table cell fix
- Translations updated for German, Norwegian Bokmål, Polish and Russian

## 4.8.0 - 2026-11-24

Update now. Somebody found out that the search box was also a command line, if you asked it nicely with a `%0D%0A`. A crafted link could make Tachyon whisper extra IMAP commands to your mail server as you: delete this, move that, copy everything somewhere it shouldn't go. Line breaks are now stopped at the door everywhere a value goes into an IMAP, ManageSieve or SMTP command. The Docker image moves to PHP 8.2.36 as well, because PHP had its own patch day on 19 November.

The calendar, meanwhile, has read RFC 5546 and is a little smug about it. Invitations get Accept, Maybe and Decline right in the mail, the answer lands in your calendar and in Sent, and a repeating event can be edited one date at a time, from a date on, or as the whole series. Yes, including that weekly meeting you have been meaning to decline since March.

### Security
- **IMAP command injection through a link** ([GHSA-3w5p-7qc3-89gm](https://github.com/kimusan/Tachyon/security/advisories/GHSA-3w5p-7qc3-89gm)). Values were written into IMAP commands without refusing line breaks, so a search term in a link, opened while logged in, ended the command and sent the rest as further commands. The same gap was in message keywords, the sort order, ManageSieve script names, SMTP addresses, identity addresses and the part numbers in download links. All of them now refuse a line break or NUL before anything is sent, and the sort order and part numbers only take the values Tachyon itself uses. Reported and fixed by @Alphix
- **The Docker image runs PHP 8.2.36**, with the fixes from PHP's 19 November security release, seven of them rated critical. Every earlier image runs 8.2.35. Reported by @avinash-0007 (#223)
- **Login cookies are keyed to the session.** The key used to be a token the browser kept in localStorage across logouts. It now comes from the server's HttpOnly session cookie, so each login and logout means a new key. A login starts a new session cookie and ends the earlier session on the server. Cookies get `__Host-` names over HTTPS, so a sibling subdomain or plain HTTP cannot plant them, keep the Secure flag behind a TLS-terminating proxy, and an encrypted cookie can no longer pick an unauthenticated cipher. All by @Alphix (#220, #224)
- A plugin that refused an account through the `filter.account` hook was ignored when the session was restored. By @Alphix (#218)
- The security docs recommend a hostname of its own over HTTPS, and say what a TLS-terminating proxy has to pass on

### Added
- **Answer calendar invitations.** A mail with an invitation shows a card with the event and Accept, Maybe or Decline. The answer goes to the organizer from the identity the invitation went to, and a copy is kept in Sent. With the calendar on, an accepted event goes into it, an update from the organizer replaces it, a decline or a cancellation takes it out, and one date of a series can be answered on its own from the calendar. Tested against invitations from Google, Exchange, iCloud, Horde and Nextcloud, thanks to the fixtures @ro0tf1sh collected. Asked for by @ro0tf1sh (#216, #222)
- **Repeating events.** The event editor gets a Repeat section: daily, weekly on chosen days, monthly, yearly, ending never, on a date or after a number of times. An occurrence opens with a choice of this occurrence, this and following, or all, and can be moved by drag on its own. Saving edits the stored event in place, so attendees, alarms and other fields the editor does not show are kept; a drag also no longer wipes the description and location
- ldap-contacts-suggestions 2.17 searches several base DNs separated by `|`, so meeting rooms outside the people branch can be suggested. By @Alphix (#217)

### Fixed
- A network blip while restoring a "stay signed in" session signed the user out for good, and a connection dropped during login was reported as a wrong password. By @lavrentious (#215)
- A mail server that refused a login for a reason of its own (unavailable, in use) was reported as a wrong password and logged as a failed login, which fail2ban reads
- A long attachment name cut into RFC 2231 sections was lost or replaced by a made-up name
- Showing external images broke the inline images of the same message
- The Nextcloud theme on Nextcloud 31 and later drew error, warning and success colours as pale tints, so the delete button looked disabled
- Contacts exported to CSV with a field ending in a backslash came back with the next field swallowed
- Split cookies of ten parts or more were joined in the wrong order, which ended the session. By @Alphix
- Tachyon could greet the SMTP server with "EHLO _" behind nginx's catch-all server name, which strict servers refuse
- The new mail sound did not play in Firefox
- A double click on a message's checkbox opened the message
- Admin and user plugin scripts shared one cache entry, so one side could get the other's scripts
- A CSP report from Chromium logged a PHP warning

### Changed
- The editor moves to Squire 2.4.11, where link detection no longer takes seconds on a URL followed by punctuation. compact-composer 1.0.8 carries the same editor
- Sabre VObject 5.0.0, with the iTIP and recurrence fixes the invitations need
- Translations updated for German, Polish and Russian, and Danish, German, Spanish and French cover invitations and repeating events

## 4.7.0 - 2026-11-17

Update soon if you use the admin panel: saving settings could reset application.ini to its defaults, and that includes switching every plugin off. Beyond that, plugins get a proper way to add buttons and panels without touching core templates, advanced search can look up a single day, and a round of fixes for the admin panel, the date picker and the folder rail.

### Fixed
- **Admin settings could reset to their defaults.** Saving the configuration emptied application.ini before writing it, and a request that read the file in that moment found nothing and wrote the defaults over it. The admin password, branding, CardDAV and CalDAV, time zone and logging settings were lost, and every plugin was switched off, two-factor-auth included, while domains and plugin settings survived in their own files. Changing the admin password or reinstalling the Nextcloud app was enough to set it off. The file is now written beside the old one and swapped in when complete, and a file that cannot be read is never written over. If it happened to you, check the settings above and the enabled plugins; a lost admin password has been replaced by a generated one in `admin_password.txt` in the data folder. Reported by @lvarnava (#211)
- **The admin panel froze for five seconds and then reloaded** when a mail tab in the same browser logged in, logged out or had its session end. The panel's security token was tied to the mail account, so its requests were rejected. It now has a token of its own, and a rejected token reloads the page at once instead of after five silent seconds. Logging out of mail still logs you out of the admin panel, but it now goes straight to the login. Reported by @lvarnava (#212)
- On a phone, the first date field on a page opened no calendar: in advanced search that was From, while To worked. The same hit the first date field in the contacts and calendar dialogs. Reported by @lvarnava (#207)
- The date picker's calendar icon opened a calendar that no click outside would close, two could be open at once, and one left open came back with the dialog. The calendar was also in English for every language but English, Danish, German, Spanish and French; it now follows the interface language for month and day names and the date format. Danish shows dd.MM.yyyy. Reported by @lvarnava (discussion #146)
- With the folder panel collapsed, a selected message showed through the icon rail when it opened over the list. Reported by @ivnmad (#208)
- The Tachyon theme drew the admin panel's title as a white outline in light mode. Reported by @ivnmad (#205)

### Added
- **On date in advanced search**, for a single day instead of the same date in From and To. With "Use the date it was sent" it matches the Date header. Asked for by @lvarnava (discussion #146)
- **Plugin slots.** `rl.addButton(slot, { label, icon, action, visible, enabled })` adds a toolbar or menu button drawn with the core markup, so it needs no template or styles and follows every theme. `rl.addToSlot(slot, template, factory)` puts a template in a named place, with the plugin's own state if it wants it. New places in the message view above the message, before the body and below it, in the message list's toolbar and menu, and under the folder list. A new place is one line in a core template. The four older functions keep working. See plugins/README.md. Prompted by @FathiBenNasr (#210)

### Changed
- deepl-translate 0.4 draws its message view buttons through `rl.addButton()` and needs 4.7.0
- Translations updated for German, Polish and Russian, and the search-filters plugin is now in Russian

## 4.6.0 - 2026-11-12

Your inbox called. It wants to look like it was made this decade.

4.6.0 is the colour release. The Tachyon theme is redesigned and comes in seven palettes, and Chris Jones's Modern theme moves in with seven more. Pick one under Settings, Themes and the whole app changes colour on the spot, no reload, no squinting at a grey toolbar wondering if it is 2009 again. Collapse the folder panel and it folds into a tidy icon rail with unread badges, in every theme.

The theme that shipped as Default is now called Snappymail. It earned the name: it is the look we forked from, and it is still there for anyone who misses the warm, grey glow of 2010s webmail. We won't judge. Much.

Under all that paint there are security fixes, so update even if you hate colour: a logged-in user could read files outside the avatars directory, and a folder name could put markup into a confirm dialog.

### New look
- **The Tachyon theme, redesigned.** Seven palettes: Blue, Teal, Green, Purple, Pink, Orange and Graphite. Anyone already on the Tachyon theme gets the new look with the update, whether they asked for it or not
- **Modern, a theme by Chris Jones** (@christopherjones), with the palettes Modern, Evergreen, Midnight, Clay, Graphite, Ink and Plum. Upstream it is seven separate themes; here it is one theme with a palette picker, because seven near-identical entries in a dropdown is how a theme menu turns into a scrolling exercise. Contributed under the MIT licence from tachyon-theme-modern (#186)
- **Any theme can offer palettes.** A theme lists them in a `theme.json` next to its `styles.css`, and Settings, Themes shows them as swatches. Switching palette loads no new stylesheet. Admins set the default palette under Admin, General, and the page paints in it from the first frame. `themes/example.css` documents the format
- **Inter ships with the app.** Modern and Tachyon asked for Inter but only got it where it happened to be installed; everywhere else the system font faked the medium and semibold weights and the text looked mixed. Inter now lives in `static/fonts` and is downloaded only when a theme uses it. Macs and iPhones keep San Francisco in the Tachyon theme, since Apple would sulk otherwise
- **An icon rail for the collapsed folder panel.** On a wide screen the collapsed panel becomes a 72px rail of folder icons with unread badges. Hover it, or focus the folder filter, and it opens over the message list without pushing it around. It works in every theme; Modern and NextcloudV25+ keep their own collapsed designs. Started life as a Material design by @DanClarke-io (#202)
- The collapsed state survives a reload, kept separately for the mailbox, user settings and the admin panel, so folding one leaves the others alone
- The admin menu collapses on desktop too. Before, some themes showed its toggle there, and a click only flipped the arrow, which was a very small and very sad animation
- The theme called Default is now called Snappymail, since Tachyon has been the default for a while and the name was starting to feel like a lie. A saved "Default" opens as Snappymail, and a theme that no longer exists falls back to Tachyon

### Added
- **A read/unread button in the message list toolbar**, next to Archive, Spam and Delete. It says "Mark as read" while anything selected is unread, otherwise "Mark as unread". By @DanClarke-io (#201)
- Advanced search takes a date range, both days included, and can search on the date a message was sent instead of the day the server received it. For an imported mailbox, the received date is the day of the import. Asked for by @lvarnava (#146)
- An About tab under Help with the version, website, source and licence. Asked for by @lvarnava (#195)

### Security
- **A logged-in user could read files outside the avatars directory.** The avatars plugin put the requested address into `glob()` patterns unchecked, so an address like `x@../configs/application` returned `application.ini` as the avatar, and the same worked for other files under the private data directory. The plugin (1.29) now stops at a domain that is not a plain host name, and every `glob()` has a check of its own. Reported by Fathi Ben Nasr, Convergent Cloud Computing (GHSA-323m-8c8g-6xwj)
- **A folder name was rendered as HTML in two confirm dialogs.** Moving or copying every message a folder or search holds (new in 4.5.0) and purging a folder (inherited from SnappyMail) put the folder name into the dialog unescaped. A folder in a shared namespace is named by another user, who could put markup into a dialog you were about to confirm. Reported by @ZaphodB (GHSA-w5qm-c43v-c7cq)
- Links in a message body keep their href only for an allowed scheme. Before, `javascript:`, `data:`, `vbscript:` and `file:` links came through. Inherited from SnappyMail and ported from its fix (GHSA-7463-5wp4-wx54)

### Fixed
- **Moving, copying or deleting more than about 11,000 messages at once failed** with "Too long argument" on Dovecot, which made select-all from 4.5.0 useless on big folders. Each message went into the IMAP command on its own; runs of messages are now sent as ranges, and a long list is split over several commands. Reported by @lvarnava (discussion #203)
- Images in fixed width cells stretched to the full width of the pane since 4.5.0. MJML mail was hit hardest: a 12px icon rendered 259px wide. Reported by @peterkeist (#197)
- A table declaring a narrow width squeezed its images down to it, so a newsletter with 700px images in a 40px table rendered as a 74px column (#178)
- The content of unknown elements was dropped from message bodies, so a mail wrapping its text in a made-up tag showed up empty. Reported by @kellej1983 (#191)
- Since 4.5.0 a session could end at random while the server rewrote its record, and the browser window reloaded. Reported by @codiflow (#198)
- CalDAV and CardDAV sync could be switched on with no URL, and then synced against localhost. An empty URL now means sync is off. Reported by @codiflow (#199)
- A change to a domain's SMTP "Use short login" setting was ignored until the user logged in again. Reported by @docbill (#194)
- A quoted image with no size of its own showed at full size in the reply editor
- Preview lines squeezed full-width message list rows onto one line (#148)
- Modern squeezed the sender out of short list rows and hid the list star on touch screens

### Changed
- Translations updated for Polish and Russian

## 4.5.0 - 2026-11-05

A feature release, the first since 4.4.0. You can now select every message in a folder or a search, not just the page on screen, and act on all of them at once. Two new plugins: one keeps reusable messages as templates, the other translates mail through DeepL. Thunderbird's 1 to 5 tag keys work, and the Nextcloud integration gets a default save folder.

Worth taking for the security fixes alone if you open mail from strangers, which is everybody: a sender could make its own message show as DKIM verified, and an IMAP keyword could put markup into the message view.

### Security
- **A sender could vouch for its own message.** `AuthStatuses()` read every `Authentication-Results` header without looking at who wrote it, so a sender could attach `dkim=pass` for its own From domain. On unsigned mail that forged line was the only DKIM result left, so the message view showed the From address as verified and a `+dkim` remote-image rule loaded tracking images without asking. A result now has to come from a server the install trusts. The new `security.trusted_authserv_ids` setting names those servers; left empty, the topmost header's authserv-id is taken as the local one. That default needs the receiving server to strip headers carrying its own id, as RFC 8601 tells it to. If your server adds no results of its own, set the option, or the sender's header is still the topmost one. Inherited from SnappyMail. Reported by @ZaphodB (GHSA-vqwv-r925-cmrq)
- **An IMAP keyword was rendered as HTML in the message view.** The tag label was built from the raw keyword and bound with `html:`, and an IMAP atom may contain `<`, `>` and `=`. A Sieve script that copies a header into a flag, or another user on a shared folder, could therefore put an `<img>` there that loaded when the message was opened. Script does not run under the shipped CSP, but it would on an install that added `unsafe-inline` for a plugin. The tag area sits outside the message body, so neither the sanitizer nor the remote-image consent covered it. Inherited from SnappyMail. Reported by @ZaphodB (GHSA-vqwv-r925-cmrq)
- The DKIM signer was matched against the From address with `strpos()` used as a boolean, which was wrong both ways. An exact match at offset 0 counted as no match. A signature from `example.org` passed mail from `evil-example.org`, and a DKIM pass is what unlocks BIMI and favicon avatars. Both sides are now compared as domains, and a subdomain of the signing domain still counts
- Auto-logout was only a timer in the browser. Closing the tab stopped it, the cookies outlived the tab, and a new tab got straight back in for up to three hours. The server now refuses a session idle for longer than the user's auto-logout setting plus three minutes. The same exemptions apply as before: "never", and a "stay signed in" login. A session open at upgrade time starts counting from its next request, so nobody is logged out by the upgrade. Reported by @florihupf (#185)
- Stored data is no longer passed through `unserialize()`. Two places fell back to it for the format very old versions wrote. The settings decoder did it on decrypted storage with no class allow-list, and two-factor-auth did it for records from before JSON. Data that old is no longer converted. Thanks to @ZaphodB (#184)
- **A two-factor record that cannot be read now refuses the login.** Before, an empty, damaged or unreadable record counted as "no second factor", so the password alone got in. A restore that set the wrong file owner was enough to cause it. The log line names the record, because removing it by hand is the only way back in for that user. Worth knowing before you restore a backup. An open session still loads with 2FA forced, rather than failing with a 500. Thanks to @ZaphodB (#184)

### Added
- **Select every message in a folder or search, not just the page.** Tick the page and a banner offers the rest: "Select all messages in this folder", or "that match this search". Move, copy, archive, spam, delete, drag and drop, read, flagged and tags then act on all of them. A move, copy or delete of the whole selection asks first and names the count. With threads on, the rest of each matching thread comes along. Forward, the downloads and the Nextcloud .eml save work on the loaded messages only, so they are off while everything is selected. Not offered for a search across folders. Asked for by @lvarnava (#182)
- **Mail Templates plugin.** Save the message you are writing as a template and insert it into a later one. A template is a message in a "Templates" folder, which is where Thunderbird keeps its own, so they are in your mailbox backup and other clients see the same list. Asked for by @GodfreyJH (discussion #176)
- **DeepL Translate plugin.** Translates a received message in place with its formatting kept, or a draft into the recipient's language before sending, with a second click to undo. It only runs when you click, since the text goes to a third party. Works with Free and Pro keys. Every DeepL call is made by the server, so the key never reaches the browser. The key can be the user's own, the admin's (stored encrypted), or `TACHYON_DEEPL_AUTH_KEY` from the environment
- Keys 1 to 5 toggle the Thunderbird labels on the selected messages, and 0 removes all five. Requested by @pzystorm (#171)
- Settings, Folders shows the total number of messages across every folder, Trash and Spam included, so you can check a backup or an import against it. It needs the IMAP LIST-STATUS extension and stays hidden without it, because without it the count would come up short and still look complete. Asked for by @lvarnava (discussion #181)
- **A Nextcloud tab under Settings** sets the folder attachments and messages are saved to, and whether to ask every time. With asking off, a save goes straight there. Asked for by @lvarnava (#117)
- Two community helpers under `contrib/`: one checks for a new release, one sets file permissions for the web updater. Thanks to @GodfreyJH (#179, #180)
- For plugin authors: named slots for a plugin control in the compose window (`rl.addComposeHeaderRow`, `rl.addComposeButton`) and in the message view's toolbar and menu. Plugins no longer have to splice markup into core templates they do not own. send-save-in and nextcloud have moved onto them

### Fixed
- **Pressing Enter at the top of a reply lost the new line in Firefox**, so only a second Enter appeared to work. Shift+Enter at the end of a line had the same symptom in both Firefox and Chromium. Pasting or inserting HTML that ended in a line break inserted nothing. Reported by @daniu-de (#165)
- **Choosing Arial in the font menu wrote no font.** Unstyled text showed as Arial, the app's own font, so picking Arial changed nothing and the mail went out with no font set. Unstyled text now shows as "Default". The serif group was labelled "sans", and the Arial stack put Arial Unicode MS first for recipients with Office. Compact Composer had the same menu and gets the same fixes. Reported by @dertinger (discussion #177)
- **Some marketing mail rendered as a column about 150px wide.** A fixed-width mail inside a wrapper table with no width of its own had nothing for its percentage widths to resolve against. Reported by @GodfreyJH (discussion #178)
- A reply to a message carrying a whole HTML document inside a quote quoted that document and dropped what the sender had written above it. Also reported upstream as snappymail#2089
- SPF and DMARC showed "none" on mail the server had passed when the result carried no identity, which GMX among others writes. Reported by @ivnmad (#168)
- A subject folded before an encoded word lost the space there ("voséquipements"), and every other fold left two spaces, which carried into reply subjects. Thanks to @FathiBenNasr (#170)
- The tag menu listed private keywords other clients set, such as `$Filtered` and `$has_cal`, and listed every Thunderbird label twice when the server reported `$Label1` in mixed case. Cancelling "New tag" threw an error (#171)
- A contact photo never showed up for a sender once an avatar lookup had found nothing. With contacts as the only source, which is the default, the photo was never even requested. Reported by @florihupf (#172)
- A CalDAV event or a contact whose file name held a space never synced, failing with "Malformed input to a URL function". Reported by @florihupf (#174)
- A search across folders showed only the time on each row, with the date hidden in the tooltip. Reported by @remmmi (#150)
- **Nextcloud:** saving a message as .eml always reported failure, including when it worked. The folder dialog was broken in the NextcloudV25+ theme, the default inside Nextcloud, with radios floating mid-row and no visible way to open a folder. The root folder could not be chosen once a subfolder had been remembered. A second batch of file links joined the end of the previous line. The text tab now comes forward after links are inserted, and a successful save shows a check. Checked on Nextcloud 34 with group folders. Reported by @lvarnava (#117)
- Inserting anything next to a link left an empty copy of that link in the message
- `\Tachyon\API` did not resolve on a case-sensitive filesystem when a request reached it first, which `imapsync.php` does. Also fixed upstream as snappymail#2008
- The gpg helpers used the backtick operator, which is deprecated in PHP 8.5

### Changed
- "Remember Me" on the login page now says what it does: it keeps you signed in for 30 days and turns auto-logout off. Several people took it to mean "remember my username" (#185)
- Translations updated for Czech, German, Finnish, Polish and Russian, with Czech and German now complete

---

## 4.4.7 - 2026-10-21

The last three of the back-button regressions, two of which only show on a large mailbox or on a phone. Plus the end of the admin password error on Docker upgrades, calendars that could never be removed, and a way to log logins on their own.

Worth taking if you run the Docker image, because it is rebuilt on PHP 8.2.35 and the 4.4.6 one is not, or if your inbox holds more than 10,000 messages, because no conversation could be opened in one at all.

### Security
- **The Docker image is rebuilt on PHP 8.2.35. Upgrade it.** The 4.4.6 image shipped 8.2.34, which carries CVE-2026-109618 and CVE-2026-109619, both rated critical and both ending in remote code execution: the first because an out-of-memory error exits through `longjmp()` and leaves request memory in a state shutdown then reads, the second because global state a worker keeps between requests is read after the memory it points at has been freed. Neither is anything Tachyon does, and nothing in the application can guard against them. The application is unchanged; the image is rebuilt on the current `php:8.2-fpm-alpine`, which is 8.2.35 on both amd64 and arm64, plus one Dockerfile line to get past an Alpine musl revision that broke the build for a few hours. If you pulled `v4.4.7` or `latest` on the day it was tagged you have the 8.2.34 image and want to pull again; `docker run --rm ghcr.io/kimusan/tachyon:v4.4.7 php --version` settles it. Caught by @a01fe. If you installed from the tarball or the Debian package instead, this release does nothing for you and you want your distribution's PHP 8.2.35, 8.3.36, 8.4.27 or 8.5.12. Reported by @limolitz (#166)

### Fixed
- **No thread could be opened in a folder holding more than `message_list_limit` messages**, 10,000 by default, which showed as the full folder under a "Back to message list" button. That branch answers with the most recent slice rather than working out the whole uid list, and says in its own comment that it does not use THREAD; a request naming one thread fell into it and got the unthreaded folder back, with the thread uid still echoed in the response. It could not escape either, because the one thing that lifts the limit is a cached uid lookup that is itself skipped whenever a thread is named. A mailbox growing past 10,000 messages was enough to turn this on, which is why it had worked for years and why the IMAP server was never at fault. Reported by @floppybl (#156)
- **The whole folder sat on screen, with no spinner, while a thread loaded.** The test that drops the messages on screen when they no longer answer the request compares the folder, the search and the offset. Entering a conversation changes none of those from page 1, so nothing was dropped and the old list stayed there until the thread arrived. On a large mailbox that is indistinguishable from the thread never loading. From page 2 or later it did clear, because the offset moved, which is what made it look intermittent (#156)
- **Moving to the next message across a page boundary flashed the next page's list**, on mobile, where the list and the message are separate views rather than side by side. Crossing a boundary calls `gotoPage()`, which writes an address with no message in it, and the back-button work in 4.4.3 taught the route to read that as "close the message". The route now leaves the open message alone for the one dispatch where a selection is already pending. Reported by @lvarnava (#157)
- **A Docker upgrade reported an admin password failure on every restart**, on an installation where nothing was wrong and nothing needed doing. The entrypoint treated a missing `admin_password.txt` as a failure without asking whether a password was already configured, and on an existing installation that file is legitimately absent: it is written once, on the first run, and an administrator who read it and deleted it, which is the sensible thing to do with a password in clear, ends up in the same position as one who set their own. Three cases now, and only the last of them can fail. Reported by @jon4156 (#158)
- **A CalDAV calendar could not be removed once it had been seen.** The code that stores a discovered calendar only ever inserted or updated it, and nothing anywhere deleted one, so moving the URL from a single public collection to the DAV root left the old collection sitting next to the new ones for ever. A sync now reconciles what is stored against what discovery returned. A calendar missing from the listing is hidden at once, and its events are removed only after a second sync confirms it, because a PROPFIND answers per collection and one the server refuses while answering for the others is indistinguishable from one the user deleted. Clearing the URL, or setting sync to No, removes them all on save. Reported by @Quiwy (#164)

### Changed
- **A login can now be logged without logging every request.** A successful login wrote nothing to the main log at all, so it could only be seen at level 6, among the per-request traffic; it is a notice now, at level 5. A failed login went only to the fail2ban file and to `LOG_AUTHPRIV`, both off by default, so the ordinary log could not tell a failure from no attempt at all; it is a warning, which is visible at the default level of 4. Both carry the ip and the login through the same substitutions the fail2ban format already uses, so nothing new is exposed and no password goes near them. Worth knowing before upgrading: an installation with logging enabled therefore starts recording the client ip and the login for failed attempts. Asked for by @dionysius (#163)
- **The syslog driver sent everything at `LOG_INFO`.** It pinned its own level in the constructor, so an error and a debug line arrived at the same priority and filtering by priority did nothing at all. `Driver::Write` had the severity the whole time and dropped it before handing the message over; the driver signature now carries it through to `syslog()`. Found in #163
- Translations updated for French and Polish

---

## 4.4.6 - 2026-10-16

Four releases in two days, three of them today, to clean up after one change of mine. Sorry. Writing the open message into the address bar, added in 4.4.3 so that Back works and a message can be linked, reset a different piece of the mailbox on every click, and each one surfaced as its own bug. Everything the address bar carries is now read and applied in one place, and the rest of the links that write it have been gone through rather than waited on.

If you are on 4.4.3, 4.4.4 or 4.4.5, take this one.

### Fixed
- **Opening a message from page 2 or later jumped back to page 1**, after which the previous and next arrows walked a list that no longer held the open message and appeared to do nothing. A message link has nowhere to record the page, so the route reported page one for every one of them and the list was reloaded at the top. Reported by @lvarnava (#157)
- **Opening a message from a search threw the search away** and reloaded the whole folder behind it. The link dropped the search, which the route has always been able to carry after the uid. Found while fixing #157, not reported
- **Clicking the conversation count showed the whole list, and Back to list stayed in the thread.** The test that stops every message click refetching the list compared the folder, page and search, and the thread uid is none of those: it travels inside the folder part, so entering or leaving a thread changed nothing it looked at and the reload was skipped in both directions. Reported by @floppybl (#156)
- Reloading the browser while reading a message inside a thread came back with the whole folder behind it. The thread uid was applied only when the address bar held no message. Found by going through the remaining links rather than from a report

---

## 4.4.5 - 2026-10-16

Take this one if you run 4.4.3 or 4.4.4 and any of your folders has a space, an accent or a nested path: opening a message showed nothing at all.

### Fixed
- **A message opened to an empty body**, in any folder whose name is not plain ASCII. The fix for #153 in 4.4.4 put the correct folder hash into the address bar, and then the route handler took that hash for a folder name: it compared it against the open message's full name, which never matches, built a replacement message naming a folder that does not exist, and the request for it was dropped without a word. So the body loaded and was immediately replaced by nothing. Both the comparison and the new message now use the folder's full name, which the route handler has already resolved. Diagnosed, down to the line, by @remmmi (#155)
- **Installing the Debian package over an older `tachyon` package stopped on a file conflict.** The rename in 4.4.3 left `tachyon-webmail` owning the same paths without declaring that it replaces them, so `apt install ./tachyon-webmail_*.deb` aborted unless the old package was removed first, which broke unattended installs. A versioned `Replaces` hands the files over. There is deliberately no `Breaks`: Debian's unrelated `tachyon` ray tracer also satisfies `<< 4.4.3~`, and apt would have offered to remove it. Diagnosed and tested, including against python-apt, by @ZaphodB (#154)
- Asking for a message in a folder that cannot be resolved now says so in the browser console, with `[debug] javascript = On`. It returned false in silence before, which is how the two bugs above stayed invisible while the message view simply sat empty

### Changed
- Installing the Debian package now warns, once, while an older `tachyon` package is still installed. `Replaces` hands over the shared files but does not remove that package, and what stays behind is a complete older copy of the application under `/usr/share/tachyon`, missing the security fixes from 4.4.0 through 4.4.3. Run `apt remove tachyon` to clear it

---

## 4.4.4 - 2026-10-16

Take this one if you run 4.4.3: clicking a message could fill the search box and open nothing, for anyone whose folders are not named in plain ASCII.

### Fixed
- **Clicking a message filled the search box and showed nothing**, on 4.4.3 only. Message links name a folder by a URL-safe hash of its full name, because a full name may hold the hierarchy delimiter and anything else; the click path passed the full name instead, so a folder like `Lists/dev` produced extra path segments, no route matched it, and the tail was read as page and search. A folder named only `[a-z0-9._-]` hashes to itself, which is why `INBOX` behaved normally and this reached release: Dovecot's default `.` delimiter is in that class, Mailcow's `/` is not. Two older instances of the same mistake go with it, in the folder jumped to when a message is not in the current list, which is also how "select next after delete" moves, and in the notification for several new messages. Reported by @codiflow (#153)
- The admin Contacts connection test reported plain success while contacts were switched off, so a green result said less than it appeared to and sent an administrator hunting for the fault elsewhere. It now has three outcomes: the database failing, the database answering while the feature is off, and both together. Found through #145

### Added
- **A line or two of the message body under the subject in the list**, off by default, with a setting under General for one line or two. The text comes from the IMAP server over `PREVIEW` (RFC 8970), which means no extra fetching and no HTML to strip, since the server is required to hand over plain text. Where a server cannot do it the setting says so rather than appearing to work, and where an administrator has turned it off the setting is hidden. Asked for by @DanClarke-io (#148)
- **A show/passphrase toggle on both login screens.** Hidden by default, and it cannot submit the form or reveal anything before the page has finished loading. Asked for by @goddies (#131)
- A **Material** theme, modelled on Material Design 3, in light and dark, with no web fonts fetched. Thanks to @DanClarke-io (#151)
- `MailClient::MessageListByTuples()`, a supported way for a plugin to hand the core a page of `[folder, uid]` pairs and have it fetched and rendered, for search backed by an external index or a conversation ordering. The caller's order is kept across folders, repeats collapse, and pairs that could not be read are reported back. Asked for by @remmmi (#140)

### Changed
- The login-o365 documentation no longer offers the two redirect URI forms as equal alternatives. Microsoft permits a query parameter in a redirect URI only for work and school registrations, so a personal Outlook account must use the path form, which is the extension's default. Raised in #114
- Translations updated for Polish and Russian

---

## 4.4.3 - 2026-10-15

Worth taking if you run 4.4.2: opening Drafts could fail outright on PHP 8.4, the Debian package pulled in a second PHP, and logging out did not end the session.

### Known issues
- **An installation upgraded from before 4.4.0 can find Contacts, Calendar and additional accounts switched off**, with nothing in the interface to say why and only `AddressBook[ERROR]: CryptKeyError[111]` in the log. Each user has a `.cryptkey` sealed with their mail password, and on hosts with neither the sodium extension nor a usable OpenSSL cipher it was sealed with XXTEA. The forgery fix in 4.4.0 changed how that key is derived, because the salt stored inside such a token was the entire key, so one written before 4.4.0 cannot be read after it and cannot be recovered without reopening the hole. Delete that user's `storage/<domain>/<user>/.cryptkey` and log in again. A saved CardDAV, CalDAV or OAuth password then has to be entered once more; contacts and calendar entries are not encrypted with this key and are untouched. A mail password changed outside Tachyon has the same effect, since nothing is left to reseal the key with. See the [FAQ entry for 111](https://github.com/kimusan/Tachyon/wiki/FAQ). Reported by @janciorules (#145)

### Security
- Logging out left the server-side session alive. `Logout()` asked the browser to drop two cookies and nothing else: the `StorageType::SESSION` record that `getMainAccountFromToken()` actually checks stayed where it was, and the clear of the `SESSION_TOKEN` cookie had been commented out. Anyone holding a copy of the cookies from before the logout kept full mailbox access without the password, and since `FileStorage::Get()` touches the file on every read, a session being replayed never aged into the three hour sweep either. Reported by Fathi Ben Nasr, Convergent Cloud Computing (GHSA-gc87-g2gf-xj6q)
- Backup restore ran without an admin session. `JsonAdminRestoreData` asked only whether the request had reached the admin panel, which is true for anyone able to load it, and the core rule requiring a login for `Admin*` actions did not cover it: a plugin action is dispatched as `PluginJsonAdminRestoreData`, so the test on the name starting with `Admin` never matched. The restore now demands an admin login, ignores the client's `Content-Type`, and will only write to the four directories and the one contacts database a backup legitimately contains, refusing the archive outright if it holds anything else. Reported by Fathi Ben Nasr, Convergent Cloud Computing (GHSA-5r45-3mqm-hcvg)
- The IMAP sequence-set range pattern had no end anchor, so a value merely starting like a range was passed through whole and anything following it was read as more of the IMAP command. Nothing in the tree feeds it anything but server-derived integers, so this was a sharp edge rather than a hole, but it is the single place every FETCH, STORE and COPY sequence is built. Found while answering @remmmi (#140)

### Fixed
- **Opening Drafts could report "unknown error" and show nothing**, on PHP 8.4. A draft holds whatever was typed, so an address can have no domain at all, and `idn_to_utf8('')` throws a `ValueError` on 8.4 where older versions returned false. That happened while the message list was being serialised, so the whole response failed rather than one address. Reported by @daniu-de (#122)
- **The Debian package pulled in a second PHP.** 4.4.2 added a versioned `php-fpm (>= 2:8.2~)` dependency, which no unversioned `Provides` can satisfy, so an existing working `php8.3-fpm` stopped counting and apt installed 8.4 beside it. The constraints are gone, as they were in 4.4.1; the 8.2 floor is still enforced at startup by `Integrity::phpVersion()`. Reported by @lvarnava (#134)
- **The package is now called `tachyon-webmail`.** Debian already ships an unrelated `tachyon` in bookworm/main, a parallel ray tracer. Reported by @lvarnava (#135)
- A fresh install could log that it had created the admin password and where to read it, and that password was then refused. It was written to `admin_password.txt` before the hash was stored, and `Config::Save()` returns a bool that nothing looked at, so wherever `application.ini` could not be written the file existed and held a password that had never been stored anywhere. Saved first now, and the file is written only if that worked. Reported by @jon4156 (#133)
- The ics-viewer fix listed in 4.4.2 reached releases but not git checkouts: #127 widened the match in `message.js` and left `message.min.js`, the file the plugin actually loads, untouched. Release packaging runs terser over every plugin, which is how this turned up
- In the Nextcloud file picker, the "Select folder" footer showed where it means nothing. It used the `hidden` binding, which any author rule carrying a `display` beats, and is now bound on `visible`. The button is also relabelled to the already-translated save string. Reported by @lvarnava (#117)

### Added
- **The Back button now closes an open message, and a message has its own link.** The route has always understood `#/mailbox/<folder>/m<uid>`, so a pasted link worked, but nothing ever wrote such a hash. Opening a message now pushes a history entry, arrow keys replace it rather than leaving one per message, and the preview pane filling itself at folder load writes nothing. Idea from @remmmi (#141)
- Back out of the last of the client's own history entries and you are asked before you leave, rather than simply landing wherever you were before
- The Nextcloud folder picker opens on the folder used last, with each level on the way down opened, so a nested folder is reached rather than only a top level one. Asked for by @lvarnava (#117)

### Changed
- The date format setting now previews with a date whose parts cannot be confused for one another. Thanks to Antonios Vamporakis (#137)
- Translations updated for Polish and French, and plugin strings for Polish, French and Russian

---

## 4.4.2 - 2026-10-09

A release worth taking promptly: 4.4.0 and 4.4.1 could make login impossible on a host without the sodium extension.

### Fixed
- **Upgrading to 4.4.0 could make login impossible on a host without the sodium extension**, with `Folders error: HTTP Token mismatch` after every attempt. `openssl_get_cipher_methods()` lists ciphers the provider will not actually use, and on OpenSSL 3 that includes `aes-256-cbc-hmac-sha1`, which is the shipped default. Encryption fell back to xxtea, correctly, but the hardening added in 4.4.0 then refused xxtea whenever `openssl_decrypt()` merely existed, so the server rejected the tokens it had just minted and no session could be established. The cipher is now tried rather than looked up, a working one is used when the configured one is not, and the refusal asks whether openssl can really be used. Affected installs are signed out once and move to proper encryption. Reported by @realsimix (#121)
- Save in Nextcloud selected a folder, turned its spinner and wrote nothing. The plugin called `\OCP\Files::getStorage()`, which Nextcloud deprecated in 14 and has since removed, so the call threw and the save failed silently. The same call was in the "Save as .eml" path. Reported by @BlackIkeEagle (#116)
- The Nextcloud file picker put a `select` button on every folder row and floated its checkboxes out of line. Folders now carry a radio confirmed from the footer, file names are clickable labels, and the rows line up. Reported by @lvarnava (#117)
- A plugin updated to a build-numbered version kept reporting the version before it and offered the same update for ever. The release-time bump wrote the new version into `packages.json` but packaged an `index.php` still declaring the old one, and the admin panel reads the installed version from that constant. Reported by @ivnmad (#119)
- Several callers passed HTTP headers as an associative array, which reached curl as bare values and were sent malformed and dropped: the integrity check, the breach lookup, which therefore travelled without its API key, and the CardDAV upload path, which answered `403 supported-address-data`. Thanks to @FathiBenNasr (#124)
- Only the first `data-*` attribute was stripped from a composed message, because removing an attribute while iterating a live `DOMNamedNodeMap` ends the iteration. The rest went out in sent mail and saved drafts. Thanks to @FathiBenNasr (#126)
- An empty contact list on either side of a CardDAV sync deleted everything on the other. An empty list is more often a fault than an intent, so deletions in that direction are now skipped and logged. Thanks to @FathiBenNasr (#125)
- The ics-viewer panel never appeared on invitations from Evolution or Exchange, which put the calendar part inline and repeat it as `application/ics` rather than attaching `text/calendar`. Thanks to @FathiBenNasr (#127)

### Security
- The two-factor-auth plugin keeps its TOTP secret sealed rather than in clear, and backup codes only as hashes. A code from an already-accepted 30 second step is refused, and five failures in fifteen minutes lock that account's second factor for fifteen. Existing enrolments and printed backup codes carry over untouched. Thanks to @FathiBenNasr (#128)
- The avatars plugin answered without a session and fetched a URL chosen by whoever asked, with the SSRF gate switched off, then cached the result under any address. Only instances with `bimi` or `favicon` enabled were affected; both default to off. Reported by Fathi Ben Nasr, Convergent Cloud Computing (GHSA-2r3w-3qmp-ppf2)

### Changed
- The Debian package gains a signed `tachyon_<version>-1_all.changes` file for importing into reprepro or aptly, declares `php-xml`, without which a clean Debian 13 install fails the integrity check, and requires PHP 8.2 or later. `php-openssl`, `php-exif` and `php-sodium` are dropped, none of them being real packages on Debian. Thanks to @dionysius (#129)
- **The two-factor secret is now tied to `APP_SALT`.** Lose or regenerate `SALT.php`, by restoring a backup without it for instance, and every user loses their second factor with no way back but an administrator clearing their record. Before this the secret was stored in clear and survived such a change. Back up `SALT.php` with the data directory

---

## 4.4.1 - 2026-10-07

### Fixed
- The first request after an upgrade could die part way through the page. It empties the cache directory, and requests arriving together all got past the version check before any of them recorded the new version, so several walked and deleted the same tree at once; one removed a directory another had already listed and that request ended in a fatal. A browser left holding a half-built page has no usable request token, so later calls come back as `Folders error: HTTP Token mismatch`, which reads as a login fault rather than an install one. Found in the log attached to #121, though it was not the whole of what @realsimix was seeing; the rest of that report is fixed in 4.4.2

---

## 4.4.0 - 2026-10-07

A security release. Nine issues were reported privately by @ZaphodB, eight of
which are inherited from SnappyMail and present in its `v2.38.2`. They were
disclosed publicly on 2026-10-06 before the report reached us, so there is
nothing left to embargo. Upstream has been told.

### Security
- An encoded-word in a Message-ID could inject headers into a reply. `DecodeHeaderValue` stripped CR and LF before decoding RFC 2047, so `=?utf-8?B?...?=` carrying a line break came out with it intact; replying copies Message-ID into In-Reply-To, and the reply then carried header lines, or body text, chosen by whoever sent the original. Sent as you, DKIM-signed by your domain, saved to Sent. Line breaks are now stripped after decoding and again in `Mime\Header`, which every outgoing header is built through (GHSA-xqxm-5325-888x)
- S/MIME reported altered messages as validly signed. `openssl_pkcs7_verify` was called with `PKCS7_NOSIGS`, which tells OpenSSL not to check the signature, and any well-formed signed message then reported success. A message changed after signing displayed as signed by the certificate holder (GHSA-8gqc-2rq5-57j6)
- Crypt tokens were forgeable. The algorithm came from the token itself, so a client could ask for xxtea anywhere, and the xxtea key was the token's own 16-byte salt followed by the server passphrase. XXTEA reads only the first 16 bytes of a key, so the passphrase never took part and anyone could mint tokens every consumer accepted. Xxtea is now refused where sodium or openssl exists, the algorithm name is checked against a list, and the key is derived through SHA-256 (GHSA-92qg-8v85-4rpc)
- Two-step verification could be switched off, wiped, replaced or read with nothing but a session. A current code or a backup code is now required for each. Backup codes were also generated with `rand()` rather than a CSPRNG
- Remote images loaded without consent through `srcset` and CSS. Only `src` goes through the consent and proxy rewrite, and only three CSS properties are handled, so `url()` in `mask-image` and friends fetched on sight. A relative URL did it through the proxy on your own origin, which works as a read receipt
- Attachments were rendered inline as whatever type their sender declared, so an HTML attachment became a page on your origin. A short list of types is now shown as declared, any other `text/*` shows its source, and the rest download. SVG is included, with a sandbox policy so that opening one directly cannot run script either
- The `?/Test` integrity diagnostic answered without a login, taking its target from the request's own Host header and printing back every response header
- S/MIME actions put the client's part id into an IMAP FETCH unchecked
- The image proxy's SSRF gate let through CGNAT, IETF protocol assignments, benchmarking and multicast ranges, deprecated IPv6 site-local and multicast, the server's own addresses, and IPv6 forms carrying an embedded IPv4 address. The gate was added after 4.3.1 and never shipped without these

### Added
- Attachment search matches on the real MIME body structure instead of guessing from a `Content-Type` header, and remembers what it learned per mailbox so a repeat search costs nothing. Inline images no longer count as attachments. Thanks to @wojt-janowski (#76)
- An Unraid Community Applications template, so Tachyon installs from the Apps tab (#113)

### Fixed
- Decrypted S/MIME messages lost every byte that was not valid UTF-8, so anything not in English arrived full of replacement characters. The decrypted MIME was put through a JSON encoder that substitutes invalid UTF-8, before the parser had a chance to apply each part's declared charset (#32)
- An encrypted S/MIME message now decrypts as it opens, where an administrator turns that on under Security. It never raises a passphrase dialog to do it: where a passphrase would be needed and is not already held, the message stays encrypted and the Decrypt button works as before (#92)
- Attachment search aborted on any message the server would not describe, losing the whole result rather than that one message
- DAV ignored the `[ssl]` configuration that IMAP, SMTP and Sieve honour, so a private CA or a deliberately relaxed install behaved differently for calendars and address books than for mail on the same server. `capath` works as well as `cafile`

### Changed
- `:latest` no longer follows a pre-release tag. Anything pinned to it, including the Docker examples and the Unraid template, was offered pre-releases as routine updates

---

## 4.3.1 - 2026-09-29

### Fixed
- Plugin translations never reached an install. Weblate merges a translation into a plugin's `langs/` directory and never touches its `index.php`, so the declared version stayed put, `packages.json` advertised the version the install already had, and Admin, Extensions offered nothing to update. The translation was inside the published package the whole time with no way to get at it. The published version now carries a build number that rises whenever a plugin's contents change, so a merged translation is offered as an update. Reported by @lvarnava in discussion #33

### Changed
- Eight plugins are republished so their pending work actually ships: Russian and Danish translations for change-password, kolab, login-register, nextcloud, search-filters and two-factor-auth, and the OAuth2 fixes in login-o365 and login-oauth2, which went out in 4.3.0 under versions that had already been published

---

## 4.3.0 - 2026-09-29

### Added
- OAuth2 for additional accounts, not only the one you log in with. A Gmail, Office 365 or generic OAuth2 account can be added from Settings, Accounts without an app password, and so without turning on 2-step verification to obtain one (#90)
- The generic OAuth2 plugin is now genuinely generic. Its endpoints, scopes, userinfo URL and the domains it answers for are configuration, so it serves any provider that does RFC 7628 and can say which address was authorized
- Swipe sideways on a phone to reach the next or previous message. The list is hidden while a message is open, so reading a run of mail otherwise meant closing each one and finding your place again. The message follows your finger, and a chevron appears once the gesture has gone far enough to act on (#102)
- Delivery receipts carry an envelope id, so a notification arriving days later can be tied to the message that caused it (#96)

### Fixed
- Encrypting a message without also signing it broke both send and save, with `TypeError: e.findIndex is not a function` and nothing sent or saved. Choosing the crypto method in 4.2.4 started treating a value as a list that collapses to `false` when the feature is off, and for a draft regardless. Inherited from SnappyMail, where nothing ever did more than read its length (#103)
- S/MIME messages would not decrypt on Exchange. The MIME headers openssl needs were read from `BODY[<part>.MIME]`, which Exchange answers with `NIL`, correctly: the message is not multipart, so there is no part-level header and the Content-Type is the message's own. The body reached openssl as a bare base64 blob with nothing reporting why. Diagnosed from an IMAP trace supplied by @reaisinc (#92)
- View original, Download original and attachment downloads failed in the installed app. Running as a PWA, a link opened in a tab lands in the browser, a separate context, so the request goes out cross-site and without the session cookie that identifies the account. The content is now fetched inside the app and handed over as a blob; an ordinary browser tab still streams from the server as before (#81)
- Delivery receipts asked for success and failure but never delay. Many servers decline success notifications as backscatter protection while honouring delay, so a queued or retried message reported nothing at all (#96)
- Requesting a delivery receipt did nothing on a domain set to use `php mail()`, which cannot pass the SMTP parameters one needs. The request was discarded in silence. The admin panel now says what the setting costs, beside the setting (#96)
- The Office 365 add-account flow could not work on a default install. Its signed state carried a CSRF token compared against the session's, and that value comes from a cookie the cross-site redirect withholds, so a fresh one was minted and the comparison could never match. This guarded its plain login too (#90)
- The Gmail plugin's token refresh wrote the new expiry to an undefined variable, so every IMAP, SMTP and Sieve connection refreshed the token again for the life of the session

### Changed
- Release tarballs carry real timestamps. `PharData` gave every entry an mtime of 1970, so an install deployed from the tarball served `Last-Modified: Thu, 01 Jan 1970` for every asset, leaving browsers nothing to revalidate against and letting a bad cached copy outlive a reinstall. The zip was never affected
- Russian and Chinese are more complete, thanks to @lvarnava and @dreamawake

---

## 4.2.5 - 2026-09-23

### Added
- Delivery receipts carry an envelope id, so a notification that turns up days later can be matched to the message that caused it (#96)

### Fixed
- Requesting a delivery receipt did nothing whatsoever on a domain set to use `php mail()`. mail() cannot pass the SMTP parameters a receipt needs, so the request was discarded in silence, with the tick box in the compose window doing precisely nothing. The admin panel now says what the setting costs beside the setting itself, and both places a request used to be dropped without a word are logged. Found by @lvarnava, who noticed the one domain it worked on was the one with the box unticked (#96)
- Delivery receipts asked for success and failure but never delay. Plenty of servers decline to send success notifications as backscatter protection while still honouring delay, so a message that was queued or retried reported nothing at all to the sender (#96)
- Placeholder text was invisible on Xv, Linen and Squares. The rule meant to colour it was written with one colon rather than two, so it matched nothing and had never applied on any theme. Those three are also the only ones pairing a light wallpaper with a translucent black login box, which composited to mid grey; their own labels sat at 3.86:1, below the readable threshold, which nobody had reported (#94)
- The messages per page limit now caps the default, rather than the larger of the two setting the ceiling. A default above the limit was handing every new user a number their own settings screen would refuse the moment they opened it (#73)
- PDF attachments lost their preview link and the eye badge added in 4.0.5. The check read `navigator.mimeTypes`, a deprecated API that browsers now populate only while the built-in PDF viewer is enabled, so it came back empty on anything current. It asks `navigator.pdfViewerEnabled` instead

### Changed
- The README credits Weblate and charts progress per language, as the Libre plan asks
- CONTRIBUTING opens with translating, the one kind of contribution that needs none of the toolchain, and its release switches, gulp advice and debug config keys match the code again
- SECURITY.md listed 3.x as the supported line and asked for encrypted email without giving either an address or a key, so there was no way to report a vulnerability privately. Private reporting is enabled on the repository and the policy points at it
- Seven dead files left over from SnappyMail and RainLoop are gone from the repository root, along with a roadmap that finished months ago
- Release assets upload with `gh`, and packages.json is no longer re-committed when only the signatures moved
- Russian and Danish are substantially more complete, thanks to @lvarnava and @BrainDeLook

---

## 4.2.4 - 2026-09-16

### Added
- A Calendar button on the folder panel, beside the Contacts one that was already there (#75)
- Messages per page is now two admin settings rather than one: a default, and a separate limit on what a user may choose. Both are on the General tab instead of only in the config file (#73)

### Fixed
- A long webmail title broke two-factor enrolment outright. The title is the QR code's issuer and appears in it twice, and percent-encoding turns one Cyrillic character into six bytes, so a 60 character title came to 744 bytes against the 213 a QR code of that size holds. The title is shortened now rather than the code failing, and the failure it used to produce named neither the real input nor the real limit (#80)
- The settings input capped messages per page at 50 while the save clamped at 100 and the admin could configure anything, so a site set higher could not be matched from the settings screen (#73)
- A still-enabled SnappyMail could leave the Nextcloud session holding a user id but no passphrase, so auto-login found nothing to send and presented an empty password field with nothing to explain it (#72)
- The General and Config admin tabs edit the same keys, and General never re-read them, so a value changed on Config still showed the old number and saving put it back
- Search filters were not applied on a fresh login, because the settings lookup needed a session that `imap.after-login` runs before. Thanks to @wojt-janowski
- Weblate's safe-html autofix had escaped `&` to `&amp;` inside translated strings. Those render as text, not HTML, so eight languages were displaying the entity. A CI check now fails on it rather than leaving it to review

### Changed
- Russian is substantially more complete, thanks to @lvarnava and @BrainDeLook

---

## 4.2.3 - 2026-09-11

### Added
- The admin About tab lists application directories left behind by past upgrades and deletes the ones you choose. Every release is installed beside the previous one and nothing ever removed the old copy, so an install upgraded ten times was carrying ten of them, plus anything inherited from a RainLoop or SnappyMail past. The running version cannot be selected, and a directory the web server cannot delete is shown as such rather than failing halfway through
- Calendar events are fetched with `calendar-multiget`, so a first sync of 5,605 events takes about 56 requests instead of 5,605

### Fixed
- Calendar sync never converged. The local side was keyed on the event UID and the remote side on the `.ics` filename, and no server names a file after the UID it contains, so almost nothing matched. Every run deleted each event as gone from the server, downloaded it again as new, and repeated. One reported install had 8,189 of 8,220 rows affected, including a Nextcloud-generated birthday calendar and a subscription, so this was never limited to imported data (#66)
- Calendar sync no longer deletes local events when the server returns an empty listing it cannot corroborate
- Calendar events are written in batches inside a transaction rather than one autocommit each, and a sync takes a per-account lock so a retry cannot compete with a run already in progress (#66)
- The Docker image sets `fastcgi_read_timeout`, since nginx's 60s default ended a first sync mid-flight (#66)
- A still-enabled SnappyMail made Nextcloud login fail outright, with no way to reach the UI to disable either app. The failure also wrote the user's password to `nextcloud.log` in plaintext, because it sat in a stack frame that was serialised into the trace. Anyone who hit this should treat those logs as exposed (#67)
- Contact edits now reach the CardDAV server instead of being overwritten by the next pull
- DAV follows 302, 307 and 308 redirects, not only 301
- The additional configuration file is loaded again
- The stderr log driver reaches a log under php-fpm
- The updater says an archive is not a core package rather than reporting a missing directory from inside Phar (#68)
- The About page copyright year follows the calendar

---

## 4.2.2 - 2026-09-08

### Fixed
- The SnappyMail logo was still shipping in nine places, including desktop notifications, the admin About tab and both the Nextcloud and ownCloud integrations. Its Braille dots read SNAPPY (#51)
- Search filters were shared by every account on the install, so a rule filing mail into a folder that exists in one mailbox ran against all of them. Because the rules run during login, the resulting failure was reported as a failed login. Filters are now per address, and an existing list stays with the account that created it
- Deleting a search filter appeared to do nothing while actually deleting it
- Search filters moved messages out of INBOX even when they were found elsewhere
- Editing an account at an internationalised domain failed with "Unknown error". The account list is sent to the client in unicode while accounts are stored under the ASCII form, and the address was not converted back on the way in, so the lookup found nothing
- A sender with no avatar answered 404, which logged a console error for most of a normal message list, and was the one response carrying no cache headers, so every render asked again and redid the lookups behind it

---

## 4.2.0 - 2026-09-06

### Added
- Add an invitation to a calendar from the message it arrived in. Handles files holding several events, and recurring series with moved occurrences
- Import a whole `.ics` file into a calendar
- A date picker in place of the native one, which rendered in the browser's locale and ignored everything Tachyon asked of it, plus a date format setting that follows the interface language by default
- Week numbers and first day of the week are user settings
- Release artifacts are signed, and the public key ships alongside them

### Changed
- Seven designs that shipped as a light theme and a dark theme are now one theme each, switched with the light/dark toggle: Stripes, Love, Snow, Blurred, Squares, Wood, and Shine (formerly DarkShine and NightShine). A saved theme migrates on its own, and an account on a dark build lands on the merged theme already in dark mode
- Default, Linen, A, Xv and Clear gained a dark mode; Magnetic gained a light one. All 16 themes now answer the toggle

### Fixed
- The admin panel's update button downloaded the cPanel package rather than the webmail one, so updating always failed
- Image whitelist entries were being overwritten by whichever session wrote last, rather than expiring as it appeared
- The Contacts menu opened partly off screen on phones (#50)
- The calendar grid was dark grey on light themes and white on some dark ones
- The event editor honours a 24-hour clock, keeps its fields inside the dialog, and moving the start past the end carries the end with it
- Nextcloud translation catalogues registered under the old app id, so none of them loaded
- fail2ban filters, AUR package metadata and release signing still described SnappyMail

---

## 4.1.0 - 2026-09-03

### Added
- Branding: theme-aware default login logo, separate light and dark uploads, and an off switch
- Branding: favicon upload rather than only a URL, plus PWA icons generated from the Tachyon mark
- Branding: logo on the admin login page, and a configurable login page footer
- The Tachyon mark on the loading screen
- Admin can clear the TOTP secret, which is now generated from a real CSPRNG
- Configurable syslog name (#46)

### Fixed
- Logo upload appeared to fail because the previous image was still cached
- Logo paths were being closed by the template filter, losing most of the mark
- Remaining colour emoji in the interface replaced with real icons, including logout (#48)

---

## 4.0.9 - 2026-09-02

### Fixed
- Main account label followed the active account instead of the main one
- An icon class on a table cell broke the row (#45)
- Deleting inside a search dropped the filter
- Rows added after a contact loaded were left untranslated (#44)
- Integration version stamps restored after a release run overwrote them

---

## 4.0.8 - 2026-08-31

### Fixed
- Nextcloud: use the DI container rather than the `OC\Server` getters removed in Nextcloud 34 (#42)

---

## 4.0.7 - 2026-08-30

### Added
- Calendar syncs in the background, as contacts already did (#43)
- Nextcloud contact groups are offered and expanded (#42)

### Fixed
- Four layout and input faults in the contact form (#44)

---

## 4.0.6 - 2026-08-29

### Added
- Calendar and logging get their own admin tabs
- The login account can be named like any other, and its name is shown rather than its address (#41)
- Contacts hold address, birthday, instant messaging and photo (#40)
- Contact photos are used as avatars in the message list and view

### Fixed
- Saving a new contact twice created two contacts (#39)
- Pressing Generate and saving locked the admin out
- Reopening a popup during its fade out kept the previous contents
- The security tab's Save button failed silently

---

## 4.0.5 - 2026-08-29

### Fixed
- PGP: decrypted text was decoded twice, mangling every non-ASCII character (#32)
- PGP: keyserver searches name the server queried and the one that answered (#25)
- Calendar: discovery took the wrong calendar-home-set (#34)
- Calendar: one bad event no longer aborts the whole sync, and all-day events span one day (#35, #38)
- Calendar: the editor card had no background or border (#36)
- Contacts: an Apple birthday no longer discards the whole contact (#37)
- A timestamp lost its vCard form on the way back from jCard (#30)
- Previewable attachments are marked without needing hover (#31)

---

## 4.0.4 - 2026-08-26

### Added
- Contact tags render as chips, with existing groups suggested while tagging (#27)
- Release ships stable "latest" filenames and a cPanel artifact

### Fixed
- A contact in several groups showed only the first (#26)

---

## 4.0.3 - 2026-08-25

### Changed
- Recipient fields stop truncating, expand groups on insert, and allow copying out

### Fixed
- Compose rebuilt every chip once per address
- Nextcloud settings moved out of "Additional settings" into their own section

---

## 4.0.2 - 2026-08-25

### Added
- Optional filter for contacts without an email address
- A translation status report attached to each release

### Fixed
- The LineEndings stream filter corrupted UTF-8 byte 0x85
- Contacts: select all sent identifiers as strings rather than numbers, ordered pages deterministically, and each selection choice says how many it covers (#18)

---

## 4.0.1 - 2026-08-24

### Added
- Calendar: CalDAV connection settings, sync, range queries, and an event editor
- Contacts: select all, synced marker, delete local contacts, and choose To, Cc or Bcc when composing to a selection (#14, #18)
- A vector icon set in place of emoji throughout the interface

### Changed
- The vendored icon font is gone, including from plugins, integrations and the Nextcloud theme
- Danish, German and Spanish translations completed

### Fixed
- Nextcloud: never let Tachyon break a logout (#13)
- DAV authenticates up front and reads privileges correctly
- The Squire table size picker was being clipped away

---

## 3.1.0 – 2026-07-02

### Added
- Admin branding panel: upload a custom logo (PNG, JPG, GIF, SVG, WebP) that displays on the login page
- Login page renders the uploaded logo above the sign-in form, centered by default
- Logo position and size are themeable via CSS variables (`--login-logo-max-height`, `--login-logo-max-width`)
- `.deb` package included in release artifacts

### Changed
- App directory renamed from `snappymail/v/` to `tachyon/v/` — public asset URLs change accordingly; existing installations upgrade cleanly by extracting over the top
- Tachyon theme is now the default for new installations (was `Default`)

---

## 3.0.0 – 2026-06-30
### Changed
- Project renamed from SnappyMail to Tachyon
- PHP 8.2 minimum requirement (dropped 7.4, 8.0, 8.1)
- Namespaces `RainLoop\` and `SnappyMail\` merged into `Tachyon\`
- Build toolchain: rollup upgraded to v4, ESLint to v9, removed deprecated `rollup-plugin-terser`
- CSP: replaced deprecated `report-uri` with `report-to`
- Removed dead code: `ini_set('register_globals', ...)`, PHP 7.x polyfill guards
- Bumped minimum browser targets to Chrome/Edge 90+, Firefox 115+, Safari 15.4+
- Upgrade path from SnappyMail 2.x preserved; on-disk data format unchanged

---

## 2.38.2 – 2024-10-09
### Fixed
- error '$index is not defined' in Settings > Accounts
  [#1797](https://github.com/the-djmaze/snappymail/issues/1797)


## 2.38.1 – 2024-10-08

### Added
- Admin - Extensions search filter
- Options to unset current font family and size
  [#1726](https://github.com/the-djmaze/snappymail/issues/1726)
- Option to allow insecure cryptkey
  [#1746](https://github.com/the-djmaze/snappymail/issues/1746)
- Save vCard FN property
  [#1761](https://github.com/the-djmaze/snappymail/issues/1761)
- Docker Nginx should listen on IPv6 addresses in addition to IPv4
  [#1770](https://github.com/the-djmaze/snappymail/issues/1770)
- Full-screen Message View on Double-Click
  [#1787](https://github.com/the-djmaze/snappymail/issues/1787)

### Changed
- Use the custom Squire as submodule vendors/squire2
- Disallow noembed and noframes HTML elements
- Keep 1 space between HTML elements in compressed templates
- Squire: sanitizeToDOMFragment now uses cleanHTML()
- Squire: improved handling of BR elements
  [#1389](https://github.com/the-djmaze/snappymail/issues/1389)
- Nextcloud border-radius by @gnilebein
  [#1790](https://github.com/the-djmaze/snappymail/pull/1790)
- Compose window sentFolder handling for
  [#1793](https://github.com/the-djmaze/snappymail/pull/1793)
- Update Portuguese by @ner00
- Update Polish by @tinola
- Update French by @hguilbert
- Update Portuguese (Brazil) by @mstolf

### Fixed
- Composer dialog scroll got broken in v2.28
- Composer dialog "from" triangle button wrong position due to font changes
- Admin - Config `search` should be ko.observable() not ko.observableArray()
- Squire: paste images
  [#1389](https://github.com/the-djmaze/snappymail/issues/1389)
- Domain whitelist failures on login
  [#1706](https://github.com/the-djmaze/snappymail/issues/1706)
- Sieve parse errors
- Sieve support `index` was not optional for
  [#1709](https://github.com/the-djmaze/snappymail/issues/1709)
- Pagination problem for large mailbox after 2.36.1
  [#1716](https://github.com/the-djmaze/snappymail/issues/1716)
- Undefined constant "LOG_ERROR"
  [#1754](https://github.com/the-djmaze/snappymail/issues/1754)
- Search Filter Capital "B" not working
  [#1780](https://github.com/the-djmaze/snappymail/issues/1780)
- PHP 8.4: Implicitly nullable parameter declarations deprecated


## 2.38.0 – 2024-09-16

### Added
- Remove `tel:` links when converting HTML to plain
  [#1724](https://github.com/the-djmaze/snappymail/issues/1724)
- Convert HTML to Markdown instead of plain, by using [Turndown](https://github.com/mixmark-io/turndown)
  [#1604](https://github.com/the-djmaze/snappymail/issues/1604)
- Check HTMLInputElement.validity() for
  [#1733](https://github.com/the-djmaze/snappymail/issues/1733)

### Changed
- Use a modified [Squire 2.3.2](https://github.com/the-djmaze/Squire/commits/snappymail/)
- cleanHtml use allowedTags instead of disallowedTags and improved CSS handling
- Update Portuguese by @ner00

### Fixed
- mXSS exploit found by SonarSource
  [CVE-2024-45800](https://github.com/the-djmaze/snappymail/security/advisories/GHSA-2rq7-79vp-ffxm)
- Call to a member function Email() on null
  [#1706](https://github.com/the-djmaze/snappymail/issues/1706)
- IMAP capabilities via IMAP Proxy
  [#1725](https://github.com/the-djmaze/snappymail/issues/1725)
- Messages on page setting is not validated against 999 max
  [#1733](https://github.com/the-djmaze/snappymail/issues/1733)


## 2.37.3 – 2024-08-27

### Added
- Mark images with width=1 as tracking pixel
- Show warning in Admin -> About when PHP runs in 32bit
- Edit ACL rules
  [#157](https://github.com/the-djmaze/snappymail/issues/157)
- Show GnuPG version for
  [#1560](https://github.com/the-djmaze/snappymail/issues/1560)
- Make sure only scalar values are allowed in $_ENV for
  [#1560](https://github.com/the-djmaze/snappymail/issues/1560)
- Change minimum new mail check interval
  [#1678](https://github.com/the-djmaze/snappymail/issues/1678)
- Sieve editor does not support "index" extension
  [#1709](https://github.com/the-djmaze/snappymail/issues/1709)

### Changed
- Improved domain autoconfig interaction
- MS autodiscover priorities DNS over subdomain
- Simplify sieve scripts list
  [#1675](https://github.com/the-djmaze/snappymail/issues/1675)
- Handling of (token) errors due to
  [#1706](https://github.com/the-djmaze/snappymail/issues/1706)
- Sabre/Xml to v4.0.5
- Update Chinese by @Artoria2e5
- Update French by @hguilbert

### Fixed
- Thread sorting visible after disabling the imap capability
  [#1574](https://github.com/the-djmaze/snappymail/issues/1574)
- Creating new message impossible as long as a draft exists?
  [#1710](https://github.com/the-djmaze/snappymail/issues/1710)
- InvalidToken error at login
  [#1706](https://github.com/the-djmaze/snappymail/issues/1706)

### Nextcloud
- Force Nextcloud personal language by default
  [#1428](https://github.com/the-djmaze/snappymail/issues/1428)


## 2.37.2 – 2024-08-13

### Added
- Validate Fetch JSON response

### Fixed
- PATH_INFO bug due to Office365 OAuth login
- Prevent logout loop on error

### Nextcloud
- Failed loading due to Office365 OAuth2 attempt
  [#1703](https://github.com/the-djmaze/snappymail/issues/1703)


## 2.37.1 – 2024-08-12

### Fixed
- Gulp v5 broke the fonts

### Nextcloud
- Support v30


## 2.37.0 – 2024-08-12

### Added
- JavaScript event `rl-vm-visible`
- Detailed error message on account switch failure for
  [#1594](https://github.com/the-djmaze/snappymail/issues/1594)
- Workarounds for Microsoft OAuth2 (currently requires Apache AcceptPathInfo)
  [#1645](https://github.com/the-djmaze/snappymail/issues/1645)
- Support "mark for deletion"
  [#1657](https://github.com/the-djmaze/snappymail/issues/1657) by @smsoft-ru
- Invoke "Update Identity" pop up right after login (when not initialized)
  [#1689](https://github.com/the-djmaze/snappymail/issues/1689)
- Keyboard shortcut for "Swap default (background) color"
  [#1690](https://github.com/the-djmaze/snappymail/issues/1690)

### Changed
- Updated gulp to v5
- Replaced vulnerable gulp-header with gulp-append-prepend
- Removed abandoned vulnerable rollup-plugin-html
- Align save button in admin security settings
- Made registerProtocolHandler('mailto') optional by activating at Settings -> General
- Improved InvalidToken handling for
  [#1653](https://github.com/the-djmaze/snappymail/issues/1653)
- Cleanup localizations
- Update French by @hguilbert
- Update German by @tkasch
- Update Polish by @tinola
- Update Portuguese by @ner00

### Fixed
- prevent multiple afterShow() and afterHide() due to `transitionend` on multiple CSS properties
- Attempt to read property "smimeSigned" on null
- Refreshing mail list doesn't update current message
  [#1654](https://github.com/the-djmaze/snappymail/issues/1654)
- Deletion of CACHE folder causing error
  [#1660](https://github.com/the-djmaze/snappymail/issues/1660)
- Multiple line breaks are not displayed
  [#1666](https://github.com/the-djmaze/snappymail/issues/1666)
- RainLoop\Exceptions\ClientException::__construct(): Argument #2 ($oPrevious) must be of type ?Throwable, string given
  [#1686](https://github.com/the-djmaze/snappymail/issues/1686)
- SpamAssassin Division by zero
  [#1694](https://github.com/the-djmaze/snappymail/issues/1694)
- Failed to parse RFC 2822 date '6 Jul 2024 16:42:09 +0200'
  [#1694](https://github.com/the-djmaze/snappymail/issues/1694)
- Fix capabilities when THREAD is disabled
  [#1698](https://github.com/the-djmaze/snappymail/pull/1698) by @akhil1508

### Nextcloud
- Failed loading due to incorrect `app_path`
- Bugfix language detection
- Allow multi-account in nc with oauth login
  [#1699](https://github.com/the-djmaze/snappymail/pull/1699) by @akhil1508


## 2.36.4 – 2024-06-25

### Added
- Customize private key passphrase expiration interval
  [#1545](https://github.com/the-djmaze/snappymail/discussions/1545)
- AdvancedSearch support for filtering mails before a given date
  [#1606](https://github.com/the-djmaze/snappymail/pull/1606) by @codiflow
- Control valid spam and virus headers
  [#1607](https://github.com/the-djmaze/snappymail/issues/1607)
- Remember S/MIME private Key without function
  [#1611](https://github.com/the-djmaze/snappymail/issues/1611)
- Resize compose dialog
- Magnetic theme
  [#1637](https://github.com/the-djmaze/snappymail/pull/1637) by @TheCuteFoxxy

### Changed
- Improved signing messages by allowing to choose between the options
- Improved language detection code
- More detailed Decrypt errors
- Update French by @hguilbert
- Update Polish by @tinola
- Update Portuguese by @ner00
- Update Spanish by @huloza

### Fixed
- Default language error
- Undefined $sEmail in DoAdminDomainMatch
- Handling Autocrypt header failed on `=`
  [#1608](https://github.com/the-djmaze/snappymail/issues/1608)
- Blank lines are inserted when editing draft
  [#1609](https://github.com/the-djmaze/snappymail/issues/1609)
- Workaround Cyrus MAILBOXID bug (disable OBJECTID capability by default due to impact)
  [#1640](https://github.com/the-djmaze/snappymail/issues/1640)
- Workaround HTML with multiple body elements or MIME with multiple text/html
  [#1641](https://github.com/the-djmaze/snappymail/issues/1641)

### Nextcloud
- OIDC stay logged in
  [#1620](https://github.com/the-djmaze/snappymail/pull/1620) by @avinash-0007


## 2.36.3 – 2024-05-27

### Changed
- UserAuth prevent plugin errors (like the Nextcloud plugin did)

### Fixed
- Undefined variable $aTokenData
  [#1567](https://github.com/the-djmaze/snappymail/issues/1567)


## 2.36.2 – 2024-05-26

### Added
- "copy to" action in menu's for
  [#1559](https://github.com/the-djmaze/snappymail/issues/1559)
- Log signal info for
  [#1569](https://github.com/the-djmaze/snappymail/issues/1569)
- OpenPGP.js automatically import backup keys from server

### Changed
- Improved "remember me" cookie handling
- Update Basque by @Thadah
- Update Portuguese by @ner00

### Fixed
- "Account already exists"
  [#1561](https://github.com/the-djmaze/snappymail/issues/1561)
- Properly escape path separator in tar.php file list regex
  [#1562](https://github.com/the-djmaze/snappymail/pull/1562) by @sevmonster
- Prevent mkdir() error
  [#1565](https://github.com/the-djmaze/snappymail/issues/1565)
- SCRAM Exception when trying to log in to SMTP
  [#1575](https://github.com/the-djmaze/snappymail/issues/1575)
- Error when redirected back to instance after Gmail OAuth
  [#1580](https://github.com/the-djmaze/snappymail/issues/1580)
- Uncaught TypeError: hasPublicKeyForEmails(...).then is not a function
  [#1589](https://github.com/the-djmaze/snappymail/issues/1589)
- Undefined variable $sFilename
- GPG/PGP exec() return false handling

### Nextcloud
- OIDC login active again
  [#1572](https://github.com/the-djmaze/snappymail/pull/1572) by @avinash-0007


## 2.36.1 – 2024-04-23

### Added
- Autoconfig detect through DNS SRV (RFC 6186 & 8314) and disable MX
- Have I Been Pwned class to check breached passwords and email addresses
- Handle RFC 5987 in Content-Disposition header
- Ignore text/x-amp-html
- Show SMTP error to user
  [#1521](https://github.com/the-djmaze/snappymail/issues/1521)
- OAuth2 for login using gmail (and others)

### Changed
- logMask all AUTHENTICATE requests
- ErrorTip use white-space: pre
- Simplify LoginProcess handling
- ES2020 everywhere (require Safari 13.1)
- Modified Squire to be more in line with v2.2.8
- CSS set min-width for .attachmentParent and .flagParent to line them up
- cPanel use extension login-cpanel instead of login-remote
- Improved login credentials handling
- Speedup Knockout a bit and removed `with($context)` scope
- Update Belarusian by @spoooyders
- Update Chinese by @mayswind
- Update French by @hguilbert
- Update Polish by @tinola
- Update Portuguese by @ner00

### Fixed
- Content encoding and type detection in JavaScript could fail due to case-sensitivity.
- Extensions set logger failed
- GnuPG check open_basedir and if shell_exec is disabled
  [#1385](https://github.com/the-djmaze/snappymail/issues/1385)
  [#1496](https://github.com/the-djmaze/snappymail/issues/1496)
  [#1555](https://github.com/the-djmaze/snappymail/issues/1555)
- Hide pagination when search result has no messages
- Prevent mbstring error before setup.php
- Prevent MessagesPerPage Infinity
  [#1540](https://github.com/the-djmaze/snappymail/issues/1540)
- Reseal CryptKey failed
  [#1543](https://github.com/the-djmaze/snappymail/issues/1543)

### Nextcloud
- Add an occ command to set up the login settings
  [#1552](https://github.com/the-djmaze/snappymail/issues/1552)


## 2.36.0 – 2024-03-18

### Added
- Allow setting the supported THREAD algorithm
- Icon to system folders
- Remove remembered password after 15 minutes of inactivity
  [#1142](https://github.com/the-djmaze/snappymail/issues/1142)
- Swap background and text color for unreadable text on dark background
  [#1486](https://github.com/the-djmaze/snappymail/issues/1486)
- Generate TOTP code at ?Admin -> Security
  [#1501](https://github.com/the-djmaze/snappymail/issues/1501)
- Button to change S/MIME private key passphrase
  [#1505](https://github.com/the-djmaze/snappymail/issues/1505)
- Belarusian
  [#1512](https://github.com/the-djmaze/snappymail/pull/1512) by @spoooyders
- Log some domain idn_to_ascii issues
  [#1513](https://github.com/the-djmaze/snappymail/issues/1513)

### Changed
- On folder/mailbox rename, also rename all children instead of reloading all
- Seal MainAccount CryptKey and on error ask old login passphrase to reseal key.
- Moved cache drivers outside core into extensions
- Sieve always allow fileinto INBOX
  [#1510](https://github.com/the-djmaze/snappymail/issues/1510)
- Moved application.ini `sieve_auth_plain_initial` to per domain config
- Languages use rfc5646, by using the shortest ISO 639 code by default
- Update French by @hguilbert
- Update Portuguese by @ner00

### Fixed
- On folder/mailbox rename, the old fullName must be removed from cache
- On folder/mailbox rename, the checkable option was not renamed
- Sort accounts drag & drop
- S/MIME encrypted and opaque signed not visible
  [#1450](https://github.com/the-djmaze/snappymail/issues/1450)
- Wrong last UID of thread
  [#1507](https://github.com/the-djmaze/snappymail/issues/1507)
- Creation of dynamic property SnappyMail\DAV\Client::$HTTP
  [#1509](https://github.com/the-djmaze/snappymail/issues/1509)
- "Download as ZIP" fails for messages
  [#1514](https://github.com/the-djmaze/snappymail/issues/1514)
- SMTP "Authentication failed" when IMAP uses `shortLogin` and SMTP not
  [#1517](https://github.com/the-djmaze/snappymail/issues/1517)


## 2.35.4 – 2024-03-16

### Added
- \SnappyMail\IDN::toAscii()

### Changed
- OpenPGP.js to v5.11.1
- punycode.js lowercase domain names
- application.ini `login_lowercase` removed and now configurable per domain JSON `lowerLogin`
- Update Portuguese by @ner00

### Fixed
- Raise JS TypeEroor "toLowerCase" after update
  [#1491](https://github.com/the-djmaze/snappymail/issues/1491)
- Call to undefined function shell_exec
  [#1496](https://github.com/the-djmaze/snappymail/issues/1496)
- Download attachments as ZIP doesn't work for PGP encrypted mail
  [#1499](https://github.com/the-djmaze/snappymail/issues/1499)
- Importing or downloading a PGP public key attachment from a PGP encrypted message doesn't work
  [#1500](https://github.com/the-djmaze/snappymail/issues/1500)
- VCard PHP Notice: Undefined index: ENCODING

### Nextcloud
- Changed stored password handling
- Can't login from nextcloud with 2.35.3 bug Nextcloud
  [#1490](https://github.com/the-djmaze/snappymail/issues/1490)


## 2.35.3 – 2024-03-12

### Added
- GnuPG can be disabled
- Missing strings for localization inside identity popup (Cryptography > S/MIME)
  [#1458](https://github.com/the-djmaze/snappymail/issues/1458)
- Automatically verify PGP and S/MIME signed messages
- TNEFDecoder for
  [#1012](https://github.com/the-djmaze/snappymail/discussions/1012)
- RTF to HTML converter for
  [#1012](https://github.com/the-djmaze/snappymail/discussions/1012)
- Polyfill for PHP ctype
  [#1250](https://github.com/the-djmaze/snappymail/issues/1250)

### Changed
- `new Error()` to `Error()`
- Reduce KnockoutJS footprint by removing unused code
- CSS reposition rainloopErrorTip location
- Improved error handling on PGP and S/MIME decrypt
- Improved OpenPGP.js import keys
- Use Identity S/MIME key and certificate from server instead of POST
- application.ini `[webmail]language_admin` to `[admin_panel]language`
- application.ini `[security]admin_panel_host` to `[admin_panel]host`
- application.ini `[security]admin_panel_key` to `[admin_panel]key`
- Drop deprecated Domain::SetConfig()
- Internationalized domain names are now handled as punycode
- Cacher->Get() can now return NULL
- Update French by @hguilbert
- Update Polish by @tinola
- Update Portuguese by @ner00

### Fixed
- Handling of Internationalized Domain Names in several areas
- Decrypt error message
- Stalwart ManageSieve Error 352 when getting Filters
  [#1455](https://github.com/the-djmaze/snappymail/issues/1455)
- Nextcloud V25+ theme slightly broken
  [#1463](https://github.com/the-djmaze/snappymail/issues/1463)
- PGP decryption fails with "Not armored text"
  [#1462](https://github.com/the-djmaze/snappymail/issues/1462)
- AUTH_BASIC falling through as AUTH_BEARER; change AUTH_BEARER to a different value
  [#1461](https://github.com/the-djmaze/snappymail/issues/1461)
- SetPassword expects \SnappyMail\SensitiveString
- Crash on importing corrupt OpenPGP keys
- Crash on old browsers instead of showing error
- Ignore popups on logoutReload()
  [#1467](https://github.com/the-djmaze/snappymail/issues/1467)
- Custom SASLMechanisms fail in IMAP when the connection is secure
  [#1484](https://github.com/the-djmaze/snappymail/pull/1484) by @botsarenthuman


## 2.35.2 – 2024-02-27

### Added
- GnuPG error handling
- Missing strings for localization inside identity popup (Cryptography > S/MIME)
  [#1458](https://github.com/the-djmaze/snappymail/issues/1458)

### Changed
- Update Portuguese by @ner00

### Fixed
- Drop support for gnupg PECL extension as it fails with "no passphrase" issues
- Error 352 when getting Filters
  [#1455](https://github.com/the-djmaze/snappymail/issues/1455)

### Nextcloud
- SetPassword(): Argument #1 must be of type SensitiveString, string given
  [#1456](https://github.com/the-djmaze/snappymail/issues/1456)


## 2.35.1 – 2024-02-26

### Added
- Search functionality in Admin -> Config
- Cache S/MIME passphrases when "remember" is checked
- Import S/MIME certificate popup
- pre-verify S/MIME opaque signed messages so we have a body to view
- Sort PGP keys and S/MIME certificates on email address
- Optionally use existing private key to generate S/MIME certificate

### Changed
- Better handling to detect which PGP or S/MIME sign/encrypt to use
- Improved StorageType handling
- Cleanup and improved Capa handling
- OPEN_PGP should be OPENPGP as it is one word
- Use get_debug_type() instead of gettype()
- Require OpenSSL due to S/MIME
- AbstractProvider::IsActive() is now an abstract method and must be defined in child class
- Make better use of SnappyMail\SensitiveString
- Update Polish translation by @tinola

### Fixed
- Verify S/MIME signatures got broken allong the way while implementing this
- Generate S/MIME self-signed certificate failed to keep existing private key
- MIME parser RegExp didn't escape boundary which caused issues
- TypeError: b64Encode(...).match(...) is null on saving compose draft
- Fix timestampToString() for future dates


## 2.35.0 – 2024-02-20

### Added
- S/MIME support
  [#259](https://github.com/the-djmaze/snappymail/issues/259)

### Changed
- Disable IMAP METADATA by default (hardly used)
- Update Polish translation by @tinola
- Rename CSS .openpgp-control to .crypto-control
- Renamed some methods in PHP

### Fixed
- When moving a folder/mailbox check for parent delimiter
- Mask `passphrase` in the logs for PHP < 8.2
- Added some missing translations
- Sign messages using PGP
- Check for CONDSTORE or QRESYNC to get the HIGHESTMODSEQ
- Unable to login on certain IMAP server since 2.34.2
  [#1438](https://github.com/the-djmaze/snappymail/issues/1438)

### Nextcloud
- Save as .eml
  [#1425](https://github.com/the-djmaze/snappymail/issues/1425)


## 2.34.2 – 2024-02-14

### Fixed
- Message was sent but not saved to sent items folder
  [#1432](https://github.com/the-djmaze/snappymail/issues/1432)
- Login with scram failed
  [#1433](https://github.com/the-djmaze/snappymail/issues/1433)


## 2.34.1 – 2024-02-13

### Added
- Autocrypt support
  [#342](https://github.com/the-djmaze/snappymail/issues/342)
- Load the mailboxes/folders of all namespaces (other users, global, shared, etc.)
- Load keys from server into OpenPGP.js
  [#973](https://github.com/the-djmaze/snappymail/issues/973)
- Import PGP Keys from remote key servers
- Sort Inbox Folders with Unread Messages First
  [#1427](https://github.com/the-djmaze/snappymail/issues/1427)
- Define JMAP FolderModel.myRights
- Identity Management: add identity display name
  [#1405](https://github.com/the-djmaze/snappymail/issues/1405)
- Identity Management: add per-identity "sent" folder
  [#1404](https://github.com/the-djmaze/snappymail/issues/1404)
- Some support for JSON-LD / Structured Email
  [#1422](https://github.com/the-djmaze/snappymail/issues/1422)
- Domain Autoconfig and Microsoft's autodiscover (and also as extension/plugin)
- View MMS messages that are received via email
  [#1294](https://github.com/the-djmaze/snappymail/issues/1294)
- Draft code for S/MIME
  [#259](https://github.com/the-djmaze/snappymail/issues/259)

### Changed
- Many OpenPGP improvements
  [#89](https://github.com/the-djmaze/snappymail/issues/89)
- Allow CSP connect-src CORS for keys.openpgp.org to directly fetch PGP keys
- Improved handling of visible folders
- KnockoutJS Replace some ko.exportSymbol('*') in favour of ko['*']
- KnockoutJS use Symbol for isObservableArray()
- Simplify generating folderListVisible
- Drop the bSearchSecretWords param from logger
- Transparent background for text
  [#1412](https://github.com/the-djmaze/snappymail/issues/1412)
- Enable OpenPGP.js by default at install
- Added folder edit popup for improved IMAP ACL Support
  [#157](https://github.com/the-djmaze/snappymail/issues/157)
- Process all IMAP namespaces
- Update Polish by @tinola
- Update Portuguese by @ner00

### Fixed
- Make time_zone a select list due to PEBKAC
- Workaround Outlook generated double spacing
  [#1415](https://github.com/the-djmaze/snappymail/issues/1415)
- HTML Parser is not picking up the full Unsubscribe URL in the attached text file
  [#1225](https://github.com/the-djmaze/snappymail/issues/1225)
- Contacts - it auto "Select All", after entry delete
  [#1411](https://github.com/the-djmaze/snappymail/issues/1411)
- Message header parsing issue
  [#1403](https://github.com/the-djmaze/snappymail/issues/1403)
- apple-touch-icon should not be transparent
  [#1408](https://github.com/the-djmaze/snappymail/issues/1408)
- Creation of dynamic property is deprecated
  [#1409](https://github.com/the-djmaze/snappymail/issues/1409)
- Ask/send readReceipt was broken
- OpenPGP public key can not be removed anymore after importing private key of subkey
  [#1384](https://github.com/the-djmaze/snappymail/issues/1384)
- KnockoutJS failed to output text '0'
- JavaScript friendlySize() failed on 0
- Workaround Dovecot `PREAUTH [CAPABILITY (null)]` issue
- Workaround disabled ACL could cause "Disconnected: Too many invalid IMAP commands"

### Nextcloud
- Save multiple as .eml
  [#1425](https://github.com/the-djmaze/snappymail/issues/1425)
- Disabled support for Nextcloud OpenID Connect
  [#1420](https://github.com/the-djmaze/snappymail/issues/1420)


## 2.33.0 – 2024-01-22

### Added
- Feature to use the SQLite AddressBook per login account instead of global (on by default).
- Return all fetched messages headers in JSON.

### Changed
- Docker hub use Alpine linux 3.18.5 and PHP 8.2
- Some InvalidArgumentException to the better suited ValueError
- Removed some unused KnockoutJS code
- KnockoutJS drop unused rateLimit method
- Cleanup some data-bind=""
- Drop the disabled KnockoutJS twoWayBindings
- Drop support for KnockoutJS _ko_property_writers and for two-way binding they must be observables
- Login form use method="POST" to prevent uri exposure when javascript fails
- Merge code to generate MIME PGP parts and MIME Plain parts
- SMTP sendRequestWithCheck for future support of RFC's
- Cleanup mime header handling

### Fixed
- Sorting not supported since 2.32.0
  [#1373](https://github.com/the-djmaze/snappymail/issues/1373)
- FILE_ON_SAVING_ERROR is not defined
  [#1379](https://github.com/the-djmaze/snappymail/issues/1379)
- Saving EML files with same subject result in only saving latest email
  [#1381](https://github.com/the-djmaze/snappymail/issues/1381)
- Some Sieve parser issues
- Handling of RainLoop Sieve script
- Sieve rfc5429 RejectCommand and ErejectCommand
- KnockoutJS title:value was removed, use attr:{title:value}
- dataBaseUpgrade() always runs on sqlite and pgsql
- Message was sent but not saved to sent items folder
  [#1397](https://github.com/the-djmaze/snappymail/issues/1397)
- DKIM `pass` detection sometimes failed


## 2.32.0 – 2023-12-26

### Added
- Run full GetUids() in background when message_list_limit is set
- MessageListThreadsMap as background task when message_list_limit is set
- Properly set CACHEDIR.TAG
- Sending group email to all contact addresses
  [#1286](https://github.com/the-djmaze/snappymail/pull/1286) by @rezaei92

### Changed
- Default IMAP message_list_limit to 10000
- DoMessageCopy() return toFolder hash/etag
- Improved Squire WYSIWYG
- Sort real attachments and inline attachments for
  [#1360](https://github.com/the-djmaze/snappymail/issues/1360)
- Nextcloud Theme fixes and improvements
  [#1363](https://github.com/the-djmaze/snappymail/pull/1363) by @hampoelz
- Improve display of attachments
  [#1361](https://github.com/the-djmaze/snappymail/issues/1361)
- Rename messageVisibility to messageVisible
- All CSS font-size to % instead of px
- Flip source code view of .eml attachments
  [#1332](https://github.com/the-djmaze/snappymail/issues/1332)

### Fixed
- Folders array_filter(): Argument 1 must be of type array, null given
- At upgrade set `static` and `themes` folder to 0755
- Preview tooltip shows "null" when PREVIEW capability is disabled

### Nextcloud
- Improved language handling
  [#1362](https://github.com/the-djmaze/snappymail/pull/1362) by @avinash-0007
- FilterLanguage had wrong parameter order
- Use NextcloudV25+ theme by default


## 2.31.0 – 2023-12-08

### Added
- PHP Hook `filter.language` to allow remote language selection

### Changed
- Cleaner language detection
- Get Squire in sync with v2.2.5 and some bugfixes
- Update French by @Cwpute
- Squire: drop support for iPod

### Fixed
- Call to undefined method FolderMyRights()
  [#1344](https://github.com/the-djmaze/snappymail/issues/1344)
- NO Mailbox does not exist, or must be subscribed to")
  [#1354](https://github.com/the-djmaze/snappymail/issues/1354)
- Flag indicators are added to wrong message
  [#1347](https://github.com/the-djmaze/snappymail/pull/1347) by @SergeyMosin
- Squire: issue when using the enter key in a reply window
  [#1296](https://github.com/the-djmaze/snappymail/issues/1296)
- Squire: crash on cut/delete range

### Nextcloud
- Use language as defined in Nextcloud settings
  [#1293](https://github.com/the-djmaze/snappymail/issues/1293)
- Plugin Call to undefined method RainLoop\Model\MainAccount::ImapConnectAndLoginHelper()
- SnappyMail failed due to Nextcloud Symfony polyfill


## 2.30.0 – 2023-12-04

### Added
- SnappyMail\SensitiveString class to secure passwords
- Allow to disable all IMAP features through Admin -> Domain
- Setting to open mails in a tab or new window
  [#951](https://github.com/the-djmaze/snappymail/issues/951)
- Fully support IMAP PREVIEW
  [#1338](https://github.com/the-djmaze/snappymail/issues/1338)
- Disable "Mark message as read after", offer manual toggle
  [#1289](https://github.com/the-djmaze/snappymail/issues/1289)
- A "Move to" button inside message view as an icon/button and in the drop down menu.
  [#1295](https://github.com/the-djmaze/snappymail/issues/1295)
- Support for IMAP WITHIN
- Support \noinferiors to disallow creating subfolders
- A test due to Failed loading libs.min.js
  [#358](https://github.com/the-djmaze/snappymail/issues/358),
  [#862](https://github.com/the-djmaze/snappymail/issues/862),
  [#890](https://github.com/the-djmaze/snappymail/issues/890),
  [#895](https://github.com/the-djmaze/snappymail/issues/895),
  [#1238](https://github.com/the-djmaze/snappymail/issues/1238),
  [#1320](https://github.com/the-djmaze/snappymail/issues/1320)

### Changed
- Split PHP 8 polyfills from include.php
- Disable snappymail/v/0.0.0/static/.htaccess for now as many servers have issues with it
- Merged all Domain `disable_*` settings into `disabled_capabilities:[]`
- Prioritize LIST-EXTENDED over LSUB (LSUB deprecated in IMAP4rev2)
- Removed unused ImapClient::IsSupported()
- Removed obsolete `$_ENV['SNAPPYMAIL_NEXTCLOUD']`
- Removed unused Plugin->replaceTemplate()
- Removed openDropdownTrigger

### Fixed
- Move to button does not work
  [#1328](https://github.com/the-djmaze/snappymail/issues/1328)
- Mark passwords as sensitive information
  [#1343](https://github.com/the-djmaze/snappymail/issues/1343)
- Account sSmtpPassword wrong value
- SCRAM sign-in failed
  [#1245](https://github.com/the-djmaze/snappymail/issues/1245)
- Squire generates to many `<div><br></div>`
  [#1339](https://github.com/the-djmaze/snappymail/issues/1339)
- Creation of dynamic property SnappyMail\Stream\ZipEntry::$compression is deprecated
- `json.after-*` hooks didn't send $aResponse as recursive array
- Sieve: Move to folder with trailing space does not work
  [#1329](https://github.com/the-djmaze/snappymail/issues/1329)
- Squire: cantFocusEmptyTextNodes var is always undefined
  [#1337](https://github.com/the-djmaze/snappymail/issues/1337)
- Squire: Remove redundant <span> after replacing styles
- Squire: Handle empty nodes in moveRangeBoundariesDownTree
- Theme "Nextcloud V25+" can't be translated
  [#1331](https://github.com/the-djmaze/snappymail/issues/1331)


## 2.29.4 – 2023-11-21

### Fixed
- Contacts not work
  [#1319](https://github.com/the-djmaze/snappymail/issues/1319)


## 2.29.3 – 2023-11-21

### Added
- Docker Hub image
  [#965](https://github.com/the-djmaze/snappymail/pull/965) by @leojonathanoh

### Changed
- Sabre/VObject 4.5.4 and Sabre/Xml 4.0.4
  [#1311](https://github.com/the-djmaze/snappymail/issues/1311)

### Fixed
- '#/mailbox/folder/mUID/search' uri/route handling
  [#1301](https://github.com/the-djmaze/snappymail/pull/1301) by @SergeyMosin
- "Remember me" doesn't work when browser is closed
  [#1313](https://github.com/the-djmaze/snappymail/issues/1313)
- Blank email displayed when "Prefer HTML to plain text" is unchecked and the message is html only
  [#1302](https://github.com/the-djmaze/snappymail/issues/1302)
- Parent folder of Sub folder not useable.
  [#1008](https://github.com/the-djmaze/snappymail/issues/1008)
- Large detailed header don't display body
  [#1284](https://github.com/the-djmaze/snappymail/issues/1284)

### Nextcloud
- Improvements for Install / update issues #929
  [#929](https://github.com/the-djmaze/snappymail/issues/929)
- Should use language as defined in cloud settings #1293
  [#1293](https://github.com/the-djmaze/snappymail/issues/1293)


## 2.29.2 – 2023-11-14

### Added
- Show size of folders in folders list #1303
  [#1303](https://github.com/the-djmaze/snappymail/issues/1303)

### Fixed
- Configuration failed when using special chars in MySQL password #1308
  [#1308](https://github.com/the-djmaze/snappymail/issues/1308)
- With email open, "delete" doesn't delete #1274
  [#1274](https://github.com/the-djmaze/snappymail/issues/1274)
- Fix threading view in Thunderbird (others?)
  [#1304](https://github.com/the-djmaze/snappymail/pull/1304) by @tkasch


## 2.29.1 – 2023-10-02

### Fixed
- Some small messages list bugs


## 2.29.0 – 2023-10-02

### Added
- Modern UI / Nextcloud Theme
  [#629](https://github.com/the-djmaze/snappymail/pull/629) by @hampoelz
- "Add/Edit signature" label to PopupsIdentity.html
  [#1248](https://github.com/the-djmaze/snappymail/pull/1248) by @SergeyMosin
- use calendar icon in message list for messages with '.ics' or 'text/calendar' attachments by @SergeyMosin
  [#1248](https://github.com/the-djmaze/snappymail/pull/1248)
- Show unseen message count when the message list is threaded
  [#1248](https://github.com/the-djmaze/snappymail/pull/1248) by @SergeyMosin
- in mobile mode hide folders(left) panel when a folder is clicked
  [#1248](https://github.com/the-djmaze/snappymail/pull/1248) by @SergeyMosin
- spellcheck the subject when 'allowSpellcheck' setting is true
  [#1248](https://github.com/the-djmaze/snappymail/pull/1248) by @SergeyMosin
- 'collapse_blockquotes', 'allow_spellcheck' and 'mail_list_grouped' to admin settings ('defaults' section)
  [#1248](https://github.com/the-djmaze/snappymail/pull/1248) by @SergeyMosin
- Browser support for autocompleting TOTP code
  [#1251](https://github.com/the-djmaze/snappymail/issues/1251)

### Changed
- URL strip tracking for
  [#1225](https://github.com/the-djmaze/snappymail/issues/1225)
- Color picker use color blind palette "Tableau 10" by Maureen Stone by default
  [#1199](https://github.com/the-djmaze/snappymail/issues/1199)
- Draft code to improve mobile breakpoints
  [#1150](https://github.com/the-djmaze/snappymail/issues/1150)
- address input: space character can trigger '_parseValue' if the email address looks complete
  [#1248](https://github.com/the-djmaze/snappymail/pull/1248) by @SergeyMosin
- if applicable set '\\answered' or '$forwarded' flag after a message is sent so the proper icon is shown in the message list view
  [#1248](https://github.com/the-djmaze/snappymail/pull/1248) by @SergeyMosin

### Fixed
- CHARSET is not valid in UTF8 mode
  [#1230](https://github.com/the-djmaze/snappymail/issues/1230)
- Spam score is always "acceptable"
  [#1228](https://github.com/the-djmaze/snappymail/issues/1228)
- Undefined constant PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT
  [#1205](https://github.com/the-djmaze/snappymail/issues/1205)
- Fetch controller.abort(reason) handling
  [#1220](https://github.com/the-djmaze/snappymail/issues/1220)
- "Request failed" on message move
  [#1220](https://github.com/the-djmaze/snappymail/issues/1220)
- Unwrapped text nodes attached to squire._root
  [#1234](https://github.com/the-djmaze/snappymail/pull/1234) by @SergeyMosin
- Extra wrapper div is added in Squire every time a Draft is open (or closed) after save.
  [#1208](https://github.com/the-djmaze/snappymail/issues/1208)
- foreach() argument must be of type array|object
  [#1237](https://github.com/the-djmaze/snappymail/issues/1237)
- `<font>` tag 'style' is lost in replies
  [#1248](https://github.com/the-djmaze/snappymail/pull/1248) by @SergeyMosin
- unseen indicator is not shown in thread view when 'listGrouped' settings is false
  [#1248](https://github.com/the-djmaze/snappymail/pull/1248) by @SergeyMosin
- TOTP plugin is dependent on ctype
  [#1250](https://github.com/the-djmaze/snappymail/issues/1250)

### Nextcloud
- iFrame mode: click on unified search result opens inner iFrame
  [#1248](https://github.com/the-djmaze/snappymail/pull/1248) by @SergeyMosin
- set 'smremember' cookie if 'sign_me_auto' is set to 'DefaultOn' when using 'snappymail-autologin*', otherwise nextcloud users need to re-login when the browser is re-opened
  [#1248](https://github.com/the-djmaze/snappymail/pull/1248) by @SergeyMosin
- Improve UX of "Put in Calendar" option in plugin
  [#1259](https://github.com/the-djmaze/snappymail/pull/1259) by @theronakpatel


## 2.28.4 – 2023-07-10

### Added
- application.ini msg_default_action
  [#1204](https://github.com/the-djmaze/snappymail/pull/1204) by @SergeyMosin
- application.ini view_show_next_message
  [#1204](https://github.com/the-djmaze/snappymail/pull/1204) by @SergeyMosin
- application.ini view_images
  [#1204](https://github.com/the-djmaze/snappymail/pull/1204) by @SergeyMosin
- nextcloud add ability to include custom php file in InstallStep migration
  [#1197](https://github.com/the-djmaze/snappymail/pull/1197) by @SergeyMosin
- Support plugin for Squire editor
  [#1192](https://github.com/the-djmaze/snappymail/issues/1192)

### Changed
- only show 'Add "domain.tld" as an application for mailto links?' message after login (firefox shows the message on every reload otherwise).
  [#1204](https://github.com/the-djmaze/snappymail/issues/1204)
- Convert getPdoAccessData() : array to a RainLoop\Pdo\Settings object instance
- New bidi buttons to Squire editor
  [#1200](https://github.com/the-djmaze/snappymail/pull/1200) by @rezaei92

### Fixed
- Undefined constant PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT
  [#1205](https://github.com/the-djmaze/snappymail/issues/1205)
- 'reloadTime' function result is passed into 'setInterval' instead of the function
  [#1204](https://github.com/the-djmaze/snappymail/pull/1204) by @SergeyMosin
- UNKNOWN-CTE Invalid data in MIME part
  [#1186](https://github.com/the-djmaze/snappymail/issues/1186)


## 2.28.3 – 2023-06-22

### Added
- Attachments in "new window" view
  [#1166](https://github.com/the-djmaze/snappymail/issues/1166)

### Changed
- Update Portuguese by @ner00
- Update French by @hguilbert

### Fixed
- Some emails with inline CSS break the UI
  [#1187](https://github.com/the-djmaze/snappymail/issues/1187)
- Remote.get() Promise broken by previous change
  [#1185](https://github.com/the-djmaze/snappymail/issues/1185)
- Class "MailSo\Base\Exceptions\InvalidArgumentException" not found
  [#1182](https://github.com/the-djmaze/snappymail/issues/1182)
- First account not showed in the right list (dropbox)
  [#1180](https://github.com/the-djmaze/snappymail/issues/1180)


## 2.28.2 – 2023-06-19

### Added
- Detailed error for "Cannot access the repository at the moment"
  [#1164](https://github.com/the-djmaze/snappymail/issues/1164)
- Bidi in Squire editor
  [#1158](https://github.com/the-djmaze/snappymail/issues/1158)
- Translate Squire UI
- Nextcloud 27 compatibility by @LarsBel
- JWT class for handling JSON Web Tokens

### Changed
- Update German by @cm-schl
- Update French by @hguilbert
- Update Polish by @tinola
- Merge handling of local Account Settings. Found while investigating
  [#1170](https://github.com/the-djmaze/snappymail/issues/1170)
- Image max-width now 100% instead of 90vw

### Fixed
- Cannot modify header information
  [#929](https://github.com/the-djmaze/snappymail/issues/929) (comment)
- Admin Panel broken when admin_panel_host is set
  [#1169](https://github.com/the-djmaze/snappymail/issues/1169)
- Invalid CSP report-uri
- Prevent MessageList multiple request at the same time
  [#1071](https://github.com/the-djmaze/snappymail/issues/1071)
- Error in Addressbook Sync
  [#1179](https://github.com/the-djmaze/snappymail/issues/1179)
- base64_decode() second parameter must be true


## 2.28.1 – 2023-06-05

### Changed
- Optical issue with input fields for mail and folder search
  [#1149](https://github.com/the-djmaze/snappymail/issues/1149)
- Update Chinese translation
  [#1157](https://github.com/the-djmaze/snappymail/pull/1157) by @mayswind
- Update Polish translation
  [#1156](https://github.com/the-djmaze/snappymail/pull/1156) by @tinola

### Fixed
- Undefined SIG constants
  [#1147](https://github.com/the-djmaze/snappymail/issues/1147)


## 2.28.0 – 2023-05-30

### Added
- Threaded view make number orange when unread sub-messages
  [#1028](https://github.com/the-djmaze/snappymail/issues/1028)
- Handle PHP pctnl messages
- addEventListener('rl-view-model') missing for Settings
  [#1013](https://github.com/the-djmaze/snappymail/issues/1013)
- CSS `--btn-border-radius`

### Changed
- Improved RTL languages support
  [#1056](https://github.com/the-djmaze/snappymail/issues/1056)
- Composer text/attachments as tabs
  [#1119](https://github.com/the-djmaze/snappymail/issues/1119)
- Filter dialog doesn't refer to folder names consistently
  [#1111](https://github.com/the-djmaze/snappymail/issues/1111)
- TLS connection for MYSQL contact db
  [#1078](https://github.com/the-djmaze/snappymail/issues/1078)
- Allow empty message body when there are attachments
  [#1052](https://github.com/the-djmaze/snappymail/issues/1052)
- PHP inherit logger as Trait
- Update Portuguese
  [#1124](https://github.com/the-djmaze/snappymail/pull/1124) by @ner00
- Update Traditional Chinese (Taiwan)
  [#1107](https://github.com/the-djmaze/snappymail/pull/1107) by @chiyi4488
- Update Russian
  [#1108](https://github.com/the-djmaze/snappymail/pull/1108) by @konkere
- Update Italian
  [#1094](https://github.com/the-djmaze/snappymail/pull/1094) by @cm-schl
- Update French
  [#1102](https://github.com/the-djmaze/snappymail/pull/1102) by @hguilbert
- Update German
  [#1087](https://github.com/the-djmaze/snappymail/pull/1087) by @cm-schl

### Fixed
- Show messagelist timeout/abort error for
  [#1071](https://github.com/the-djmaze/snappymail/issues/1071)
- DesktopNotifications setting not saved
  [#1137](https://github.com/the-djmaze/snappymail/issues/1137)
- PHP Deprecation warning for $_openPipes
  [#1141](https://github.com/the-djmaze/snappymail/issues/1141)
- Images size wrong
  [#1134](https://github.com/the-djmaze/snappymail/issues/1134)
- Unable to preview body of encrypted mail in mailvelope reply-to
  [#1130](https://github.com/the-djmaze/snappymail/issues/1130)
- Replace `<button>` in HTML message with innerHTML instead of remove
  [#1125](https://github.com/the-djmaze/snappymail/issues/1125)
- Mailvelope failed
  [#1126](https://github.com/the-djmaze/snappymail/issues/1126)
- Tabs labels row height
- Selecting not yet existing filter throws error message instead of opening edit box
  [#1104](https://github.com/the-djmaze/snappymail/issues/1104)
- JavaScript Squire `node is null` error
- Config/Application.php: array_rand(): Argument
  [#1](https://github.com/the-djmaze/snappymail/issues/1) cannot be empty
  [#1123](https://github.com/the-djmaze/snappymail/issues/1123)
- Pressing Enter in Add Filter dialog results in "Leave page?" prompt
  [#1112](https://github.com/the-djmaze/snappymail/issues/1112)
- Issue with certain Amazon emails
  [#1086](https://github.com/the-djmaze/snappymail/issues/1086)
- HTML font 8px and 10px issue
  [#1082](https://github.com/the-djmaze/snappymail/issues/1082)
- Exception when executed on command line on the first-time
  [#1085](https://github.com/the-djmaze/snappymail/issues/1085)
- Folders missing pagination
  [#1070](https://github.com/the-djmaze/snappymail/issues/1070)
- Nextcloud WYSIWYG button style
  [#1138](https://github.com/the-djmaze/snappymail/issues/1138)
- Nextcloud .btn-group > .btn layout
- Nextcloud Bulleted items do not show the bullets in the preview window.
  [#1117](https://github.com/the-djmaze/snappymail/issues/1117)
- Nextcloud Contacts integration
  [#1083](https://github.com/the-djmaze/snappymail/issues/1083)


## 2.27.3 – 2023-04-04

### Added
- Squire visualize some active buttons states
- Hard coded string "Message body is empty"
  [#1048](https://github.com/the-djmaze/snappymail/issues/1048)
- Split SPAM label in user.json for directory and action
  [#1065](https://github.com/the-djmaze/snappymail/issues/1065)
- A solution for
  [#1056](https://github.com/the-djmaze/snappymail/issues/1056) to support dates in different language/calendar
- Log \nonexistent folder for
  [#1008](https://github.com/the-djmaze/snappymail/issues/1008)

### Changed
- Cleanup some enums to consts
- Workaround Upgrade with Nextcloud stuck in Maintenance mode
  [#1046](https://github.com/the-djmaze/snappymail/issues/1046)
- Use Actions()->decodeRawKey()
- French language updated
  [#1045](https://github.com/the-djmaze/snappymail/pull/1045) by @hguilbert
- Sorting in folders not working
  [#1022](https://github.com/the-djmaze/snappymail/issues/1022)
- Allow saving draft with empty body
  [#1052](https://github.com/the-djmaze/snappymail/issues/1052)

### Fixed
- GnuPG decrypt failed
- Clear folder link should be hidden if "dangerous actions" is not active
  [#1037](https://github.com/the-djmaze/snappymail/issues/1037)
- 500 error generating preview with GD2
  [#1009](https://github.com/the-djmaze/snappymail/issues/1009)
- Text and Links Jumping While Writing
  [#1004](https://github.com/the-djmaze/snappymail/issues/1004)
- Odd annoying behaviour when copy/ pasting anything into an email and then attempting to edit it.
  [#1054](https://github.com/the-djmaze/snappymail/issues/1054)
- Check if $rImapLiteralStream is open resource and not closed
- Save as eml to nextcloud not working anymore
  [#1057](https://github.com/the-djmaze/snappymail/issues/1057)
- AuthError and Call to a member function ImapConnectAndLogin() on null
  [#1060](https://github.com/the-djmaze/snappymail/issues/1060)
- Thread count missing/shown
  [#1003](https://github.com/the-djmaze/snappymail/issues/1003)


## 2.27.2 – 2023-03-22

### Added
- authentication with smtp freenet.de
  [#1038](https://github.com/the-djmaze/snappymail/issues/1038)

### Changed
- SASL always base64 by default

### Fixed
- Cache issue with index
  [#1024](https://github.com/the-djmaze/snappymail/issues/1024)


## 2.27.1 – 2023-03-21

### Changed
- Improved attachmentIcon glyph coloring
- Better design for .accountPlace text
  [#1025](https://github.com/the-djmaze/snappymail/issues/1025)

### Fixed
- Reply is broken
  [#1027](https://github.com/the-djmaze/snappymail/issues/1027)
- Endless loop at login - Cannot assign array to property MailSo\Imap\Folder::$MAILBOXID
  [#1032](https://github.com/the-djmaze/snappymail/issues/1032)


## 2.27.0 – 2023-03-20

### Added
- Unique attachments.zip filename
  [#992](https://github.com/the-djmaze/snappymail/issues/992)
- Select next email after (re)move current
  [#968](https://github.com/the-djmaze/snappymail/issues/968)

### Changed
- Improved FolderCollection handling
- MODSEQ requires 64-bit int
- Update russian language
  [#994](https://github.com/the-djmaze/snappymail/pull/994) by @Akrobs
- Don't make font bigger when screen > 1400px
- Put top menu "accountPlace" inside top-system-dropdown-id
- Put attachment controls inside attachmentsPlace
- Show message toolbar on screens > 1400px
  [#970](https://github.com/the-djmaze/snappymail/issues/970)
- Chinese updated
  [#1011](https://github.com/the-djmaze/snappymail/pull/1011) by @mayswind
- Prevent folder/messages flags conflict by using the right name `attributes` for Folders
- FolderInformation() use jsonSerialize()
- Squire space handling on paste use `\u00A0` instead of `&nbsp;` for
  [#1004](https://github.com/the-djmaze/snappymail/issues/1004)
- Better line-height for QR code

### Fixed
- Composer src is null
- Image in Signature disappears in Sent/Draft
  [#932](https://github.com/the-djmaze/snappymail/issues/932)
- Mail list is empty
  [#998](https://github.com/the-djmaze/snappymail/issues/998)
- Cache handling issues
  [#1003](https://github.com/the-djmaze/snappymail/issues/1003)
- No message notification popup when installed in sub-directory
  [#1007](https://github.com/the-djmaze/snappymail/issues/1007)
- ERROR: Undefined constant "MailSo\Log\Drivers\STDERR"
  [#965](https://github.com/the-djmaze/snappymail/issues/965)
- 'Location:' headers using proper '302 Found' header
- Can't send email
  [#1006](https://github.com/the-djmaze/snappymail/issues/1006)
- Attachment preview
  [#1005](https://github.com/the-djmaze/snappymail/issues/1005)
- When decrypt message, subject was replaced empty

### Removed
- \MailSo\Imap\ImapClient::GetConnectedPort()

### Nextcloud
- CSS `--panel-bg-clr` was missing
- SnappyMail Menu under Nextcloud top bar
  [#1017](https://github.com/the-djmaze/snappymail/issues/1017)


## 2.26.4 – 2023-02-24

### Added
- Add CSP frame-ancestors for
  [#537](https://github.com/the-djmaze/snappymail/issues/537)

### Changed
- Reduce/simplify CSS footprint
- Use the System/Browser font by default
  [#988](https://github.com/the-djmaze/snappymail/pull/988) by @HeySora
- Make layout fully responsive using matchMedia('(max-width: 799px)')
- Move brotli and gzip compress option to application.ini
- After page refreshes in background whilst editing a draft, the space bar stops working
  [#860](https://github.com/the-djmaze/snappymail/issues/860)
- Updated Portuguese
  [#984](https://github.com/the-djmaze/snappymail/pull/984) by @ner00
- Updated French
  [#985](https://github.com/the-djmaze/snappymail/pull/985) by @hguilbert

### Fixed
- unset border-box for message body
  [#990](https://github.com/the-djmaze/snappymail/issues/990)
- Unread email count badge shows -1
  [#989](https://github.com/the-djmaze/snappymail/issues/989)
- unicode mailto: addresses not decoded
- Unicode email/url address matching
  [#955](https://github.com/the-djmaze/snappymail/issues/955)
- Invalid Token if run in IFrame
  [#537](https://github.com/the-djmaze/snappymail/issues/537)

### Removed
- rl.initData


## 2.26.3 – 2023-02-21

### Added
- Translate "Are you sure you want to exit?"
- stderr as Logger

### Changed
- Moved rl.fetch and rl.fetchJSON to boot.js so that AppData can be fetched as JSON
- Many AppData properties to JavaScript camelCase
- Cleanup Identity handling
- Merge GnuPG and OpenPGP.js passphrases

### Fixed
- Notification enum conflicts with window.Notification
- language selector didn't show current language in green
- Threads indicator got lost with new message cache handling
- messagesBodiesDom never cached previous messages
- Nextcloud File picker doesn't insert multiple links
  [#981](https://github.com/the-djmaze/snappymail/issues/981)
- Call to protected method RainLoop\Enumerations\UploadError::getUserMessage()
  [#982](https://github.com/the-djmaze/snappymail/issues/982)
- Issue with the top logo and text of a certain e-mail
  [#953](https://github.com/the-djmaze/snappymail/issues/953)
- Facebook logo missing from emails sent out by it
  [#954](https://github.com/the-djmaze/snappymail/issues/954)

### Removed
- Unused Squire code


## 2.26.2 – 2023-02-17

### Added
- Remove CSS white-space from messages to prevent annoying side scrolling
- Show error when trying to send empty message
  [#974](https://github.com/the-djmaze/snappymail/issues/974)
- max_sys_loadavg as setting
  [#971](https://github.com/the-djmaze/snappymail/issues/971)

### Changed
- Speedup and improved cleanHtml() and cleanCSS() handling
- Better handling of upload .eml files to a mailbox
- Rename Folder Hash to ETag as it is the more obvious name
- Moved AllowDraftAutosave option from Settings -> Security to Settings -> General -> Compose
- SmtpClient->Connect() use $oSettings->Ehlo
- Improved handling of `<style>` elements in messages
- French updated by @hguilbert

### Fixed
- Remove SVG elements properly from messages
  [#972](https://github.com/the-djmaze/snappymail/issues/972)
- Sending large HTML messages slow/fail
  [#962](https://github.com/the-djmaze/snappymail/issues/962)
- Nextcloud login failed
  [#969](https://github.com/the-djmaze/snappymail/issues/969)
- DoMessageList() hash check was incorrect
- "Move to folder" button overlays folder sidebar on mobile
  [#961](https://github.com/the-djmaze/snappymail/issues/961)
- Spanish translation SPAM and NOT SPAM strings are reversed
  [#964](https://github.com/the-djmaze/snappymail/issues/964)
- Can't open Thunderbird PGP keys from decrypted message
  [#958](https://github.com/the-djmaze/snappymail/issues/958)
- Can't close Sieve dialog
  [#960](https://github.com/the-djmaze/snappymail/issues/960)


## 2.26.1 – 2023-02-14

### Added
- Option to allow `<style>` in messages (beta)
- Message in new tab/window was missing BCC

### Changed
- Don't clone message for viewing, so that there is instant interaction with messagelist item
- emailArrayToStringLineHelper() now filters addresses without email address
- Cleanup EmailModel and better email address parsing and handling
- Workaround "server connection error"
  [#936](https://github.com/the-djmaze/snappymail/issues/936)
- Cleanup AbstractViewPopup handling
- Italian translation
  [#948](https://github.com/the-djmaze/snappymail/pull/948) by @lota
- Replace Element.fromHTML() with createElement()

### Fixed
- New subfolder not visible
  [#937](https://github.com/the-djmaze/snappymail/issues/937)
- OpenPGP decrypted attachments `friendlySize` not a function
- Message @media print was broken due to new `display:flex`
- addressparser() didn't handle groups properly
- middleclick in messages list failed when messagesDom not yet initialized
- Cannot open messages that have an email address without an @ in the From header
  [#950](https://github.com/the-djmaze/snappymail/issues/950)
- CSS don't display:flex when `[hidden]`
- Default theme handling by @Niveshkrishna


## 2.26.0 – 2023-02-10

### Added
- Whitelist advanced SPF/DKIM/DMARC valid feature
  [#938](https://github.com/the-djmaze/snappymail/issues/938)

### Changed
- \RainLoop\Providers\AddressBook\Utils functions param `Contact` changed to `VCard`

### Fixed
- Issue with themes and Chrome cache
  [#188](https://github.com/the-djmaze/snappymail/issues/188)
- Settings panel width due to display:flex
  [#940](https://github.com/the-djmaze/snappymail/issues/940)
- Not respecting default theme setting
  [#941](https://github.com/the-djmaze/snappymail/issues/941)
- Some files had 0755 instead of 0644
- Some spacing between message "view images" buttons for
  [#201](https://github.com/the-djmaze/snappymail/issues/201)
- Whitelist failed when empty or when using `:`
  [#938](https://github.com/the-djmaze/snappymail/issues/938)
- Cosmetics of the external images whitelist menu
  [#939](https://github.com/the-djmaze/snappymail/issues/939)
- PdoAddressBook ORDER BY deleted DESC to prevent sync and export issues
- Undefined variable $items in upgrade.php
- qq.com not supporting literal-string in search
  [#836](https://github.com/the-djmaze/snappymail/issues/836)


## 2.25.5 – 2023-02-09

### Added
- New dark themes
  [#925](https://github.com/the-djmaze/snappymail/pull/925) by @TheCuteFoxxy
- External images option 'Always when DKIM is valid' for
  [#201](https://github.com/the-djmaze/snappymail/issues/201)
- Image whitelist menu on message for
  [#201](https://github.com/the-djmaze/snappymail/issues/201)

### Changed
- pt-PT translation by @ner00
  [#917](https://github.com/the-djmaze/snappymail/issues/917) and
  [#920](https://github.com/the-djmaze/snappymail/issues/920)
- fr-FR translation by @hguilbert
  [#919](https://github.com/the-djmaze/snappymail/issues/919)
- Layout section rl-right now is `display: flex` and solves
  [#928](https://github.com/the-djmaze/snappymail/issues/928)
- Some Themes background to `cover`
  [#918](https://github.com/the-djmaze/snappymail/issues/918)
- Speedup cleanHtml() parser
- Reduce memory usage on addressbook import

### Fixed
- Prevent loading loop between MessageList and FolderInformation requests
- Admin -> Config layout
- Inline images sometimes failed
- Undefined index: cid
  [#921](https://github.com/the-djmaze/snappymail/issues/921)
- On upgrade prevent Apache access errors for
  [#358](https://github.com/the-djmaze/snappymail/issues/358)
- Import contacts as CSV is broken
  [#931](https://github.com/the-djmaze/snappymail/issues/931)

### Removed
- Blockquote height calculator for
  [#902](https://github.com/the-djmaze/snappymail/issues/902)


## 2.25.4 – 2023-02-06

### Added
- message maximum quoted text level for speed.
  [#902](https://github.com/the-djmaze/snappymail/issues/902)
- LoveDark Theme
  [#913](https://github.com/the-djmaze/snappymail/pull/913) by @TheCuteFoxxy

### Changed
- Moved pluginEnable() to \SnappyMail\Repository::enablePackage()
- Updrate French language by @hguilbert
- Cleanup material-design checkbox
- Some style change for settings panels
- Some MailMessageView styling
- Disabled blockquotes height calculation for
  [#902](https://github.com/the-djmaze/snappymail/issues/902)
- Enhance Add domain dialog
  [#916](https://github.com/the-djmaze/snappymail/issues/916)

### Fixed
- Fixed arrows in thread view while scrolling
  [#908](https://github.com/the-djmaze/snappymail/issues/908)
- CSS btn-thin were too high
- Whitelist to show images directly
  [#201](https://github.com/the-djmaze/snappymail/issues/201)
- MailSo\Base\Http::GetHost(): Return value must be of type string
  [#910](https://github.com/the-djmaze/snappymail/issues/910)
- Nextcloud undefined variable $sUser
  [#915](https://github.com/the-djmaze/snappymail/issues/915)
- Hopefull improved styling for Firefox mobile fixes
- Scroll display error
  [#912](https://github.com/the-djmaze/snappymail/issues/912)
- Autofocus was triggered when view resized
- Better solution for Settings Page is bigger than the Account Page
  [#897](https://github.com/the-djmaze/snappymail/issues/897)

### Removed
- $bUrlEncode as it was always false


## 2.25.3 – 2023-02-03

### Added
- Make message collapse quotes optional
  [#902](https://github.com/the-djmaze/snappymail/issues/902)

### Changed
- Improved loginErrorDelay to prevent timing attacks and default to 5 seconds
- Moved message collapse quotes to HTML parser
- Moved some application.ini settings to other sections
- Moved source "/assets/*" to proper location in /snappymail/v/0.0.0/static/
- Set checkMailInterval to 15 minutes by default (now that it is configurable)

### Fixed
- Prevent plugin property decrypt error
  [#859](https://github.com/the-djmaze/snappymail/issues/859)
- Index.html cache issue
  [#891](https://github.com/the-djmaze/snappymail/issues/891)
- Images whitelist regular expression failed
  [#201](https://github.com/the-djmaze/snappymail/issues/201)
- Undefined index: ShowImages
  [#901](https://github.com/the-djmaze/snappymail/issues/901)
- Chrome shows LSep boxes in certain emails
  [#900](https://github.com/the-djmaze/snappymail/issues/900)
- Don't remember OpenPGP/GnuPGP key passphrase when it fails
  [#840](https://github.com/the-djmaze/snappymail/issues/840)


## 2.25.2 – 2023-02-02

### Added
- Refresh frequency of the mailboxes
  [#486](https://github.com/the-djmaze/snappymail/issues/486)
- Temporarily save password for private key during session
  [#840](https://github.com/the-djmaze/snappymail/issues/840)
- Upgrade from Rainloop, password not migrated
  [#898](https://github.com/the-djmaze/snappymail/issues/898)
- Whitelist to show images directly
  [#201](https://github.com/the-djmaze/snappymail/issues/201)
- HTML editor paste image makes it max 1024px width/height
  [#262](https://github.com/the-djmaze/snappymail/issues/262)
- SnappyMail\TAR::extractTo support the $files and $overwrite parameters

### Changed
- Issue with themes when Chrome crashes
  [#188](https://github.com/the-djmaze/snappymail/issues/188)
- /static/.htaccess as mentioned by @dbiczo in
  [#895](https://github.com/the-djmaze/snappymail/issues/895)
- Update nb-NO language
  [#896](https://github.com/the-djmaze/snappymail/pull/896) by @master3395
- \RainLoop\Utils::SetCookie() to \SnappyMail\Cookies::set()
- Merge \MailSo\Base\Utils::RecRmDir() and \MailSo\Base\Utils::RecTimeDirRemove()

### Fixed
- Two issues with images being delivered via ProxyExternal
  [#887](https://github.com/the-djmaze/snappymail/issues/887)
- Multiple accounts conflicts when using multiple tabs
  [#892](https://github.com/the-djmaze/snappymail/issues/892)
- Spaces in attached file names are not preserved
  [#893](https://github.com/the-djmaze/snappymail/issues/893)
- Prevent empty area scroll on body

### Removed
- Floating HTML text formatting menu on mobile
  [#828](https://github.com/the-djmaze/snappymail/issues/828)
- Unused AUTH_SPEC_LOGOUT_TOKEN_KEY and AUTH_SPEC_LOGOUT_CUSTOM_MSG_KEY


## 2.25.1 – 2023-01-30

### Added
- Support RFC 8689
- Nextcloud move themes outside of app folder
  [#875](https://github.com/the-djmaze/snappymail/issues/875)
- Add check to unregister system addressbook
  [#879](https://github.com/the-djmaze/snappymail/pull/879) by @akhil1508

### Changed
- material-design checkbox use hidden input for accessibility
- Always subscribe to new folder by default
- Merge NoScript, NoCookie and BadBrowser pages in Index.html
- Cleanup translations. Also see https://snappymail.eu/translate.php

### Fixed
- PHP < 8.1 ini_set() only accepts strings when `declare(strict_types=1);` is used
- Nextcloud also fix settings on upgrade
- Nextcloud workaround upgrade OPCache issue
  [#880](https://github.com/the-djmaze/snappymail/issues/880)
- SMTP error while using PHP mail()
  [#884](https://github.com/the-djmaze/snappymail/issues/884)
- Cannot create folder
  [#885](https://github.com/the-djmaze/snappymail/issues/885)
- Image stretching when image hasd max-width
  [#869](https://github.com/the-djmaze/snappymail/issues/869)


## 2.25.0 – 2023-01-26

### Changed
- Right margin to folder search input wrapper
  [#871](https://github.com/the-djmaze/snappymail/pull/871) by @codiflow
- Almost all request params now use JavaScript camelCase instead of CamelCase
- #rl-content to use flex for better layout control
- Decode some Copernica link tracking
- Cleanup some CSS and JS code
- Better Sieve rainloop.user script handling
- Improve MailSo\Imap\BodyStructure
- Cleanup MIME part FileName handling

### Fixed
- CardDAV sync error - Request aborted
  [#866](https://github.com/the-djmaze/snappymail/issues/866)
- PDF not possible to be viewed in the browser
  [#867](https://github.com/the-djmaze/snappymail/issues/867)
- ZIP Files cannot be uploaded from Desktop to attachments (other files can be uploaded)
  [#878](https://github.com/the-djmaze/snappymail/issues/878)
- Mobile view issues with leftside menu
- Default messageListItem border left color for dark mode
- Nextcloud layout in ?admin
- Nextcloud `_htaccess` to `.htaccess` failed

### Removed
- Some unused PHP functions

## 2.24.6 – 2023-01-18

### Added
- Preparations for RFC 8689
- Add admin setting for the contacts suggestions limit
- A button to clear folder search input field
  [#847](https://github.com/the-djmaze/snappymail/pull/847) by @codiflow
- Preparations for custom SMTP credentials handling for
  [#859](https://github.com/the-djmaze/snappymail/issues/859)
  [#458](https://github.com/the-djmaze/snappymail/issues/458)
  [#431](https://github.com/the-djmaze/snappymail/issues/431)
  [#233](https://github.com/the-djmaze/snappymail/issues/233)

### Changed
- Display the time of emails, not just the size and date
  [#843](https://github.com/the-djmaze/snappymail/issues/843)
- Made thread number a bit wider
  [#844](https://github.com/the-djmaze/snappymail/issues/844)
- Improved contacts suggestions limit handling
  [#849](https://github.com/the-djmaze/snappymail/issues/849)
- 64-bit PHP was required
  [#852](https://github.com/the-djmaze/snappymail/issues/852)
- Update fr-FR translations
  [#854](https://github.com/the-djmaze/snappymail/pull/854) by @dominiquefournier
- Move createDomain & createDomainAlias buttons below table
- Move some Nextcloud SnappyMailHelper code to new InstallStep
- Cleanup messages cache handling
- Improved visibility Admin Domain Test errors

### Fixed
- LiteSpeed does not disable compression although .htaccess says so
  [#525](https://github.com/the-djmaze/snappymail/issues/525)
  [#855](https://github.com/the-djmaze/snappymail/issues/855)
- "Move to folder" functionality displays in desktop view when on mobile
  [#858](https://github.com/the-djmaze/snappymail/issues/858)
- matchAnyRule() Return value must be of type bool, none returned
- Unknown CSP directive 'strict-dynamic' in Safari 13.1.2
- Wrong timeStyle issue in Safari 13.1.2
- Language SETTINGS_LABELS got lost
- Nextcloud failed loading app data when path didn't end with /
  [#864](https://github.com/the-djmaze/snappymail/issues/864)
- Workaround Nextcloud session_start issue
  [#813](https://github.com/the-djmaze/snappymail/issues/813)

## 2.24.5 – 2023-01-12

### Added
- Support for search criterias ON, SENTON, SENTSINCE and SENTBEFORE
- New 'forward as attachment' glyph
- NC integration app metadata: add links to admin and dev docs
  [#820](https://github.com/the-djmaze/snappymail/pull/820) by @p-bo
- Clicking on messagelist grouped date/from searches on that date/from
  [#815](https://github.com/the-djmaze/snappymail/issues/815)
- Nextcloud Improved file picker layout
  [#825](https://github.com/the-djmaze/snappymail/issues/825)

### Changed
- Move release.php to cli/release.php
- Moved sort options "FROM" direct below "DATE" for better understanding
- Added DAV path error to log for
  [#822](https://github.com/the-djmaze/snappymail/issues/822)
- Resolve layout issues by changing from `fixed` to `relative`
  [#686](https://github.com/the-djmaze/snappymail/issues/686)
- Cache handling of messagelist changed due to etag issues
- Improve german and italian translation
  [#846](https://github.com/the-djmaze/snappymail/pull/846) by @cm-schl

### Fixed
- Searching on Nextcloud search
  [#787](https://github.com/the-djmaze/snappymail/issues/787)
- Workaround another Nextcloud disallowed .htaccess
  [#790](https://github.com/the-djmaze/snappymail/issues/790)
- Compact display of folders in nextcloud
  [#824](https://github.com/the-djmaze/snappymail/pull/824) by @makoehr
- Admin -> Contacts PDO test failed when using different AddressBookInterface
- KolabAddressBook errors
- Forgot debug js/css setting change in Nextcloud
- Typed property MailSo\Mail\MessageListParams::$sSearch must not be accessed before initialization
- Unable to change font/text colour when composing message using Safari
  [#826](https://github.com/the-djmaze/snappymail/issues/826)
- auth_logging failed
  [#489](https://github.com/the-djmaze/snappymail/issues/489)
- Class "RainLoop\Actions\Notifications" not found
  [#839](https://github.com/the-djmaze/snappymail/issues/839)

### Removed
- 'set-version' argument for release.php


## 2.24.4 – 2022-12-30

### Added
- Check PHP_INT_SIZE if SnappyMail runs on 64bit

### Changed
- A lot of MessageList sorting improvements
  [#796](https://github.com/the-djmaze/snappymail/issues/796)
- On upgrade also update plugins in Nextcloud due to many misunderstandings and prevent invalid open issues
- Moved application.ini labs.use_app_debug_* to debug.*

### Fixed
- Dutch translation for confusing message (threads vs grouped)
- Workaround Nextcloud disallowed .htaccess
  [#790](https://github.com/the-djmaze/snappymail/issues/790)
- Searching on Nextcloud search failed
  [#787](https://github.com/the-djmaze/snappymail/issues/787)


## 2.24.3 – 2022-12-28

### Changed
- When sorting on FROM also sort on REVERSE DATE

### Fixed
- F5 and Ctrl-F5 reload logs out of Snappymail in Chrome.
  [#800](https://github.com/the-djmaze/snappymail/issues/800)
- Switching accounts does not work anymore with 2.24.2
  [#802](https://github.com/the-djmaze/snappymail/issues/802)


## 2.24.2 – 2022-12-27

### Changed
- Disable sorting when viewing message thread
  [#445](https://github.com/the-djmaze/snappymail/issues/445)
- Update Chinese translation
  [#794](https://github.com/the-djmaze/snappymail/pull/794) by @mayswind
- No need to call IMAP EXAMINE when current folder already SELECT
- Thread view now has tree indentation

### Fixed
- Nextcloud failed on Integrity check
  [#790](https://github.com/the-djmaze/snappymail/issues/790)
- Deleting message fails with message "Cannot move message" on hMailServer
  [#793](https://github.com/the-djmaze/snappymail/issues/793)
- List messages per day feature is enabled by default and breaks sorting
  [#796](https://github.com/the-djmaze/snappymail/issues/796)
- Custom page login not working for first time due to smctoken security
  [#798](https://github.com/the-djmaze/snappymail/issues/798)
- Message list is always empty due to wrong implementation of RFC 8474
  [#799](https://github.com/the-djmaze/snappymail/issues/799)


## 2.24.1 – 2022-12-23

### Changed
- Intl.DateTimeFormat() into toLocaleString() for iOS < 14
- Cleanup locale date/time handling
- Make MessageList per day optional
  [#737](https://github.com/the-djmaze/snappymail/issues/737)

### Fixed
- Typed property MailSo\Cache\Drivers\Redis::$sKeyPrefix must not be accessed before initialization
  [#792](https://github.com/the-djmaze/snappymail/issues/792)
- Attachments in mails in 2.24 not loading in reply/forward
  [#789](https://github.com/the-djmaze/snappymail/issues/789)
- Rollback #280 due to complications
  [#280](https://github.com/the-djmaze/snappymail/issues/280)


## 2.24.0 – 2022-12-22

### Added
- Option to enable additional account unread messages count
- Prevent godaddy click tracking
- Dark theme use `color-scheme: dark;`
- More imapsync.php CLI options and help

### Changed
- MessageList now grouped/split per day
  [#737](https://github.com/the-djmaze/snappymail/issues/737)
- Account switcher still shown when allow_additional_accounts is set to Off
  [#280](https://github.com/the-djmaze/snappymail/issues/280)
- PHP classes use typed properties
- Speedup Contacts Suggestions handling
- Check SMTP SIZE
  [#779](https://github.com/the-djmaze/snappymail/issues/779)

### Fixed
- Handle multiple DKIM signatures authentication results
- Reload admin extensions on update
- SieveClient quoted string parsing failed
- Invalid Attachments (PDF)
  [#466](https://github.com/the-djmaze/snappymail/issues/466)
- Email HTML images rendering issue
  [#564](https://github.com/the-djmaze/snappymail/issues/564)
- "Server message: No supported SASL mechanism found, remote server wants:" in hMailServer
  [#780](https://github.com/the-djmaze/snappymail/issues/780)

### Removed
- Some unused plugin hooks to improve Action handling speed


## 2.23.1 – 2022-12-15

### Changed
- More JMAP RFC matching including role
- Speedup fetch all Folders/mailboxes
- Disable unused folder_list_limit
- Merge MailSo\Mail\Folder into MailSo\Imap\Folder and speedup process
- SnappyMail\Imap\Sync now matches folders based on JMAP role
- Added the new imapsync.php command line script for
  [#744](https://github.com/the-djmaze/snappymail/issues/744)
- Added manual setting for 12/24h clock
  [#760](https://github.com/the-djmaze/snappymail/issues/760)
- Add options to mark the message I'm viewing as unread and return to the inbox
  [#766](https://github.com/the-djmaze/snappymail/issues/766)

### Fixed
- Extension menu shows only some available extensions
  [#778](https://github.com/the-djmaze/snappymail/issues/778)
- New solution for [#423](https://github.com/the-djmaze/snappymail/issues/423) due to [#774](https://github.com/the-djmaze/snappymail/issues/774)
- Avatars extension error on smartphone
  [#764](https://github.com/the-djmaze/snappymail/issues/764)
- Don't fetch Unread count for main account
- CSS .e-checkbox.material-design invisible on show/hide


## 2.23.0 – 2022-12-08

### Added
- Show the number of unread mails on all mail addresses/accounts
  [#437](https://github.com/the-djmaze/snappymail/issues/437)
- Show OpenSSL version in Admin => About

### Changed
- Redirect to login page instead of "invalid token" popup
  [#752](https://github.com/the-djmaze/snappymail/issues/752)
- Make all dialogs fit in mobile view
- Changed some Plugin hooks for better handling:
	* json.action-pre-call => json.before-{actionname}
	* json.action-post-call => json.after-{actionname}
- Cleaner accounts list in systemdropdown
- Multiple imapConnect handling for new import mail feature
  [#744](https://github.com/the-djmaze/snappymail/issues/744)

### Fixed
- Loosing HTML signature in account identity under settings
  [#750](https://github.com/the-djmaze/snappymail/issues/750)
- Plugin configuration did not load anymore when type was SELECTION
  [#753](https://github.com/the-djmaze/snappymail/pull/753) by @cm-schl
- Nextcloud Default theme shows gray text on gray background
  [#754](https://github.com/the-djmaze/snappymail/issues/754)
- Only run JSON hooks when $sAction is set
  [#755](https://github.com/the-djmaze/snappymail/issues/755)
- Unsupported SASL mechanism OAUTHBEARER
  [#756](https://github.com/the-djmaze/snappymail/issues/756)
  [#758](https://github.com/the-djmaze/snappymail/issues/758)
  [#759](https://github.com/the-djmaze/snappymail/issues/759)
- border-box issue with .buttonCompose

### Removed
- Deprecate \RainLoop\Account->Login() and \RainLoop\Account->Password()


## 2.22.7 – 2022-12-06

### Changed
- Scroll bar with the mobile version in "Advanced search" screen
  [#712](https://github.com/the-djmaze/snappymail/issues/712)

### Fixed
- Undefined property: MailSo\Mail\FolderCollection::$capabilities
- PHP 8.2 Creation of dynamic property is deprecated
- Attempt to solve #745 in v2.22.6 failed and resulted in errors #746 and #748
  [#745](https://github.com/the-djmaze/snappymail/issues/745)
  [#746](https://github.com/the-djmaze/snappymail/issues/746)
  [#748](https://github.com/the-djmaze/snappymail/issues/748)
- Admin domain test undefined matched domain should say email@example matched domain


## 2.22.6 – 2022-12-05

### Changed
- Narrow MessageList wraps star icon
  [#737](https://github.com/the-djmaze/snappymail/issues/737)
- Use UIDVALIDITY when HIGHESTMODSEQ not available, maybe solves
  [#745](https://github.com/the-djmaze/snappymail/issues/745)
- No need to generate 1000's of ID's for MessageListByRequestIndexOrUids()
- Update Chinese translation by @mayswind

### Fixed
- PluginProperty DefaultValue contained array while it should not
  [#741](https://github.com/the-djmaze/snappymail/issues/741)

### Removed
- IMAP SELECT/EXAMINE unset `UNSEEN` because IMAP4rev2 deprecated


## 2.22.5 – 2022-12-02

### Added
- Support plugin minified .min.js and .min.css
- ZIP Download multiple emails
  [#717](https://github.com/the-djmaze/snappymail/issues/717)

### Changed
- Replaced some data-bind="click: function(){} with object functions to prevent eval()
- Improved plugins hash when there are changes

### Fixed
- Settings Themes style due to border-box change
- "Remember me" failed due to v2.22.4 Session token change
  [#719](https://github.com/the-djmaze/snappymail/issues/719)
  [#731](https://github.com/the-djmaze/snappymail/issues/731)

### Removed
- Vacation filter: Button to add recipients (+)
  [#728](https://github.com/the-djmaze/snappymail/issues/728)


## 2.22.4 – 2022-11-28

### Changed
- Contacts dialog layout using flex
- Session token is related to the user agent string
  [#713](https://github.com/the-djmaze/snappymail/issues/713)
- Better browser cache handling for avatars plugin
  [#714](https://github.com/the-djmaze/snappymail/issues/714)
- Force HTML editor when set as default when replying to message
  [#355](https://github.com/the-djmaze/snappymail/issues/355)

### Fixed
- Contact Error - object Object
  [#716](https://github.com/the-djmaze/snappymail/issues/716)
- Unable to move messages to different folder by drag and drop
  [#710](https://github.com/the-djmaze/snappymail/issues/710)
- v2.22.3 unknown error
  [#709https://github.com/the-djmaze/snappymail/issues/709)


## 2.22.3 – 2022-11-25

### Added
- application.ini config logs.path and cache.path to improve custom data structure.

### Changed
- Improved cPanel integration
  [#697](https://github.com/the-djmaze/snappymail/issues/697)
- Update to OpenPGP.js v5.5.0

### Fixed
- drag & drop folder expansion
  [#707](https://github.com/the-djmaze/snappymail/issues/707)
- Save selected messages as .eml in Nextcloud failed
  [#704](https://github.com/the-djmaze/snappymail/issues/704)


## 2.22.2 – 2022-11-24

### Added
- Support cPanel
  [#697](https://github.com/the-djmaze/snappymail/issues/697)


## 2.22.1 – 2022-11-23

### Added
- AddressBookInterface::GetContactByEmail() to support sender image/avatar extension
  [#115](https://github.com/the-djmaze/snappymail/issues/115)

### Changed
- All the attachment zone is not clickable, even if the cursor is a hand
  [#691](https://github.com/the-djmaze/snappymail/issues/691)
- Different approach for "update button duplicated in admin panel"
  [#677](https://github.com/the-djmaze/snappymail/issues/677)
- Better drag & drop solution for leftPanel

### Fixed
- The page does not change after batch deletion
  [#684](https://github.com/the-djmaze/snappymail/issues/684)
- Prevent domain uppercase issues found in
  [#689](https://github.com/the-djmaze/snappymail/issues/689)
- Login invalid response: VXNlcm5hbWU6CG
  [#693](https://github.com/the-djmaze/snappymail/issues/693)


## 2.21.4 – 2022-11-22

### Added
- Added domain matcher test for
  [#689](https://github.com/the-djmaze/snappymail/issues/689)
- Download all Attachments of selected Emails
  [#361](https://github.com/the-djmaze/snappymail/issues/361)

### Changed
- Log current shortcuts scope for
  [#690](https://github.com/the-djmaze/snappymail/issues/690)
- CSS everything to be box-sizing: border-box;
- Make messageview a bit larger so that it is the same height as the messagelist
- Cleanup and rearrange some fontastic glyphs
- Also show From email address by default
  [#683](https://github.com/the-djmaze/snappymail/issues/683)

### Fixed
- Contact.display() returns [object Object]
- When left panel disabled and drag messages, show it
- Issue with admin domain connection type settings selectbox
  [#689](https://github.com/the-djmaze/snappymail/issues/689)
- Mobile View on cellphones: automatic scrolling not working near the visual keyboard
  [#686](https://github.com/the-djmaze/snappymail/issues/686)
- Unable to separate runtime from installation
  [#685](https://github.com/the-djmaze/snappymail/issues/685)

### Removed
- Removed inline parameter of checkbox and select components


## 2.21.3 – 2022-11-16

### Added
- Click on PGP KEY attachment opens "Import key" dialog

### Changed
- Increase visible reading area for small screens
  [#672](https://github.com/the-djmaze/snappymail/issues/672)
- Improved message spam score detailed view
- Improved DAV connection logging

### Fixed
- Handling attachments MIME type / content-type
- Message responsive resizing width/height of elements
  [#678](https://github.com/the-djmaze/snappymail/issues/678)
- Focus on textarea when creating a new plain text email
  [#501](https://github.com/the-djmaze/snappymail/issues/501)
- CardDav remove photos of my contacts when synchronizing
  [#679](https://github.com/the-djmaze/snappymail/issues/679)

### Removed
- \MailSo\Mime\Enumerations\MimeType

### Nextcloud
- Use fontastic in Nextcloud Files selector dialog
- Firefox < 98 dialogs
  [#673](https://github.com/the-djmaze/snappymail/issues/673)

## 2.21.2 – 2022-11-15

### Added
- Allow browser Spellchecker
  [#574](https://github.com/the-djmaze/snappymail/issues/574)
- Decode MIME charset of .EML attachments
  [#662](https://github.com/the-djmaze/snappymail/issues/662)

### Changed
- Increase message visible text area
  [#672](https://github.com/the-djmaze/snappymail/issues/672)
- When copy/paste image use the raw data instead of clipboard HTML
  [#654](https://github.com/the-djmaze/snappymail/issues/654)
- When application.ini debug.enable is true, also debug js and css
- JavaScript rl.setWindowTitle() renamed to rl.setTitle()

### Removed
- Message toggle fullscreen button which was only in mobile view

### Nextcloud
- Workaround Nextcloud calendar crashes
  [#622](https://github.com/the-djmaze/snappymail/issues/622)
  [#661](https://github.com/the-djmaze/snappymail/issues/661)
- Added share public/internal file link
  [#569](https://github.com/the-djmaze/snappymail/issues/569)


## 2.21.1 – 2022-11-13

### Fixed
- Crypt crashes when Sodium not installed
  [#641](https://github.com/the-djmaze/snappymail/issues/641)
  [#657](https://github.com/the-djmaze/snappymail/issues/657)
  [#663](https://github.com/the-djmaze/snappymail/issues/663)
  [#664](https://github.com/the-djmaze/snappymail/issues/664)
  [#668](https://github.com/the-djmaze/snappymail/issues/668)
  [#669](https://github.com/the-djmaze/snappymail/issues/669)
- Personalised favicon not working - default Snappymail favicon showing
  [#665](https://github.com/the-djmaze/snappymail/issues/665)

### Nextcloud
- v23 ContentSecurityPolicy versions issue
  [#666](https://github.com/the-djmaze/snappymail/issues/666)


## 2.21.0 – 2022-11-11

### Added
- Put messagelist top bar buttons also in dropdown
- Allow setting additional Sec-Fetch rules, as discussed by
  [#585](https://github.com/the-djmaze/snappymail/issues/585)
- Light/Dark favicon.svg
  [#643](https://github.com/the-djmaze/snappymail/issues/643)
- Allow an account name/label
  [#571](https://github.com/the-djmaze/snappymail/issues/571)

### Changed
- Moved ServiceRemoteAutoLogin to plugin/extension
- Moved ServiceExternalSso to plugin/extension
- Moved ServiceExternalLogin to plugin/extension
- Renamed ManageSieveClient to SieveClient
- New Net/Imap/Smtp/Sieve Settings object system which allows
  setting SSL options per domain and verify_certificate by default
- Update plugins to use new Net/Imap/Smtp/Sieve Settings object
- Removed message double-click to full screen
  [#638](https://github.com/the-djmaze/snappymail/issues/638)

### Fixed
- ldap-identities-plugin
  [#647](https://github.com/the-djmaze/snappymail/pull/647) by @cm-schl
- OpenSSL v3 ciphers issue
  [#641](https://github.com/the-djmaze/snappymail/issues/641)

### Nextcloud
- Style PopupsNextcloudFiles view
- Link to internal files in composer


## 2.20.6 – 2022-11-08

### Fixed
- ?admin login failed
  [#642](https://github.com/the-djmaze/snappymail/issues/642)
- Resolve PHP 8.2 Creation of dynamic property is deprecated


## 2.20.5 – 2022-11-08

### Nextcloud
- Improved workaround for Nextcloud Content-Security-Policy bug
  Safari [#631](https://github.com/the-djmaze/snappymail/issues/631)
  Edge [#633](https://github.com/the-djmaze/snappymail/issues/633)
  Reported [#35013](https://github.com/nextcloud/server/issues/35013)


## 2.20.4 – 2022-11-07

### Fixed
- Nextcloud no-embed use iframe mode failed

### Nextcloud
- Workaround Nextcloud Content-Security-Policy bug
  Safari [#631](https://github.com/the-djmaze/snappymail/issues/631)
  Edge [#633](https://github.com/the-djmaze/snappymail/issues/633)
  Reported [#35013](https://github.com/nextcloud/server/issues/35013)


## 2.20.3 – 2022-11-07

### Added
- Throw decrypt errors
  [#632](https://github.com/the-djmaze/snappymail/issues/632)

### Changed
- Better multiple WYSIWYG registration system (not finished)
- Better handling of admin token cookie

### Fixed
- Cookie “name” has been rejected because it is already expired.
  [#636](https://github.com/the-djmaze/snappymail/issues/636)
- Content-Security-Policy 'strict-dynamic' was missing

### Nextcloud
- Better handling of Content-Security-Policy
  [#631](https://github.com/the-djmaze/snappymail/issues/631)
  [#633](https://github.com/the-djmaze/snappymail/issues/633)
- Nextcloud 23 Error Call to undefined method useStrictDynamic()
  [#634](https://github.com/the-djmaze/snappymail/issues/634)
- Use snappymail icon as favicon-mask.svg instead default nextcloud logo
  [#635](https://github.com/the-djmaze/snappymail/issues/635)


## 2.20.2 – 2022-11-05

### Added
- Add more search operators (i.e. copy lots of Gmail ones)
  [#625](https://github.com/the-djmaze/snappymail/issues/625)

### Changed
- Some CSS borders to var(--border-color)

### Fixed
- pgpDecrypt() using MailVelope the decrypt message was not green
- Shift + F in search bar resulted in forwarding message
  [#624](https://github.com/the-djmaze/snappymail/issues/624)

### Nextcloud
- auto login mechanism not working anymore
  [#627](https://github.com/the-djmaze/snappymail/issues/627)


## 2.20.1 – 2022-11-04

### Added
- Added CSS --dialog-border-clr and --dialog-border-radius
- Show lock (lock) glyph in messagelist for encrypted messages

### Fixed
- Decrypt failed when OpenPGP.js not loaded

### Nextcloud
- Now integrate with Nextcloud by default, but keep iframe option available
- Better theme integration with Nextcloud
- Use Nextcloud 18+ IEventDispatcher
- Solve Nextcloud 25 CSS issues
  [#620](https://github.com/the-djmaze/snappymail/issues/620)
- PutinICS does is not working for all calendar events
  [#622](https://github.com/the-djmaze/snappymail/issues/622)
- Update readme
  [#617](https://github.com/the-djmaze/snappymail/pull/617) by @cm-schl


## 2.20.0 – 2022-11-03

### Added
- Strip mailchimp tracking

### Changed
- Use some PHP typed properties
- Move bootstrap @less variables to CSS var()
- Improved theme styling

### Fixed
- CSS --dropdown-menu-background-color should be --dropdown-menu-bg-color

### Nextcloud
- Disable Nextcloud Impersonate check due to login/logout complications
  [#561](https://github.com/the-djmaze/snappymail/issues/561)
- Improved theme integration and be compatible with Breeze Dark


## 2.19.7 – 2022-11-02

### Added
- Make it clear that you are on the admin panel login screen
- Force PHP opcache_invalidate due to upgrade error reports "Missing version directory"

### Fixed
- Switching user (impersonate plugin) keeps old Email logged in
  [#561](https://github.com/the-djmaze/snappymail/issues/561)
- PGP Decryption / Encryption Failures
  [#600](https://github.com/the-djmaze/snappymail/issues/600)
- Undefined constant "OCA\SnappyMail\Util\RAINLOOP_APP_LIBRARIES_PATH
  [#601](https://github.com/the-djmaze/snappymail/issues/601)
- Cannot access admin panel
  [#602](https://github.com/the-djmaze/snappymail/issues/602)
- Wont show my emails
  [#604](https://github.com/the-djmaze/snappymail/issues/604)
- Return type of MailSo\Base\StreamFilters\LineEndings::filter
  [#610](https://github.com/the-djmaze/snappymail/issues/610)
- Create .pgp directory was missing

### Security
- Logger leaked some passwords

## 2.19.6 – 2022-10-31

### Added
- Put sign and encrypt options in composer dropdown menu and simplify te two existing buttons with a glyph
- Filter scripts UI let user understand which filter is active
  [#590](https://github.com/the-djmaze/snappymail/issues/590)

### Fixed
- Method 'GetRequest' not found in \MailSo\Base\Http
  [#585](https://github.com/the-djmaze/snappymail/issues/585)

### Changed
- Base Domain setup enhancements
- Cleanup MailSo MailClient using __call()
- Domain settings handling and store as JSON instead of ini
- Some JavaScript changes
- When try to login IMAP/SMTP/SIEVE but STARTTLS is required, force STARTTLS
- Embed admin panel into Nextcloud (with autologin, no need for separate login)
- Don't set default_domain in Nextcloud when already set

### Removed
- Nextcloud dark mode, it is incomplete

### Deprecated
- nothing
## 2.21.0 – 2022-11-11

### Added
- Put messagelist top bar buttons also in dropdown
- Allow setting additional Sec-Fetch rules, as discussed by
  [#585](https://github.com/the-djmaze/snappymail/issues/585)
- Light/Dark favicon.svg
  [#643](https://github.com/the-djmaze/snappymail/issues/643)
- Allow an account name/label
  [#571](https://github.com/the-djmaze/snappymail/issues/571)

### Changed
- Moved ServiceRemoteAutoLogin to plugin/extension
- Moved ServiceExternalSso to plugin/extension
- Moved ServiceExternalLogin to plugin/extension
- Renamed ManageSieveClient to SieveClient
- New Net/Imap/Smtp/Sieve Settings object system which allows
  setting SSL options per domain and verify_certificate by default
- Update plugins to use new Net/Imap/Smtp/Sieve Settings object
- Removed message double-click to full screen
  [#638](https://github.com/the-djmaze/snappymail/issues/638)

### Fixed
- ldap-identities-plugin
  [#647](https://github.com/the-djmaze/snappymail/pull/647) by @cm-schl
- OpenSSL v3 ciphers issue
  [#641](https://github.com/the-djmaze/snappymail/issues/641)

### Nextcloud
- Style PopupsNextcloudFiles view
- Link to internal files in composer


## 2.20.6 – 2022-11-08

### Fixed
- ?admin login failed
  [#642](https://github.com/the-djmaze/snappymail/issues/642)
- Resolve PHP 8.2 Creation of dynamic property is deprecated


## 2.20.5 – 2022-11-08

### Nextcloud
- Improved workaround for Nextcloud Content-Security-Policy bug
  Safari [#631](https://github.com/the-djmaze/snappymail/issues/631)
  Edge [#633](https://github.com/the-djmaze/snappymail/issues/633)
  Reported [#35013](https://github.com/nextcloud/server/issues/35013)


## 2.20.4 – 2022-11-07

### Fixed
- Nextcloud no-embed use iframe mode failed

### Nextcloud
- Workaround Nextcloud Content-Security-Policy bug
  Safari [#631](https://github.com/the-djmaze/snappymail/issues/631)
  Edge [#633](https://github.com/the-djmaze/snappymail/issues/633)
  Reported [#35013](https://github.com/nextcloud/server/issues/35013)


## 2.20.3 – 2022-11-07

### Added
- Throw decrypt errors
  [#632](https://github.com/the-djmaze/snappymail/issues/632)

### Changed
- Better multiple WYSIWYG registration system (not finished)
- Better handling of admin token cookie

### Fixed
- Cookie “name” has been rejected because it is already expired.
  [#636](https://github.com/the-djmaze/snappymail/issues/636)
- Content-Security-Policy 'strict-dynamic' was missing

### Nextcloud
- Better handling of Content-Security-Policy
  [#631](https://github.com/the-djmaze/snappymail/issues/631)
  [#633](https://github.com/the-djmaze/snappymail/issues/633)
- Nextcloud 23 Error Call to undefined method useStrictDynamic()
  [#634](https://github.com/the-djmaze/snappymail/issues/634)
- Use snappymail icon as favicon-mask.svg instead default nextcloud logo
  [#635](https://github.com/the-djmaze/snappymail/issues/635)


## 2.20.2 – 2022-11-05

### Added
- Add more search operators (i.e. copy lots of Gmail ones)
  [#625](https://github.com/the-djmaze/snappymail/issues/625)

### Changed
- Some CSS borders to var(--border-color)

### Fixed
- pgpDecrypt() using MailVelope the decrypt message was not green
- Shift + F in search bar resulted in forwarding message
  [#624](https://github.com/the-djmaze/snappymail/issues/624)

### Nextcloud
- auto login mechanism not working anymore
  [#627](https://github.com/the-djmaze/snappymail/issues/627)


## 2.20.1 – 2022-11-04

### Added
- Added CSS --dialog-border-clr and --dialog-border-radius
- Show lock (lock) glyph in messagelist for encrypted messages

### Fixed
- Decrypt failed when OpenPGP.js not loaded

### Nextcloud
- Now integrate with Nextcloud by default, but keep iframe option available
- Better theme integration with Nextcloud
- Use Nextcloud 18+ IEventDispatcher
- Solve Nextcloud 25 CSS issues
  [#620](https://github.com/the-djmaze/snappymail/issues/620)
- PutinICS does is not working for all calendar events
  [#622](https://github.com/the-djmaze/snappymail/issues/622)
- Update readme
  [#617](https://github.com/the-djmaze/snappymail/pull/617) by @cm-schl


## 2.20.0 – 2022-11-03

### Added
- Strip mailchimp tracking

### Changed
- Use some PHP typed properties
- Move bootstrap @less variables to CSS var()
- Improved theme styling

### Fixed
- CSS --dropdown-menu-background-color should be --dropdown-menu-bg-color

### Nextcloud
- Disable Nextcloud Impersonate check due to login/logout complications
  [#561](https://github.com/the-djmaze/snappymail/issues/561)
- Improved theme integration and be compatible with Breeze Dark


## 2.19.7 – 2022-11-02

### Added
- Make it clear that you are on the admin panel login screen
- Force PHP opcache_invalidate due to upgrade error reports "Missing version directory"

### Fixed
- Switching user (impersonate plugin) keeps old Email logged in
  [#561](https://github.com/the-djmaze/snappymail/issues/561)
- PGP Decryption / Encryption Failures
  [#600](https://github.com/the-djmaze/snappymail/issues/600)
- Undefined constant "OCA\SnappyMail\Util\RAINLOOP_APP_LIBRARIES_PATH
  [#601](https://github.com/the-djmaze/snappymail/issues/601)
- Cannot access admin panel
  [#602](https://github.com/the-djmaze/snappymail/issues/602)
- Wont show my emails
  [#604](https://github.com/the-djmaze/snappymail/issues/604)
- Return type of MailSo\Base\StreamFilters\LineEndings::filter
  [#610](https://github.com/the-djmaze/snappymail/issues/610)
- Create .pgp directory was missing

### Security
- Logger leaked some passwords

## 2.19.6 – 2022-10-31

### Added
- Put sign and encrypt options in composer dropdown menu and simplify te two existing buttons with a glyph
- Filter scripts UI let user understand which filter is active
  [#590](https://github.com/the-djmaze/snappymail/issues/590)

### Fixed
- Method 'GetRequest' not found in \MailSo\Base\Http
  [#585](https://github.com/the-djmaze/snappymail/issues/585)

### Changed
- Base Domain setup enhancements
- Cleanup MailSo MailClient using __call()
- Domain settings handling and store as JSON instead of ini
- Some JavaScript changes
- When try to login IMAP/SMTP/SIEVE but STARTTLS is required, force STARTTLS
- Embed admin panel into Nextcloud (with autologin, no need for separate login)
- Don't set default_domain in Nextcloud when already set

### Removed
- Nextcloud dark mode, it is incomplete

### Deprecated
- nothing
