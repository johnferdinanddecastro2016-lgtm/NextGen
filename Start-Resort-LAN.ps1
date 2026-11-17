[CmdletBinding()]
param([switch]$Supervise)
$ErrorActionPreference = 'Stop'
$project = $PSScriptRoot
$runtime = Join-Path $project 'storage/framework/lan'
$statePath = Join-Path $runtime 'processes.json'
$stopPath = Join-Path $runtime 'stop.request'
$shell = Join-Path $PSHOME 'powershell.exe'
New-Item -ItemType Directory -Path $runtime -Force | Out-Null

function Test-OwnedProcess($record) {
    if (-not $record) { return $false }
    $process = Get-Process -Id $record.id -ErrorAction SilentlyContinue
    return ($process -and $process.StartTime.ToUniversalTime().Ticks.ToString() -eq $record.started)
}

if (-not $Supervise) {
    if (Test-Path -LiteralPath $statePath) {
        $running = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json
        if (Test-OwnedProcess $running.supervisor) { Write-Output ('Already running: ' + $running.url); exit 0 }
        foreach ($record in $running.children) {
            if (Test-OwnedProcess $record) { throw 'An earlier LAN process is still running. Run Stop-Resort-LAN.ps1 first.' }
        }
    }
    Remove-Item -LiteralPath $stopPath -Force -ErrorAction SilentlyContinue
    $arguments = @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', ('"' + $PSCommandPath + '"'), '-Supervise')
    Start-Process -FilePath $shell -ArgumentList $arguments -WorkingDirectory $project -WindowStyle Hidden -RedirectStandardOutput (Join-Path $runtime 'supervisor.log') -RedirectStandardError (Join-Path $runtime 'supervisor.error.log') | Out-Null
    Write-Output ('LAN services starting. Status: ' + $statePath)
    exit 0
}

Set-Location -LiteralPath $project
$phpCommand = Get-Command php.exe -ErrorAction SilentlyContinue
$savedConnection = Join-Path $runtime 'connection.json'
$php = if ($phpCommand) { $phpCommand.Source } elseif (Test-Path -LiteralPath $savedConnection) { (Get-Content -LiteralPath $savedConnection -Raw | ConvertFrom-Json).php } else { throw 'PHP could not be found.' }
$cgi = Join-Path (Split-Path $php) 'php-cgi.exe'
$nginxRoot = Join-Path $env:ProgramFiles 'Herd/resources/app.asar.unpacked/resources/bin/nginx'
$nginx = [IO.Path]::GetFullPath((Join-Path $nginxRoot 'nginx.exe'))
if (-not (Test-Path -LiteralPath $cgi) -or -not (Test-Path -LiteralPath $nginx)) { throw 'The installed PHP CGI and Herd Nginx executables are required.' }
$network = Get-NetIPConfiguration | Where-Object { $_.IPv4DefaultGateway -and $_.IPv4Address } | Select-Object -First 1
$address = if ($network) { ($network.IPv4Address | Where-Object IPAddress -notlike '169.254.*' | Select-Object -First 1).IPAddress } else { '127.0.0.1' }
$prefix = if ($network) { [int]($network.IPv4Address | Select-Object -First 1).PrefixLength } else { 32 }
$bytes = [Net.IPAddress]::Parse($address).GetAddressBytes()
$networkBytes = for ($index = 0; $index -lt 4; $index++) {
    $bits = [Math]::Min(8, [Math]::Max(0, $prefix - $index * 8))
    $bytes[$index] -band (256 - [int][Math]::Pow(2, 8 - $bits))
}
$subnet = ($networkBytes -join '.') + '/' + $prefix
$port = 8443
$occupied = Get-NetTCPConnection -State Listen | Where-Object LocalPort -in @(8443, 9088, 9089, 9090, 9091)
if ($occupied) { throw ('LAN service ports are already occupied: ' + (($occupied.LocalPort | Select-Object -Unique) -join ', ') + '. No unrelated process was stopped.') }
& $php artisan resort:configure-lan $address --port=$port --no-interaction
if ($LASTEXITCODE -ne 0) { throw 'LAN configuration failed.' }
& $php artisan config:cache --no-interaction
if ($LASTEXITCODE -ne 0) { throw 'Configuration cache failed.' }
if (Test-Path -LiteralPath (Join-Path $project 'public/hot')) {
    Move-Item -LiteralPath (Join-Path $project 'public/hot') -Destination (Join-Path $runtime 'hot.before-lan') -Force
}
$certificate = Join-Path $runtime 'site.crt'
$trusted = New-Object Security.Cryptography.X509Certificates.X509Certificate2($certificate)
if (-not (Test-Path -LiteralPath ('Cert:\CurrentUser\Root\' + $trusted.Thumbprint))) {
    Import-Certificate -FilePath $certificate -CertStoreLocation 'Cert:\CurrentUser\Root' | Out-Null
}
$normalize = { param($path) $path.Replace('\', '/') }
$root = & $normalize (Join-Path $project 'public')
$run = & $normalize $runtime
$nginxHome = & $normalize $nginxRoot
$listeners = @('127.0.0.1', $address) | Select-Object -Unique
$defaultListeners = ($listeners | ForEach-Object { 'listen ' + $_ + ':8443 ssl default_server;' }) -join [Environment]::NewLine
$siteListeners = ($listeners | ForEach-Object { 'listen ' + $_ + ':8443 ssl;' }) -join [Environment]::NewLine
$configuration = @'
worker_processes 1;
pid "@RUN@/nginx.pid";
error_log "@RUN@/nginx.error.log" warn;
events { worker_connections 512; }
http {
    include "@NGINX@/conf/mime.types";
    default_type application/octet-stream;
    server_tokens off;
    access_log "@RUN@/access.log";
    client_max_body_size 6m;
    client_body_temp_path "@RUN@/client_temp";
    fastcgi_temp_path "@RUN@/fastcgi_temp";
    keepalive_timeout 30;
    ssl_certificate "@RUN@/site.crt";
    ssl_certificate_key "@RUN@/site.key";
    ssl_protocols TLSv1.2 TLSv1.3;
    upstream resort_php {
        server 127.0.0.1:9088;
        server 127.0.0.1:9089;
        server 127.0.0.1:9090;
        server 127.0.0.1:9091;
    }
    server {
        @DEFAULT_LISTEN@
        server_name _;
        return 444;
    }
    server {
        @SITE_LISTEN@
        server_name localhost 127.0.0.1 @ADDRESS@;
        root "@PUBLIC@";
        index index.php;
        allow 127.0.0.1;
        allow @SUBNET@;
        deny all;
        location / { try_files $uri $uri/ /index.php?$query_string; }
        location = /lan-certificate.cer { alias "@RUN@/site.crt"; default_type application/x-x509-ca-cert; }
        location = /index.php {
            include "@NGINX@/conf/fastcgi_params";
            fastcgi_param SCRIPT_FILENAME "@PUBLIC@/index.php";
            fastcgi_param DOCUMENT_ROOT "@PUBLIC@";
            fastcgi_param HTTP_PROXY "";
            fastcgi_pass resort_php;
            fastcgi_read_timeout 60;
        }
        location ~ \.php$ { return 404; }
        location ~ /\. { deny all; }
    }
}
'@
$configuration = $configuration.Replace('@RUN@', $run).Replace('@NGINX@', $nginxHome).Replace('@PUBLIC@', $root).Replace('@ADDRESS@', $address).Replace('@SUBNET@', $subnet).Replace('@DEFAULT_LISTEN@', $defaultListeners).Replace('@SITE_LISTEN@', $siteListeners)
$configurationPath = Join-Path $runtime 'nginx.conf'
[IO.File]::WriteAllText($configurationPath, $configuration, (New-Object Text.UTF8Encoding($false)))
foreach ($folder in @('logs', 'client_temp', 'fastcgi_temp', 'temp/proxy_temp', 'temp/scgi_temp', 'temp/uwsgi_temp')) { New-Item -ItemType Directory -Path (Join-Path $runtime $folder) -Force | Out-Null }
$nginxArguments = @('-p', ('"' + $run + '/"'), '-c', '"nginx.conf"', '-g', '"daemon off;"')
& $nginx -p ($run + '/') -c nginx.conf -t
if ($LASTEXITCODE -ne 0) { throw 'Nginx configuration validation failed.' }
@{ address = $address; subnet = $subnet; port = $port; nginx = $nginx; php = $php; url = ('https://' + $address + ':8443'); certificate = $certificate } | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $runtime 'connection.json') -Encoding UTF8
$desktop = [Environment]::GetFolderPath('Desktop')
if ($desktop -and (Test-Path -LiteralPath $desktop)) {
    [IO.File]::WriteAllText((Join-Path $desktop 'NextGen Resort.url'), "[InternetShortcut]" + [Environment]::NewLine + 'URL=https://' + $address + ':8443' + [Environment]::NewLine)
    Copy-Item -LiteralPath $certificate -Destination (Join-Path $desktop 'NextGen LAN Certificate.cer') -Force
}

$cgiOptions = @('-d', 'cgi.force_redirect=0', '-d', 'cgi.fix_pathinfo=0', '-d', 'display_errors=0', '-d', 'expose_php=0', '-d', 'upload_max_filesize=6M', '-d', 'post_max_size=8M')
$definitions = @(
    @{ name = 'cgi1'; executable = $cgi; arguments = $cgiOptions + @('-b', '127.0.0.1:9088') },
    @{ name = 'cgi2'; executable = $cgi; arguments = $cgiOptions + @('-b', '127.0.0.1:9089') },
    @{ name = 'cgi3'; executable = $cgi; arguments = $cgiOptions + @('-b', '127.0.0.1:9090') },
    @{ name = 'cgi4'; executable = $cgi; arguments = $cgiOptions + @('-b', '127.0.0.1:9091') },
    @{ name = 'web'; executable = $nginx; arguments = $nginxArguments },
    @{ name = 'queue'; executable = $php; arguments = @('artisan', 'queue:work', 'database', '--sleep=3', '--tries=3', '--timeout=60', '--no-interaction') },
    @{ name = 'scheduler'; executable = $php; arguments = @('artisan', 'schedule:work', '--no-interaction') }
)
$children = @{}
$supervisor = Get-Process -Id $PID
try {
    while (-not (Test-Path -LiteralPath $stopPath)) {
        foreach ($definition in $definitions) {
            $process = $children[$definition.name]
            if (-not $process -or $process.HasExited) {
                $children[$definition.name] = Start-Process -FilePath $definition.executable -ArgumentList $definition.arguments -WorkingDirectory $project -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $runtime ($definition.name + '.log')) -RedirectStandardError (Join-Path $runtime ($definition.name + '.error.log'))
            }
        }
        $records = foreach ($key in $children.Keys) {
            $process = $children[$key]
            if (-not $process.HasExited) { @{ name = $key; id = $process.Id; started = $process.StartTime.ToUniversalTime().Ticks.ToString() } }
        }
        @{ supervisor = @{ id = $PID; started = $supervisor.StartTime.ToUniversalTime().Ticks.ToString() }; url = ('https://' + $address + ':8443'); children = @($records) } | ConvertTo-Json -Depth 5 | Set-Content -LiteralPath $statePath -Encoding UTF8
        Start-Sleep -Seconds 5
    }
} finally {
    & $nginx -p ($run + '/') -c nginx.conf -s quit
    & $php artisan queue:restart --no-interaction
    if ($children.queue -and -not $children.queue.HasExited) { $children.queue.WaitForExit(65000) | Out-Null }
    foreach ($process in $children.Values) {
        if (-not $process.HasExited) { Stop-Process -Id $process.Id -ErrorAction SilentlyContinue }
    }
    Remove-Item -LiteralPath $statePath -Force -ErrorAction SilentlyContinue
}
