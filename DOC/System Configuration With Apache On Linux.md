# System Configuration With Apache On Linux

Related guides: [Local on Windows](System%20Configuration%20On%20Local.md) · [XAMPP on Windows](System%20Configuration%20With%20Xampp.md).

## 1. Scope and prerequisites

Debian/Ubuntu with Apache 2.4, PHP, MySQL/MariaDB, an existing WordPress installation at `/var/www/mysite`, and KK Landing Pages Manager active. Adapt service/config paths on other distributions. You need server administration rights and DNS control for every hostname.

All hostnames must reach this same DocumentRoot and database. Back up configuration, use disposable test content, and prepare aliases before exposing them to visitors. Do not change the primary identity of an existing production site merely to follow these examples.

## 2. Test URLs

| Type | Mapping Value | URL to visit |
| --- | --- | --- |
| `subpath` | `/promo-lpmanager` | `https://www.mysite.org/promo-lpmanager/` |
| `subdomain` | `lpmanager.mysite.org` | `https://lpmanager.mysite.org/` |
| `external` | `www.lpmanager.net` | `https://www.lpmanager.net/` |

The table assumes trailing-slash permalinks. Use **Copy link** in the mapping list for the current permalink convention. Host values contain no scheme, port or path; a subpath value starts with `/`.

## 3. Configure the environment

### Apache VirtualHost

Keep the primary site's working VirtualHosts. Add `/etc/apache2/sites-available/kklpm-aliases.conf`, reusing the primary site's actual root and PHP handler configuration:

```apache
<VirtualHost *:80>
    ServerName lpmanager.mysite.org
    ServerAlias www.lpmanager.net
    DocumentRoot /var/www/mysite
    <Directory /var/www/mysite>
        Options FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

If the primary site uses PHP-FPM, also apply its handler/socket settings to these aliases. Do not introduce a blanket redirect from every alias to the primary hostname.

Enable rewriting/the new site, validate, and reload only after a successful test:

```bash
sudo a2enmod rewrite
sudo a2ensite kklpm-aliases.conf
sudo apache2ctl configtest && sudo systemctl reload apache2
```

Before changing public DNS, inspect the vhost selection with `sudo apache2ctl -S`; use `curl --resolve www.lpmanager.net:80:SERVER_IP http://www.lpmanager.net/` to reach this server with the intended Host header (replace SERVER_IP). A WordPress redirect before a mapping exists is distinct from reaching the wrong server.

### DNS and HTTPS

1. Point `lpmanager.mysite.org` and `www.lpmanager.net` to this server using suitable A/AAAA or CNAME records. No extra DNS record is needed for a subpath. Publish AAAA only if IPv6 actually serves this site.
2. Ensure inbound 80 is reachable for Let's Encrypt **HTTP-01**, and 443 for HTTPS traffic. Use the existing firewall/cloud rules; do not replace them wholesale.
3. Obtain a certificate covering every served HTTPS name. One SAN certificate can cover several names; wildcard coverage is limited to its domain scope. With Certbot's Apache plugin already installed, for example:

   ```bash
   sudo certbot --apache -d lpmanager.mysite.org -d www.lpmanager.net
   sudo apache2ctl configtest && sudo systemctl reload apache2
   sudo certbot renew --dry-run
   ```

4. Confirm the generated `:443` blocks use the same root/PHP handling and redirect HTTP only to the **same hostname** over HTTPS. Keep the primary site's own valid certificate and verify automatic renewal is actually scheduled.

HTTP-01 requires public DNS and HTTP reachability during issuance; coordinate that interval with maintenance/staging, or use DNS-01 where appropriate. A hosts-file override on your workstation does not satisfy public validation.

If also testing `www.astronomy.net` or `www.landingpagemanager.net`, use only domains you control: add their DNS records, aliases and certificate coverage before creating their plugin mappings.

## 4. Configure WordPress and the plugin

1. Keep WordPress **Address** and **Site Address** on the primary URL, `https://www.mysite.org`, for this root-installed setup. Do not change them to each alias. Save **Settings → Permalinks** after changing the primary URL or rewrite configuration.
2. Create a disposable published Page, enable **Landing Page**, and set its HTML to `<p>Domain Router test</p>`.
3. In **Settings → Landing Domain Router**, create the three mappings from section 2. Select that Page and enable **Active**. Choose an unused subpath; existing native content has priority.
4. Optionally add separate `external` mappings for `www.astronomy.net` and `www.landingpagemanager.net`, using the full hostname only. They must already reach this same WordPress installation.

## 5. Verify the three URL types

1. Confirm the primary site and `/wp-admin/` still work. Open each table URL anonymously: expect HTTP 200, the test marker, and the requested host/path retained. A same-host trailing-slash adjustment or an intentional HTTP→HTTPS upgrade is acceptable; a redirect to the primary hostname is not the expected mapped result.
2. Inspect the first response without following redirects:

   ```bash
   curl -sS -D - -o /dev/null https://www.lpmanager.net/
   ```

3. Mark one active mapping **Canonical**. Across the mapped URLs, check that the HTML has one canonical tag for the page and that it points to the selected mapping. With no canonical mapping, expect the native Page permalink. Repeat with the theme/asset toggles used by the site.
4. Edit a mapping to select a second test Page and check the response changes. Disable or delete it: normal WordPress handling resumes (native content, homepage or 404 depending on the URL). Trash the target of an active mapping: expect 404. Use disposable content only.
5. Check a subpath colliding with a different native Page/post: native content must win. Confirm an unrelated URL still behaves normally. For language scenarios, use [Multilingual behavior](GestioneMultilingua.md).

## 6. Troubleshooting and rollback

| Symptom | Check |
| --- | --- |
| Timeout / wrong IP | A/AAAA records, IPv6 reachability and host/cloud firewalls. |
| Apache default page / wrong site | `apache2ctl -S`, enabled site and ServerName/ServerAlias matching. |
| PHP source downloaded or PHP errors | Stop exposing the alias until the primary site's PHP handler is applied correctly. |
| Root works but subpath returns 404 | Same DocumentRoot/depth, mod_rewrite, AllowOverride and correct WordPress permalink rules. |
| Certificate warning / issuance failure | Name coverage, DNS and HTTP-01 port 80; inspect Certbot output and renewal setup. |
| Redirect to primary hostname | Web-server rules, redirect/SEO plugins or a missing/inactive mapping; inspect Location without following it. |

To undo, remove only the added alias configuration, restore any configuration Certbot changed from your backup, validate and reload Apache. Revert only DNS changes made for this test and review the certificate/renewal configuration; do not disable the primary site or remove shared certificates blindly.

Validation scope: examples were reviewed against the plugin and upstream documentation. No Linux server, DNS zone, certificate or production data was modified or tested by this documentation change.

## 7. References

- [Apache VirtualHost examples](https://httpd.apache.org/docs/2.4/vhosts/examples.html).
- [Let's Encrypt challenges](https://letsencrypt.org/docs/challenge-types/).
- [Certbot instructions](https://certbot.eff.org/instructions).
