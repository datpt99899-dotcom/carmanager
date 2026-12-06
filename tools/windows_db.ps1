# Dam bao co MySQL/MariaDB DANG NHAP DUOC va ghi cong vao runtime\dbport.txt.
# Thu tu uu tien:
#   1) May chu o cong ma ung dung muon dung (config\local.php, mac dinh 3307) - neu dang chay va dang nhap duoc
#   2) MySQL cua XAMPP (tu bat mysqld, giu nguyen du lieu cu)
#   3) May chu khac dang chay o cong 3307/3306 - CHI dung neu dang nhap duoc bang tai khoan trong config
#   4) MariaDB portable tu tai
# Tham so: -PhpExe duong dan php.exe (kiem tra dang nhap bang tools\dbcheck.php); -XamppRoot thu muc XAMPP da tim thay (neu co)
param([string]$PhpExe = '', [string]$XamppRoot = '')
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$root = Split-Path -Parent $PSScriptRoot
$rt = Join-Path $root 'runtime'
New-Item -ItemType Directory -Force -Path $rt | Out-Null
$portFile = Join-Path $rt 'dbport.txt'
$check = Join-Path $root 'tools\dbcheck.php'

function Test-Port([int]$p) {
  try {
    $c = New-Object Net.Sockets.TcpClient
    $iar = $c.BeginConnect('127.0.0.1', $p, $null, $null)
    $ok = $iar.AsyncWaitHandle.WaitOne(700)
    $res = ($ok -and $c.Connected)
    $c.Close()
    return $res
  } catch { return $false }
}
function Wait-Port([int]$p, [int]$sec) {
  for ($i = 0; $i -lt $sec; $i++) { if (Test-Port $p) { return $true }; Start-Sleep -Seconds 1 }
  return $false
}
function Save-Port([int]$p) { Set-Content -Path $portFile -Value $p -Encoding ASCII }
# 0 = dang nhap duoc, 2 = may chu tu choi tai khoan (Access denied), 1 = loi khac
function Test-Login([int]$p) {
  if (-not $PhpExe) { return 0 }
  $old = $env:DB_PORT
  $env:DB_PORT = "$p"
  try { & $PhpExe $check 2>$null | Out-Null; $code = $LASTEXITCODE } finally { $env:DB_PORT = $old }
  return $code
}
function Wanted-Port {
  if ($PhpExe) {
    $o = & $PhpExe $check --port 2>$null
    if ($o -match '^\d+$') { return [int]$o }
  }
  return 3307
}
function Denied-Help([int]$p) {
  Write-Host ""
  Write-Host "[!] Co MySQL o cong $p nhung KHONG dang nhap duoc bang tai khoan trong config (mac dinh: root, khong mat khau)."
  Write-Host "    Cach xu ly: tao file config\local.php voi dung host/port/user/pass, vi du:"
  Write-Host "      <?php return ['host'=>'127.0.0.1','port'=>$p,'db'=>'car_showroom','user'=>'root','pass'=>'MAT_KHAU_CUA_BAN'];"
  Write-Host "    roi chay lai chay.bat."
}

$want = Wanted-Port
Write-Host "Cong CSDL ung dung muon dung: $want"

# 1) Cong mong muon dang chay san
if (Test-Port $want) {
  $r = Test-Login $want
  if ($r -eq 0) { Save-Port $want; Write-Host "Da co MySQL/MariaDB dang chay o cong $want"; exit 0 }
  if ($r -eq 2) { Denied-Help $want; exit 1 }
  Write-Host "Cong $want dang bi chuong trinh khac dung (khong phai MySQL/MariaDB dung duoc)."
}

# 2) XAMPP (C:\xampp, D:\xampp, ...): tu bat mysqld (khong can mo XAMPP Control Panel), giu nguyen du lieu cu
$xamppRoots = @()
if ($XamppRoot) { $xamppRoots += (Join-Path $XamppRoot 'mysql') }
foreach ($d in 'C','D','E','F','G') { $xamppRoots += ($d + ':\xampp\mysql') }
foreach ($x in $xamppRoots) {
  if (-not (Test-Path "$x\bin\mysqld.exe")) { continue }
  $port = $want; $sec = ''
  if (Test-Path "$x\bin\my.ini") {
    foreach ($line in Get-Content "$x\bin\my.ini") {
      if ($line -match '^\s*\[(.+)\]') { $sec = $Matches[1].Trim(); continue }
      if ($sec -eq 'mysqld' -and $line -match '^\s*port\s*=\s*(\d+)') { $port = [int]$Matches[1]; break }
    }
  }
  Write-Host "Tim thay XAMPP tai $x - khoi dong MySQL cua XAMPP (cong $port) ..."
  Start-Process -FilePath "$x\bin\mysqld.exe" -ArgumentList "--defaults-file=`"$x\bin\my.ini`" --standalone" -WindowStyle Hidden | Out-Null
  if (Wait-Port $port 45) {
    $r = 1
    for ($try = 0; $try -lt 10; $try++) {
      $r = Test-Login $port
      if ($r -eq 0) { Save-Port $port; Write-Host "MySQL XAMPP da san sang (cong $port)"; exit 0 }
      if ($r -eq 2) { Denied-Help $port; exit 1 }
      Start-Sleep -Seconds 1
    }
  }
  Write-Host "[!] MySQL XAMPP tai $x chua san sang o cong $port. Khong tai ban portable trang de tranh lech du lieu."
  exit 1
}

# 3) May chu khac da chay san: chi dung neu dang nhap duoc
foreach ($p in 3307, 3306) {
  if ($p -eq $want) { continue }
  if (Test-Port $p) {
    $r = Test-Login $p
    if ($r -eq 0) { Save-Port $p; Write-Host "Dung MySQL/MariaDB dang chay o cong $p (dang nhap duoc)"; exit 0 }
    Write-Host "Bo qua cong $p : co may chu nhung khong dang nhap duoc bang tai khoan trong config."
  }
}

# 4) MariaDB portable
$bin = Join-Path $rt 'mariadb\bin'
if (-not ((Test-Path "$bin\mariadbd.exe") -or (Test-Path "$bin\mysqld.exe"))) {
  Write-Host 'Chua co MySQL/MariaDB dung duoc - tai MariaDB portable (khoang 100 MB, chi lan dau) ...'
  & (Join-Path $PSScriptRoot 'windows_setup.ps1') -What mariadb
}
$srv = if (Test-Path "$bin\mariadbd.exe") { "$bin\mariadbd.exe" } else { "$bin\mysqld.exe" }
$data = Join-Path $rt 'mariadb-data'
$cfg = Join-Path $data 'my.ini'
$pp = $want
if (Test-Path $cfg) {
  foreach ($line in Get-Content $cfg) { if ($line -match '^\s*port\s*=\s*(\d+)') { $pp = [int]$Matches[1]; break } }
} else {
  while (Test-Port $pp) { $pp++ }     # cong mong muon bi chiem thi lay cong ke tiep
}
if (-not (Test-Path (Join-Path $data 'mysql'))) {
  Write-Host "Khoi tao du lieu MariaDB lan dau (cong $pp) ..."
  & "$bin\mysql_install_db.exe" "--datadir=$data" "--port=$pp" | Out-Host
  if ($LASTEXITCODE -ne 0) { throw 'mysql_install_db that bai' }
}
Write-Host "Khoi dong MariaDB (cong $pp) ..."
Start-Process -FilePath $srv -ArgumentList "--defaults-file=`"$cfg`" --port=$pp --console" -WindowStyle Hidden | Out-Null
if (Wait-Port $pp 60) { Save-Port $pp; Write-Host "MariaDB da san sang (cong $pp)"; exit 0 }
throw 'MariaDB khong khoi dong duoc (thu xoa thu muc runtime\mariadb-data roi chay lai).'
