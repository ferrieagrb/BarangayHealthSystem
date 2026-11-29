param(
    [string]$Repository = 'ferrieagrb/BarangayHealthSystem',
    [string]$KeyPath = "$env:USERPROFILE\.ssh\barangay_health_deploy",
    [string]$GitHubCli = 'gh',
    [switch]$Enable
)

$ErrorActionPreference = 'Stop'
if (-not (Get-Command $GitHubCli -ErrorAction SilentlyContinue)) {
    throw 'Install GitHub CLI first: winget install --id GitHub.cli --exact. Reopen PowerShell, then run gh auth login.'
}
& $GitHubCli auth status
if ($LASTEXITCODE -ne 0) { throw 'Run gh auth login first, using an account with repository admin access.' }
if (-not (Test-Path -LiteralPath $KeyPath -PathType Leaf)) { throw "SSH key not found: $KeyPath" }

$knownHostsPath = Join-Path $env:USERPROFILE '.ssh\known_hosts'
$knownHost = @(ssh-keygen -F '[141.136.41.169]:65002' -f $knownHostsPath | Where-Object { $_ -and -not $_.StartsWith('#') }) -join "`n"
if ($LASTEXITCODE -ne 0 -or -not $knownHost) { throw 'The verified hosting SSH host key is missing from known_hosts.' }

# Keep deployment disabled until ALL secrets are saved. No private key is logged.
& $GitHubCli variable set AUTO_DEPLOY_ENABLED --repo $Repository --body false
if ($LASTEXITCODE -ne 0) { throw 'Could not disable the deployment gate.' }
$values = @{
    SSH_HOST = '141.136.41.169'
    SSH_PORT = '65002'
    SSH_USER = 'u595702707'
    SSH_KNOWN_HOSTS = $knownHost
    SSH_PRIVATE_KEY = [IO.File]::ReadAllText((Resolve-Path -LiteralPath $KeyPath).Path)
}
try {
    foreach ($name in $values.Keys) {
        $values[$name] | & $GitHubCli secret set $name --repo $Repository
        if ($LASTEXITCODE -ne 0) { throw "Could not configure $name. Deployment remains disabled." }
        Write-Host "Configured $name"
    }
} finally { $values.Clear() }

if ($Enable) {
    & $GitHubCli variable set AUTO_DEPLOY_ENABLED --repo $Repository --body true
    if ($LASTEXITCODE -ne 0) { throw 'Could not enable deployment.' }
    Write-Host 'Auto-deployment is enabled for future pushes/merges to main. This script does not trigger a deployment.'
} else {
    Write-Host 'Secrets are configured. Deployment is DISABLED. Run again with -Enable when ready.'
}
