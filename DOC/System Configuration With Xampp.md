# System Configuration With XAMPP

Related guides: [Local on Windows](System%20Configuration%20On%20Local.md) · [Apache on Linux](System%20Configuration%20With%20Apache%20On%20Linux.md).

## 1. Scope and prerequisites

Windows 11, XAMPP Apache/PHP/MySQL, one WordPress installation at `C:\xampp\htdocs\lpmanager`, and KK Landing Pages Manager active. Adapt paths if necessary. All hostnames use the same DocumentRoot and database.

Use a test installation and back up Apache/WordPress configuration before changes. This guide uses **HTTP on port 80**; stop conflicting listeners such as Local's router before starting XAMPP Apache. Changing the primary URL of a disposable copy is separate from changing the live Local site.

## 2. Test URLs

| Type | Mapping Value | URL to visit |
| --- | --- | --- |
| `subpath` | `/promo-lpmanager` | `http://lpmanager.test/promo-lpmanager/` |
| `subdomain` | `promo.lpmanager.test` | `http://promo.lpmanager.test/` |
| `external` | `www.lpmanager.net` | `http://www.lpmanager.net/` |

The table assumes trailing-slash permalinks. Use **Copy link** in the mapping list for the current permalink convention. Host values contain no scheme, port or path; a subpath value starts with `/`.

## 3. Configure the environment

### Hosts

With an administrator editor, add these to `C:\Windows\System32\drivers\etc\hosts`:

```text
127.0.0.1 lpmanager.test
127.0.0.1 promo.lpmanager.test
127.0.0.1 www.lpmanager.net
127.0.0.1 www.astronomy.net
127.0.0.1 www.landingpagemanager.net
```

Use literal dots. These entries override public sites only on this PC; remove them when finished. Add IPv6 entries only if Apache listens on IPv6.

### Apache VirtualHost

In `C:\xampp\apache\conf\httpd.conf`, ensure `mod_rewrite` and `Include conf/extra/httpd-vhosts.conf` are enabled. In `conf\extra\httpd-vhosts.conf`, keep existing sites and their first/default VirtualHost. If there is no default, add this **before** the test site's block so `localhost` keeps its normal root:

```apache
<VirtualHost *:80>
    ServerName localhost
    DocumentRoot "C:/xampp/htdocs"
    <Directory "C:/xampp/htdocs">
        AllowOverride All
        Require local
    </Directory>
</VirtualHost>
```

Add one test VirtualHost with aliases (separate blocks are unnecessary when all use identical settings):

```apache
<VirtualHost *:80>
    ServerName lpmanager.test
    ServerAlias promo.lpmanager.test www.lpmanager.net www.astronomy.net www.landingpagemanager.net
    DocumentRoot "C:/xampp/htdocs/lpmanager"
    <Directory "C:/xampp/htdocs/lpmanager">
        Options FollowSymLinks
        AllowOverride All
        Require local
    </Directory>
</VirtualHost>
```

Validate in PowerShell, then restart **only XAMPP Apache** using its Control Panel:

```powershell
& 'C:\xampp\apache\bin\httpd.exe' -t
if ($LASTEXITCODE -ne 0) { throw 'Fix the Apache configuration before restarting.' }
```

Keep the root-installed URL `http://lpmanager.test`; do not alternate with `http://localhost/lpmanager`. After setting the primary WordPress addresses, save Permalinks and check that generated rewrite rules correspond to `/`, not the previous `/lpmanager/` base.

Optional HTTPS is outside this HTTP test procedure: configure a `:443` VirtualHost with these same names and root, plus a trusted local certificate covering every hostname. For the documented public HTTPS setup, see [Apache on Linux — DNS and HTTPS](System%20Configuration%20With%20Apache%20On%20Linux.md#dns-and-https).

## 4. Configure WordPress and the plugin

1. Keep WordPress **Address** and **Site Address** on the primary URL, `http://lpmanager.test`, for this root-installed setup. Do not change them to each alias. Save **Settings → Permalinks** after changing the primary URL or rewrite configuration.
2. Create a disposable published Page, enable **Landing Page**, and set its HTML to `<p>Domain Router test</p>`.
3. In **Settings → Landing Domain Router**, create the three mappings from section 2. Select that Page and enable **Active**. Choose an unused subpath; existing native content has priority.
4. Optionally add separate `external` mappings for `www.astronomy.net` and `www.landingpagemanager.net`, using the full hostname only. They must already reach this same WordPress installation.

## 5. Verify the three URL types

1. Confirm the primary site and `/wp-admin/` still work. Open each table URL anonymously: expect HTTP 200, the test marker, and the requested host/path retained. A same-host trailing-slash adjustment or an intentional HTTP→HTTPS upgrade is acceptable; a redirect to the primary hostname is not the expected mapped result.
2. Inspect the first response without following redirects:

   ```powershell
   curl.exe -sS -D - -o NUL http://www.lpmanager.net/
   ```

3. Mark one active mapping **Canonical**. Across the mapped URLs, check that the HTML has one canonical tag for the page and that it points to the selected mapping. With no canonical mapping, expect the native Page permalink. Repeat with the theme/asset toggles used by the site.
4. Edit a mapping to select a second test Page and check the response changes. Disable or delete it: normal WordPress handling resumes (native content, homepage or 404 depending on the URL). Trash the target of an active mapping: expect 404. Use disposable content only.
5. Check a subpath colliding with a different native Page/post: native content must win. Confirm an unrelated URL still behaves normally. For language scenarios, use [Multilingual behavior](GestioneMultilingua.md).

## 6. Troubleshooting and rollback

| Symptom | Check |
| --- | --- |
| Apache cannot start | Configuration test and port 80 conflicts; inspect XAMPP's Apache error log. |
| Wrong site or localhost broken | Keep the intended first/default VirtualHost; inspect `httpd.exe -S` and ServerName/ServerAlias matching. |
| Root works but subpath returns 404 | Correct DocumentRoot, mod_rewrite, AllowOverride, primary addresses and regenerated `.htaccess`. |
| Hostname unreachable | Hosts entry, actual listener and Apache running; hosts alone does not configure a VirtualHost. |
| HTTPS/certificate failure | HTTP examples do not configure TLS; HSTS may require a proper certificate or different test alias. |
| WordPress loads but wrong content | Check the plugin mapping and native-path collisions, then the response's Location header. |

To undo, restore the previous VirtualHost configuration, validate and restart Apache, then remove only your added hosts entries. If reverting the test site's primary WordPress URL, restore both addresses and resave Permalinks; leave other sites untouched.

Validation scope: both VirtualHost snippets passed Apache's configuration test in an isolated fixture. Expected routing was checked against the plugin. No active XAMPP configuration, database, hosts file or running server was changed; browser tests of these mappings were not performed for this refactor.

## 7. References

- [Apache name-based virtual hosts](https://httpd.apache.org/docs/2.4/vhosts/name-based.html) and [VirtualHost examples](https://httpd.apache.org/docs/2.4/vhosts/examples.html).
- [WordPress permalink configuration](https://wordpress.org/documentation/article/customize-permalinks/).
