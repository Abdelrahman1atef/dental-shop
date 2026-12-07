param(
    [Parameter(Mandatory=$true)][string]$SnapshotsRoot,
    [Parameter(Mandatory=$true)][string]$StableRoot
)
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest
$sourceRootName = 'storage\app\private\catalog'
New-Item -ItemType Directory -Path $StableRoot -Force | Out-Null
$resolvedStable = (Resolve-Path -LiteralPath $StableRoot).Path
$files = Get-ChildItem -LiteralPath $SnapshotsRoot -Directory | ForEach-Object {
    $candidate = Join-Path $_.FullName "backend\$sourceRootName"
    if (Test-Path -LiteralPath $candidate -PathType Container) {
        Get-ChildItem -LiteralPath $candidate -File -Recurse | Where-Object {
            $_.FullName -match '[\\/](evidence|media)[\\/][A-Za-z0-9]{48}\.(pdf|jpg|png)$'
        }
    }
}
foreach ($file in $files) {
    $relative = $file.FullName.Substring($file.Directory.Parent.Parent.FullName.Length).TrimStart('\','/')
    $parts = $relative -split '[\\/]'
    $leaf = $parts[-1]
    $folder = $parts[-2]
    $destination = Join-Path (Join-Path $resolvedStable $folder) $leaf
    $destinationParent = Split-Path -Parent $destination
    New-Item -ItemType Directory -Path $destinationParent -Force | Out-Null
    if (Test-Path -LiteralPath $destination) {
        $sourceHash = (Get-FileHash -LiteralPath $file.FullName -Algorithm SHA256).Hash
        $destinationHash = (Get-FileHash -LiteralPath $destination -Algorithm SHA256).Hash
        if ($sourceHash -ne $destinationHash) { throw "Catalog storage migration collision for $folder/$leaf; source retained." }
        continue
    }
    Copy-Item -LiteralPath $file.FullName -Destination $destination
    if ((Get-FileHash -LiteralPath $file.FullName -Algorithm SHA256).Hash -ne
        (Get-FileHash -LiteralPath $destination -Algorithm SHA256).Hash) {
        Remove-Item -LiteralPath $destination -Force
        throw "Catalog storage migration verification failed for $folder/$leaf."
    }
}
