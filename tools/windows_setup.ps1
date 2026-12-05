# Tai va cai dat PHP hoac MariaDB portable vao thu muc runtime (chi dung cho may Windows chua co).
# Dung:  powershell -ExecutionPolicy Bypass -File tools\windows_setup.ps1 -What php|mariadb
# Neu tai tu dong loi: tai thu cong file zip, dat ten runtime\php.zip hoac runtime\mariadb.zip roi chay lai chay.bat.
param([Parameter(Mandatory=$true)][ValidateSet('php','mariadb')][string]$What)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$root = Split-Path -Parent $PSScriptRoot
$rt = Join-Path $root 'runtime'
New-Item -ItemType Directory -Force -Path $rt | Out-Null

# Neu link doi, sua o day (danh sach thu lan luot den khi duoc)
$phpUrls = @(
  'https://windows.php.net/downloads/releases/archives/php-8.3.12-nts-Win32-vs16-x64.zip',
  'https://windows.php.net/downloads/releases/php-8.3.12-nts-Win32-vs16-x64.zip',
  'https://windows.php.net/downloads/releases/archives/php-8.2.24-nts-Win32-vs16-x64.zip'
)
$mariaUrls = @(
  'https://archive.mariadb.org/mariadb-10.11.9/winx64-packages/mariadb-10.11.9-winx64.zip',
  'https://downloads.mariadb.org/rest-api/mariadb/10.11.9/mariadb-10.11.9-winx64.zip'
)

function Get-Zip($urls, $out) {
  if ((Test-Path $out) -and ((Get-Item $out).Length -gt 5MB)) { Write-Host "Dung file co san: $out"; return }
  foreach ($u in $urls) {
    try {
      Write-Host "Dang tai: $u"
      Invoke-WebRequest -Uri $u -OutFile $out -UseBasicParsing
      if ((Get-Item $out).Length -gt 5MB) { return }
    } catch { Write-Host ("  that bai: " + $_.Exception.Message) }
  }
  throw "Khong tai duoc tu dong. Hay tai thu cong file zip ve: $out roi chay lai chay.bat"
}

if ($What -eq 'php') {
  $zip = Join-Path $rt 'php.zip'; $dir = Join-Path $rt 'php'
  Get-Zip $phpUrls $zip
  if (Test-Path $dir) { Remove-Item -Recurse -Force $dir }
  Expand-Archive -Path $zip -DestinationPath $dir -Force
  $ini = Get-Content (Join-Path $dir 'php.ini-development') -Raw
  $ini = $ini -replace '(?m)^;\s*extension_dir\s*=\s*"ext"', 'extension_dir = "ext"'
  foreach ($e in 'pdo_mysql','mbstring','fileinfo','openssl','curl','gd') { $ini = $ini -replace ("(?m)^;\s*extension=" + $e + "\s*$"), ("extension=" + $e) }
  $ini = $ini -replace '(?m)^upload_max_filesize\s*=.*$', 'upload_max_filesize = 8M'
  $ini = $ini -replace '(?m)^post_max_size\s*=.*$', 'post_max_size = 12M'
  Set-Content -Path (Join-Path $dir 'php.ini') -Value $ini -Encoding ASCII
  Write-Host "Da cai PHP portable: $dir\php.exe"
  Write-Host "(Neu PHP bao thieu VCRUNTIME140.dll: cai 'Microsoft Visual C++ Redistributable 2015-2022 x64' roi chay lai.)"
}
else {
  $zip = Join-Path $rt 'mariadb.zip'; $dir = Join-Path $rt 'mariadb'
  Get-Zip $mariaUrls $zip
  if (Test-Path $dir) { Remove-Item -Recurse -Force $dir }
  Expand-Archive -Path $zip -DestinationPath $rt -Force
  $folder = Get-ChildItem -Path $rt -Directory | Where-Object { $_.Name -like 'mariadb-*' } | Select-Object -First 1
  if (-not $folder) { throw 'Giai nen MariaDB xong nhung khong thay thu muc mariadb-*' }
  Rename-Item -Path $folder.FullName -NewName 'mariadb'
  Write-Host "Da cai MariaDB portable: $dir"
}
