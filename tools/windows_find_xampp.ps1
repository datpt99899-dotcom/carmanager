# Tim thu muc XAMPP (o bat ky o dia nao) va ghi duong dan vao runtime\xampp.txt (khong tim thay thi xoa file do).
# Uu tien: tien trinh mysqld/httpd dang chay (biet chinh xac duong dan) -> thu muc xampp o cac o dia.
$ErrorActionPreference = 'SilentlyContinue'
$root = Split-Path -Parent $PSScriptRoot
$rt = Join-Path $root 'runtime'
New-Item -ItemType Directory -Force -Path $rt | Out-Null
$out = Join-Path $rt 'xampp.txt'
if (Test-Path $out) { Remove-Item -Force $out }
$cands = New-Object System.Collections.ArrayList

foreach ($name in 'mysqld', 'httpd') {
  foreach ($p in (Get-Process -Name $name)) {
    if ($p.Path) {
      $bin = Split-Path -Parent $p.Path          # ...\xampp\mysql\bin  hoac  ...\xampp\apache\bin
      $x = Split-Path -Parent (Split-Path -Parent $bin)
      if (Test-Path (Join-Path $x 'php\php.exe')) { [void]$cands.Add($x) }
    }
  }
}
foreach ($d in [System.IO.DriveInfo]::GetDrives()) {
  if ($d.DriveType -ne 'Fixed') { continue }
  $r = $d.RootDirectory.FullName
  foreach ($rel in 'xampp', 'Program Files\xampp', 'Program Files (x86)\xampp', 'Programs\xampp', 'Apps\xampp', 'Tools\xampp') {
    $x = Join-Path $r $rel
    if (Test-Path (Join-Path $x 'php\php.exe')) { [void]$cands.Add($x) }
  }
  foreach ($sub in (Get-ChildItem -Path $r -Directory)) {
    $x = Join-Path $sub.FullName 'xampp'
    if (Test-Path (Join-Path $x 'php\php.exe')) { [void]$cands.Add($x) }
  }
}
$first = $cands | Select-Object -Unique | Select-Object -First 1
if ($first) { Set-Content -Path $out -Value $first -Encoding ASCII; Write-Host "Tim thay XAMPP: $first" } else { Write-Host 'Khong tim thay XAMPP.' }
exit 0
