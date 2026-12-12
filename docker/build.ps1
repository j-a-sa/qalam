param(
    [Parameter(Mandatory = $true)][string]$Version,
    [string]$Image = 'qalam',
    [switch]$Push
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$zip = Join-Path $root "build\dist\qalam-$Version.zip"

if (-not (Test-Path $zip)) {
    throw "Missing $zip. Build the release first."
}

if ($Version -notmatch '^(\d+)\.(\d+)\.\d+(?:-([a-z]+)\.\d+)?$') {
    throw "Unexpected version $Version"
}

if ($Matches[3]) {
    $tags = @($Version, $Matches[3])
    if ($Version.StartsWith('1.0.0-')) { $tags += 'latest' }
} else {
    $tags = @($Version, "$($Matches[1]).$($Matches[2])", $Matches[1], 'latest')
}

$names = $tags | ForEach-Object { "${Image}:$_" }
$arguments = @('build', '-f', (Join-Path $PSScriptRoot 'Dockerfile'), '--build-arg', "QALAM_VERSION=$Version")
foreach ($name in $names) { $arguments += @('-t', $name) }
$arguments += $root

& docker @arguments
if ($LASTEXITCODE -ne 0) { throw 'docker build failed' }

if ($Push) {
    foreach ($name in $names) {
        & docker push $name
        if ($LASTEXITCODE -ne 0) { throw "docker push $name failed" }
    }
}

$names
