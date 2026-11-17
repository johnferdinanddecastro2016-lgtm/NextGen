$ErrorActionPreference = 'Stop'
$runtime = Join-Path $PSScriptRoot 'storage/framework/lan'
$statePath = Join-Path $runtime 'processes.json'
if (-not (Test-Path -LiteralPath $statePath)) { Write-Output 'LAN services are not running.'; exit 0 }
$state = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json
$supervisor = Get-Process -Id $state.supervisor.id -ErrorAction SilentlyContinue
if ($supervisor -and $supervisor.StartTime.ToUniversalTime().Ticks.ToString() -eq $state.supervisor.started) {
    [IO.File]::WriteAllText((Join-Path $runtime 'stop.request'), 'stop')
    Write-Output 'Stopping LAN services. The current queue job can finish before shutdown.'
    exit 0
}
foreach ($record in $state.children) {
    $process = Get-Process -Id $record.id -ErrorAction SilentlyContinue
    if ($process -and $process.StartTime.ToUniversalTime().Ticks.ToString() -eq $record.started) { Stop-Process -Id $process.Id }
}
Remove-Item -LiteralPath $statePath -Force
Write-Output 'Stopped the remaining processes owned by this LAN instance.'
