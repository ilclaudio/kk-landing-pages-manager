# Local development utilities

## Reload Local's nginx router (Windows)

After saving aliases in `%APPDATA%\Local\run\router\nginx\conf\route.lpmanager.local.conf`, open PowerShell **as administrator**, with the same Windows account that runs Local, and run from the plugin directory:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\utils\reload-local-router.ps1
```

The execution policy override applies only to this PowerShell process. The script finds the router executable from its PID, prints the `server_name` lines of `lpmanager.local` if its route file exists, checks the router configuration with `nginx -t`, and sends `nginx -s reload` only if the check succeeds. Review any nginx warnings before relying on the result; a successful command does not prove that an alias serves the intended page.

To check the configuration without reloading:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\utils\reload-local-router.ps1 -CheckOnly
```

`-WhatIf` discovers the router and prints the configured names without invoking nginx. Missing files, an invalid PID, a stopped router, inaccessible files or a failed nginx command stop the script; failures return exit code 1.

The script does not add aliases, edit `hosts`, configure HTTPS or restart Local. Start the site first, edit and save the **HTTP** route, then reload without restarting the site. Local may regenerate its configuration at a later restart, removing manually added aliases. Use `http://` for aliases without HTTPS certificates.

The reload applies to Local's shared router. If it succeeds but an alias still shows “Site Not Found”, reopen the route file on disk and verify that the alias was saved; reloading cannot restore a missing name. With an access error, use an administrator PowerShell window under the same Windows account.

Verified on 2026-12-08 with Windows PowerShell: syntax parsing, `-CheckOnly` against the running Local router, `-WhatIf` without invoking nginx, and exit 1 when the router files are absent. The utility's reload branch was not run during these checks; the same nginx reload arguments had already succeeded directly on the running router.

See [the Local configuration guide](../DOC/System%20Configuration%20On%20Local.md) for hosts entries, alias configuration and troubleshooting. These utilities are excluded from the plugin release ZIP.
