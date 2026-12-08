param(
    [string]$HostAddr = "127.0.0.1",
    [int]$Port = 8000
)

$ErrorActionPreference = "Stop"

$serverDir = Split-Path -Parent $PSScriptRoot
$routerPath = Join-Path $serverDir "router.php"
$envPath = Join-Path $serverDir ".env"

if (-not (Test-Path $envPath)) {
    Write-Warning "Файл server\.env не найден. Скопируйте server\.env.example в server\.env и укажите пароль PostgreSQL."
}

function Find-PhpExe {
    $inPath = Get-Command php -ErrorAction SilentlyContinue
    if ($inPath) {
        return $inPath.Source
    }

    $candidates = @(
        "C:\OSPanel\modules\PHP-8.4\php.exe",
        "C:\OSPanel\modules\PHP-8.3\php.exe",
        "C:\OSPanel\modules\PHP-8.2\php.exe",
        "C:\php\php.exe",
        "C:\xampp\php\php.exe"
    )
    foreach ($candidate in $candidates) {
        if (Test-Path $candidate) {
            return $candidate
        }
    }

    throw "Не найден php.exe. Добавьте PHP 8+ в PATH или установите PHP в OSPanel."
}

$phpExe = Find-PhpExe
$phpDir = Split-Path -Parent $phpExe
$env:PATH = "$phpDir;$env:PATH"

$loadedMods = (& $phpExe -m 2>$null) -split "`r?`n" | ForEach-Object { $_.Trim() }
$extraExts = @()
foreach ($ext in @("pdo_pgsql", "mbstring", "openssl")) {
    if ($loadedMods -notcontains $ext) {
        $extraExts += $ext
    }
}

$phpArgs = @()
if ($extraExts.Count -gt 0) {
    $extDir = Join-Path $phpDir "ext"
    if (Test-Path $extDir) {
        $phpArgs += "-d"
        $phpArgs += "extension_dir=$extDir"
    }
    foreach ($ext in $extraExts) {
        $phpArgs += "-d"
        $phpArgs += "extension=$ext"
    }
}

Write-Host "PHP: $phpExe"
Write-Host "Запуск MovieSnack (frontend + /api) на http://${HostAddr}:${Port}"
Write-Host "Для остановки нажмите Ctrl+C"

$phpArgs += @("-S", "${HostAddr}:${Port}", $routerPath)
& $phpExe @phpArgs
