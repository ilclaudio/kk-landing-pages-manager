# System Configuration On Local

Related guides: [XAMPP on Windows](System%20Configuration%20With%20Xampp.md) · [Apache on Linux](System%20Configuration%20With%20Apache%20On%20Linux.md).

## 1. Scope and prerequisites

Windows 11, Local, one existing WordPress site (`lpmanager.local` here), and KK Landing Pages Manager active. All aliases reach that same installation; no extra WordPress sites or multisite conversion are needed.

This guide uses **HTTP** and Local's **Site Domains** router mode, with an HTTP primary WordPress URL. If an existing site enforces HTTPS, use a disposable HTTP test copy or configure valid TLS for the aliases instead of downgrading that site. A subpath needs no new hostname. Extra hostnames need both a hosts entry and router support: hosts alone is insufficient. Back up configuration and avoid another server such as XAMPP listening on port 80.

**The alias method below is temporary and version-dependent.** Local regenerates router files when sites start or its configuration changes. Reapply and verify after regeneration; for repeatable persistent environments use a separately managed proxy or XAMPP. Do not change the global router mode just to run these tests.

## 2. Test URLs

| Type | Mapping Value | URL to visit |
| --- | --- | --- |
| `subpath` | `/promo-lpmanager` | `http://lpmanager.local/promo-lpmanager/` |
| `subdomain` | `promo.lpmanager.local` | `http://promo.lpmanager.local/` |
| `external` | `www.lpmanager.net` | `http://www.lpmanager.net/` |

The table assumes trailing-slash permalinks. Use **Copy link** in the mapping list for the current permalink convention. Host values contain no scheme, port or path; a subpath value starts with `/`.

## 3. Configure the environment

### Hosts

Keep Local's existing primary-site entries. With an administrator editor, add these outside Local's managed block in `C:\Windows\System32\drivers\etc\hosts`:

```text
127.0.0.1 promo.lpmanager.local
127.0.0.1 promo.lpmanager.test
127.0.0.1 www.lpmanager.net
127.0.0.1 www.astronomy.net
127.0.0.1 www.landingpagesmanager.net
```

Use literal dots, without backslashes. These entries override the public sites on this PC while present. IPv4 is enough for these examples; add `::1` only if the corresponding listener is available.

### Register HTTP aliases

Start the site first. In PowerShell, locate and back up its generated router file:

```powershell
$router = Join-Path $env:APPDATA 'Local\run\router\nginx'
$route = Join-Path $router 'conf\route.lpmanager.local.conf'
$backup = $route + '.' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.bak'
Copy-Item -LiteralPath $route -Destination $backup
$backup
```

If that file/layout is absent, stop and inspect your Local version; do not invent a replacement route. Ensure no other Local site already owns the aliases. In the **HTTP** server block (the one including `server-block.conf`), extend only `server_name`:

```nginx
server_name lpmanager.local *.lpmanager.local
    promo.lpmanager.test www.lpmanager.net
    www.astronomy.net www.landingpagesmanager.net;
```

`promo.lpmanager.local` is covered by the existing wildcard. Keep `proxy_pass` and the assigned internal port unchanged. The stock `location-block.conf` forwards `Host $http_host`; retain that behavior because the plugin reads the original host. Do not add these names to the SSL block without matching certificates.

### Validate and reload the running router

From the plugin directory, open PowerShell **as administrator**, using the same Windows account that runs Local. The [reload utility](../utils/README.md) finds the **router** executable from its PID, without CIM or a fixed nginx version. First check the saved configuration:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\utils\reload-local-router.ps1 -CheckOnly
```

Read the test output and resolve any conflicting-name warnings before reloading. Then run:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\utils\reload-local-router.ps1
```

#### Manual alternative (without the utility)

With the site running, paste this standalone block into PowerShell **as administrator**, under the same Windows account that runs Local. It works from any directory and finds nginx from the router PID, so no executable version needs to be entered:

```powershell
& {
    $ErrorActionPreference = 'Stop'
    $routerRoot = Join-Path $env:APPDATA 'Local\run\router\nginx'
    $routerProcessId = [int]([IO.File]::ReadAllText("$routerRoot\logs\nginx.pid").Trim())
    if ($routerProcessId -le 0) { throw 'Invalid router PID. Check that Local is running.' }
    $routerProcess = Get-Process -Id $routerProcessId -ErrorAction Stop
    if ($routerProcess.ProcessName -ne 'nginx' -or -not $routerProcess.Path) {
        throw 'Cannot find the Local router executable. Check Local and your permissions.'
    }
    $nginxExe = $routerProcess.Path
    $routerPrefix = $routerRoot.Replace('\', '/') + '/'
    $routerConfig = $routerPrefix + 'conf/nginx.conf'

    & $nginxExe -p $routerPrefix -c $routerConfig -t
    if ($LASTEXITCODE -ne 0) { throw 'Configuration check failed. Reload cancelled.' }
    & $nginxExe -p $routerPrefix -c $routerConfig -s reload
    if ($LASTEXITCODE -ne 0) { throw 'Router reload failed.' }
    Write-Host 'Reload requested. Test your aliases with http://.'
}
```

Resolve any conflicting-name warnings before reloading. To check only, run the block without its final `-s reload` command, following error check and success message. Like the utility, this block does not edit aliases, `hosts` or certificates.

Do not start a second nginx process. Restarting the site instead of reloading the router may erase the aliases.

The utility reloads the shared Local router, not just this site. It does not add missing aliases or change `hosts`. Check that the alias is actually saved on the HTTP `server_name` directive before reloading. `-CheckOnly` validates syntax, not the domain mapping; `-WhatIf` only inspects the router. A nonzero exit code indicates failure. On an access error, use an administrator PowerShell window under the same Windows account; do not switch to a different account whose Local configuration may differ.

Optional HTTPS is outside this HTTP test procedure: it requires a trusted local certificate covering every alias and corresponding SSL router configuration. Local's primary-site certificate does not automatically cover unrelated domains. For the documented public HTTPS setup, see [Apache on Linux — DNS and HTTPS](System%20Configuration%20With%20Apache%20On%20Linux.md#dns-and-https).

## 4. Configure WordPress and the plugin

1. Keep WordPress **Address** and **Site Address** on the primary URL, `http://lpmanager.local`, for this root-installed setup. Do not change them to each alias. Save **Settings → Permalinks** after changing the primary URL or rewrite configuration.
2. Create a disposable published Page, enable **Landing Page**, and set its HTML to `<p>Domain Router test</p>`.
3. In **Landing Pages → Landing Domain Router**, create the three mappings from section 2. Select that Page and enable **Active**. Choose an unused subpath; existing native content has priority.
4. Optionally add separate `external` mappings for `www.astronomy.net` and `www.landingpagesmanager.net`, using the full hostname only. They must already reach this same WordPress installation.

## 5. Verify the three URL types

1. Confirm the primary site and `/wp-admin/` still work. Open each table URL anonymously: expect HTTP 200, the test marker, and the requested host/path retained. A same-host trailing-slash adjustment or an intentional HTTP→HTTPS upgrade is acceptable; a redirect to the primary hostname is not the expected mapped result.
2. Inspect the first response without following redirects:

   ```powershell
   curl.exe -sS -D - -o NUL http://www.lpmanager.net/
   ```

3. Mark one active mapping **Canonical**. Across the mapped URLs, check that the HTML has one canonical tag for the page and that it points to the selected mapping. With no canonical mapping, expect the native Page permalink. Repeat with the theme/asset toggles used by the site.
4. Edit a mapping to select a second test Page and check the response changes. Disable or delete it: normal WordPress handling resumes (native content, homepage or 404 depending on the URL). Trash the target of an active mapping: expect 404. Use disposable content only.
5. Check a subpath colliding with a different native Page/post: native content must win. Confirm an unrelated URL still behaves normally. For language scenarios, use [Multilingual behavior](Multilingual.md).

The historical `promo.lpmanager.test` alias can also be mapped to the test Page: add a full-host mapping for it and visit `http://promo.lpmanager.test/`. It is not a child of `lpmanager.local`; the current `subdomain` and `external` mapping types both match full hostnames exactly.

## 6. Troubleshooting and rollback

| Symptom | Check |
| --- | --- |
| Local “Site Not Found” | Extra hostname missing from the active HTTP route, aliases regenerated, or wrong router mode. |
| Reload succeeds but the alias still returns “Site Not Found” | Reopen the file on disk: the alias may not have been saved or Local may have regenerated it. Save the alias again, check and reload without restarting the site. |
| Site unavailable | Primary site stopped, another server owns port 80, or router reload failed. |
| Redirect to the primary domain | Mapping inactive/wrong target, a redirect plugin, or a proxy that replaced the Host header. |
| Browser forces HTTPS / certificate warning | HSTS or HTTPS-first behavior; use a `.test` alias for HTTP or configure valid local TLS. Hosts entries do not fix certificates. |
| Route works, mapping does not | Check Type, bare Value, target Page and Active; avoid native-path collisions. |

Restore the saved route, then repeat validation/reload; remove only the hosts entries you added. Keep other sites and Local-managed hosts entries intact. Check `%APPDATA%\Local\run\router\nginx\logs\error.log` for router errors.

Validation on 2026-12-08: after the operator saved the HTTP aliases, the live router passed `nginx -t` and was reloaded with `nginx -s reload` (exit 0). HTTP requests to `www.astronomy.net`, `www.landingpagesmanager.net` and `lpmanager.local` returned 200 without redirects. The new utility was separately checked with Windows PowerShell using `-CheckOnly` and `-WhatIf`; a missing-router check returned exit 1. Its reload branch uses the same nginx arguments but was not executed as part of the utility checks. These are local HTTP checks, not browser, public DNS or TLS validation.

## 7. References

- [Local router modes](https://localwp.com/help-docs/advanced/router-mode/).
- [Local support: multiple domains and generated router configuration](https://community.localwp.com/t/configure-local-so-two-urls-go-to-same-site-and-keep-url/39537).
- [nginx command-line parameters](https://nginx.org/en/docs/switches.html) and [nginx on Windows](https://nginx.org/en/docs/windows.html).
