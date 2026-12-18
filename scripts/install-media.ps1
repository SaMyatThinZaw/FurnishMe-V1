param(
    [Parameter(Mandatory = $true)]
    [string]$Destination,

    [string]$OverlayRoot
)

$ErrorActionPreference = 'Stop'
if ([string]::IsNullOrWhiteSpace($OverlayRoot)) {
    $OverlayRoot = Join-Path $PSScriptRoot '..\private-overlay'
}

$Destination = (Resolve-Path -LiteralPath $Destination -ErrorAction Stop).Path
$OverlayRoot = (Resolve-Path -LiteralPath $OverlayRoot -ErrorAction Stop).Path

foreach ($required in @(
    (Join-Path $Destination 'README.md'),
    (Join-Path $Destination 'public\.htaccess'),
    (Join-Path $Destination 'database\schema.sql')
)) {
    if (-not (Test-Path -LiteralPath $required -PathType Leaf)) {
        throw "Invalid FurnishMe destination: missing $required"
    }
}

$manifest = Join-Path $OverlayRoot 'asset-manifest.sha256'
if (-not (Test-Path -LiteralPath $manifest -PathType Leaf)) {
    throw "Missing private overlay manifest: $manifest"
}

$allowedPrefixes = @(
    'public\static\catalog\products',
    'public\static\homepage',
    'public\static\categories',
    'public\static\brand',
    'public\static\derivatives\static',
    'public\static\product-'
)

$expected = @{}
foreach ($line in Get-Content -LiteralPath $manifest) {
    if ($line -notmatch '^([0-9a-f]{64})  (.+)$') {
        throw "Malformed manifest line: $line"
    }
    $relative = $Matches[2].Replace('/', '\')
    if ($relative -match '(^|\\)\.\.($|\\)' -or [IO.Path]::IsPathRooted($relative)) {
        throw "Unsafe manifest path: $relative"
    }
    if (-not ($allowedPrefixes | Where-Object {
        $relative -eq $_ -or $relative.StartsWith($_ + '\') -or ($_.EndsWith('-') -and $relative.StartsWith($_))
    })) {
        throw "Unexpected overlay path: $relative"
    }
    $expected[$relative] = $Matches[1]
}
if ($expected.Count -eq 0) {
    throw 'Private overlay manifest contains no assets'
}

foreach ($entry in $expected.GetEnumerator()) {
    $source = Join-Path $OverlayRoot $entry.Key
    if (-not (Test-Path -LiteralPath $source -PathType Leaf)) {
        throw "Overlay asset missing: $($entry.Key)"
    }
    $actual = (Get-FileHash -LiteralPath $source -Algorithm SHA256).Hash.ToLower()
    if ($actual -ne $entry.Value) {
        throw "Overlay hash mismatch: $($entry.Key)"
    }
}

$destPublic = Join-Path $Destination 'public'
foreach ($entry in $expected.GetEnumerator()) {
    $source = Join-Path $OverlayRoot $entry.Key
    $relative = $entry.Key.Substring('public\'.Length)
    $target = Join-Path $destPublic $relative
    $targetDirectory = Split-Path -Parent $target
    if (-not (Test-Path -LiteralPath $targetDirectory -PathType Container)) {
        New-Item -ItemType Directory -Path $targetDirectory -Force | Out-Null
    }
    Copy-Item -LiteralPath $source -Destination $target -Force
}

Write-Output "PASS Installed $($expected.Count) verified private media assets into $Destination"
