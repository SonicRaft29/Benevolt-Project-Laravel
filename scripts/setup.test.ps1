#Requires -Version 5.1
param([string] $SetupPath = (Join-Path $PSScriptRoot '..\setup.ps1'))

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

# Charger uniquement les fonctions testees, jamais le programme d'installation.
$parseTokens = $null
$parseErrors = $null
$setupAst = [System.Management.Automation.Language.Parser]::ParseFile(
    [IO.Path]::GetFullPath($SetupPath), [ref] $parseTokens, [ref] $parseErrors)
if ($parseErrors.Count -ne 0) { throw 'Syntaxe PowerShell incorrecte dans setup.ps1.' }
$functionNames = @('Get-SetupFileDigest', 'Expand-SetupZip', 'Get-AgeApplication')
$definitions = $setupAst.FindAll({
    param($node)
    $node -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $node.Name -in $functionNames
}, $true)
if ($definitions.Count -ne $functionNames.Count) { throw 'Fonctions de setup introuvables.' }
foreach ($definition in $definitions) { . ([scriptblock]::Create($definition.Extent.Text)) }

$script:checks = 0
function Assert-Setup {
    param([bool] $Condition, [string] $Message)
    if (-not $Condition) { throw $Message }
    $script:checks++
}

# Simuler exactement les commandes manquantes, sans modifier PowerShell sur le poste.
function Get-FileHash { throw 'Get-FileHash ne doit pas etre utilise par cet installateur.' }
function Expand-Archive { throw 'Expand-Archive ne doit pas etre utilise par cet installateur.' }
$script:pathAge = $null
$script:downloads = 0
$script:metadataCalls = 0
$script:lastDownloadUri = ''
$script:fixtureDigest = ''
$script:fixtureArchive = ''
function Get-Command {
    [CmdletBinding()]
    param([string] $Name, [string] $CommandType)
    if ($Name -ne 'age.exe') { throw 'Commande inattendue pendant le test.' }
    if ($script:pathAge) { [pscustomobject] @{ Source = $script:pathAge } }
}
function Invoke-RestMethod {
    [CmdletBinding()]
    param([Parameter(Position = 0)] [string] $Uri)
    if ($Uri -ne 'https://api.github.com/repos/FiloSottile/age/releases/tags/v1.4.0') {
        throw 'URL de publication inattendue.'
    }
    $script:metadataCalls++
    [pscustomobject] @{ assets = @(
        [pscustomobject] @{ name = 'age-v1.4.0-windows-amd64.zip'; digest = $script:fixtureDigest; browser_download_url = 'https://example.test/amd64.zip' },
        [pscustomobject] @{ name = 'age-v1.4.0-windows-arm64.zip'; digest = $script:fixtureDigest; browser_download_url = 'https://example.test/arm64.zip' }
    ) }
}
function Invoke-WebRequest {
    [CmdletBinding()]
    param([Parameter(Position = 0)] [string] $Uri, [switch] $UseBasicParsing, [string] $OutFile, [int] $TimeoutSec)
    $script:downloads++
    $script:lastDownloadUri = $Uri
    [IO.File]::Copy($script:fixtureArchive, $OutFile)
}

$originalAppData = $env:LOCALAPPDATA
$originalTemp = $env:TEMP
$originalTmp = $env:TMP
$originalArchitecture = $env:PROCESSOR_ARCHITECTURE
$temporaryRoot = [IO.Path]::GetFullPath([IO.Path]::GetTempPath())
$testRoot = [IO.Path]::GetFullPath((Join-Path $temporaryRoot ('Benevolt-setup-test-' + [Guid]::NewGuid().ToString('N'))))
if (-not $testRoot.StartsWith($temporaryRoot.TrimEnd('\') + '\', [StringComparison]::OrdinalIgnoreCase)) {
    throw 'Repertoire de test hors de la zone temporaire.'
}
[IO.Directory]::CreateDirectory($testRoot) | Out-Null
try {
    $env:LOCALAPPDATA = Join-Path $testRoot 'app data'
    $env:TEMP = Join-Path $testRoot 'temp'
    $env:TMP = $env:TEMP
    $env:PROCESSOR_ARCHITECTURE = 'AMD64'
    [IO.Directory]::CreateDirectory($env:TEMP) | Out-Null
    $binary = Join-Path $env:LOCALAPPDATA 'Benevolt\Tools\age.exe'

    # Vecteurs publics connus : fichier vide, abc, chemins avec espaces et crochets.
    $sample = Join-Path $testRoot 'empreinte [test].txt'
    [IO.File]::WriteAllBytes($sample, [byte[]] @())
    Assert-Setup ((Get-SetupFileDigest -LiteralPath $sample) -eq 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855') 'SHA-256 vide incorrect.'
    [IO.File]::WriteAllBytes($sample, [Text.Encoding]::ASCII.GetBytes('abc'))
    Assert-Setup ((Get-SetupFileDigest -LiteralPath $sample) -eq 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad') 'SHA-256 abc incorrect.'
    Assert-Setup ((Get-SetupFileDigest -LiteralPath $sample -Algorithm SHA384) -eq 'cb00753f45a35e8bb5a03d699ac65007272c32ab0eded1631a8b605a43ff5bed8086072ba1e7cc2358baeca134c825a7') 'SHA-384 incorrect.'
    $exclusive = [IO.File]::Open($sample, [IO.FileMode]::Open, [IO.FileAccess]::ReadWrite, [IO.FileShare]::None)
    $exclusive.Dispose()
    Assert-Setup $true 'Le fichier de hachage doit etre libere.'

    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $script:fixtureArchive = Join-Path $testRoot 'age [fixture].zip'
    $archive = [IO.Compression.ZipFile]::Open($script:fixtureArchive, [IO.Compression.ZipArchiveMode]::Create)
    try {
        $entry = $archive.CreateEntry('age/age.exe')
        $writer = [IO.StreamWriter]::new($entry.Open())
        try { $writer.Write('BINAIRE DE TEST - JAMAIS EXECUTE') } finally { $writer.Dispose() }
    } finally { $archive.Dispose() }
    $script:fixtureDigest = 'sha256:' + (Get-SetupFileDigest -LiteralPath $script:fixtureArchive)
    $correctDigest = $script:fixtureDigest

    # Installation complete AMD64, reseau simule, cmdlets absentes.
    $installed = Get-AgeApplication
    Assert-Setup ($installed -eq $binary) 'Chemin du binaire incorrect.'
    Assert-Setup ([IO.File]::ReadAllText($binary) -eq 'BINAIRE DE TEST - JAMAIS EXECUTE') 'Archive age mal extraite.'
    Assert-Setup ($script:downloads -eq 1) 'Une seule archive doit etre telechargee.'
    Assert-Setup ([IO.Directory]::GetDirectories($env:TEMP).Length -eq 0) 'Les temporaires doivent etre nettoyes apres succes.'

    # Un outil deja installe est reutilise, sans telechargement.
    $calls = $script:metadataCalls
    $installed = Get-AgeApplication
    Assert-Setup ($installed -eq $binary -and $script:metadataCalls -eq $calls) 'Le binaire portable doit etre reutilise.'
    $script:pathAge = Join-Path $testRoot 'outil PATH\age.exe'
    $installed = Get-AgeApplication
    Assert-Setup ($installed -eq $script:pathAge -and $script:metadataCalls -eq $calls) 'Le binaire du PATH doit etre reutilise.'
    $script:pathAge = $null
    [IO.File]::Delete($binary)

    # Une empreinte incorrecte bloque toute installation et nettoie les temporaires.
    $script:fixtureDigest = 'sha256:' + ('0' * 64)
    $rejected = $false
    try { Get-AgeApplication | Out-Null } catch { $rejected = $_.Exception.Message -like '*Empreinte de age incorrecte*' }
    Assert-Setup $rejected 'Une archive modifiee doit etre refusee.'
    Assert-Setup (-not [IO.File]::Exists($binary)) 'Un binaire non verifie ne doit pas etre installe.'
    Assert-Setup ([IO.Directory]::GetDirectories($env:TEMP).Length -eq 0) 'Les temporaires doivent etre nettoyes apres echec.'

    # Une empreinte absente est refusee avant de telecharger une archive.
    $script:fixtureDigest = ''
    $downloadsBefore = $script:downloads
    $rejected = $false
    try { Get-AgeApplication | Out-Null } catch { $rejected = $_.Exception.Message -like '*empreinte age introuvable*' }
    Assert-Setup ($rejected -and $script:downloads -eq $downloadsBefore) 'Une empreinte officielle est obligatoire.'

    # Selection du bon paquet sur un poste ARM64.
    $script:fixtureDigest = $correctDigest
    $env:PROCESSOR_ARCHITECTURE = 'ARM64'
    $installed = Get-AgeApplication
    Assert-Setup ($installed -eq $binary -and $script:lastDownloadUri -eq 'https://example.test/arm64.zip') 'Paquet ARM64 incorrect.'
    Assert-Setup ([IO.Directory]::GetDirectories($env:TEMP).Length -eq 0) 'Temporaires ARM64 non nettoyes.'

    Write-Output "OK : $script:checks controles setup, PowerShell $($PSVersionTable.PSVersion)."
} finally {
    $env:LOCALAPPDATA = $originalAppData
    $env:TEMP = $originalTemp
    $env:TMP = $originalTmp
    $env:PROCESSOR_ARCHITECTURE = $originalArchitecture
    $resolvedTestRoot = [IO.Path]::GetFullPath($testRoot)
    if (-not $resolvedTestRoot.StartsWith($temporaryRoot.TrimEnd('\') + '\', [StringComparison]::OrdinalIgnoreCase) -or
        -not [IO.Path]::GetFileName($resolvedTestRoot).StartsWith('Benevolt-setup-test-', [StringComparison]::Ordinal)) {
        throw 'Nettoyage refuse : chemin de test inattendu.'
    }
    Remove-Item -LiteralPath $resolvedTestRoot -Recurse -Force
}
