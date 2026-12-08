#Requires -Version 5.1
<#
.SYNOPSIS
Checks and reloads the running Local nginx router on Windows.
.DESCRIPTION
Run after saving HTTP aliases in Local's generated route configuration.
Uses nginx.pid to find the running router executable, without CIM or a fixed
nginx version. Does not edit configuration, hosts entries or certificates.
.EXAMPLE
powershell -NoProfile -ExecutionPolicy Bypass -File .\utils\reload-local-router.ps1
.EXAMPLE
powershell -NoProfile -ExecutionPolicy Bypass -File .\utils\reload-local-router.ps1 -CheckOnly
#>
[CmdletBinding(SupportsShouldProcess = $true)]
param(
	[switch] $CheckOnly
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

try {
	if ([Environment]::OSVersion.Platform -ne [PlatformID]::Win32NT) {
		throw 'Questo script richiede Windows e Local.'
	}
	if ([string]::IsNullOrWhiteSpace($env:APPDATA)) {
		throw 'APPDATA non disponibile: esegui lo script con il tuo account Windows.'
	}

	$routerRoot = Join-Path $env:APPDATA 'Local\run\router\nginx'
	$routerConfig = Join-Path $routerRoot 'conf\nginx.conf'
	$routerPidFile = Join-Path $routerRoot 'logs\nginx.pid'
	foreach ($requiredFile in @($routerConfig, $routerPidFile)) {
		if (-not (Test-Path -LiteralPath $requiredFile -PathType Leaf)) {
			throw "File non trovato: $requiredFile. Avvia il sito in Local prima di continuare."
		}
	}

	$routerPidText = [System.IO.File]::ReadAllText($routerPidFile).Trim()
	$routerProcessId = 0
	if (-not [int]::TryParse($routerPidText, [ref] $routerProcessId) -or $routerProcessId -le 0) {
		throw 'Il PID del router non e valido. Verifica che il sito sia avviato in Local.'
	}
	$routerProcess = Get-Process -Id $routerProcessId -ErrorAction Stop
	if ($routerProcess.ProcessName -ne 'nginx') {
		throw 'Il PID non appartiene a nginx. Nessun comando eseguito: controlla Local.'
	}
	$nginxExecutable = $routerProcess.Path
	if ([string]::IsNullOrWhiteSpace($nginxExecutable) -or -not (Test-Path -LiteralPath $nginxExecutable -PathType Leaf)) {
		throw 'Impossibile individuare nginx. Apri PowerShell come amministratore e riprova.'
	}

	$routerPrefix = $routerRoot.Replace('\', '/') + '/'
	$configArgument = $routerConfig.Replace('\', '/')
	Write-Host "nginx: $nginxExecutable"
	Write-Host "Configurazione: $routerConfig"
	$siteRoute = Join-Path $routerRoot 'conf\route.lpmanager.local.conf'
	if (Test-Path -LiteralPath $siteRoute -PathType Leaf) {
		Write-Host 'Domini di lpmanager.local (controlla gli alias nel blocco HTTP):'
		Select-String -LiteralPath $siteRoute -Pattern '^\s*server_name\s+.*;' |
			ForEach-Object { Write-Host ('  ' + $_.Line.Trim()) }
	}

	if (-not $PSCmdlet.ShouldProcess($routerRoot, 'Verificare la configurazione nginx')) {
		return
	}
	& $nginxExecutable -p $routerPrefix -c $configArgument -t
	if ($LASTEXITCODE -ne 0) {
		throw "Verifica nginx fallita (codice $LASTEXITCODE): reload annullato. Se compare Access denied, usa PowerShell come amministratore."
	}

	if ($CheckOnly) {
		Write-Host 'Configurazione valida. Nessun reload richiesto (-CheckOnly).'
		return
	}
	if ($PSCmdlet.ShouldProcess($routerRoot, 'Ricaricare il router nginx di Local')) {
		& $nginxExecutable -p $routerPrefix -c $configArgument -s reload
		if ($LASTEXITCODE -ne 0) {
			throw "Reload nginx fallito (codice $LASTEXITCODE). Se compare Access denied, usa PowerShell come amministratore."
		}
		Write-Host 'Richiesta di reload inviata. Prova gli alias con http:// nel browser.'
		Write-Host 'Local puo rigenerare questi file al riavvio: verifica gli alias dopo ogni riavvio.'
	}
} catch {
	Write-Error -Message $_.Exception.Message -ErrorAction Continue
	exit 1
}
