#Requires -Version 5.1
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

function Invoke-Checked {
    param([string] $Program, [string[]] $Arguments)

    & $Program @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "$([IO.Path]::GetFileName($Program)) a echoue (code $LASTEXITCODE)."
    }
}

function Get-SetupFileDigest {
    param(
        [Parameter(Mandatory = $true)] [string] $LiteralPath,
        [ValidateSet('SHA256', 'SHA384')] [string] $Algorithm = 'SHA256'
    )

    # Get-FileHash peut etre indisponible sur certains postes PowerShell.
    $hasher = if ($Algorithm -eq 'SHA384') {
        [Security.Cryptography.SHA384]::Create()
    } else {
        [Security.Cryptography.SHA256]::Create()
    }
    try {
        $stream = [IO.File]::OpenRead($LiteralPath)
        try {
            return [BitConverter]::ToString($hasher.ComputeHash($stream)).Replace('-', '').ToLowerInvariant()
        } finally {
            $stream.Dispose()
        }
    } finally {
        $hasher.Dispose()
    }
}

function Expand-SetupZip {
    param([string] $LiteralPath, [string] $DestinationPath)

    # Utiliser .NET pour ne pas dependre du module Microsoft.PowerShell.Archive.
    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    [IO.Compression.ZipFile]::ExtractToDirectory($LiteralPath, $DestinationPath)
}

function Get-SetupApplication {
    param([string] $Name, [string] $PackageId)

    $application = Get-Command $Name -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($application) {
        return $application.Source
    }

    $winget = Get-Command winget.exe -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
    if (-not $winget) {
        throw "WinGet est necessaire pour installer $PackageId. Installez App Installer depuis le Microsoft Store."
    }

    Write-Host "Installation ou verification de $PackageId..."
    & $winget.Source install '--id' $PackageId '--exact' '--source' 'winget' '--no-upgrade' '--accept-package-agreements' '--accept-source-agreements' '--disable-interactivity' | Out-Host
    $installExitCode = $LASTEXITCODE

    # -1978335135 signifie que WinGet a deja trouve une version installee.
    # Seuls les nouveaux reels echecs doivent interrompre l'installation.
    if ($installExitCode -ne 0 -and $installExitCode -ne -1978335135) {
        throw "winget.exe a echoue (code $installExitCode)."
    }

    # Les installateurs modifient le PATH de Windows, pas celui du processus en cours.
    $env:Path = @(
        $env:Path
        [Environment]::GetEnvironmentVariable('Path', 'Machine')
        [Environment]::GetEnvironmentVariable('Path', 'User')
    ) -join ';'

    $application = Get-Command $Name -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($application) {
        return $application.Source
    }

    # Certains packages WinGet sont installes sans lien dans le PATH du terminal.
    $searchDirectories = @(
        (Join-Path $env:LOCALAPPDATA 'Microsoft\WinGet\Links')
        (Join-Path $env:LOCALAPPDATA 'Microsoft\WinGet\Packages')
    )
    $fallback = foreach ($directory in $searchDirectories) {
        if (Test-Path -LiteralPath $directory) {
            Get-ChildItem -LiteralPath $directory -Filter $Name -Recurse -File -ErrorAction SilentlyContinue |
                Select-Object -First 1 -ExpandProperty FullName
        }
    }
    if ($fallback) {
        return ($fallback | Select-Object -First 1)
    }

    throw "$Name est introuvable apres l'installation. Rouvrez le terminal et relancez le script."
}

function Enable-PhpExtensions {
    param([string] $Php)

    $extensions = @('curl', 'fileinfo', 'mbstring', 'openssl', 'pdo_pgsql', 'pdo_sqlite', 'zip')
    $loaded = Invoke-Checked -Program $Php -Arguments @('-m')
    $missing = @($extensions | Where-Object { $_ -notin $loaded })
    if ($missing.Count -eq 0) {
        return
    }

    $phpBinary = Invoke-Checked -Program $Php -Arguments @('-r', 'echo PHP_BINARY;')
    $phpDirectory = Split-Path -Parent $phpBinary
    $ini = Invoke-Checked -Program $Php -Arguments @('-r', 'echo php_ini_loaded_file();')
    if (-not $ini) {
        $ini = Join-Path $phpDirectory 'php.ini'
    }

    $dlls = foreach ($extension in $missing) {
        $dll = Join-Path $phpDirectory "ext\php_$extension.dll"
        if (-not (Test-Path -LiteralPath $dll -PathType Leaf)) {
            throw "L'extension PHP $extension est introuvable dans $phpDirectory."
        }
        $dll
    }

    $options = foreach ($dll in $dlls) {
        '-d'
        "extension=$dll"
    }
    $loaded = Invoke-Checked -Program $Php -Arguments @($options + '-m')
    $unavailable = @($missing | Where-Object { $_ -notin $loaded })
    if ($unavailable.Count -ne 0) {
        throw "PHP ne peut pas charger les extensions suivantes : $($unavailable -join ', ')."
    }

    $settings = $dlls | ForEach-Object { 'extension="{0}"' -f $_ }
    $newLine = [Environment]::NewLine
    [IO.File]::AppendAllText($ini, $newLine + ($settings -join $newLine) + $newLine)

    $loaded = Invoke-Checked -Program $Php -Arguments @('-m')
    if (@($extensions | Where-Object { $_ -notin $loaded }).Count -ne 0) {
        throw "Les extensions PHP n'ont pas ete chargees. Verifiez $ini."
    }
}

function Get-ComposerPhar {
    param([string] $Php)

    $directory = Join-Path $env:LOCALAPPDATA 'Benevolt\Composer'
    $phar = Join-Path $directory 'composer.phar'
    if (Test-Path -LiteralPath $phar -PathType Leaf) {
        return $phar
    }

    Write-Host 'Installation de Composer...'
    New-Item -ItemType Directory -Path $directory -Force | Out-Null
    $installer = [IO.Path]::GetTempFileName()
    $checksumFile = [IO.Path]::GetTempFileName()
    try {
        [Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12
        Invoke-WebRequest 'https://composer.github.io/installer.sig' -UseBasicParsing -OutFile $checksumFile -TimeoutSec 45
        Invoke-WebRequest 'https://getcomposer.org/installer' -UseBasicParsing -OutFile $installer -TimeoutSec 45
        $expectedHash = (Get-Content -LiteralPath $checksumFile -Raw).Trim()
        $actualHash = Get-SetupFileDigest -LiteralPath $installer -Algorithm SHA384
        if ($expectedHash -notmatch '^[a-fA-F0-9]{96}$' -or
            $actualHash -ne $expectedHash.ToLowerInvariant()) {
            throw "L'empreinte de l'installateur Composer ne correspond pas."
        }
        Invoke-Checked -Program $Php -Arguments @($installer, "--install-dir=$directory", '--filename=composer.phar') | Out-Host
    } finally {
        Remove-Item -LiteralPath $installer, $checksumFile -ErrorAction SilentlyContinue
    }

    return $phar
}

function Get-AgeApplication {
    $application = Get-Command age.exe -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($application) { return $application.Source }
    $directory = Join-Path $env:LOCALAPPDATA 'Benevolt\Tools'
    $binary = Join-Path $directory 'age.exe'
    if (Test-Path -LiteralPath $binary -PathType Leaf) { return $binary }

    Write-Host 'Installation de age pour le dechiffrement par mot de passe...'
    $architecture = if ($env:PROCESSOR_ARCHITECTURE -eq 'ARM64') { 'arm64' } else { 'amd64' }
    $assetName = "age-v1.4.0-windows-$architecture.zip"
    $temporaryRoot = [IO.Path]::GetFullPath([IO.Path]::GetTempPath())
    $temporaryDirectory = [IO.Path]::GetFullPath((Join-Path $temporaryRoot ('Benevolt-age-' + [Guid]::NewGuid().ToString('N'))))
    if (-not $temporaryDirectory.StartsWith($temporaryRoot.TrimEnd('\') + '\', [StringComparison]::OrdinalIgnoreCase)) {
        throw 'Dossier temporaire hors de la zone attendue.'
    }
    New-Item -ItemType Directory -Force -Path $temporaryDirectory | Out-Null
    try {
        [Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12
        $release = Invoke-RestMethod 'https://api.github.com/repos/FiloSottile/age/releases/tags/v1.4.0'
        $asset = $release.assets | Where-Object { $_.name -eq $assetName } | Select-Object -First 1
        if (-not $asset -or $asset.digest -notmatch '^sha256:[a-f0-9]{64}$') {
            throw 'Archive officielle ou empreinte age introuvable.'
        }
        $archive = Join-Path $temporaryDirectory 'age.zip'
        Invoke-WebRequest $asset.browser_download_url -UseBasicParsing -OutFile $archive -TimeoutSec 120
        $digest = 'sha256:' + (Get-SetupFileDigest -LiteralPath $archive -Algorithm SHA256)
        if ($digest -ne $asset.digest) { throw 'Empreinte de age incorrecte.' }
        Expand-SetupZip -LiteralPath $archive -DestinationPath $temporaryDirectory
        New-Item -ItemType Directory -Force -Path $directory | Out-Null
        Copy-Item -LiteralPath (Join-Path $temporaryDirectory 'age\age.exe') -Destination $binary
    } finally {
        Remove-Item -LiteralPath $temporaryDirectory -Recurse -Force
    }
    return $binary
}

Push-Location -LiteralPath $PSScriptRoot
try {
    $php = Get-SetupApplication -Name php.exe -PackageId PHP.PHP.8.4
    if ((Invoke-Checked -Program $php -Arguments @('-r', 'echo (int) (PHP_VERSION_ID >= 80100 && PHP_VERSION_ID < 90000);')) -ne '1') {
        throw 'Le PHP trouve dans le PATH doit etre en version 8.1 ou superieure (PHP 8.x).'
    }
    Enable-PhpExtensions -Php $php

    $npm = Get-SetupApplication -Name npm.cmd -PackageId OpenJS.NodeJS.LTS
    $composer = Get-ComposerPhar -Php $php
    $age = Get-AgeApplication

    Write-Host 'Installation des dependances PHP...'
    Invoke-Checked -Program $php -Arguments @($composer, 'install', '--no-interaction', '--prefer-dist', '--no-progress')

    if (-not (Test-Path -LiteralPath '.env')) {
        Copy-Item -LiteralPath '.env.example' -Destination '.env'
    }
    if (Select-String -LiteralPath '.env' -Pattern '^APP_KEY=[ \t]*$' -Quiet) {
        Invoke-Checked -Program $php -Arguments @('artisan', 'key:generate', '--no-interaction')
    }

    Write-Host 'Installation des dependances JavaScript...'
    Invoke-Checked -Program $npm -Arguments @('ci', '--no-fund')
    Invoke-Checked -Program $npm -Arguments @('run', 'build')

    Write-Host 'Dependances installees. Lancez npm.cmd run secrets:check, puis saisissez le mot de passe partage.'
    Write-Host 'Le fichier secrets/dev.age est dechiffre en memoire, sans reecriture de .env.'
} finally {
    Pop-Location
}
