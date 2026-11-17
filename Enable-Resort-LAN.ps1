#Requires -RunAsAdministrator
$ErrorActionPreference = 'Stop'
$runtime = Join-Path $PSScriptRoot 'storage/framework/lan'
$connection = Get-Content -LiteralPath (Join-Path $runtime 'connection.json') -Raw | ConvertFrom-Json
$rule = 'NextGenResortLAN-8443'
try {
    $expectedNginx = [IO.Path]::GetFullPath((Join-Path $env:ProgramFiles 'Herd/resources/app.asar.unpacked/resources/bin/nginx/nginx.exe'))
    if ($connection.nginx -ne $expectedNginx -or -not (Get-NetIPAddress -AddressFamily IPv4 -IPAddress $connection.address -ErrorAction SilentlyContinue)) { throw 'The configured LAN listener does not match this computer.' }
    Get-NetFirewallRule -Name $rule -ErrorAction SilentlyContinue | Remove-NetFirewallRule
    New-NetFirewallRule -Name $rule -DisplayName 'NextGen Resort LAN HTTPS' -Direction Inbound -Action Allow -Protocol TCP -LocalPort 8443 -RemoteAddress LocalSubnet -Program $expectedNginx -Profile Any | Out-Null
    'Firewall rule enabled for the resort LAN subnet only.' | Set-Content -LiteralPath (Join-Path $runtime 'firewall-status.txt')
} catch {
    $_.Exception.Message | Set-Content -LiteralPath (Join-Path $runtime 'firewall-status.txt')
    throw
}
