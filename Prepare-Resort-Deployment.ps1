[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$projectDirectory = [IO.Path]::GetFullPath($PSScriptRoot)
Set-Location -LiteralPath $projectDirectory

& composer check
if ($LASTEXITCODE -ne 0) { throw 'Release checks failed. No deployment package was produced.' }

$releaseId = (Get-Date -Format 'yyyyMMdd-HHmmss') + '-' + [guid]::NewGuid().ToString('N').Substring(0, 8)
$stagingDirectory = [IO.Path]::GetFullPath((Join-Path $projectDirectory "storage/framework/testing/deployment-$releaseId"))
$outputDirectory = Join-Path $projectDirectory 'storage/app/deployment'
New-Item -ItemType Directory -Path $stagingDirectory, $outputDirectory -Force | Out-Null
$archivePath = $null
$packageVerified = $false

try {
    foreach ($relativePath in @('app', 'config', 'resources', 'routes', 'database/migrations', 'database/seeders', 'public/build')) {
        $destination = Join-Path $stagingDirectory $relativePath
        New-Item -ItemType Directory -Path (Split-Path $destination -Parent) -Force | Out-Null
        Copy-Item -LiteralPath (Join-Path $projectDirectory $relativePath) -Destination $destination -Recurse -Force
    }
    foreach ($relativePath in @('artisan', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json', 'vite.config.js', '.npmrc', '.env.production.example', 'bootstrap/app.php', 'bootstrap/providers.php', 'public/index.php', 'public/.htaccess', 'public/robots.txt', 'public/favicon.ico')) {
        $destination = Join-Path $stagingDirectory $relativePath
        New-Item -ItemType Directory -Path (Split-Path $destination -Parent) -Force | Out-Null
        Copy-Item -LiteralPath (Join-Path $projectDirectory $relativePath) -Destination $destination -Force
    }
    foreach ($relativePath in @('bootstrap/cache', 'storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs')) {
        New-Item -ItemType Directory -Path (Join-Path $stagingDirectory $relativePath) -Force | Out-Null
    }

    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $archivePath = Join-Path $outputDirectory "nextgen-release-$releaseId.zip"
    [IO.Compression.ZipFile]::CreateFromDirectory($stagingDirectory, $archivePath)
    $archive = [IO.Compression.ZipFile]::OpenRead($archivePath)
    try {
        $entries = @($archive.Entries | ForEach-Object { $_.FullName.Replace('\', '/') })
        if ($entries -notcontains 'public/.htaccess' -or $entries -notcontains 'public/build/manifest.json') {
            throw 'The package is missing required web-server or production asset files.'
        }
        foreach ($entry in $entries) {
            if ($entry -match '^(vendor|node_modules|tests)/|^bootstrap/cache/.+|^storage/.+[^/]$|\.sqlite|(^|/)\.env($|\.(?!production\.example$))') {
                throw "Unexpected private or runtime file in release: $entry"
            }
        }
    } finally {
        $archive.Dispose()
    }
    $checksum = (Get-FileHash -LiteralPath $archivePath -Algorithm SHA256).Hash.ToLowerInvariant()
    Set-Content -LiteralPath ($archivePath + '.sha256') -Value ($checksum + '  ' + [IO.Path]::GetFileName($archivePath)) -Encoding ascii
    $packageVerified = $true
    Write-Output "Verified source release: $archivePath"
    Write-Output "SHA256: $checksum"
    Write-Output 'Install production Composer dependencies on the target server; serve only public/.'
    Write-Output 'Provide persistent database/uploads and real environment values before migrations and optimization.'
    Write-Output 'Start a supervised queue worker and scheduler, then run resort:check-production --json.'
} finally {
    if (-not $packageVerified -and $archivePath -and (Test-Path -LiteralPath $archivePath)) {
        Remove-Item -LiteralPath $archivePath -Force
    }
    $expectedParent = [IO.Path]::GetFullPath((Join-Path $projectDirectory 'storage/framework/testing')) + [IO.Path]::DirectorySeparatorChar
    if (-not $stagingDirectory.StartsWith($expectedParent, [StringComparison]::OrdinalIgnoreCase)) {
        throw 'Refusing to clean an unexpected staging directory.'
    }
    Remove-Item -LiteralPath $stagingDirectory -Recurse -Force
}
