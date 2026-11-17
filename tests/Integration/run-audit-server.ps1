param([switch]$Fresh)

$ErrorActionPreference = 'Stop'
$auditProject = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))
Set-Location -LiteralPath $auditProject
$auditRoot = Join-Path $auditProject 'storage/app/qa-20261112'
$auditStorage = Join-Path $auditRoot 'isolated-storage'
$auditDatabase = Join-Path $auditRoot 'audit.sqlite'
if ($Fresh) {
    $archiveDirectory = Join-Path $auditRoot ('previous-' + [guid]::NewGuid().ToString('N'))
    New-Item -ItemType Directory -Path $archiveDirectory -Force | Out-Null
    foreach ($auditSource in @($auditDatabase, $auditStorage, (Join-Path $auditRoot 'screenshots'), (Join-Path $auditRoot 'browser-results.json'), (Join-Path $auditRoot 'browser-extra-results.json'), (Join-Path $auditRoot 'browser-retest-results.json'), (Join-Path $auditRoot 'smtp-capture.json'))) {
        $resolvedSource = [IO.Path]::GetFullPath($auditSource)
        $expectedRoot = [IO.Path]::GetFullPath($auditRoot) + [IO.Path]::DirectorySeparatorChar
        if (-not $resolvedSource.StartsWith($expectedRoot, [StringComparison]::OrdinalIgnoreCase)) { throw 'Unexpected audit path.' }
        if (Test-Path -LiteralPath $resolvedSource) { Move-Item -LiteralPath $resolvedSource -Destination $archiveDirectory }
    }
}
foreach ($auditFolder in @('app/public', 'app/private', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs')) {
    New-Item -ItemType Directory -Path (Join-Path $auditStorage $auditFolder) -Force | Out-Null
}
if (-not (Test-Path -LiteralPath $auditDatabase)) { New-Item -ItemType File -Path $auditDatabase | Out-Null }
$env:APP_ENV = 'testing'
$env:APP_KEY = 'base64:QUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUE='
$env:APP_URL = 'http://127.0.0.1:8014'
$env:APP_DEBUG = 'false'
$env:APP_CONFIG_CACHE = Join-Path $auditRoot 'no-config-cache.php'
$env:LARAVEL_STORAGE_PATH = $auditStorage
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $auditDatabase
$env:DB_URL = ''
$env:SESSION_DRIVER = 'database'
$env:SESSION_SECURE_COOKIE = 'false'
$env:CACHE_STORE = 'database'
$env:QUEUE_CONNECTION = 'sync'
$env:MAIL_MAILER = 'smtp'
$env:MAIL_SCHEME = 'smtp'
$env:MAIL_URL = ''
$env:MAIL_HOST = '127.0.0.1'
$env:MAIL_PORT = '1026'
$env:MAIL_USERNAME = 'audit-sender@example.test'
$env:MAIL_PASSWORD = 'audit-local-only'
$env:MAIL_FROM_ADDRESS = 'audit-sender@example.test'
$env:MAIL_EHLO_DOMAIN = 'localhost'
$env:SMS_ENABLED = 'false'
$env:PAYMONGO_ENABLED = 'false'
$env:PAYMONGO_SECRET_KEY = ''
$env:PAYMONGO_WEBHOOK_SECRET = ''
$env:BCRYPT_ROUNDS = '4'
& php artisan migrate --force --no-interaction
if ($LASTEXITCODE -ne 0) { throw 'Isolated migration failed.' }
& php artisan resort:prepare-system-audit --no-interaction
if ($LASTEXITCODE -ne 0) { throw 'Fixture preparation failed.' }
$env:APP_ENV = 'local'
& php -S 127.0.0.1:8014 -t public tests/Integration/audit-router.php
