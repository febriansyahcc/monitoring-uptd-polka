# Paket UPDATE: hanya file yang berubah sejak rilis yang sudah live (bukan seluruh aplikasi).
#   pltdpoka-update-app.zip     -> diekstrak (timpa) ke  ~/pltdpoka/
#   pltdpoka-update-public.zip  -> diekstrak (timpa) ke  ~/public_html/pltdpoka.my.id/
#   HAPUS-DI-SERVER.txt         -> file lama yang sudah tidak dipakai (opsional dihapus)
#
# Jalankan dari root proyek:
#   powershell -ExecutionPolicy Bypass -File deploy\build-update.ps1 -Since 63f4146
#   (-SkipBuild bila deploy\dist sudah dibangun build-package.ps1 barusan)
#
# -Since = commit yang sedang live di hosting. Setelah rilis ini live, rilis berikutnya pakai commit HEAD saat ini.

param(
    [Parameter(Mandatory = $true)][string]$Since,
    [string]$AppDirName = 'pltdpoka',
    [string]$DocRootName = 'pltdpoka.my.id',
    [switch]$SkipBuild
)

$ErrorActionPreference = 'Stop'
$root = Resolve-Path (Join-Path $PSScriptRoot '..')
$dist = Join-Path $root 'deploy\dist'
$distApp = Join-Path $dist 'app'
$distPub = Join-Path $dist 'public'
$out = Join-Path $dist 'update'
Set-Location $root

git rev-parse --verify --quiet "$Since^{commit}" | Out-Null
if ($LASTEXITCODE -ne 0) { throw "Commit '$Since' tidak ditemukan" }

if (-not $SkipBuild -or -not (Test-Path (Join-Path $distPub 'index.php'))) {
    & (Join-Path $PSScriptRoot 'build-package.ps1') -AppDirName $AppDirName -DocRootName $DocRootName
}

# Path repo -> @(sisi, path di dalam paket); $null bila tidak ikut ke server
$appPrefixes = 'app/', 'bootstrap/', 'config/', 'database/', 'routes/', 'resources/views/'
$appFiles = 'artisan', 'composer.json', 'composer.lock'
function Get-Target([string]$p) {
    if ($p -like '*.zip' -or $p -like '*.sqlite' -or $p -like '*.log') { return $null }
    if ($appFiles -contains $p) { return , @('app', $p) }
    foreach ($pre in $appPrefixes) { if ($p.StartsWith($pre)) { return , @('app', $p) } }
    if ($p.StartsWith('public/')) {
        $rest = $p.Substring(7)
        if ($rest.StartsWith('build/') -or $rest -eq 'hot') { return $null }   # build/ disertakan utuh di bawah
        return , @('public', $rest)
    }
    return $null   # resources/js (sudah jadi public/build), docs-src, scripts, deploy, tests
}

Write-Host "==> Mencari file yang berubah sejak $Since"
$changed = New-Object System.Collections.Generic.List[string]
$deleted = New-Object System.Collections.Generic.List[string]
# Commit sejak rilis + perubahan yang belum di-commit
$status = @(git diff --name-status -M $Since HEAD) + @(git diff --name-status -M HEAD)
foreach ($line in $status) {
    $parts = $line -split "`t"
    switch -Regex ($parts[0]) {
        '^D' { $deleted.Add($parts[1]) }
        '^R' { $deleted.Add($parts[1]); $changed.Add($parts[2]) }
        default { $changed.Add($parts[1]) }
    }
}

if (Test-Path $out) { Remove-Item $out -Recurse -Force }
New-Item -ItemType Directory -Path (Join-Path $out 'app'), (Join-Path $out 'public') | Out-Null

function Copy-ToUpdate([string]$side, [string]$rel) {
    $src = Join-Path (Join-Path $dist $side) $rel
    if (-not (Test-Path $src)) { Write-Warning "Tidak ada di paket, dilewati: $side/$rel"; return }
    $dst = Join-Path (Join-Path $out $side) $rel
    if ((Get-Item $src).PSIsContainer) {
        robocopy $src $dst /E /NFL /NDL /NJH /NJS /NP | Out-Null
    } else {
        New-Item -ItemType Directory -Path (Split-Path $dst) -Force | Out-Null
        Copy-Item $src $dst -Force
    }
}

$included = @{}
foreach ($p in ($changed | Sort-Object -Unique)) {
    if ($deleted -contains $p -and -not (Test-Path (Join-Path $root $p))) { continue }
    $t = Get-Target $p
    if ($t) { Copy-ToUpdate $t[0] $t[1]; $included["$($t[0])/$($t[1])"] = $true }
}

# Selalu ikut: aset Vite (nama berhash berganti tiap build) dan index.php hasil build-package
Copy-ToUpdate 'public' 'build'
Copy-ToUpdate 'public' 'index.php'

# Library PHP: hanya paket yang baru/berubah versi di composer.lock + autoloader composer
if ($changed -contains 'composer.lock') {
    $oldLock = (git show "${Since}:composer.lock") -join "`n" | ConvertFrom-Json
    $newLock = Get-Content (Join-Path $root 'composer.lock') -Raw | ConvertFrom-Json
    $oldVer = @{}
    foreach ($pkg in $oldLock.packages) { $oldVer[$pkg.name] = $pkg.version }
    foreach ($pkg in $newLock.packages) {
        if ($oldVer[$pkg.name] -ne $pkg.version) {
            Write-Host "    vendor: $($pkg.name) $($pkg.version)"
            Copy-ToUpdate 'app' "vendor/$($pkg.name)"
        }
        $oldVer.Remove($pkg.name)
    }
    foreach ($gone in $oldVer.Keys) { $deleted.Add("vendor/$gone") }
    Copy-ToUpdate 'app' 'vendor/autoload.php'
    Copy-ToUpdate 'app' 'vendor/composer'
    Copy-ToUpdate 'app' 'bootstrap/cache/packages.php'
    Copy-ToUpdate 'app' 'bootstrap/cache/services.php'
}

# Daftar file lama untuk dihapus di server (opsional; dibiarkan pun tidak mengganggu)
$hapus = foreach ($p in ($deleted | Sort-Object -Unique)) {
    if ($p.StartsWith('vendor/')) { "~/$AppDirName/$p"; continue }
    $t = Get-Target $p
    if (-not $t) { continue }
    if ($t[0] -eq 'app') { "~/$AppDirName/$($t[1])" } else { "~/public_html/$DocRootName/$($t[1])" }
}
$hapusFile = Join-Path $dist 'HAPUS-DI-SERVER.txt'
if ($hapus) { $hapus | Set-Content $hapusFile -Encoding utf8 } elseif (Test-Path $hapusFile) { Remove-Item $hapusFile }

Write-Host '==> Zip'
$appZip = Join-Path $dist 'pltdpoka-update-app.zip'
$pubZip = Join-Path $dist 'pltdpoka-update-public.zip'
Remove-Item $appZip, $pubZip -ErrorAction SilentlyContinue
tar -a -c -f $appZip -C (Join-Path $out 'app') .
tar -a -c -f $pubZip -C (Join-Path $out 'public') .

foreach ($side in 'app', 'public') {
    $base = Join-Path $out $side
    $files = Get-ChildItem $base -Recurse -File
    Write-Host ("`n[{0}] {1} file" -f $side, $files.Count)
    $files | ForEach-Object { $_.FullName.Substring($base.Length + 1).Replace('\', '/') } |
        Where-Object { $_ -notmatch '^(vendor/(?!autoload\.php)|build/)' } | ForEach-Object { "  $_" }
    if ($side -eq 'app' -and (Test-Path (Join-Path $base 'vendor'))) { '  vendor/... (paket baru + autoloader)' }
    if ($side -eq 'public') { '  build/... (aset Vite utuh)' }
}
''
Get-ChildItem $dist -Filter 'pltdpoka-update-*.zip' | ForEach-Object { '{0}  {1:N2} MB' -f $_.Name, ($_.Length / 1MB) }
if ($hapus) { "Daftar file lama: $hapusFile" }
