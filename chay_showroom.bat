@echo off
setlocal EnableExtensions
cd /d "%~dp0"
title Thu Do Car Manager — Che do Showroom (Wi-Fi noi bo)
rem ============================================================
rem  MO CHO TOAN BO MAY TINH / DIEN THOAI TRONG WI-FI SHOWROOM
rem  Mac dinh chay cong 8000 (doi cong: chay_showroom.bat 8080)
rem ============================================================
set "PORT=8000"
if not "%~1"=="" set "PORT=%~1"
set "PHP="
set "PS=powershell -NoProfile -ExecutionPolicy Bypass"

if exist "d:\php\php\php.exe" set "PHP=d:\php\php\php.exe"
if not defined PHP if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if not defined PHP if exist "%CD%\runtime\php\php.exe" set "PHP=%CD%\runtime\php\php.exe"
if not defined PHP for %%P in (php.exe) do if not "%%~$PATH:P"=="" set "PHP=%%~$PATH:P"
if not defined PHP (
  echo [LOI] Khong tim thay PHP. Hay chay chay.bat truoc.
  pause
  exit /b 1
)

echo [1/3] Kiem tra / khoi dong MySQL-MariaDB ...
if exist "d:\php\mysql\bin\mysqld.exe" (
  %PS% -File "%CD%\tools\windows_db.ps1" -PhpExe "%PHP%" -XamppRoot "d:\php"
) else if exist "C:\xampp\mysql\bin\mysqld.exe" (
  %PS% -File "%CD%\tools\windows_db.ps1" -PhpExe "%PHP%" -XamppRoot "C:\xampp"
) else (
  %PS% -File "%CD%\tools\windows_db.ps1" -PhpExe "%PHP%"
)
if errorlevel 1 (
  echo [LOI] Khong khoi dong duoc MySQL. Hay mo XAMPP Control Panel va Start MySQL.
  pause
  exit /b 1
)

echo [2/3] Cap nhat co so du lieu ...
"%PHP%" tools\migrate.php
if errorlevel 1 (
  pause
  exit /b 1
)

for /f "usebackq delims=" %%I in (`%PS% -Command "(Get-NetIPAddress -AddressFamily IPv4 | Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' -and $_.InterfaceAlias -notlike '*WSL*' -and $_.InterfaceAlias -notlike '*vEthernet*' } | Select-Object -First 1 -ExpandProperty IPAddress)"`) do set "LAN_IP=%%I"
if not defined LAN_IP set "LAN_IP=127.0.0.1"

echo.
echo ============================================================
echo   THU DO CAR MANAGER DANG CHAY CHE DO SHOWROOM (LAN)
echo ============================================================
echo   Tren may chu nay      : http://127.0.0.1:%PORT%/
echo   Tren dien thoai / may : http://%LAN_IP%:%PORT%/
echo   (Cac may khac cung Wi-Fi go dung dia chi ben tren la vao duoc)
echo.
echo   Luu y: Neu dien thoai chua vao duoc, mo CMD (Run as Admin) va chay:
echo   netsh advfirewall firewall add rule name="ThuDoCar %PORT%" dir=in action=allow protocol=TCP localport=%PORT%
echo ============================================================
echo   (Nhan Ctrl+C hoac dong cua so nay de dung)
echo.

"%PHP%" -S 0.0.0.0:%PORT% -t "%CD%" "%CD%\router.php"
